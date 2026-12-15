<?php

namespace MajidShafik\FilamentPasswordPolicy\Events;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class UserPasswordChanged
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly Authenticatable $user,
        public readonly bool $wasForced,
        public readonly bool $sessionsTerminated,
        public readonly CarbonInterface $occurredAt,
    ) {}
}
