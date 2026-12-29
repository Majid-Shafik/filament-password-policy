<?php

namespace MajidShafik\FilamentPasswordPolicy\Events;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class TwoFactorAuthenticationReset
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  list<string>  $clearedProviders
     */
    public function __construct(
        public readonly Authenticatable $targetUser,
        public readonly Authenticatable $actor,
        public readonly array $clearedProviders,
        public readonly CarbonInterface $occurredAt,
    ) {}
}
