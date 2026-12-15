<?php

namespace MajidShafik\FilamentPasswordPolicy\Actions;

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use MajidShafik\FilamentPasswordPolicy\Forms\Components\PasswordInput;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;

class ResetPasswordAction extends Action
{
    public static function getDefaultName(): ?string
    {
        return 'reset_password';
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(__('filament-password-policy::password-policy.admin_actions.reset_password'));
        $this->icon(Heroicon::OutlinedKey);
        $this->color('warning');
        $this->modalHeading(__('filament-password-policy::password-policy.admin_actions.reset_password_heading'));
        $this->modalDescription(__('filament-password-policy::password-policy.admin_actions.reset_password_description'));

        $this->visible(function (?Model $record): bool {
            $actor = Filament::auth()->user() ?? auth()->user();

            if (! $actor instanceof Authenticatable || ! $record instanceof Authenticatable) {
                return false;
            }

            $service = app(PasswordPolicyService::class);

            return $service->canResetUserPassword($actor, $record)
                && ! $service->usesExternalPassword($record);
        });

        $this->schema(fn (?Model $record): array => [
            PasswordInput::make('new_password')
                ->forReset($record instanceof Authenticatable ? $record : null)
                ->required(),
        ]);

        $this->action(function (?Model $record, array $data): void {
            $actor = Filament::auth()->user() ?? auth()->user();

            if (! $actor instanceof Authenticatable || ! $record instanceof Authenticatable) {
                abort(403);
            }

            app(PasswordPolicyService::class)->resetPasswordByAdmin(
                targetUser: $record,
                actor: $actor,
                newPlainPassword: (string) ($data['new_password'] ?? ''),
                request: request(),
                guard: Filament::getAuthGuard(),
            );

            Notification::make()
                ->title(__('filament-password-policy::password-policy.admin_actions.reset_password_success'))
                ->success()
                ->send();
        });
    }
}
