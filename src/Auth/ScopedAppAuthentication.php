<?php

namespace MajidShafik\FilamentPasswordPolicy\Auth;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Illuminate\Contracts\Auth\Authenticatable;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;

final class ScopedAppAuthentication extends AppAuthentication
{
    public function isEnabled(Authenticatable $user): bool
    {
        return app(PasswordPolicyService::class)->allowsMfaChallenge($user) && parent::isEnabled($user);
    }
}
