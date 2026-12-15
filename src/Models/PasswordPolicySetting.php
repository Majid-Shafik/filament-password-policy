<?php

namespace MajidShafik\FilamentPasswordPolicy\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string, mixed>|null $settings
 * @property string|null $updated_by_id
 */
class PasswordPolicySetting extends Model
{
    protected $fillable = [
        'settings',
        'updated_by_id',
    ];

    public function getTable(): string
    {
        return (string) config('filament-password-policy.table_names.settings', 'password_policy_settings');
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
        ];
    }
}
