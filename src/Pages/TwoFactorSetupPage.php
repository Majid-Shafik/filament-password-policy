<?php

namespace MajidShafik\FilamentPasswordPolicy\Pages;

use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse as LogoutResponseContract;
use Filament\Auth\MultiFactor\Contracts\MultiFactorAuthenticationProvider;
use Filament\Facades\Filament;
use Filament\Pages\Concerns\HasMaxWidth;
use Filament\Pages\Concerns\HasTopbar;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Support\Htmlable;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;

class TwoFactorSetupPage extends Page
{
    use HasMaxWidth;
    use HasTopbar;
    use InteractsWithFormActions;

    protected string $view = 'filament-panels::pages.simple';

    protected static string $layout = 'filament-panels::components.layout.simple';

    protected static bool $shouldRegisterNavigation = false;

    public static function getSlug(?Panel $panel = null): string
    {
        return (string) config('filament-password-policy.two_factor.setup_slug', 'two-factor-setup');
    }

    /**
     * @return array<string, mixed>
     */
    protected function getLayoutData(): array
    {
        return [
            'hasTopbar' => $this->hasTopbar(),
            'maxContentWidth' => $maxContentWidth = $this->getMaxWidth() ?? $this->getMaxContentWidth(),
            'maxWidth' => $maxContentWidth,
            'hasDatabaseNotifications' => false,
        ];
    }

    public function hasLogo(): bool
    {
        return true;
    }

    public function getTitle(): string|Htmlable
    {
        return __('filament-password-policy::password-policy.two_factor.title');
    }

    public function getHeading(): string|Htmlable
    {
        return __('filament-password-policy::password-policy.two_factor.heading');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('filament-password-policy::password-policy.two_factor.subheading');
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

        $service = app(PasswordPolicyService::class);

        if ($service->shouldForcePasswordChange($user, request())) {
            $this->redirect(ForcePasswordChangePage::getUrl());

            return;
        }

        if (! $service->shouldForceTwoFactorSetup($user, request())) {
            $this->redirect($this->pullIntendedOrPanelUrl());
        }
    }

    public function content(Schema $schema): Schema
    {
        return $schema
            ->components(array_values(array_filter([
                $this->getMultiFactorAuthenticationContentComponent(),
                $this->getGuideActionContentComponent(),
                $this->getFooterActionsContentComponent(),
            ])));
    }

    public function getGuideActionContentComponent(): ?Component
    {
        if (! (bool) config('filament-password-policy.two_factor.guide_enabled', true)) {
            return null;
        }

        $guideUrl = config('filament-password-policy.two_factor.guide_url');
        if (! is_string($guideUrl) || $guideUrl === '') {
            $guideUrl = route('filament-password-policy.two-factor-guide');
        }

        return Actions::make([
            Action::make('two_factor_guide')
                ->label(__('filament-password-policy::password-policy.two_factor.guide_button'))
                ->icon(Heroicon::OutlinedQuestionMarkCircle)
                ->color('primary')
                ->url($guideUrl, shouldOpenInNewTab: true),
        ])->fullWidth();
    }

    public function getMultiFactorAuthenticationContentComponent(): Component
    {
        $user = Filament::auth()->user();
        $providers = Filament::getMultiFactorAuthenticationProviders();

        if ($providers === []) {
            $providers = collect(app(PasswordPolicyService::class)->resolveActiveMfaProviders())
                ->mapWithKeys(static fn (MultiFactorAuthenticationProvider $provider): array => [$provider->getId() => $provider])
                ->all();
        }

        return Section::make()
            ->compact()
            ->divided()
            ->secondary()
            ->schema(
                collect($providers)
                    ->sortBy(static fn (MultiFactorAuthenticationProvider $provider): int => $user instanceof Authenticatable && $provider->isEnabled($user) ? 0 : 1)
                    ->map(static fn (MultiFactorAuthenticationProvider $provider): Component => Group::make($provider->getManagementSchemaComponents())
                        ->statePath($provider->getId()))
                    ->all()
            );
    }

    public function getFooterActionsContentComponent(): Component
    {
        return Actions::make($this->getFooterActions())
            ->alignment(Alignment::Between)
            ->fullWidth();
    }

    /**
     * @return array<Action>
     */
    public function getFooterActions(): array
    {
        return [
            Action::make('continue')
                ->label(__('filament-password-policy::password-policy.two_factor.continue'))
                ->icon(Heroicon::OutlinedCheck)
                ->action('continueToPanel')
                ->visible($this->isTwoFactorEnabled(...)),
            Action::make('logout')
                ->label(__('filament-password-policy::password-policy.two_factor.logout'))
                ->icon(Heroicon::OutlinedArrowRightStartOnRectangle)
                ->color('gray')
                ->action('logout'),
        ];
    }

    public function isTwoFactorEnabled(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof Authenticatable
            && app(PasswordPolicyService::class)->userHasTwoFactorEnabled($user);
    }

    public function continueToPanel(): void
    {
        if (! $this->isTwoFactorEnabled()) {
            return;
        }

        $this->redirect($this->pullIntendedOrPanelUrl());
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

    protected function pullIntendedOrPanelUrl(): string
    {
        $intendedKey = (string) config('filament-password-policy.force_change.intended_session_key', 'filament_password_policy.intended_url');
        $intended = request()->hasSession() ? request()->session()->pull($intendedKey) : null;

        return is_string($intended) && str_starts_with($intended, '/') && ! str_starts_with($intended, '//')
            ? $intended
            : Filament::getUrl();
    }
}
