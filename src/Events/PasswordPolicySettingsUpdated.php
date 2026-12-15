<?php

namespace MajidShafik\FilamentPasswordPolicy\Events;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PasswordPolicySettingsUpdated
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $settings
     */
    public function __construct(
        public readonly ?Authenticatable $actor,
        public readonly array $settings,
        public readonly bool $wasResetToDefaults,
        public readonly CarbonInterface $occurredAt,
    ) {}
}
