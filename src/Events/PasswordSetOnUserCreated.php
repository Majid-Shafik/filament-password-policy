<?php

namespace MajidShafik\FilamentPasswordPolicy\Events;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PasswordSetOnUserCreated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly Authenticatable $user,
        public readonly ?Authenticatable $actor,
        public readonly bool $forceChangeApplied,
        public readonly CarbonInterface $occurredAt,
    ) {}
}
