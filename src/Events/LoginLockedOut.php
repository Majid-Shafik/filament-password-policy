<?php

namespace MajidShafik\FilamentPasswordPolicy\Events;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LoginLockedOut
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly ?Authenticatable $user,
        public readonly string $guard,
        public readonly string $identifierHash,
        public readonly int $attempts,
        public readonly int $lockoutMinutes,
        public readonly CarbonInterface $lockedUntil,
        public readonly CarbonInterface $occurredAt,
    ) {}
}
