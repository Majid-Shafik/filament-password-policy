<?php

namespace MajidShafik\FilamentPasswordPolicy\Events;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ForcePasswordChangeEnabled
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public readonly Authenticatable $targetUser,
        public readonly Authenticatable $actor,
        public readonly CarbonInterface $occurredAt,
    ) {}
}
