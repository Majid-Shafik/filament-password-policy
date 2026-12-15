<?php

namespace MajidShafik\FilamentPasswordPolicy\Concerns;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Relations\HasMany;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordHistory;

trait HasPasswordPolicy
{
    public function passwordHistories(): HasMany
    {
        return $this->hasMany(PasswordHistory::class, 'user_id');
    }

    public function mustChangePassword(): bool
    {
        $column = (string) config('filament-password-policy.user_columns.must_change_password', 'must_change_password');

        return (bool) $this->getAttribute($column);
    }

    public function passwordChangedAt(): ?CarbonInterface
    {
        $column = (string) config('filament-password-policy.user_columns.password_changed_at', 'password_changed_at');
        $value = $this->getAttribute($column);

        return $value instanceof CarbonInterface ? $value : null;
    }

    public function usesExternalPassword(): bool
    {
        return false;
    }
}
