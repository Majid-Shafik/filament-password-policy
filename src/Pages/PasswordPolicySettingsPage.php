<?php

namespace MajidShafik\FilamentPasswordPolicy\Pages;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Concerns\InteractsWithFormActions;
use Filament\Pages\Page;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Alignment;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use MajidShafik\FilamentPasswordPolicy\PasswordPolicyPlugin;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use Throwable;
use UnitEnum;

class PasswordPolicySettingsPage extends Page
{
    use InteractsWithFormActions;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getSlug(?Panel $panel = null): string
    {
        return (string) config('filament-password-policy.navigation.slug', 'password-policy');
    }

    public static function getNavigationIcon(): string|BackedEnum|null
    {
        $plugin = static::resolvePlugin();

        return $plugin?->getNavigationIcon() ?? static::$navigationIcon;
    }

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        $plugin = static::resolvePlugin();

        return $plugin?->getNavigationGroup() ?? config('filament-password-policy.navigation.group');
    }

    public static function getNavigationLabel(): string
    {
        $plugin = static::resolvePlugin();

        return $plugin?->getNavigationLabel()
            ?? config('filament-password-policy.navigation.label')
            ?? __('filament-password-policy::password-policy.settings.title');
    }

    public static function getNavigationSort(): ?int
    {
        $plugin = static::resolvePlugin();

        return $plugin?->getNavigationSort() ?? (int) config('filament-password-policy.navigation.sort', 50);
    }

    public function getTitle(): string
    {
        return __('filament-password-policy::password-policy.settings.title');
    }

    public static function canAccess(): bool
    {
        $user = Filament::auth()->user();

        if (! $user instanceof Authenticatable) {
            return false;
        }

        $plugin = static::resolvePlugin();
        if ($plugin !== null && $plugin->hasCustomAccessCheck()) {
            return $plugin->evaluateCanAccess($user);
        }

        if ($plugin !== null && is_string($plugin->getPermission()) && $plugin->getPermission() !== '') {
            return method_exists($user, 'can') && $user->can($plugin->getPermission());
        }

        return app(PasswordPolicyService::class)->canManageSettings($user);
    }

    public static function registerNavigationItems(): void
    {
        if (filled(static::getCluster()) || ! static::shouldRegisterNavigation()) {
            return;
        }

        Filament::getCurrentOrDefaultPanel()
            ->navigationItems(static::getNavigationItems());
    }

    /**
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(): array
    {
        return array_map(
            static fn (NavigationItem $item): NavigationItem => $item->visible(static fn (): bool => static::canAccess()),
            parent::getNavigationItems(),
        );
    }

    public function mount(): void
    {
        $this->form->fill(app(PasswordPolicyService::class)->settings());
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
                    ->alignment(Alignment::Start)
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
                ->label(__('filament-password-policy::password-policy.settings.save_button'))
                ->icon(Heroicon::OutlinedCheck)
                ->submit('save')
                ->keyBindings(['mod+s']),
            Action::make('reset_password_policy_defaults')
                ->label(__('filament-password-policy::password-policy.settings.reset_defaults'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading(__('filament-password-policy::password-policy.settings.reset_confirm_heading'))
                ->modalDescription(__('filament-password-policy::password-policy.settings.reset_confirm_description'))
                ->action('resetPasswordPolicyDefaults'),
        ];
    }

    public function form(Schema $schema): Schema
    {
        $service = app(PasswordPolicyService::class);
        $maxBytes = $service->maxHashBytes();

        return $schema
            ->components([
                Section::make(__('filament-password-policy::password-policy.settings.groups.complexity.title'))
                    ->description(__('filament-password-policy::password-policy.settings.groups.complexity.description'))
                    ->icon(Heroicon::OutlinedShieldCheck)
                    ->schema([
                        TextInput::make('min_length')
                            ->label(__('filament-password-policy::password-policy.settings.fields.min_length.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.min_length.helper'))
                            ->numeric()
                            ->integer()
                            ->minValue(4)
                            ->maxValue($maxBytes)
                            ->required()
                            ->live(),
                        Toggle::make('require_strong_password')
                            ->label(__('filament-password-policy::password-policy.settings.fields.require_strong_password.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.require_strong_password.helper')),
                    ])
                    ->columns(2),

                Section::make(__('filament-password-policy::password-policy.settings.groups.generation_ui.title'))
                    ->description(__('filament-password-policy::password-policy.settings.groups.generation_ui.description'))
                    ->icon(Heroicon::OutlinedSparkles)
                    ->schema([
                        Toggle::make('show_generate_button')
                            ->label(__('filament-password-policy::password-policy.settings.fields.show_generate_button.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.show_generate_button.helper'))
                            ->live(),
                        TextInput::make('generated_password_length')
                            ->label(__('filament-password-policy::password-policy.settings.fields.generated_password_length.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.generated_password_length.helper'))
                            ->numeric()
                            ->integer()
                            ->minValue(static fn (Get $get): int => max(4, (int) ($get('min_length') ?? 8)))
                            ->maxValue($maxBytes)
                            ->gte('min_length')
                            ->required()
                            ->visible(static fn (Get $get): bool => (bool) $get('show_generate_button')),
                        Toggle::make('allow_copy_generated_password')
                            ->label(__('filament-password-policy::password-policy.settings.fields.allow_copy_generated_password.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.allow_copy_generated_password.helper'))
                            ->visible(static fn (Get $get): bool => (bool) $get('show_generate_button')),
                        Toggle::make('show_strength_indicator')
                            ->label(__('filament-password-policy::password-policy.settings.fields.show_strength_indicator.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.show_strength_indicator.helper')),
                        Toggle::make('allow_reveal_password')
                            ->label(__('filament-password-policy::password-policy.settings.fields.allow_reveal_password.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.allow_reveal_password.helper')),
                    ])
                    ->columns(2),

                Section::make(__('filament-password-policy::password-policy.settings.groups.change_enforcement.title'))
                    ->description(__('filament-password-policy::password-policy.settings.groups.change_enforcement.description'))
                    ->icon(Heroicon::OutlinedLockClosed)
                    ->schema([
                        Toggle::make('force_change_on_first_login')
                            ->label(__('filament-password-policy::password-policy.settings.fields.force_change_on_first_login.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.force_change_on_first_login.helper')),
                        Toggle::make('force_change_after_admin_reset')
                            ->label(__('filament-password-policy::password-policy.settings.fields.force_change_after_admin_reset.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.force_change_after_admin_reset.helper')),
                        Toggle::make('force_change_after_days')
                            ->label(__('filament-password-policy::password-policy.settings.fields.force_change_after_days.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.force_change_after_days.helper'))
                            ->live(),
                        TextInput::make('password_expiration_days')
                            ->label(__('filament-password-policy::password-policy.settings.fields.password_expiration_days.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.password_expiration_days.helper'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(3650)
                            ->required()
                            ->visible(static fn (Get $get): bool => (bool) $get('force_change_after_days')),
                        Toggle::make('require_current_password')
                            ->label(__('filament-password-policy::password-policy.settings.fields.require_current_password.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.require_current_password.helper')),
                        Toggle::make('require_password_confirmation')
                            ->label(__('filament-password-policy::password-policy.settings.fields.require_password_confirmation.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.require_password_confirmation.helper')),
                        Toggle::make('prevent_current_password_reuse')
                            ->label(__('filament-password-policy::password-policy.settings.fields.prevent_current_password_reuse.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.prevent_current_password_reuse.helper')),
                        Toggle::make('record_password_changed_at')
                            ->label(__('filament-password-policy::password-policy.settings.fields.record_password_changed_at.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.record_password_changed_at.helper')),
                    ])
                    ->columns(2),

                Section::make(__('filament-password-policy::password-policy.settings.groups.history_sessions_audit.title'))
                    ->description(__('filament-password-policy::password-policy.settings.groups.history_sessions_audit.description'))
                    ->icon(Heroicon::OutlinedClipboardDocumentList)
                    ->schema([
                        Toggle::make('prevent_password_reuse')
                            ->label(__('filament-password-policy::password-policy.settings.fields.prevent_password_reuse.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.prevent_password_reuse.helper'))
                            ->live(),
                        TextInput::make('password_history_count')
                            ->label(__('filament-password-policy::password-policy.settings.fields.password_history_count.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.password_history_count.helper'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(50)
                            ->required()
                            ->visible(static fn (Get $get): bool => (bool) $get('prevent_password_reuse')),
                        Toggle::make('logout_other_sessions_on_change')
                            ->label(__('filament-password-policy::password-policy.settings.fields.logout_other_sessions_on_change.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.logout_other_sessions_on_change.helper')),
                        Toggle::make('log_password_events')
                            ->label(__('filament-password-policy::password-policy.settings.fields.log_password_events.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.log_password_events.helper')),
                    ])
                    ->columns(2),

                Section::make(__('filament-password-policy::password-policy.settings.groups.login_protection.title'))
                    ->description(__('filament-password-policy::password-policy.settings.groups.login_protection.description'))
                    ->icon(Heroicon::OutlinedShieldExclamation)
                    ->schema([
                        Toggle::make('lockout_on_failed_logins')
                            ->label(__('filament-password-policy::password-policy.settings.fields.lockout_on_failed_logins.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.lockout_on_failed_logins.helper'))
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('max_failed_login_attempts')
                            ->label(__('filament-password-policy::password-policy.settings.fields.max_failed_login_attempts.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.max_failed_login_attempts.helper'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->required()
                            ->visible(static fn (Get $get): bool => (bool) $get('lockout_on_failed_logins')),
                        TextInput::make('login_lockout_minutes')
                            ->label(__('filament-password-policy::password-policy.settings.fields.login_lockout_minutes.label'))
                            ->helperText(__('filament-password-policy::password-policy.settings.fields.login_lockout_minutes.helper'))
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(1440)
                            ->required()
                            ->visible(static fn (Get $get): bool => (bool) $get('lockout_on_failed_logins')),
                    ])
                    ->columns(2),

                Section::make(__('filament-password-policy::password-policy.settings.groups.two_factor.title'))
                    ->description(__('filament-password-policy::password-policy.settings.groups.two_factor.description'))
                    ->icon(Heroicon::OutlinedDevicePhoneMobile)
                    ->schema(function () use ($service): array {
                        $availableRoles = $service->getAvailableTwoFactorRoles();

                        $rolesField = $availableRoles !== []
                            ? Select::make('mfa_roles')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_roles.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_roles.helper'))
                                ->multiple()
                                ->searchable()
                                ->preload()
                                ->options($availableRoles)
                            : TagsInput::make('mfa_roles')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_roles.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_roles.helper'))
                                ->placeholder(__('filament-password-policy::password-policy.settings.fields.mfa_roles.placeholder'));

                        return [
                            Toggle::make('mfa_enabled')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_enabled.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_enabled.helper'))
                                ->live()
                                ->columnSpanFull(),
                            Radio::make('mfa_scope')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_scope.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_scope.helper'))
                                ->options([
                                    'all' => __('filament-password-policy::password-policy.settings.fields.mfa_scope.options.all'),
                                    'roles' => __('filament-password-policy::password-policy.settings.fields.mfa_scope.options.roles'),
                                ])
                                ->inline()
                                ->live()
                                ->visible(static fn (Get $get): bool => (bool) $get('mfa_enabled'))
                                ->columnSpanFull(),
                            $rolesField
                                ->required()
                                ->visible(static fn (Get $get): bool => (bool) $get('mfa_enabled') && $get('mfa_scope') === 'roles')
                                ->columnSpanFull(),
                            Toggle::make('mfa_challenge_outside_scope')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_challenge_outside_scope.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_challenge_outside_scope.helper'))
                                ->visible(static fn (Get $get): bool => (bool) $get('mfa_enabled') && $get('mfa_scope') === 'roles')
                                ->columnSpanFull(),
                            Toggle::make('mfa_required')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_required.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_required.helper'))
                                ->visible(static fn (Get $get): bool => (bool) $get('mfa_enabled')),
                            Toggle::make('mfa_allow_email')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_allow_email.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_allow_email.helper'))
                                ->visible(static fn (Get $get): bool => (bool) $get('mfa_enabled')),
                            Toggle::make('mfa_allow_app')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_allow_app.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_allow_app.helper'))
                                ->live()
                                ->visible(static fn (Get $get): bool => (bool) $get('mfa_enabled')),
                            Toggle::make('mfa_app_recoverable')
                                ->label(__('filament-password-policy::password-policy.settings.fields.mfa_app_recoverable.label'))
                                ->helperText(__('filament-password-policy::password-policy.settings.fields.mfa_app_recoverable.helper'))
                                ->visible(static fn (Get $get): bool => (bool) $get('mfa_enabled') && (bool) $get('mfa_allow_app')),
                        ];
                    })
                    ->columns(2),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $state = $this->form->getState();
        $actor = Filament::auth()->user();

        app(PasswordPolicyService::class)->saveSettings(
            $state,
            $actor instanceof Authenticatable ? $actor : null,
        );

        Notification::make()
            ->title(__('filament-password-policy::password-policy.settings.save_success'))
            ->success()
            ->send();
    }

    public function resetPasswordPolicyDefaults(): void
    {
        abort_unless(static::canAccess(), 403);

        $actor = Filament::auth()->user();
        $defaults = app(PasswordPolicyService::class)->resetSettingsToDefaults(
            $actor instanceof Authenticatable ? $actor : null,
        );

        $this->form->fill($defaults);

        Notification::make()
            ->title(__('filament-password-policy::password-policy.settings.reset_success'))
            ->success()
            ->send();
    }

    protected static function resolvePlugin(): ?PasswordPolicyPlugin
    {
        try {
            $panel = Filament::getCurrentOrDefaultPanel();
            if ($panel !== null && $panel->hasPlugin(PasswordPolicyPlugin::ID)) {
                $plugin = $panel->getPlugin(PasswordPolicyPlugin::ID);

                return $plugin instanceof PasswordPolicyPlugin ? $plugin : null;
            }
        } catch (Throwable) {
        }

        return null;
    }
}
