<?php

namespace MajidShafik\FilamentPasswordPolicy\Concerns;

use Illuminate\Support\Facades\Crypt;
use SensitiveParameter;
use Throwable;

trait HasTwoFactorAuthentication
{
    public function initializeHasTwoFactorAuthentication(): void
    {
        $this->makeHidden([
            (string) config('filament-password-policy.user_columns.app_authentication_secret', 'app_authentication_secret'),
            (string) config('filament-password-policy.user_columns.app_authentication_recovery_codes', 'app_authentication_recovery_codes'),
        ]);
    }

    public function getAppAuthenticationSecret(): ?string
    {
        $column = (string) config('filament-password-policy.user_columns.app_authentication_secret', 'app_authentication_secret');
        $value = $this->getAttribute($column);

        if (! is_string($value) || $value === '') {
            return null;
        }

        if ($this->hasEncryptedTwoFactorCast($column)) {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (Throwable) {
            return $value;
        }
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $secret): void
    {
        $column = (string) config('filament-password-policy.user_columns.app_authentication_secret', 'app_authentication_secret');

        $stored = $secret === null || $secret === ''
            ? null
            : ($this->hasEncryptedTwoFactorCast($column) ? $secret : Crypt::encryptString($secret));

        $this->forceFill([$column => $stored])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        $email = $this->getAttribute('email');
        if (is_string($email) && $email !== '') {
            return $email;
        }

        $name = $this->getAttribute('name');
        if (is_string($name) && $name !== '') {
            return $name;
        }

        return (string) $this->getAuthIdentifier();
    }

    /**
     * @return ?array<string>
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        $column = (string) config('filament-password-policy.user_columns.app_authentication_recovery_codes', 'app_authentication_recovery_codes');
        $value = $this->getAttribute($column);

        if (is_array($value)) {
            return $value;
        }

        if (! is_string($value) || $value === '') {
            return null;
        }

        if (! $this->hasEncryptedTwoFactorCast($column)) {
            try {
                $value = Crypt::decryptString($value);
            } catch (Throwable) {
            }
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param  ?array<string>  $codes
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $codes): void
    {
        $column = (string) config('filament-password-policy.user_columns.app_authentication_recovery_codes', 'app_authentication_recovery_codes');

        if ($codes === null) {
            $this->forceFill([$column => null])->save();

            return;
        }

        if ($this->hasEncryptedTwoFactorCast($column)) {
            $this->forceFill([$column => $codes])->save();

            return;
        }

        $encoded = json_encode(array_values($codes), JSON_THROW_ON_ERROR);
        $this->forceFill([$column => Crypt::encryptString($encoded)])->save();
    }

    public function hasEmailAuthentication(): bool
    {
        $column = (string) config('filament-password-policy.user_columns.has_email_authentication', 'has_email_authentication');

        return (bool) $this->getAttribute($column);
    }

    public function toggleEmailAuthentication(bool $condition): void
    {
        $column = (string) config('filament-password-policy.user_columns.has_email_authentication', 'has_email_authentication');

        $this->forceFill([$column => $condition])->save();
    }

    protected function hasEncryptedTwoFactorCast(string $column): bool
    {
        $casts = $this->getCasts();

        return isset($casts[$column]) && str_starts_with((string) $casts[$column], 'encrypted');
    }
}
