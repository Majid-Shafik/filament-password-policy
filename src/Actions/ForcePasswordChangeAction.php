<?php

namespace MajidShafik\FilamentPasswordPolicy\Actions;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;

class ForcePasswordChangeAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'force_password_change';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-password-policy::password-policy.admin_actions.force_change'));
        $this->icon(Heroicon::OutlinedShieldExclamation);
        $this->color('danger');
        $this->requiresConfirmation();
        $this->modalHeading(__('filament-password-policy::password-policy.admin_actions.force_change_heading'));
        $this->modalDescription(__('filament-password-policy::password-policy.admin_actions.force_change_description'));

        $this->visible(function (?Model $record): bool {
            $actor = Filament::auth()->user() ?? auth()->user();

            if (! $actor instanceof Authenticatable || ! $record instanceof Authenticatable) {
                return false;
            }

            $service = app(PasswordPolicyService::class);
            $mustChangeCol = (string) config('filament-password-policy.user_columns.must_change_password', 'must_change_password');

            return $service->canForceUserPasswordChange($actor, $record)
                && ! $service->usesExternalPassword($record)
                && $service->hasUserColumn($record, $mustChangeCol)
                && ! (bool) $record->getAttribute($mustChangeCol);
        });

        $this->action(function (?Model $record): void {
            $actor = Filament::auth()->user() ?? auth()->user();

            if (! $actor instanceof Authenticatable || ! $record instanceof Authenticatable) {
                abort(403);
            }

            app(PasswordPolicyService::class)->forcePasswordChange($record, $actor);

            Notification::make()
                ->title(__('filament-password-policy::password-policy.admin_actions.force_change_success'))
                ->success()
                ->send();
        });
    }
}
