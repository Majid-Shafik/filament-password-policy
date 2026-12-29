<?php

namespace MajidShafik\FilamentPasswordPolicy\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

final class SessionWatermark
{
    public static function sameAccount(Authenticatable $first, Authenticatable $second): bool
    {
        return self::accountKey($first) === self::accountKey($second);
    }

    public static function revoke(Authenticatable $user): int
    {
        $timestamp = self::now();
        $ttl = max(5, (int) config('session.lifetime', 120));

        self::cache()->put(self::logoutKey($user), $timestamp, now()->addMinutes($ttl));

        return $timestamp;
    }

    public static function recordLogin(Session $session, Authenticatable $user, string $guard, ?int $timestamp = null): void
    {
        $session->forget(self::legacyLoginKey());
        $session->put(self::loginKey($user, $guard), $timestamp ?? self::now());
    }

    public static function expired(Session $session, Authenticatable $user, string $guard): bool
    {
        $cache = self::cache();
        $logoutAt = (int) $cache->get(self::logoutKey($user));
        $loginAt = $session->get(self::loginKey($user, $guard));
        $legacyLoginAt = $session->get(self::legacyLoginKey());

        if ($loginAt === null) {
            $legacyLogoutAt = (int) $cache->get(self::prefix().$user->getAuthIdentifier());
            if ($legacyLogoutAt && ! self::hasSingleUserSource($user)) {
                // An old marker cannot identify its provider. Require a fresh login.
                return true;
            }
            $logoutAt = max($logoutAt, $legacyLogoutAt * 1000);
        }

        if ($legacyLoginAt !== null) {
            // A shared legacy timestamp must never extend an existing scoped login.
            $legacyLoginAt = (int) $legacyLoginAt * 1000;
            $loginAt = $loginAt === null ? $legacyLoginAt : min($loginAt, $legacyLoginAt);
        }

        return (int) $loginAt < $logoutAt;
    }

    /**
     * Laravel's sessions.user_id has no provider or guard discriminator.
     */
    public static function hasSingleUserSource(Authenticatable $user): bool
    {
        if (! $user instanceof Model) {
            return false;
        }

        $found = false;
        foreach (config('auth.guards', []) as $guard) {
            if (($guard['driver'] ?? null) !== 'session') {
                continue;
            }

            $provider = config('auth.providers.'.($guard['provider'] ?? config('auth.defaults.provider')));
            $model = $provider['model'] ?? null;
            if (($provider['driver'] ?? null) !== 'eloquent' || ! is_subclass_of($model, Model::class)) {
                return false;
            }

            if (self::source(new $model) !== self::source($user)) {
                return false;
            }

            $found = true;
        }

        return $found;
    }

    private static function accountKey(Authenticatable $user): string
    {
        $source = $user instanceof Model ? self::source($user) : [$user::class];

        return hash('sha256', serialize([$source, (string) $user->getAuthIdentifier()]));
    }

    private static function source(Model $user): array
    {
        return [$user->getConnectionName() ?? config('database.default'), $user->getTable()];
    }

    private static function loginKey(Authenticatable $user, string $guard): string
    {
        return self::legacyLoginKey().'_scoped.'.hash('sha256', serialize([$guard, self::accountKey($user)]));
    }

    private static function logoutKey(Authenticatable $user): string
    {
        return self::prefix().'scoped:'.self::accountKey($user);
    }

    private static function legacyLoginKey(): string
    {
        return (string) config('filament-password-policy.sessions.session_login_at_key', 'filament_password_policy.login_at');
    }

    private static function prefix(): string
    {
        return (string) config('filament-password-policy.sessions.force_logout_cache_prefix', 'filament_password_policy:force_logout_at:');
    }

    private static function cache(): Repository
    {
        return Cache::store(config('filament-password-policy.cache.store') ?: null);
    }

    private static function now(): int
    {
        return (int) (microtime(true) * 1_000_000);
    }
}
