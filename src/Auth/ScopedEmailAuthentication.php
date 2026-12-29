<?php

namespace MajidShafik\FilamentPasswordPolicy\Auth;

use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Illuminate\Contracts\Auth\Authenticatable;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;

final class ScopedEmailAuthentication extends EmailAuthentication
{
    public function isEnabled(Authenticatable $user): bool
    {
        return app(PasswordPolicyService::class)->allowsMfaChallenge($user) && parent::isEnabled($user);
    }
}
