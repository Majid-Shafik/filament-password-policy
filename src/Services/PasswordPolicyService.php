<?php

namespace MajidShafik\FilamentPasswordPolicy\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use DateTimeInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use MajidShafik\FilamentPasswordPolicy\Events\AdminPasswordReset;
use MajidShafik\FilamentPasswordPolicy\Events\ForcePasswordChangeCompleted;
use MajidShafik\FilamentPasswordPolicy\Events\ForcePasswordChangeEnabled;
use MajidShafik\FilamentPasswordPolicy\Events\PasswordPolicySettingsUpdated;
use MajidShafik\FilamentPasswordPolicy\Events\PasswordSetOnUserCreated;
use MajidShafik\FilamentPasswordPolicy\Events\UserPasswordChanged;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordHistory;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordPolicySetting;
use SensitiveParameter;
use Throwable;

class PasswordPolicyService
{
    protected ?Closure $excludeExternalUserCallback = null;

    protected ?Closure $canManageSettingsCallback = null;

    public function __construct(
        protected PasswordGenerator $generator,
    ) {}

    /**
     * Default values for all 19 password policy settings.
     *
     * @return array<string, int|bool>
     */
    public function defaults(): array
    {
        $configured = config('filament-password-policy.defaults', []);

        return [
            'min_length' => (int) ($configured['min_length'] ?? 8),
            'require_strong_password' => (bool) ($configured['require_strong_password'] ?? false),
            'show_generate_button' => (bool) ($configured['show_generate_button'] ?? true),
            'generated_password_length' => (int) ($configured['generated_password_length'] ?? 20),
            'force_change_on_first_login' => (bool) ($configured['force_change_on_first_login'] ?? false),
            'force_change_after_admin_reset' => (bool) ($configured['force_change_after_admin_reset'] ?? false),
            'force_change_after_days' => (bool) ($configured['force_change_after_days'] ?? false),
            'password_expiration_days' => (int) ($configured['password_expiration_days'] ?? 90),
            'require_current_password' => (bool) ($configured['require_current_password'] ?? true),
            'require_password_confirmation' => (bool) ($configured['require_password_confirmation'] ?? true),
            'prevent_current_password_reuse' => (bool) ($configured['prevent_current_password_reuse'] ?? true),
            'record_password_changed_at' => (bool) ($configured['record_password_changed_at'] ?? true),
            'logout_other_sessions_on_change' => (bool) ($configured['logout_other_sessions_on_change'] ?? true),
            'prevent_password_reuse' => (bool) ($configured['prevent_password_reuse'] ?? false),
            'password_history_count' => (int) ($configured['password_history_count'] ?? 5),
            'show_strength_indicator' => (bool) ($configured['show_strength_indicator'] ?? true),
            'allow_reveal_password' => (bool) ($configured['allow_reveal_password'] ?? true),
            'allow_copy_generated_password' => (bool) ($configured['allow_copy_generated_password'] ?? true),
            'log_password_events' => (bool) ($configured['log_password_events'] ?? true),
        ];
    }

    public function maxHashBytes(): int
    {
        return config('hashing.driver', 'bcrypt') === 'bcrypt' ? 72 : 128;
    }

    /**
     * Resolve effective settings from cache/DB with deterministic defaults.
     *
     * @return array<string, mixed>
     */
    public function settings(): array
    {
        $defaults = $this->defaults();
        $table = (string) config('filament-password-policy.table_names.settings', 'password_policy_settings');

        try {
            if (! Schema::hasTable($table)) {
                return $defaults;
            }

            $cacheKey = (string) config('filament-password-policy.cache.key', 'filament_password_policy:settings');
            $ttlMinutes = max(1, (int) config('filament-password-policy.cache.ttl_minutes', 10));

            return $this->cacheStore()->remember(
                $cacheKey,
                now()->addMinutes($ttlMinutes),
                function () use ($defaults): array {
                    $record = PasswordPolicySetting::query()->first();

                    if (! $record || ! is_array($record->settings)) {
                        return $defaults;
                    }

                    return $this->normalizeSettings($record->settings);
                }
            );
        } catch (Throwable) {
            return $defaults;
        }
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $settings = $this->settings();

        return $settings[$key] ?? $default;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function normalizeSettings(array $input): array
    {
        $defaults = $this->defaults();
        $maxBytes = $this->maxHashBytes();

        $minLength = max(4, min($maxBytes, (int) ($input['min_length'] ?? $defaults['min_length'])));
        $generatedLength = max(
            $minLength,
            min($maxBytes, (int) ($input['generated_password_length'] ?? $defaults['generated_password_length']))
        );
        $historyCount = max(1, min(50, (int) ($input['password_history_count'] ?? $defaults['password_history_count'])));
        $expirationDays = max(1, min(3650, (int) ($input['password_expiration_days'] ?? $defaults['password_expiration_days'])));

        return [
            'min_length' => $minLength,
            'require_strong_password' => (bool) ($input['require_strong_password'] ?? $defaults['require_strong_password']),
            'show_generate_button' => (bool) ($input['show_generate_button'] ?? $defaults['show_generate_button']),
            'generated_password_length' => $generatedLength,
            'force_change_on_first_login' => (bool) ($input['force_change_on_first_login'] ?? $defaults['force_change_on_first_login']),
            'force_change_after_admin_reset' => (bool) ($input['force_change_after_admin_reset'] ?? $defaults['force_change_after_admin_reset']),
            'force_change_after_days' => (bool) ($input['force_change_after_days'] ?? $defaults['force_change_after_days']),
            'password_expiration_days' => $expirationDays,
            'require_current_password' => (bool) ($input['require_current_password'] ?? $defaults['require_current_password']),
            'require_password_confirmation' => (bool) ($input['require_password_confirmation'] ?? $defaults['require_password_confirmation']),
            'prevent_current_password_reuse' => (bool) ($input['prevent_current_password_reuse'] ?? $defaults['prevent_current_password_reuse']),
            'record_password_changed_at' => (bool) ($input['record_password_changed_at'] ?? $defaults['record_password_changed_at']),
            'logout_other_sessions_on_change' => (bool) ($input['logout_other_sessions_on_change'] ?? $defaults['logout_other_sessions_on_change']),
            'prevent_password_reuse' => (bool) ($input['prevent_password_reuse'] ?? $defaults['prevent_password_reuse']),
            'password_history_count' => $historyCount,
            'show_strength_indicator' => (bool) ($input['show_strength_indicator'] ?? $defaults['show_strength_indicator']),
            'allow_reveal_password' => (bool) ($input['allow_reveal_password'] ?? $defaults['allow_reveal_password']),
            'allow_copy_generated_password' => (bool) ($input['allow_copy_generated_password'] ?? $defaults['allow_copy_generated_password']),
            'log_password_events' => (bool) ($input['log_password_events'] ?? $defaults['log_password_events']),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function saveSettings(array $input, ?Authenticatable $actor = null): array
    {
        $defaults = $this->defaults();
        $rawMin = (int) ($input['min_length'] ?? $defaults['min_length']);
        $rawGenerated = (int) ($input['generated_password_length'] ?? $defaults['generated_password_length']);

        if ($rawGenerated < $rawMin) {
            throw ValidationException::withMessages([
                'data.generated_password_length' => __('filament-password-policy::password-policy.validation.generated_length_lt_min'),
            ]);
        }

        $normalized = $this->normalizeSettings($input);

        $record = PasswordPolicySetting::query()->first() ?? new PasswordPolicySetting;
        $record->fill([
            'settings' => $normalized,
            'updated_by_id' => $actor !== null ? (string) $actor->getAuthIdentifier() : null,
        ])->save();

        $this->clearCache();

        if ($normalized['log_password_events']) {
            PasswordPolicySettingsUpdated::dispatch($actor, $normalized, false, now());
        }

        $this->logEvent('password_policy_settings_updated', null, $actor, 'success', [
            'min_length' => $normalized['min_length'],
            'require_strong_password' => $normalized['require_strong_password'],
            'force_change_after_days' => $normalized['force_change_after_days'],
            'password_expiration_days' => $normalized['password_expiration_days'],
            'prevent_password_reuse' => $normalized['prevent_password_reuse'],
        ]);

        return $normalized;
    }

    /**
     * @return array<string, mixed>
     */
    public function resetSettingsToDefaults(?Authenticatable $actor = null): array
    {
        $defaults = $this->defaults();

        $record = PasswordPolicySetting::query()->first() ?? new PasswordPolicySetting;
        $record->fill([
            'settings' => $defaults,
            'updated_by_id' => $actor !== null ? (string) $actor->getAuthIdentifier() : null,
        ])->save();

        $this->clearCache();

        if ($defaults['log_password_events']) {
            PasswordPolicySettingsUpdated::dispatch($actor, $defaults, true, now());
        }

        $this->logEvent('password_policy_settings_reset', null, $actor);

        return $defaults;
    }

    public function clearCache(): void
    {
        $cacheKey = (string) config('filament-password-policy.cache.key', 'filament_password_policy:settings');
        $this->cacheStore()->forget($cacheKey);
    }

    public function resolveLocale(): string
    {
        $translatorLocale = app()->bound('translator')
            ? trim((string) app('translator')->getLocale())
            : '';

        if ($translatorLocale !== '') {
            return $translatorLocale;
        }

        $configured = trim((string) config('app.locale', ''));

        if ($configured !== '') {
            return $configured;
        }

        return (string) config('app.fallback_locale', 'en');
    }

    /**
     * @param  array<string, mixed>  $replace
     */
    public function trans(string $key, array $replace = []): string
    {
        $fullKey = str_contains($key, '::')
            ? $key
            : "filament-password-policy::password-policy.{$key}";

        return Lang::get($fullKey, $replace, $this->resolveLocale());
    }

    /**
     * Build unified server-side Laravel validation rules for password inputs.
     *
     * @return list<mixed>
     */
    public function rules(
        ?Authenticatable $targetUser = null,
        bool $checkCurrentPasswordReuse = false,
        bool $checkPasswordHistory = false,
    ): array {
        $settings = $this->settings();
        $minLength = (int) $settings['min_length'];
        $maxBytes = $this->maxHashBytes();

        $rules = [
            'string',
            function (string $attribute, mixed $value, Closure $fail) use ($minLength): void {
                if (! is_string($value)) {
                    return;
                }

                // Uses Laravel's native Password rule while guaranteeing full locale translation.
                $validator = Validator::make(
                    ['password' => $value],
                    ['password' => [Password::min($minLength)]],
                );

                if ($validator->fails()) {
                    $fail($this->trans('validation.min_length', ['min' => $minLength]));
                }
            },
            function (string $attribute, mixed $value, Closure $fail) use ($maxBytes): void {
                if (! is_string($value)) {
                    return;
                }

                if (strlen($value) > $maxBytes) {
                    $fail($this->trans('validation.max_bytes_exceeded', ['max' => $maxBytes]));
                }
            },
        ];

        if ($settings['require_strong_password']) {
            $rules[] = function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || $value === '') {
                    return;
                }

                if (! preg_match('/[A-Z]/', $value)) {
                    $fail($this->trans('validation.uppercase_required'));
                }

                if (! preg_match('/[a-z]/', $value)) {
                    $fail($this->trans('validation.lowercase_required'));
                }

                if (! preg_match('/[0-9]/', $value)) {
                    $fail($this->trans('validation.number_required'));
                }

                if (! preg_match('/[^A-Za-z0-9\s]/', $value)) {
                    $fail($this->trans('validation.symbol_required'));
                }
            };
        }

        if ($checkCurrentPasswordReuse && $targetUser !== null && $settings['prevent_current_password_reuse']) {
            $rules[] = function (string $attribute, mixed $value, Closure $fail) use ($targetUser): void {
                $currentHash = (string) $targetUser->getAuthPassword();

                if (! is_string($value) || $value === '' || $currentHash === '') {
                    return;
                }

                if (Hash::check($value, $currentHash)) {
                    $fail($this->trans('validation.cannot_reuse_current'));
                }
            };
        }

        if ($checkPasswordHistory && $targetUser !== null && $settings['prevent_password_reuse']) {
            $historyCount = (int) $settings['password_history_count'];

            $rules[] = function (string $attribute, mixed $value, Closure $fail) use ($targetUser, $historyCount): void {
                if (! is_string($value) || $value === '') {
                    return;
                }

                if ($this->matchesHistory($targetUser, $value)) {
                    $fail($this->trans('validation.cannot_reuse_history', ['count' => $historyCount]));
                }
            };
        }

        return $rules;
    }

    public function generate(?int $length = null): string
    {
        $settings = $this->settings();

        return $this->generator->generate(
            length: $length ?? (int) $settings['generated_password_length'],
            minLength: (int) $settings['min_length'],
            maxBytes: $this->maxHashBytes(),
        );
    }

    public function matchesHistory(Authenticatable $user, #[SensitiveParameter] string $plainPassword): bool
    {
        $settings = $this->settings();
        $historyTable = (string) config('filament-password-policy.table_names.histories', 'password_histories');

        if (! $settings['prevent_password_reuse'] || ! Schema::hasTable($historyTable)) {
            return false;
        }

        $limit = max(1, (int) $settings['password_history_count']);

        $hashes = PasswordHistory::query()
            ->where('user_id', $user->getAuthIdentifier())
            ->orderByDesc('id')
            ->limit($limit)
            ->pluck('password');

        foreach ($hashes as $hash) {
            if (is_string($hash) && $hash !== '' && Hash::check($plainPassword, $hash)) {
                return true;
            }
        }

        return false;
    }

    public function recordHistory(Authenticatable $user, #[SensitiveParameter] string $hashedPassword): void
    {
        $settings = $this->settings();
        $historyTable = (string) config('filament-password-policy.table_names.histories', 'password_histories');

        if (! $settings['prevent_password_reuse'] || $hashedPassword === '' || ! Schema::hasTable($historyTable)) {
            return;
        }

        $userId = $user->getAuthIdentifier();

        $latestHash = PasswordHistory::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->value('password');

        if ($latestHash !== $hashedPassword) {
            PasswordHistory::query()->create([
                'user_id' => $userId,
                'password' => $hashedPassword,
                'created_at' => now(),
            ]);
        }

        $limit = max(1, (int) $settings['password_history_count']);

        $keepIds = PasswordHistory::query()
            ->where('user_id', $userId)
            ->orderByDesc('id')
            ->limit($limit)
            ->pluck('id');

        if ($keepIds->isNotEmpty()) {
            PasswordHistory::query()
                ->where('user_id', $userId)
                ->whereNotIn('id', $keepIds)
                ->delete();
        }
    }

    public function excludeExternalUsersUsing(?Closure $callback): static
    {
        $this->excludeExternalUserCallback = $callback;

        return $this;
    }

    public function canManageSettingsUsing(?Closure $callback): static
    {
        $this->canManageSettingsCallback = $callback;

        return $this;
    }

    public function usesExternalPassword(Authenticatable $user, ?Request $request = null): bool
    {
        if ($this->excludeExternalUserCallback !== null) {
            return (bool) ($this->excludeExternalUserCallback)($user, $request);
        }

        $configuredCallback = config('filament-password-policy.external_auth.exclude_callback');
        if (is_callable($configuredCallback)) {
            return (bool) $configuredCallback($user, $request);
        }

        if (method_exists($user, 'usesExternalPassword')) {
            return (bool) $user->usesExternalPassword($request);
        }

        return false;
    }

    public function isPasswordExpired(Authenticatable $user, ?Request $request = null): bool
    {
        $settings = $this->settings();

        if (! $settings['force_change_after_days']) {
            return false;
        }

        if ($this->usesExternalPassword($user, $request)) {
            return false;
        }

        $changedAtCol = $this->changedAtColumn();
        $rawTimestamp = $user instanceof Model
            ? ($user->getAttribute($changedAtCol) ?? $user->getAttribute('created_at'))
            : ($user->{$changedAtCol} ?? $user->created_at ?? null);

        try {
            $referenceDate = match (true) {
                $rawTimestamp instanceof CarbonInterface => CarbonImmutable::instance($rawTimestamp),
                $rawTimestamp instanceof DateTimeInterface => CarbonImmutable::instance($rawTimestamp),
                is_string($rawTimestamp) && $rawTimestamp !== '' => CarbonImmutable::parse($rawTimestamp),
                default => null,
            };
        } catch (Throwable) {
            return false;
        }

        if ($referenceDate === null) {
            return false;
        }

        $expirationDays = max(1, (int) $settings['password_expiration_days']);

        return $referenceDate->addDays($expirationDays)->lte(now());
    }

    public function shouldForcePasswordChange(Authenticatable $user, ?Request $request = null): bool
    {
        if (! config('filament-password-policy.force_change.enabled', true)) {
            return false;
        }

        if ($this->usesExternalPassword($user, $request)) {
            return false;
        }

        $column = $this->mustChangeColumn();

        if ($user instanceof Model ? $user->getAttribute($column) : ($user->{$column} ?? false)) {
            return true;
        }

        return $this->isPasswordExpired($user, $request);
    }

    public function canManageSettings(?Authenticatable $actor): bool
    {
        if (! $actor instanceof Authenticatable) {
            return false;
        }

        if ($this->canManageSettingsCallback !== null) {
            return (bool) ($this->canManageSettingsCallback)($actor);
        }

        if ($this->matchesSuperAdminRole($actor)) {
            return true;
        }

        $permission = (string) config('filament-password-policy.authorization.manage_settings_permission', 'manage_password_policy');

        return $this->checkPermission($actor, $permission);
    }

    public function canResetUserPassword(?Authenticatable $actor, Authenticatable $targetUser): bool
    {
        if (! $actor instanceof Authenticatable) {
            return false;
        }

        if ($this->matchesSuperAdminRole($actor)) {
            return true;
        }

        $permission = (string) config('filament-password-policy.authorization.reset_password_permission', 'reset_user_password');

        if ($this->checkPermission($actor, $permission)) {
            return true;
        }

        return Gate::forUser($actor)->allows('update', $targetUser);
    }

    public function canForceUserPasswordChange(?Authenticatable $actor, Authenticatable $targetUser): bool
    {
        if (! $actor instanceof Authenticatable) {
            return false;
        }

        if ($this->matchesSuperAdminRole($actor)) {
            return true;
        }

        $permission = (string) config('filament-password-policy.authorization.force_change_permission', 'force_user_password_change');

        if ($this->checkPermission($actor, $permission)) {
            return true;
        }

        return $this->canResetUserPassword($actor, $targetUser);
    }

    /**
     * Terminate other (or all) sessions and API tokens where supported.
     *
     * @return array{supported: bool, terminated: bool, drivers: list<string>, notes: ?string}
     */
    public function terminateSessions(
        Authenticatable $user,
        bool $keepCurrentSession = false,
        ?Request $request = null,
        ?string $guard = null,
    ): array {
        $customTerminator = config('filament-password-policy.sessions.terminate_other_sessions_using');
        if (is_callable($customTerminator)) {
            $result = $customTerminator($user, $keepCurrentSession, $request, $guard);

            return is_array($result)
                ? array_merge(['supported' => true, 'terminated' => true, 'drivers' => ['custom'], 'notes' => null], $result)
                : ['supported' => true, 'terminated' => (bool) $result, 'drivers' => ['custom'], 'notes' => null];
        }

        $resolvedGuardName = $guard ?: $this->resolveGuardName();
        $authGuard = Auth::guard($resolvedGuardName);
        $drivers = [];
        $terminated = false;
        $notes = null;

        if ($user instanceof Model && method_exists($user, 'setRememberToken')) {
            $user->setRememberToken(Str::random(60));
            $user->saveQuietly();
        }

        if ($authGuard instanceof SessionGuard) {
            $sessionDriver = (string) config('session.driver', 'file');
            $drivers[] = "session:{$sessionDriver}";

            $nowMs = (int) floor(microtime(true) * 1000);
            $ttlMinutes = max(5, (int) config('session.lifetime', 120));
            $prefix = (string) config('filament-password-policy.sessions.force_logout_cache_prefix', 'filament_password_policy:force_logout_at:');
            $loginAtKey = (string) config('filament-password-policy.sessions.session_login_at_key', 'filament_password_policy.login_at');

            $this->cacheStore()->put($prefix.$user->getAuthIdentifier(), $nowMs, now()->addMinutes($ttlMinutes));

            $sessionsTable = (string) config('session.table', 'sessions');

            if ($keepCurrentSession && $request !== null && $request->hasSession()) {
                $request->session()->regenerate();
                $request->session()->put('password_hash_'.$resolvedGuardName, $user->getAuthPassword());
                $request->session()->put($loginAtKey, $nowMs + 1);

                if ($sessionDriver === 'database' && Schema::hasTable($sessionsTable)) {
                    DB::table($sessionsTable)
                        ->where('user_id', $user->getAuthIdentifier())
                        ->where('id', '!=', $request->session()->getId())
                        ->delete();
                }
            } elseif ($sessionDriver === 'database' && Schema::hasTable($sessionsTable)) {
                DB::table($sessionsTable)
                    ->where('user_id', $user->getAuthIdentifier())
                    ->delete();
            }

            $terminated = true;
        }

        if (config('filament-password-policy.sessions.revoke_api_tokens', true) && method_exists($user, 'tokens')) {
            $drivers[] = 'tokens';
            $user->tokens()->delete();
            $terminated = true;
        }

        if ($drivers === []) {
            $notes = 'Active authentication guard is stateless and does not expose server-side session or token revocation.';

            return [
                'supported' => false,
                'terminated' => false,
                'drivers' => [],
                'notes' => $notes,
            ];
        }

        return [
            'supported' => true,
            'terminated' => $terminated,
            'drivers' => $drivers,
            'notes' => $notes,
        ];
    }

    public function handleUserCreated(
        Authenticatable $user,
        ?Authenticatable $actor = null,
        bool $passwordWasProvided = true,
    ): void {
        if ($this->usesExternalPassword($user) || ! $passwordWasProvided || (string) $user->getAuthPassword() === '') {
            return;
        }

        $settings = $this->settings();
        $mustChangeCol = $this->mustChangeColumn();
        $changedAtCol = $this->changedAtColumn();
        $updates = [];

        if ($settings['record_password_changed_at'] || $settings['force_change_after_days']) {
            $updates[$changedAtCol] = now();
        }

        if ($settings['force_change_on_first_login']) {
            $updates[$mustChangeCol] = true;
        }

        if ($updates !== []) {
            $this->persistAttributes($user, $updates);
        }

        $this->recordHistory($user, (string) $user->getAuthPassword());

        if ($settings['log_password_events']) {
            PasswordSetOnUserCreated::dispatch(
                $user,
                $actor,
                (bool) $settings['force_change_on_first_login'],
                now(),
            );
        }

        $this->logEvent('user_password_set_on_create', $user, $actor, 'success', [
            'force_change_applied' => (bool) $settings['force_change_on_first_login'],
        ]);
    }

    /**
     * @return array{sessions: array{supported: bool, terminated: bool, drivers: list<string>, notes: ?string}}
     */
    public function changePassword(
        Authenticatable $user,
        #[SensitiveParameter] string $newPlainPassword,
        ?Request $request = null,
        ?string $guard = null,
        bool $wasForced = false,
    ): array {
        $settings = $this->settings();
        $mustChangeCol = $this->mustChangeColumn();
        $changedAtCol = $this->changedAtColumn();
        $resolvedGuard = $guard ?: $this->resolveGuardName();

        DB::transaction(function () use ($user, $newPlainPassword, $settings, $mustChangeCol, $changedAtCol): void {
            $oldHash = (string) ($user instanceof Model
                ? ($user->getRawOriginal('password') ?? $user->getAuthPassword())
                : $user->getAuthPassword());

            if ($settings['prevent_password_reuse'] && $oldHash !== '') {
                $this->recordHistory($user, $oldHash);
            }

            $updates = [
                'password' => Hash::make($newPlainPassword),
                $mustChangeCol => false,
            ];

            if ($settings['record_password_changed_at'] || $settings['force_change_after_days']) {
                $updates[$changedAtCol] = now();
            }

            $this->persistAttributes($user, $updates);

            $this->recordHistory($user, (string) $user->getAuthPassword());
        });

        $sessionsResult = [
            'supported' => false,
            'terminated' => false,
            'drivers' => [],
            'notes' => null,
        ];

        if ($settings['logout_other_sessions_on_change']) {
            $sessionsResult = $this->terminateSessions($user, keepCurrentSession: true, request: $request, guard: $resolvedGuard);
        } elseif ($request !== null && $request->hasSession()) {
            $request->session()->regenerate();
            $request->session()->put('password_hash_'.$resolvedGuard, $user->getAuthPassword());
        }

        if ($settings['log_password_events']) {
            UserPasswordChanged::dispatch($user, $wasForced, $sessionsResult['terminated'], now());

            if ($wasForced) {
                ForcePasswordChangeCompleted::dispatch($user, now());
            }
        }

        $this->logEvent('user_password_changed', $user, $user, 'success', [
            'was_forced' => $wasForced,
            'sessions_terminated' => $sessionsResult['terminated'],
        ]);

        if ($wasForced) {
            $this->logEvent('force_password_change_completed', $user, $user, 'success');
        }

        return [
            'sessions' => $sessionsResult,
        ];
    }

    /**
     * @return array{sessions: array{supported: bool, terminated: bool, drivers: list<string>, notes: ?string}}
     */
    public function resetPasswordByAdmin(
        Authenticatable $targetUser,
        Authenticatable $actor,
        #[SensitiveParameter] string $newPlainPassword,
        ?Request $request = null,
        ?string $guard = null,
    ): array {
        if (! $this->canResetUserPassword($actor, $targetUser)) {
            throw new AuthorizationException(__('filament-password-policy::password-policy.validation.unauthorized'));
        }

        $settings = $this->settings();
        $mustChangeCol = $this->mustChangeColumn();
        $changedAtCol = $this->changedAtColumn();
        $forceApplied = (bool) $settings['force_change_after_admin_reset'] && ! $this->usesExternalPassword($targetUser, $request);
        $resolvedGuard = $guard ?: $this->resolveGuardName();

        DB::transaction(function () use ($targetUser, $newPlainPassword, $settings, $forceApplied, $mustChangeCol, $changedAtCol): void {
            $oldHash = (string) ($targetUser instanceof Model
                ? ($targetUser->getRawOriginal('password') ?? $targetUser->getAuthPassword())
                : $targetUser->getAuthPassword());

            if ($settings['prevent_password_reuse'] && $oldHash !== '') {
                $this->recordHistory($targetUser, $oldHash);
            }

            $updates = [
                'password' => Hash::make($newPlainPassword),
            ];

            if ($settings['record_password_changed_at'] || $settings['force_change_after_days']) {
                $updates[$changedAtCol] = now();
            }

            if ($forceApplied) {
                $updates[$mustChangeCol] = true;
            }

            $this->persistAttributes($targetUser, $updates);

            $this->recordHistory($targetUser, (string) $targetUser->getAuthPassword());
        });

        $sessionsResult = [
            'supported' => false,
            'terminated' => false,
            'drivers' => [],
            'notes' => null,
        ];

        if ($settings['logout_other_sessions_on_change']) {
            $isSelf = $targetUser->getAuthIdentifier() === $actor->getAuthIdentifier();
            $sessionsResult = $this->terminateSessions($targetUser, keepCurrentSession: $isSelf, request: $request, guard: $resolvedGuard);
        }

        if ($settings['log_password_events']) {
            AdminPasswordReset::dispatch($targetUser, $actor, $forceApplied, $sessionsResult['terminated'], now());
        }

        $this->logEvent('admin_password_reset', $targetUser, $actor, 'success', [
            'force_change_applied' => $forceApplied,
            'sessions_terminated' => $sessionsResult['terminated'],
        ]);

        return [
            'sessions' => $sessionsResult,
        ];
    }

    /**
     * Unified handler for Laravel PasswordBroker / Forgot Password flows.
     *
     * @return array{sessions: array{supported: bool, terminated: bool, drivers: list<string>, notes: ?string}}
     */
    public function resetPasswordViaBroker(
        Authenticatable $user,
        #[SensitiveParameter] string $newPlainPassword,
        ?Request $request = null,
        ?string $guard = null,
    ): array {
        return $this->changePassword($user, $newPlainPassword, $request, $guard, wasForced: false);
    }

    public function forcePasswordChange(Authenticatable $targetUser, Authenticatable $actor): void
    {
        if (! $this->canForceUserPasswordChange($actor, $targetUser)) {
            throw new AuthorizationException(__('filament-password-policy::password-policy.validation.unauthorized'));
        }

        if ($this->usesExternalPassword($targetUser)) {
            throw ValidationException::withMessages([
                'user' => __('filament-password-policy::password-policy.validation.external_account_blocked'),
            ]);
        }

        $this->persistAttributes($targetUser, [
            $this->mustChangeColumn() => true,
        ]);

        if ($this->get('log_password_events', true)) {
            ForcePasswordChangeEnabled::dispatch($targetUser, $actor, now());
        }

        $this->logEvent('force_password_change_enabled', $targetUser, $actor);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function logEvent(
        string $event,
        ?Authenticatable $targetUser = null,
        ?Authenticatable $actor = null,
        string $result = 'success',
        array $context = [],
    ): void {
        if (! $this->get('log_password_events', true)) {
            return;
        }

        Log::info('PASSWORD_POLICY_EVENT', [
            'event' => $event,
            'target_user_id' => $targetUser?->getAuthIdentifier(),
            'actor_user_id' => $actor?->getAuthIdentifier(),
            'occurred_at' => now()->toIso8601String(),
            'result' => $result,
            'context' => $this->sanitizeContext($context),
        ]);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    protected function sanitizeContext(array $context): array
    {
        $sanitized = [];

        foreach ($context as $key => $value) {
            $lowerKey = strtolower((string) $key);

            if (Str::contains($lowerKey, ['password', 'hash', 'secret', 'token', 'confirmation'])) {
                continue;
            }

            $sanitized[$key] = is_array($value) ? $this->sanitizeContext($value) : $value;
        }

        return $sanitized;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    protected function persistAttributes(Authenticatable $user, array $attributes): void
    {
        if ($user instanceof Model) {
            $user->forceFill($attributes)->save();

            return;
        }

        foreach ($attributes as $key => $value) {
            $user->{$key} = $value;
        }

        if (method_exists($user, 'save')) {
            $user->save();
        }
    }

    protected function checkPermission(Authenticatable $actor, string $permission): bool
    {
        if ($permission !== '' && method_exists($actor, 'can') && $actor->can($permission)) {
            return true;
        }

        return $permission !== '' && Gate::forUser($actor)->allows($permission);
    }

    protected function matchesSuperAdminRole(Authenticatable $actor): bool
    {
        $superAdminRole = config('filament-password-policy.authorization.super_admin_role');

        return is_string($superAdminRole)
            && $superAdminRole !== ''
            && method_exists($actor, 'hasRole')
            && $actor->hasRole($superAdminRole);
    }

    protected function resolveGuardName(): string
    {
        $configured = config('filament-password-policy.guard');

        if (is_string($configured) && $configured !== '') {
            return $configured;
        }

        if (function_exists('filament')) {
            try {
                $panelGuard = filament()->getCurrentPanel()?->getAuthGuard();
                if (is_string($panelGuard) && $panelGuard !== '') {
                    return $panelGuard;
                }
            } catch (Throwable) {
            }
        }

        return (string) config('auth.defaults.guard', 'web');
    }

    protected function mustChangeColumn(): string
    {
        return (string) config('filament-password-policy.user_columns.must_change_password', 'must_change_password');
    }

    protected function changedAtColumn(): string
    {
        return (string) config('filament-password-policy.user_columns.password_changed_at', 'password_changed_at');
    }

    protected function cacheStore(): CacheRepository
    {
        $store = config('filament-password-policy.cache.store');

        return is_string($store) && $store !== '' ? Cache::store($store) : Cache::store();
    }
}
