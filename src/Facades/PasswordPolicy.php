<?php

namespace MajidShafik\FilamentPasswordPolicy\Facades;

use Illuminate\Support\Facades\Facade;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;

/**
 * @method static array<string, mixed> defaults()
 * @method static array<string, mixed> settings()
 * @method static mixed get(string $key, mixed $default = null)
 * @method static array<string, mixed> saveSettings(array<string, mixed> $input, ?\Illuminate\Contracts\Auth\Authenticatable $actor = null)
 * @method static array<string, mixed> resetSettingsToDefaults(?\Illuminate\Contracts\Auth\Authenticatable $actor = null)
 * @method static void clearCache()
 * @method static list<mixed> rules(?\Illuminate\Contracts\Auth\Authenticatable $targetUser = null, bool $checkCurrentPasswordReuse = false, bool $checkPasswordHistory = false)
 * @method static string generate(?int $length = null)
 * @method static bool matchesHistory(\Illuminate\Contracts\Auth\Authenticatable $user, string $plainPassword)
 * @method static void recordHistory(\Illuminate\Contracts\Auth\Authenticatable $user, string $hashedPassword)
 * @method static bool usesExternalPassword(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Illuminate\Http\Request $request = null)
 * @method static bool isPasswordExpired(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Illuminate\Http\Request $request = null)
 * @method static bool shouldForcePasswordChange(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Illuminate\Http\Request $request = null)
 * @method static bool isLoginLockoutEnabled()
 * @method static bool isLoginLockedOut(array|\Illuminate\Contracts\Auth\Authenticatable|string $target, ?string $guard = null)
 * @method static int getLoginLockoutRemainingSeconds(array|\Illuminate\Contracts\Auth\Authenticatable|string $target, ?string $guard = null)
 * @method static void ensureLoginNotLockedOut(array<string, mixed> $credentials, ?string $guard = null, ?string $errorKey = null)
 * @method static array{locked: bool, attempts: int, remaining_attempts: int, retry_after_seconds: int} handleFailedLoginAttempt(array<string, mixed> $credentials, ?\Illuminate\Contracts\Auth\Authenticatable $user = null, ?string $guard = null, ?string $errorKey = null)
 * @method static void clearLoginLockout(array|\Illuminate\Contracts\Auth\Authenticatable|string $target, ?string $guard = null)
 * @method static void handleUserCreated(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Illuminate\Contracts\Auth\Authenticatable $actor = null, bool $passwordWasProvided = true)
 * @method static array<string, mixed> changePassword(\Illuminate\Contracts\Auth\Authenticatable $user, string $newPlainPassword, ?\Illuminate\Http\Request $request = null, ?string $guard = null, bool $wasForced = false)
 * @method static array<string, mixed> resetPasswordByAdmin(\Illuminate\Contracts\Auth\Authenticatable $targetUser, \Illuminate\Contracts\Auth\Authenticatable $actor, string $newPlainPassword, ?\Illuminate\Http\Request $request = null, ?string $guard = null)
 * @method static array<string, mixed> resetPasswordViaBroker(\Illuminate\Contracts\Auth\Authenticatable $user, string $newPlainPassword, ?\Illuminate\Http\Request $request = null, ?string $guard = null)
 * @method static void forcePasswordChange(\Illuminate\Contracts\Auth\Authenticatable $targetUser, \Illuminate\Contracts\Auth\Authenticatable $actor)
 * @method static list<\Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider> resolveActiveMfaProviders(?\Illuminate\Contracts\Auth\Authenticatable $user = null)
 * @method static bool userMatchesMfaScope(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Illuminate\Http\Request $request = null)
 * @method static bool userHasTwoFactorEnabled(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static bool hasAnyTwoFactorCredentials(\Illuminate\Contracts\Auth\Authenticatable $user)
 * @method static bool shouldForceTwoFactorSetup(\Illuminate\Contracts\Auth\Authenticatable $user, ?\Illuminate\Http\Request $request = null)
 * @method static list<string> resetTwoFactorByAdmin(\Illuminate\Contracts\Auth\Authenticatable $targetUser, \Illuminate\Contracts\Auth\Authenticatable $actor)
 *
 * @see PasswordPolicyService
 */
class PasswordPolicy extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PasswordPolicyService::class;
    }
}
