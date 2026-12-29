<?php

namespace MajidShafik\FilamentPasswordPolicy;

use BackedEnum;
use Closure;
use Filament\Contracts\Plugin;
use Filament\Facades\Filament;
use Filament\Panel;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\HtmlString;
use MajidShafik\FilamentPasswordPolicy\Http\Middleware\EnsurePasswordIsChanged;
use MajidShafik\FilamentPasswordPolicy\Pages\ForcePasswordChangePage;
use MajidShafik\FilamentPasswordPolicy\Pages\PasswordPolicySettingsPage;
use MajidShafik\FilamentPasswordPolicy\Pages\TwoFactorSetupPage;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use ReflectionProperty;
use Throwable;
use UnitEnum;

class PasswordPolicyPlugin implements Plugin
{
    public const ID = 'filament-password-policy';

    protected bool $registerSettingsPage = true;

    protected bool $registerForcePasswordChangePage = true;

    protected bool $enforceForcePasswordChange = true;

    protected bool $manageTwoFactorAuthentication = true;

    protected bool $registerTwoFactorSetupPage = true;

    /** @var class-string */
    protected string $settingsPageClass = PasswordPolicySettingsPage::class;

    /** @var class-string */
    protected string $forcePasswordChangePageClass = ForcePasswordChangePage::class;

    /** @var class-string */
    protected string $twoFactorSetupPageClass = TwoFactorSetupPage::class;

    protected ?Closure $canAccessCallback = null;

    protected ?Closure $excludeExternalUsersCallback = null;

    protected ?Closure $requireTwoFactorCallback = null;

    protected ?string $permission = null;

    protected string|UnitEnum|null $navigationGroup = null;

    protected ?string $navigationLabel = null;

    protected ?int $navigationSort = null;

    protected string|BackedEnum|null $navigationIcon = null;

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(static::ID);

        return $plugin;
    }

    public function getId(): string
    {
        return static::ID;
    }

    /**
     * @param  class-string|null  $page
     */
    public function settingsPage(?string $page = PasswordPolicySettingsPage::class, bool $enabled = true): static
    {
        $this->registerSettingsPage = $enabled && $page !== null;

        if ($page !== null) {
            $this->settingsPageClass = $page;
        }

        return $this;
    }

    /**
     * @param  class-string|null  $page
     */
    public function forcePasswordChangePage(?string $page = ForcePasswordChangePage::class, bool $enabled = true): static
    {
        $this->registerForcePasswordChangePage = $enabled && $page !== null;

        if ($page !== null) {
            $this->forcePasswordChangePageClass = $page;
        }

        return $this;
    }

    /**
     * @return class-string
     */
    public function getForcePasswordChangePage(): string
    {
        return $this->forcePasswordChangePageClass;
    }

    public function enforceForcePasswordChange(bool $enabled = true): static
    {
        $this->enforceForcePasswordChange = $enabled;

        return $this;
    }

    public function twoFactorAuthentication(bool $enabled = true): static
    {
        $this->manageTwoFactorAuthentication = $enabled;

        return $this;
    }

    /**
     * @param  class-string|null  $page
     */
    public function twoFactorSetupPage(?string $page = TwoFactorSetupPage::class, bool $enabled = true): static
    {
        $this->registerTwoFactorSetupPage = $enabled && $page !== null;

        if ($page !== null) {
            $this->twoFactorSetupPageClass = $page;
        }

        return $this;
    }

    /**
     * @return class-string
     */
    public function getTwoFactorSetupPage(): string
    {
        return $this->twoFactorSetupPageClass;
    }

    public function canAccessSettings(Closure $callback): static
    {
        $this->canAccessCallback = $callback;

        return $this;
    }

    public function hasCustomAccessCheck(): bool
    {
        return $this->canAccessCallback !== null;
    }

    public function evaluateCanAccess(Authenticatable $user): bool
    {
        if ($this->canAccessCallback === null) {
            return false;
        }

        return (bool) ($this->canAccessCallback)($user);
    }

    public function permission(?string $permission): static
    {
        $this->permission = $permission;

        return $this;
    }

    public function getPermission(): ?string
    {
        return $this->permission;
    }

    public function navigationGroup(string|UnitEnum|null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): string|UnitEnum|null
    {
        return $this->navigationGroup;
    }

    public function navigationLabel(?string $label): static
    {
        $this->navigationLabel = $label;

        return $this;
    }

    public function getNavigationLabel(): ?string
    {
        return $this->navigationLabel;
    }

    public function navigationSort(?int $sort): static
    {
        $this->navigationSort = $sort;

        return $this;
    }

    public function getNavigationSort(): ?int
    {
        return $this->navigationSort;
    }

    public function navigationIcon(string|BackedEnum|null $icon): static
    {
        $this->navigationIcon = $icon;

        return $this;
    }

    public function getNavigationIcon(): string|BackedEnum|null
    {
        return $this->navigationIcon ?? Heroicon::OutlinedKey;
    }

    public function excludeExternalUsersUsing(?Closure $callback): static
    {
        $this->excludeExternalUsersCallback = $callback;

        return $this;
    }

    public function requireTwoFactorUsing(?Closure $callback): static
    {
        $this->requireTwoFactorCallback = $callback;

        return $this;
    }

    public function register(Panel $panel): void
    {
        $pages = [];

        if ($this->registerSettingsPage) {
            $pages[] = $this->settingsPageClass;
        }

        if ($this->registerForcePasswordChangePage) {
            $pages[] = $this->forcePasswordChangePageClass;
        }

        if ($this->manageTwoFactorAuthentication && $this->registerTwoFactorSetupPage && config('filament-password-policy.two_factor.enabled', true)) {
            $pages[] = $this->twoFactorSetupPageClass;
        }

        if ($pages !== []) {
            $panel->pages($pages);
        }

        if ($this->manageTwoFactorAuthentication && config('filament-password-policy.two_factor.enabled', true)) {
            $panel->renderHook(
                PanelsRenderHook::HEAD_END,
                static fn (): HtmlString => new HtmlString(<<<'HTML'
<style>
    .fi-simple-main .fi-fo-field:has(.fi-one-time-code-input-ctn) {
        text-align: center;
    }
    .fi-simple-main .fi-fo-field:has(.fi-one-time-code-input-ctn) .fi-fo-field-label-col,
    .fi-simple-main .fi-fo-field:has(.fi-one-time-code-input-ctn) .fi-fo-field-label-ctn,
    .fi-simple-main .fi-fo-field:has(.fi-one-time-code-input-ctn) .fi-fo-field-content-col,
    .fi-simple-main .fi-fo-field:has(.fi-one-time-code-input-ctn) .fi-fo-field-content-ctn,
    .fi-simple-main .fi-fo-field:has(.fi-one-time-code-input-ctn) .fi-sc {
        display: flex;
        flex-direction: column;
        align-items: center;
    }
    .fi-simple-main .fi-fo-field:has(.fi-one-time-code-input-ctn) .fi-one-time-code-input-ctn {
        margin-inline: auto;
    }
</style>
HTML),
            );
        }

        if ($this->manageTwoFactorAuthentication && config('filament-password-policy.two_factor.enabled', true) && ! $this->panelHasConfiguredMfa($panel)) {
            $panel->multiFactorAuthentication(
                static fn (): array => app(PasswordPolicyService::class)->resolveActiveMfaProviders(Filament::auth()->user()),
            );
        }

        if ($this->enforceForcePasswordChange) {
            $panel->authMiddleware([
                EnsurePasswordIsChanged::class,
            ], isPersistent: true);
        }
    }

    protected function panelHasConfiguredMfa(Panel $panel): bool
    {
        try {
            $prop = new ReflectionProperty($panel, 'multiFactorAuthenticationProviders');
            $value = $prop->getValue($panel);

            return ! empty($value);
        } catch (Throwable) {
            return false;
        }
    }

    public function boot(Panel $panel): void
    {
        if ($this->excludeExternalUsersCallback !== null) {
            app(PasswordPolicyService::class)->excludeExternalUsersUsing($this->excludeExternalUsersCallback);
        }

        if ($this->requireTwoFactorCallback !== null) {
            app(PasswordPolicyService::class)->requireTwoFactorUsing($this->requireTwoFactorCallback);
        }
    }
}
