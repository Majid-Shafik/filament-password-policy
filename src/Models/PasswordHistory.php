<?php

namespace MajidShafik\FilamentPasswordPolicy\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * @property int|string $user_id
 * @property string $password
 */
class PasswordHistory extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'password',
        'created_at',
    ];

    protected $hidden = [
        'password',
    ];

    public function getTable(): string
    {
        return (string) config('filament-password-policy.table_names.histories', 'password_histories');
    }

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }
}
