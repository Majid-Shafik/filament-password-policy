<?php

namespace MajidShafik\FilamentPasswordPolicy\Pages;

use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\HasMaxWidth;
use Filament\Pages\Concerns\HasTopbar;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use MajidShafik\FilamentPasswordPolicy\Forms\Components\PasswordInput;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;

class ForcePasswordChangePage extends Page
{
    use HasMaxWidth;
    use HasTopbar;
    use InteractsWithFormActions;

    protected string $view = 'filament-panels::pages.simple';

    protected static string $layout = 'filament-panels::components.layout.simple';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /**
     * @return array<string, mixed>
     */
    protected function getLayoutData(): array
    {
        return [
            'hasTopbar' => $this->hasTopbar(),
            'maxContentWidth' => $maxContentWidth = $this->getMaxWidth() ?? $this->getMaxContentWidth(),
            'maxWidth' => $maxContentWidth,
        ];
    }

    public function hasLogo(): bool
    {
        return true;
    }

    public static function getSlug(?Panel $panel = null): string
    {
        return (string) config('filament-password-policy.force_change.slug', 'force-password-change');
    }

    public function getTitle(): string|Htmlable
    {
        return __('filament-password-policy::password-policy.force_change.title');
    }

    public function getHeading(): string|Htmlable
    {
        return __('filament-password-policy::password-policy.force_change.heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('filament-password-policy::password-policy.force_change.subheading');
    }

    public function getMaxWidth(): Width|string|null
    {
        return Width::Large;
    }

    public static function canAccess(): bool
    {
        return Filament::auth()->check();
    }

    public function mount(): void
    {
        $user = Filament::auth()->user();

        if (! $user instanceof Authenticatable) {
            $this->redirect(Filament::getLoginUrl() ?? '/');

            return;
        }

        if (! app(PasswordPolicyService::class)->shouldForcePasswordChange($user, request())) {
            $this->redirect(Filament::getUrl());

            return;
        }

        $this->form->fill();
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components([
                $this->getFormContentComponent(),
            ]);
    }

    public function getFormContentComponent(): Component
    {
        return Form::make([EmbeddedSchema::make('form')])
            ->id('form')
            ->livewireSubmitHandler('save')
            ->footer([
                Actions::make($this->getFormActions())
                    ->alignment(Alignment::Between)
                    ->fullWidth()
                    ->key('form-actions'),
            ]);
    }

    /**
     * @return array<Action>
     */
    public function getFormActions(): array
    {
        return [
            Action::make('save')
                ->label(__('filament-password-policy::password-policy.force_change.submit'))
                ->icon(Heroicon::OutlinedCheck)
                ->submit('save')
                ->keyBindings(['mod+s']),
            Action::make('logout')
                ->label(__('filament-password-policy::password-policy.force_change.logout'))
                ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
                ->color('gray')
                ->action('logout'),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $user = Filament::auth()->user();

        return $schema
            ->components([
                PasswordInput::make('password')
                    ->forSelfChange($user instanceof Authenticatable ? $user : null)
                    ->withCurrentPassword()
                    ->required()
                    ->guard(Filament::getAuthGuard()),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $user = Filament::auth()->user();

        if (! $user instanceof Authenticatable) {
            abort(403);
        }

        $state = $this->form->getState();
        $newPassword = (string) ($state['password'] ?? '');

        app(PasswordPolicyService::class)->changePassword(
            user: $user,
            newPlainPassword: $newPassword,
            request: request(),
            guard: Filament::getAuthGuard(),
            wasForced: true,
        );

        $this->data = [];

        Notification::make()
            ->title(__('filament-password-policy::password-policy.force_change.success'))
            ->success()
            ->send();

        $intendedKey = (string) config('filament-password-policy.force_change.intended_session_key', 'filament_password_policy.intended_url');
        $intended = request()->hasSession() ? request()->session()->pull($intendedKey) : null;
        $safeTarget = is_string($intended) && str_starts_with($intended, '/') && ! str_starts_with($intended, '//')
            ? $intended
            : Filament::getUrl();

        $this->redirect($safeTarget);
    }

    public function logout(): mixed
    {
        Filament::auth()->logout();

        if (request()->hasSession()) {
            request()->session()->invalidate();
            request()->session()->regenerateToken();
        }

        return app(LogoutResponseContract::class)->toResponse(request());
    }
}
