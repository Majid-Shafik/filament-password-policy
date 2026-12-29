<?php

namespace MajidShafik\FilamentPasswordPolicy\Services;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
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
use MajidShafik\FilamentPasswordPolicy\Auth\ScopedAppAuthentication;
use MajidShafik\FilamentPasswordPolicy\Auth\ScopedEmailAuthentication;
use MajidShafik\FilamentPasswordPolicy\Events\AdminPasswordReset;
use MajidShafik\FilamentPasswordPolicy\Events\ForcePasswordChangeCompleted;
use MajidShafik\FilamentPasswordPolicy\Events\ForcePasswordChangeEnabled;
use MajidShafik\FilamentPasswordPolicy\Events\LoginLockedOut;
use MajidShafik\FilamentPasswordPolicy\Events\PasswordPolicySettingsUpdated;
use MajidShafik\FilamentPasswordPolicy\Events\PasswordSetOnUserCreated;
use MajidShafik\FilamentPasswordPolicy\Events\TwoFactorAuthenticationReset;
use MajidShafik\FilamentPasswordPolicy\Events\UserPasswordChanged;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordHistory;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordPolicySetting;
use SensitiveParameter;
use Throwable;

class PasswordPolicyService
{
    protected ?Closure $excludeExternalUserCallback = null;

    protected ?Closure $canManageSettingsCallback = null;

    protected ?Closure $requireTwoFactorCallback = null;

    /** @var array<string, bool> */
    protected array $userColumnCache = [];

    public function __construct(
        protected PasswordGenerator $generator,
    ) {}

    /**
     * Default password policy settings.
     *
     * @return array<string, int|bool|string|list<string>>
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
            'lockout_on_failed_logins' => (bool) ($configured['lockout_on_failed_logins'] ?? false),
            'max_failed_login_attempts' => (int) ($configured['max_failed_login_attempts'] ?? 5),
            'login_lockout_minutes' => (int) ($configured['login_lockout_minutes'] ?? 15),
            'mfa_enabled' => (bool) ($configured['mfa_enabled'] ?? false),
            'mfa_scope' => $this->normalizeMfaScope($configured['mfa_scope'] ?? 'all'),
            'mfa_roles' => $this->normalizeMfaRoles($configured['mfa_roles'] ?? []),
            // Published v1 configuration files have no separate challenge setting.
            'mfa_challenge_outside_scope' => (bool) ($configured['mfa_challenge_outside_scope'] ?? $configured['mfa_enabled'] ?? false),
            'mfa_required' => (bool) ($configured['mfa_required'] ?? false),
            'mfa_allow_app' => (bool) ($configured['mfa_allow_app'] ?? true),
            'mfa_allow_email' => (bool) ($configured['mfa_allow_email'] ?? true),
            'mfa_app_recoverable' => (bool) ($configured['mfa_app_recoverable'] ?? true),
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

                    $stored = $record->settings;
                    // Pre-upgrade policies challenged enrolled accounts regardless of their role.
                    $stored['mfa_challenge_outside_scope'] ??= (bool) ($stored['mfa_enabled'] ?? false);

                    return $this->withExpirationStart($this->normalizeSettings($stored), $record);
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
        $maxFailedLogins = max(1, min(100, (int) ($input['max_failed_login_attempts'] ?? $defaults['max_failed_login_attempts'])));
        $lockoutMinutes = max(1, min(1440, (int) ($input['login_lockout_minutes'] ?? $defaults['login_lockout_minutes'])));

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
            'lockout_on_failed_logins' => (bool) ($input['lockout_on_failed_logins'] ?? $defaults['lockout_on_failed_logins']),
            'max_failed_login_attempts' => $maxFailedLogins,
            'login_lockout_minutes' => $lockoutMinutes,
            'mfa_enabled' => (bool) ($input['mfa_enabled'] ?? $defaults['mfa_enabled']),
            'mfa_scope' => $this->normalizeMfaScope($input['mfa_scope'] ?? $defaults['mfa_scope']),
            'mfa_roles' => $this->normalizeMfaRoles($input['mfa_roles'] ?? $defaults['mfa_roles']),
            'mfa_challenge_outside_scope' => (bool) ($input['mfa_challenge_outside_scope'] ?? $defaults['mfa_challenge_outside_scope']),
            'mfa_required' => (bool) ($input['mfa_required'] ?? $defaults['mfa_required']),
            'mfa_allow_app' => (bool) ($input['mfa_allow_app'] ?? $defaults['mfa_allow_app']),
            'mfa_allow_email' => (bool) ($input['mfa_allow_email'] ?? $defaults['mfa_allow_email']),
            'mfa_app_recoverable' => (bool) ($input['mfa_app_recoverable'] ?? $defaults['mfa_app_recoverable']),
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

        if ($normalized['mfa_enabled']) {
            $this->validateMfaConfiguration($normalized);
        }

        $record = PasswordPolicySetting::query()->first() ?? new PasswordPolicySetting;
        if (! isset($input['mfa_challenge_outside_scope']) && ($record->settings['mfa_enabled'] ?? false)) {
            $normalized['mfa_challenge_outside_scope'] = $record->settings['mfa_challenge_outside_scope'] ?? true;
        }
        $normalized = $this->withExpirationStart($normalized, $record);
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
            'lockout_on_failed_logins' => $normalized['lockout_on_failed_logins'],
            'max_failed_login_attempts' => $normalized['max_failed_login_attempts'],
            'login_lockout_minutes' => $normalized['login_lockout_minutes'],
            'mfa_enabled' => $normalized['mfa_enabled'],
            'mfa_scope' => $normalized['mfa_scope'],
            'mfa_roles_count' => count($normalized['mfa_roles']),
            'mfa_required' => $normalized['mfa_required'],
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
        $defaults = $this->withExpirationStart($defaults, $record);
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

    private function withExpirationStart(array $settings, PasswordPolicySetting $record): array
    {
        if ($settings['force_change_after_days']) {
            // Only trust persisted state. Editing unrelated settings must not extend the grace period.
            $previous = ($record->settings['force_change_after_days'] ?? false)
                ? ($record->settings['expiration_started_at'] ?? $record->updated_at?->toIso8601String())
                : null;
            $settings['expiration_started_at'] = $previous ?? now()->toIso8601String();
        }

        return $settings;
    }

    public function clearCache(): void
    {
        $cacheKey = (string) config('filament-password-policy.cache.key', 'filament_password_policy:settings');
        $this->cacheStore()->forget($cacheKey);
        $this->userColumnCache = [];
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

    public function transChoice(string $key, int $count, array $replace = []): string
    {
        $fullKey = str_contains($key, '::')
            ? $key
            : "filament-password-policy::password-policy.{$key}";

        return Lang::choice($fullKey, $count, $replace, $this->resolveLocale());
    }

    public function isLoginLockoutEnabled(): bool
    {
        return (bool) config('filament-password-policy.login_lockout.enabled', true)
            && (bool) $this->get('lockout_on_failed_logins', false);
    }

    /**
     * @param  array<string, mixed>|Authenticatable|string  $target
     */
    public function isLoginLockedOut(array|Authenticatable|string $target, ?string $guard = null): bool
    {
        return $this->getLoginLockoutRemainingSeconds($target, $guard) > 0;
    }

    /**
     * @param  array<string, mixed>|Authenticatable|string  $target
     */
    public function getLoginLockoutRemainingSeconds(array|Authenticatable|string $target, ?string $guard = null): int
    {
        if (! $this->isLoginLockoutEnabled()) {
            return 0;
        }

        $resolvedGuard = $guard ?: $this->resolveGuardName();
        $cache = $this->cacheStore();
        $now = now()->getTimestamp();

        foreach ($this->resolveLoginLockoutKeys($target, $resolvedGuard) as $cacheKey) {
            $state = $cache->get($cacheKey);
            if (! is_array($state)) {
                continue;
            }

            $lockedUntil = $state['locked_until'] ?? null;
            if (is_int($lockedUntil) && $lockedUntil > $now) {
                return max(1, $lockedUntil - $now);
            }
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function ensureLoginNotLockedOut(array $credentials, ?string $guard = null, ?string $errorKey = null): void
    {
        if (! $this->isLoginLockoutEnabled()) {
            return;
        }

        $remainingSeconds = $this->getLoginLockoutRemainingSeconds($credentials, $guard);
        if ($remainingSeconds <= 0) {
            return;
        }

        $this->throwLoginLockoutException($credentials, $remainingSeconds, $errorKey);
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array{locked: bool, attempts: int, remaining_attempts: int, retry_after_seconds: int}
     */
    public function handleFailedLoginAttempt(
        array $credentials,
        ?Authenticatable $user = null,
        ?string $guard = null,
        ?string $errorKey = null,
    ): array {
        if (! $this->isLoginLockoutEnabled()) {
            return [
                'locked' => false,
                'attempts' => 0,
                'remaining_attempts' => 0,
                'retry_after_seconds' => 0,
            ];
        }

        $resolvedGuard = $guard ?: $this->resolveGuardName();
        $settings = $this->settings();
        $maxAttempts = max(1, (int) $settings['max_failed_login_attempts']);
        $lockoutMinutes = max(1, (int) $settings['login_lockout_minutes']);

        $extracted = $this->extractLoginIdentifier($credentials);
        $cacheKey = $this->buildLoginLockoutCacheKey($resolvedGuard, $extracted['value']);
        $cache = $this->cacheStore();

        try {
            $result = $this->withLoginLockoutLock($cache, $cacheKey, function () use ($cache, $cacheKey, $maxAttempts, $lockoutMinutes): array {
                $state = $cache->get($cacheKey);
                $now = now();
                $lockedUntil = $state['locked_until'] ?? null;
                if ($lockedUntil !== null && $lockedUntil > $now->getTimestamp()) {
                    return ['retry_after_seconds' => $lockedUntil - $now->getTimestamp()];
                }

                $attempts = $lockedUntil === null ? (int) ($state['attempts'] ?? 0) + 1 : 1;
                $expiresAt = $now->copy()->addMinutes($lockoutMinutes);
                $cache->put($cacheKey, [
                    'attempts' => $attempts,
                    'locked_until' => $attempts >= $maxAttempts ? $expiresAt->getTimestamp() : null,
                ], $expiresAt);

                return ['attempts' => $attempts, 'expires_at' => $expiresAt];
            });
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages([
                $errorKey ?: $this->resolveLoginErrorKey($credentials) => __('auth.failed'),
            ]);
        }

        if (isset($result['retry_after_seconds'])) {
            $this->throwLoginLockoutException($credentials, $result['retry_after_seconds'], $errorKey);
        }

        $attempts = $result['attempts'];
        if ($attempts >= $maxAttempts) {
            $lockedUntilAt = $result['expires_at'];
            $identifierHash = hash('sha256', $extracted['value']);

            if ($settings['log_password_events']) {
                LoginLockedOut::dispatch(
                    $user,
                    $resolvedGuard,
                    $identifierHash,
                    $attempts,
                    $lockoutMinutes,
                    $lockedUntilAt,
                    now(),
                );
            }

            $this->logEvent('login_locked_out', $user, $user, 'blocked', [
                'guard' => $resolvedGuard,
                'attempts' => $attempts,
                'lockout_minutes' => $lockoutMinutes,
            ]);

            $retryAfterSeconds = max(1, $lockedUntilAt->getTimestamp() - now()->getTimestamp());
            $this->throwLoginLockoutException($credentials, $retryAfterSeconds, $errorKey);
        }

        $remainingAttempts = $maxAttempts - $attempts;

        if (config('filament-password-policy.login_lockout.show_remaining_attempts_warning', true)) {
            $this->sendLoginWarningNotification($remainingAttempts, $lockoutMinutes);
        }

        return [
            'locked' => false,
            'attempts' => $attempts,
            'remaining_attempts' => $remainingAttempts,
            'retry_after_seconds' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>|Authenticatable|string  $target
     */
    public function clearLoginLockout(array|Authenticatable|string $target, ?string $guard = null): void
    {
        $resolvedGuard = $guard ?: $this->resolveGuardName();
        $cache = $this->cacheStore();

        foreach ($this->resolveLoginLockoutKeys($target, $resolvedGuard) as $cacheKey) {
            if (! $cache->has($cacheKey)) {
                continue;
            }

            $this->withLoginLockoutLock($cache, $cacheKey, fn () => $cache->forget($cacheKey));
        }
    }

    private function withLoginLockoutLock(CacheRepository $cache, string $cacheKey, Closure $callback): mixed
    {
        $store = $cache->getStore();
        if (! $store instanceof LockProvider) {
            throw new \LogicException('Login lockout requires a cache store that supports atomic locks.');
        }

        return $store->lock($cacheKey.':lock', 10)->block(2, $callback);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    public function formatLoginLockoutMessage(int $remainingSeconds): string
    {
        $seconds = max(1, $remainingSeconds);

        if ($seconds >= 60) {
            $minutes = (int) ceil($seconds / 60);

            return $this->transChoice('login_lockout.locked_body_minutes', $minutes, ['minutes' => $minutes]);
        }

        return $this->transChoice('login_lockout.locked_body_seconds', $seconds, ['seconds' => $seconds]);
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    protected function throwLoginLockoutException(array $credentials, int $remainingSeconds, ?string $errorKey = null): never
    {
        $title = $this->trans('login_lockout.locked_title');
        $message = $this->formatLoginLockoutMessage($remainingSeconds);

        $this->sendFilamentLoginNotification($title, $message, danger: true);

        $resolvedErrorKey = $errorKey ?: $this->resolveLoginErrorKey($credentials);

        throw ValidationException::withMessages([
            $resolvedErrorKey => $message,
        ]);
    }

    protected function sendLoginWarningNotification(int $remainingAttempts, int $lockoutMinutes): void
    {
        $title = $this->trans('login_lockout.warning_title');
        $body = $this->transChoice('login_lockout.remaining_attempts', $remainingAttempts, [
            'count' => $remainingAttempts,
            'minutes' => $lockoutMinutes,
        ]);

        $this->sendFilamentLoginNotification($title, $body, danger: false);
    }

    protected function sendFilamentLoginNotification(string $title, string $body, bool $danger): void
    {
        if (! class_exists(Notification::class)) {
            return;
        }

        if (app()->bound('request')) {
            $request = request();
            if (($request->expectsJson() && ! $request->hasHeader('X-Livewire')) || $request->is('api/*')) {
                return;
            }
        }

        try {
            $notification = Notification::make()
                ->title($title)
                ->body($body);

            if ($danger) {
                $notification->danger()->persistent();
            } else {
                $notification->warning();
            }

            $notification->send();
        } catch (Throwable) {
        }
    }

    /**
     * @param  array<string, mixed>  $credentials
     */
    protected function resolveLoginErrorKey(array $credentials): string
    {
        $field = $this->extractLoginIdentifier($credentials)['field'];

        if (app()->bound('livewire') && method_exists(app('livewire'), 'current')) {
            try {
                $current = app('livewire')->current();
                if ($current !== null && property_exists($current, 'data') && is_array($current->data)) {
                    return "data.{$field}";
                }
            } catch (Throwable) {
            }
        }

        return $field;
    }

    /**
     * @param  array<string, mixed>|Authenticatable|string  $target
     * @return list<string>
     */
    protected function resolveLoginLockoutKeys(array|Authenticatable|string $target, string $guard): array
    {
        if (is_string($target)) {
            $normalized = mb_strtolower(trim($target));

            return $normalized !== '' ? [$this->buildLoginLockoutCacheKey($guard, $normalized)] : [];
        }

        if (is_array($target)) {
            $identifier = $this->extractLoginIdentifier($target)['value'];

            return [$this->buildLoginLockoutCacheKey($guard, $identifier)];
        }

        $candidates = [];

        foreach (['email', 'username', 'login', 'phone'] as $attribute) {
            $val = $target instanceof Model ? $target->getAttribute($attribute) : ($target->{$attribute} ?? null);
            if (is_scalar($val) && trim((string) $val) !== '') {
                $candidates[] = mb_strtolower(trim((string) $val));
            }
        }

        if (method_exists($target, 'getEmailForPasswordReset')) {
            $resetEmail = $target->getEmailForPasswordReset();
            if (is_string($resetEmail) && trim($resetEmail) !== '') {
                $candidates[] = mb_strtolower(trim($resetEmail));
            }
        }

        $authId = $target->getAuthIdentifier();
        if (is_scalar($authId) && trim((string) $authId) !== '') {
            $candidates[] = mb_strtolower(trim((string) $authId));
        }

        $keys = [];
        foreach (array_values(array_unique($candidates)) as $candidate) {
            $keys[] = $this->buildLoginLockoutCacheKey($guard, $candidate);
        }

        return $keys;
    }

    /**
     * @param  array<string, mixed>  $credentials
     * @return array{field: string, value: string}
     */
    protected function extractLoginIdentifier(array $credentials): array
    {
        foreach (['email', 'username', 'login', 'phone'] as $preferred) {
            if (array_key_exists($preferred, $credentials) && is_scalar($credentials[$preferred])) {
                $value = mb_strtolower(trim((string) $credentials[$preferred]));
                if ($value !== '') {
                    return ['field' => $preferred, 'value' => $value];
                }
            }
        }

        foreach ($credentials as $key => $val) {
            if (in_array($key, ['password', 'remember'], true)) {
                continue;
            }

            if (is_scalar($val)) {
                $value = mb_strtolower(trim((string) $val));
                if ($value !== '') {
                    return ['field' => (string) $key, 'value' => $value];
                }
            }
        }

        $ip = app()->bound('request') ? (string) request()->ip() : 'unknown';

        return ['field' => 'email', 'value' => "ip:{$ip}"];
    }

    protected function buildLoginLockoutCacheKey(string $guard, string $identifier): string
    {
        $prefix = (string) config('filament-password-policy.login_lockout.cache_prefix', 'filament_password_policy:login_lockout:');

        return $prefix.hash('sha256', $guard.'|'.$identifier);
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

    public function requireTwoFactorUsing(?Closure $callback): static
    {
        $this->requireTwoFactorCallback = $callback;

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

    public function hasUserColumn(Authenticatable $user, string $column): bool
    {
        if ($column === '') {
            return false;
        }

        if (! $user instanceof Model) {
            return true;
        }

        $connectionName = $user->getConnectionName();
        $table = $user->getTable();
        $cacheKey = ($connectionName ?: 'default').'.'.$table.'.'.$column;

        if (array_key_exists($cacheKey, $this->userColumnCache)) {
            return $this->userColumnCache[$cacheKey];
        }

        try {
            $exists = Schema::connection($connectionName)->hasColumn($table, $column);
        } catch (Throwable) {
            $exists = false;
        }

        return $this->userColumnCache[$cacheKey] = $exists;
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

        if (! $this->hasUserColumn($user, $changedAtCol)) {
            return false;
        }

        $changed = $user instanceof Model ? $user->getAttribute($changedAtCol) : ($user->{$changedAtCol} ?? null);
        $referenceDate = $this->expirationDateValue($changed);
        if ($referenceDate === null) {
            $start = $settings['expiration_started_at'] ?? config('filament-password-policy.force_change.expiration_started_at');
            $referenceDate = $this->expirationDateValue($start);
            $created = $this->expirationDateValue($user->created_at ?? null);
            if ($referenceDate && $created && $created->gt($referenceDate)) {
                $referenceDate = $created;
            }
        }

        if ($referenceDate === null) {
            return false;
        }

        $expirationDays = max(1, (int) $settings['password_expiration_days']);

        return $referenceDate->addDays($expirationDays)->lte(now());
    }

    private function expirationDateValue(mixed $value): ?CarbonImmutable
    {
        try {
            return match (true) {
                $value instanceof DateTimeInterface => CarbonImmutable::instance($value),
                is_string($value) && $value !== '' => CarbonImmutable::parse($value),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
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

        if ($this->hasUserColumn($user, $column) && ($user instanceof Model ? $user->getAttribute($column) : ($user->{$column} ?? false))) {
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
        return $this->canManageAccount($actor, $targetUser, 'reset_password_permission', 'reset_user_password');
    }

    public function canForceUserPasswordChange(?Authenticatable $actor, Authenticatable $targetUser): bool
    {
        return $this->canManageAccount($actor, $targetUser, 'force_change_permission', 'force_user_password_change');
    }

    private function canManageAccount(?Authenticatable $actor, Authenticatable $target, string $key, string $default): bool
    {
        if (! $actor instanceof Authenticatable) {
            return false;
        }

        if ($this->matchesSuperAdminRole($actor)) {
            return true;
        }

        $permission = (string) config("filament-password-policy.authorization.{$key}", $default);
        $gate = Gate::forUser($actor);
        if ($permission === '') {
            return false;
        }

        $permitted = method_exists($actor, 'can') ? $actor->can($permission, $target) : $gate->allows($permission, $target);
        if (! $permitted) {
            return false;
        }

        // A host policy can restrict which accounts this administrator may manage.
        return (! $gate->has('update') && ! $gate->getPolicyFor($target))
            || $gate->allows('update', $target);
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

            $logoutAt = SessionWatermark::revoke($user);
            $currentSessionId = null;
            $currentUser = $keepCurrentSession && $request?->hasSession() ? $authGuard->user() : null;
            if ($currentUser !== null && SessionWatermark::sameAccount($currentUser, $user)) {
                $session = $request->session();
                $session->regenerate(true);
                $session->put('password_hash_'.$resolvedGuardName, $user->getAuthPassword());
                SessionWatermark::recordLogin($session, $user, $resolvedGuardName, $logoutAt);
                $currentSessionId = $session->getId();
            }

            if ($sessionDriver === 'database' && SessionWatermark::hasSingleUserSource($user)) {
                $connection = DB::connection(config('session.connection'));
                $sessionsTable = (string) config('session.table', 'sessions');

                if ($connection->getSchemaBuilder()->hasTable($sessionsTable)) {
                    $sessions = $connection->table($sessionsTable)->where('user_id', $user->getAuthIdentifier());
                    if ($currentSessionId !== null) {
                        $sessions->where('id', '!=', $currentSessionId);
                    }
                    $sessions->delete();
                }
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
        $forceApplied = (bool) $settings['force_change_on_first_login'] && $this->hasUserColumn($user, $mustChangeCol);
        $updates = [];

        if (($settings['record_password_changed_at'] || $settings['force_change_after_days']) && $this->hasUserColumn($user, $changedAtCol)) {
            $updates[$changedAtCol] = now();
        }

        if ($forceApplied) {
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
                $forceApplied,
                now(),
            );
        }

        $this->logEvent('user_password_set_on_create', $user, $actor, 'success', [
            'force_change_applied' => $forceApplied,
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
        $resolvedGuard = $guard ?: $this->resolveGuardName();
        $this->storePassword($user, $newPlainPassword, $settings, false);

        $sessionsResult = [
            'supported' => false,
            'terminated' => false,
            'drivers' => [],
            'notes' => null,
        ];

        if ($settings['logout_other_sessions_on_change']) {
            $sessionsResult = $this->terminateSessions($user, keepCurrentSession: true, request: $request, guard: $resolvedGuard);
        } elseif ($request?->hasSession() && ($current = Auth::guard($resolvedGuard)->user()) !== null
            && SessionWatermark::sameAccount($current, $user)) {
            $request->session()->regenerate();
            $request->session()->put('password_hash_'.$resolvedGuard, $user->getAuthPassword());
        }

        $this->clearLoginLockout($user, $resolvedGuard);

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
        $forceApplied = (bool) $settings['force_change_after_admin_reset']
            && ! $this->usesExternalPassword($targetUser, $request)
            && $this->hasUserColumn($targetUser, $this->mustChangeColumn());
        $resolvedGuard = $guard ?: $this->resolveGuardName();
        $this->storePassword($targetUser, $newPlainPassword, $settings, $forceApplied ? true : null);

        $sessionsResult = [
            'supported' => false,
            'terminated' => false,
            'drivers' => [],
            'notes' => null,
        ];

        if ($settings['logout_other_sessions_on_change']) {
            $isSelf = SessionWatermark::sameAccount($targetUser, $actor);
            $sessionsResult = $this->terminateSessions($targetUser, keepCurrentSession: $isSelf, request: $request, guard: $resolvedGuard);
        }

        $this->clearLoginLockout($targetUser, $resolvedGuard);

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

    private function storePassword(
        Authenticatable $user,
        #[SensitiveParameter] string $password,
        array $settings,
        ?bool $mustChange,
    ): void {
        $connection = $user instanceof Model ? $user->getConnection() : DB::connection();
        $connection->transaction(function () use ($user, $password, $settings, $mustChange): void {
            $current = $user instanceof Model
                ? $user->newQuery()->lockForUpdate()->findOrFail($user->getKey())
                : $user;

            if ($settings['prevent_password_reuse'] && ! Schema::hasTable((new PasswordHistory)->getTable())) {
                throw ValidationException::withMessages(['password' => $this->trans('validation.history_unavailable')]);
            }

            Validator::make(
                ['password' => $password],
                ['password' => ['bail', 'required', ...$this->rules($current, true, true)]],
            )->validate();

            $this->recordHistory($current, (string) $current->getAuthPassword());

            $updates = ['password' => Hash::make($password)];
            if ($mustChange !== null) {
                $updates[$this->mustChangeColumn()] = $mustChange;
            }
            if ($settings['record_password_changed_at'] || $settings['force_change_after_days']) {
                $updates[$this->changedAtColumn()] = now();
            }

            $this->persistAttributes($user, $updates);
            $this->recordHistory($user, (string) $user->getAuthPassword());
        });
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
     * @return list<MultiFactorAuthenticationProvider>
     */
    public function resolveActiveMfaProviders(?Authenticatable $user = null): array
    {
        if (! config('filament-password-policy.two_factor.enabled', true)) {
            return [];
        }

        $settings = $this->settings();
        if (! ($settings['mfa_enabled'] ?? false)) {
            return [];
        }

        if ($user !== null && ! $this->userMatchesMfaScope($user)) {
            return [];
        }

        $userModelClass = $this->resolveUserModelClass();
        $userInstance = $userModelClass !== null ? new $userModelClass : null;
        $providers = [];

        if (
            ($settings['mfa_allow_app'] ?? true)
            && ($userModelClass === null || is_a($userModelClass, HasAppAuthentication::class, true))
            && (! $userInstance instanceof Model || $this->hasUserColumn($userInstance, $this->mfaAppSecretColumn()))
        ) {
            $appAuth = ScopedAppAuthentication::make();

            if (
                ($settings['mfa_app_recoverable'] ?? true)
                && ($userModelClass === null || is_a($userModelClass, HasAppAuthenticationRecovery::class, true))
                && (! $userInstance instanceof Model || $this->hasUserColumn($userInstance, $this->mfaRecoveryCodesColumn()))
            ) {
                $appAuth->recoverable();
            }

            $providers[] = $appAuth;
        }

        if (
            ($settings['mfa_allow_email'] ?? true)
            && ($userModelClass === null || is_a($userModelClass, HasEmailAuthentication::class, true))
            && (! $userInstance instanceof Model || $this->hasUserColumn($userInstance, $this->mfaEmailEnabledColumn()))
        ) {
            $providers[] = ScopedEmailAuthentication::make();
        }

        return $providers;
    }

    public function allowsMfaChallenge(Authenticatable $user): bool
    {
        // Filament supplies the actual login candidate here, before the guard is authenticated.
        return $this->get('mfa_challenge_outside_scope', true)
            || $this->userMatchesMfaScope($user, request());
    }

    public function userMatchesMfaScope(Authenticatable $user, ?Request $request = null): bool
    {
        if ($this->requireTwoFactorCallback !== null) {
            return (bool) ($this->requireTwoFactorCallback)($user, $request);
        }

        if (method_exists($user, 'requiresTwoFactorAuthentication')) {
            return (bool) $user->requiresTwoFactorAuthentication($request);
        }

        $settings = $this->settings();

        if (($settings['mfa_scope'] ?? 'all') !== 'roles') {
            return true;
        }

        return $this->userMatchesAnyRole($user, (array) ($settings['mfa_roles'] ?? []));
    }

    public function userHasTwoFactorEnabled(Authenticatable $user): bool
    {
        foreach ($this->resolveActiveMfaProviders($user) as $provider) {
            try {
                if ($provider->isEnabled($user)) {
                    return true;
                }
            } catch (Throwable) {
            }
        }

        return false;
    }

    public function hasAnyTwoFactorCredentials(Authenticatable $user): bool
    {
        if ($user instanceof HasAppAuthentication && filled($user->getAppAuthenticationSecret())) {
            return true;
        }

        if ($user instanceof HasEmailAuthentication && $user->hasEmailAuthentication()) {
            return true;
        }

        if ($user instanceof Model) {
            $secretCol = $this->mfaAppSecretColumn();
            if ($this->hasUserColumn($user, $secretCol) && filled($user->getAttribute($secretCol))) {
                return true;
            }

            $emailCol = $this->mfaEmailEnabledColumn();
            if ($this->hasUserColumn($user, $emailCol) && (bool) $user->getAttribute($emailCol)) {
                return true;
            }
        }

        return false;
    }

    public function shouldForceTwoFactorSetup(Authenticatable $user, ?Request $request = null): bool
    {
        if (! config('filament-password-policy.two_factor.enabled', true)) {
            return false;
        }

        $settings = $this->settings();
        if (! ($settings['mfa_enabled'] ?? false) || ! ($settings['mfa_required'] ?? false)) {
            return false;
        }

        if ($this->usesExternalPassword($user, $request)) {
            return false;
        }

        if (! $this->userMatchesMfaScope($user, $request)) {
            return false;
        }

        if ($this->resolveActiveMfaProviders($user) === []) {
            return false;
        }

        return ! $this->userHasTwoFactorEnabled($user);
    }

    public function canResetUserTwoFactor(?Authenticatable $actor, Authenticatable $targetUser): bool
    {
        return $this->canManageAccount($actor, $targetUser, 'reset_two_factor_permission', 'reset_user_two_factor');
    }

    /**
     * @return list<string>
     */
    public function resetTwoFactorByAdmin(Authenticatable $targetUser, Authenticatable $actor): array
    {
        if (! $this->canResetUserTwoFactor($actor, $targetUser)) {
            throw new AuthorizationException(__('filament-password-policy::password-policy.validation.unauthorized'));
        }

        $cleared = [];
        $secretCol = $this->mfaAppSecretColumn();
        $recoveryCol = $this->mfaRecoveryCodesColumn();
        $emailCol = $this->mfaEmailEnabledColumn();

        if ($targetUser instanceof HasAppAuthentication) {
            if (filled($targetUser->getAppAuthenticationSecret())) {
                $cleared[] = 'app';
            }
            if (! $targetUser instanceof Model || $this->hasUserColumn($targetUser, $secretCol)) {
                $targetUser->saveAppAuthenticationSecret(null);
            }
        } elseif ($targetUser instanceof Model && $this->hasUserColumn($targetUser, $secretCol)) {
            if (filled($targetUser->getAttribute($secretCol))) {
                $cleared[] = 'app';
            }
            $targetUser->forceFill([$secretCol => null])->save();
        }

        if ($targetUser instanceof HasAppAuthenticationRecovery) {
            if (! $targetUser instanceof Model || $this->hasUserColumn($targetUser, $recoveryCol)) {
                $targetUser->saveAppAuthenticationRecoveryCodes(null);
            }
        } elseif ($targetUser instanceof Model && $this->hasUserColumn($targetUser, $recoveryCol)) {
            $targetUser->forceFill([$recoveryCol => null])->save();
        }

        if ($targetUser instanceof HasEmailAuthentication) {
            if ($targetUser->hasEmailAuthentication()) {
                $cleared[] = 'email_code';
            }
            if (! $targetUser instanceof Model || $this->hasUserColumn($targetUser, $emailCol)) {
                $targetUser->toggleEmailAuthentication(false);
            }
        } elseif ($targetUser instanceof Model && $this->hasUserColumn($targetUser, $emailCol)) {
            if ((bool) $targetUser->getAttribute($emailCol)) {
                $cleared[] = 'email_code';
            }
            $targetUser->forceFill([$emailCol => false])->save();
        }

        $cleared = array_values(array_unique($cleared));

        if ($this->get('log_password_events', true)) {
            TwoFactorAuthenticationReset::dispatch($targetUser, $actor, $cleared, now());
        }

        $this->logEvent('two_factor_reset_by_admin', $targetUser, $actor, 'success', [
            'cleared_providers' => $cleared,
        ]);

        return $cleared;
    }

    /**
     * @param  array<string, mixed>  $normalized
     */
    protected function validateMfaConfiguration(array $normalized): void
    {
        $allowApp = (bool) ($normalized['mfa_allow_app'] ?? false);
        $allowEmail = (bool) ($normalized['mfa_allow_email'] ?? false);

        if (! $allowApp && ! $allowEmail) {
            throw ValidationException::withMessages([
                'data.mfa_allow_app' => $this->trans('validation.mfa_no_method_selected'),
            ]);
        }

        if (($normalized['mfa_scope'] ?? 'all') === 'roles' && ($normalized['mfa_roles'] ?? []) === []) {
            throw ValidationException::withMessages([
                'data.mfa_roles' => $this->trans('validation.mfa_roles_required'),
            ]);
        }

        $userModelClass = $this->resolveUserModelClass();
        if ($userModelClass === null) {
            return;
        }

        $userInstance = new $userModelClass;

        if ($allowApp) {
            if (! is_a($userModelClass, HasAppAuthentication::class, true)) {
                throw ValidationException::withMessages([
                    'data.mfa_enabled' => $this->trans('validation.mfa_user_model_not_ready', ['model' => $userModelClass]),
                ]);
            }

            if ($userInstance instanceof Model && ! $this->hasUserColumn($userInstance, $this->mfaAppSecretColumn())) {
                throw ValidationException::withMessages([
                    'data.mfa_enabled' => $this->trans('validation.mfa_columns_missing'),
                ]);
            }
        }

        if ($allowEmail) {
            if (! is_a($userModelClass, HasEmailAuthentication::class, true)) {
                throw ValidationException::withMessages([
                    'data.mfa_enabled' => $this->trans('validation.mfa_user_model_not_ready', ['model' => $userModelClass]),
                ]);
            }

            if ($userInstance instanceof Model && ! $this->hasUserColumn($userInstance, $this->mfaEmailEnabledColumn())) {
                throw ValidationException::withMessages([
                    'data.mfa_enabled' => $this->trans('validation.mfa_columns_missing'),
                ]);
            }
        }
    }

    protected function resolveUserModelClass(): ?string
    {
        $configured = config('filament-password-policy.user_model');
        if (is_string($configured) && $configured !== '' && class_exists($configured)) {
            return $configured;
        }

        $guard = $this->resolveGuardName();
        $provider = config("auth.guards.{$guard}.provider", 'users');
        $model = config("auth.providers.{$provider}.model");

        return is_string($model) && $model !== '' && class_exists($model) ? $model : null;
    }

    /**
     * @return array<string, string>
     */
    public function getAvailableTwoFactorRoles(): array
    {
        $roles = [];

        try {
            $rolesTable = (string) config('permission.table_names.roles', 'roles');
            if (Schema::hasTable($rolesTable)) {
                foreach (DB::table($rolesTable)->orderBy('name')->pluck('name') as $name) {
                    $trimmed = trim((string) $name);
                    if ($trimmed !== '') {
                        $roles[$trimmed] = $trimmed;
                    }
                }
            }
        } catch (Throwable) {
        }

        try {
            $userModelClass = $this->resolveUserModelClass();
            if ($userModelClass !== null) {
                $userInstance = new $userModelClass;
                if ($userInstance instanceof Model && $this->hasUserColumn($userInstance, 'role')) {
                    foreach (DB::table($userInstance->getTable())->whereNotNull('role')->distinct()->pluck('role') as $role) {
                        $trimmed = trim((string) $role);
                        if ($trimmed !== '') {
                            $roles[$trimmed] = $trimmed;
                        }
                    }
                }
            }
        } catch (Throwable) {
        }

        foreach ((array) $this->get('mfa_roles', []) as $savedRole) {
            $trimmed = trim((string) $savedRole);
            if ($trimmed !== '') {
                $roles[$trimmed] = $trimmed;
            }
        }

        ksort($roles);

        return $roles;
    }

    /**
     * @param  list<string>  $roles
     */
    protected function userMatchesAnyRole(Authenticatable $user, array $roles): bool
    {
        $normalizedRoles = $this->normalizeMfaRoles($roles);

        if ($normalizedRoles === []) {
            return false;
        }

        if (method_exists($user, 'hasAnyRole')) {
            try {
                if ($user->hasAnyRole($normalizedRoles)) {
                    return true;
                }
            } catch (Throwable) {
            }
        }

        if (method_exists($user, 'hasRole')) {
            foreach ($normalizedRoles as $role) {
                try {
                    if ($user->hasRole($role)) {
                        return true;
                    }
                } catch (Throwable) {
                }
            }
        }

        $roleAttr = $user instanceof Model ? $user->getAttribute('role') : ($user->role ?? null);
        if (is_string($roleAttr) && trim($roleAttr) !== '') {
            return in_array(trim($roleAttr), $normalizedRoles, true);
        }

        if (is_array($roleAttr)) {
            return array_intersect($normalizedRoles, $this->normalizeMfaRoles($roleAttr)) !== [];
        }

        return false;
    }

    protected function normalizeMfaScope(mixed $scope): string
    {
        return $scope === 'roles' ? 'roles' : 'all';
    }

    /**
     * @return list<string>
     */
    protected function normalizeMfaRoles(mixed $roles): array
    {
        if (is_string($roles)) {
            $roles = explode(',', $roles);
        }

        if (! is_array($roles)) {
            return [];
        }

        $normalized = [];
        foreach ($roles as $role) {
            if (! is_scalar($role)) {
                continue;
            }

            $trimmed = trim((string) $role);
            if ($trimmed !== '') {
                $normalized[] = $trimmed;
            }
        }

        return array_values(array_unique($normalized));
    }

    protected function mfaAppSecretColumn(): string
    {
        return (string) config('filament-password-policy.user_columns.app_authentication_secret', 'app_authentication_secret');
    }

    protected function mfaRecoveryCodesColumn(): string
    {
        return (string) config('filament-password-policy.user_columns.app_authentication_recovery_codes', 'app_authentication_recovery_codes');
    }

    protected function mfaEmailEnabledColumn(): string
    {
        return (string) config('filament-password-policy.user_columns.has_email_authentication', 'has_email_authentication');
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
            $policyColumns = [$this->mustChangeColumn(), $this->changedAtColumn()];
            $filtered = [];

            foreach ($attributes as $key => $value) {
                if (in_array($key, $policyColumns, true) && ! $this->hasUserColumn($user, (string) $key)) {
                    continue;
                }

                $filtered[$key] = $value;
            }

            if ($filtered !== [] && ! $user->forceFill($filtered)->save()) {
                throw new \RuntimeException('The account update was rejected.');
            }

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
