<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Fixtures;

use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\Email\Contracts\HasEmailAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\Passwords\CanResetPassword;
use Illuminate\Contracts\Auth\CanResetPassword as CanResetPasswordContract;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use MajidShafik\FilamentPasswordPolicy\Concerns\HasPasswordPolicy;
use MajidShafik\FilamentPasswordPolicy\Concerns\HasTwoFactorAuthentication;

class User extends Authenticatable implements CanResetPasswordContract, FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, HasEmailAuthentication
{
    use CanResetPassword;
    use HasPasswordPolicy;
    use HasTwoFactorAuthentication;
    use Notifiable;

    protected $table = 'users';

    protected $fillable = [
        'name',
        'email',
        'password',
        'must_change_password',
        'password_changed_at',
        'app_authentication_secret',
        'app_authentication_recovery_codes',
        'has_email_authentication',
        'is_external',
        'permissions',
        'role',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'must_change_password' => 'boolean',
            'password_changed_at' => 'datetime',
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
            'has_email_authentication' => 'boolean',
            'is_external' => 'boolean',
            'permissions' => 'array',
        ];
    }

    public function can($abilities, $arguments = []): bool
    {
        if (is_string($abilities) && in_array($abilities, (array) ($this->permissions ?? []), true)) {
            return true;
        }

        return parent::can($abilities, $arguments);
    }

    public function hasRole(string $role): bool
    {
        return $this->role === $role;
    }

    public function usesExternalPassword(): bool
    {
        return (bool) $this->is_external;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}
