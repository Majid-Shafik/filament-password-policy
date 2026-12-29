<?php

namespace MajidShafik\FilamentPasswordPolicy\Actions;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;

class ResetTwoFactorAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'reset_two_factor';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-password-policy::password-policy.admin_actions.reset_two_factor'));
        $this->icon(Heroicon::OutlinedDevicePhoneMobile);
        $this->color('warning');
        $this->requiresConfirmation();
        $this->modalHeading(__('filament-password-policy::password-policy.admin_actions.reset_two_factor_heading'));
        $this->modalDescription(__('filament-password-policy::password-policy.admin_actions.reset_two_factor_description'));

        $this->visible(function (?Model $record): bool {
            $actor = Filament::auth()->user() ?? auth()->user();

            if (! $actor instanceof Authenticatable || ! $record instanceof Authenticatable) {
                return false;
            }

            $service = app(PasswordPolicyService::class);

            return $service->canResetUserTwoFactor($actor, $record)
                && ! $service->usesExternalPassword($record)
                && $service->hasAnyTwoFactorCredentials($record);
        });

        $this->action(function (?Model $record): void {
            $actor = Filament::auth()->user() ?? auth()->user();

            if (! $actor instanceof Authenticatable || ! $record instanceof Authenticatable) {
                abort(403);
            }

            app(PasswordPolicyService::class)->resetTwoFactorByAdmin($record, $actor);

            Notification::make()
                ->title(__('filament-password-policy::password-policy.admin_actions.reset_two_factor_success'))
                ->success()
                ->send();
        });
    }
}
