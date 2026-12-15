<?php

namespace MajidShafik\FilamentPasswordPolicy\Forms\Components;

use Closure;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Js;
use Livewire\Component as LivewireComponent;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use SensitiveParameter;

class PasswordInput extends Group
{
    protected string $passwordField = 'password';

    protected string $confirmationField = 'password_confirmation';

    protected string $currentPasswordField = 'current_password';

    protected ?string $context = null; // create | edit | reset | self_change

    protected ?Authenticatable $targetUser = null;

    protected bool|Closure|null $requiredOverride = null;

    protected string|Closure|null $labelOverride = null;

    protected string|Closure|null $confirmationLabelOverride = null;

    protected string|Closure|null $helperTextOverride = null;

    protected bool $includeCurrentPassword = false;

    protected ?string $guardName = null;

    public static function make(string|array|Closure $name = 'password'): static
    {
        $static = app(static::class, ['schema' => []]);

        if (is_string($name) && $name !== '') {
            $static->passwordField = $name;
            $static->confirmationField = "{$name}_confirmation";
        }

        $static->configure();

        return $static;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->columns(1);
        $this->schema(fn (string $operation, ?Model $record): array => $this->resolveSchemaComponents($operation, $record));
    }

    public function forCreate(): static
    {
        $this->context = 'create';

        return $this;
    }

    public function forEdit(?Authenticatable $user = null): static
    {
        $this->context = 'edit';
        if ($user !== null) {
            $this->targetUser = $user;
        }

        return $this;
    }

    public function forReset(?Authenticatable $user = null): static
    {
        $this->context = 'reset';
        if ($user !== null) {
            $this->targetUser = $user;
        }

        return $this;
    }

    public function forSelfChange(?Authenticatable $user = null): static
    {
        $this->context = 'self_change';
        if ($user !== null) {
            $this->targetUser = $user;
        }

        return $this;
    }

    public function confirmationField(string $field): static
    {
        $this->confirmationField = $field;

        return $this;
    }

    public function withCurrentPassword(bool $enabled = true, string $field = 'current_password'): static
    {
        $this->includeCurrentPassword = $enabled;
        $this->currentPasswordField = $field;

        return $this;
    }

    public function label(string|Closure|null $label): static
    {
        $this->labelOverride = $label;

        return $this;
    }

    public function confirmationLabel(string|Closure|null $label): static
    {
        $this->confirmationLabelOverride = $label;

        return $this;
    }

    public function helperText(string|Closure|null $helperText): static
    {
        $this->helperTextOverride = $helperText;

        return $this;
    }

    public function required(bool|Closure $required = true): static
    {
        $this->requiredOverride = $required;

        return $this;
    }

    public function guard(?string $guard): static
    {
        $this->guardName = $guard;

        return $this;
    }

    /**
     * @return list<Component>
     */
    protected function resolveSchemaComponents(string $operation, ?Model $record): array
    {
        $service = app(PasswordPolicyService::class);
        $settings = $service->settings();

        $effectiveContext = $this->context ?? ($operation === 'edit' ? 'edit' : 'create');
        $resolvedTarget = $this->targetUser
            ?? ($effectiveContext === 'self_change' && Filament::auth()->user() instanceof Authenticatable ? Filament::auth()->user() : null)
            ?? ($record instanceof Authenticatable ? $record : null);

        $isRequired = $this->requiredOverride !== null
            ? (bool) $this->evaluate($this->requiredOverride)
            : in_array($effectiveContext, ['create', 'reset'], true);

        $dehydrateOnlyWhenFilled = $effectiveContext === 'edit' || ($effectiveContext === 'self_change' && ! $isRequired);
        $checkCurrentReuse = in_array($effectiveContext, ['edit', 'reset', 'self_change'], true);
        $checkHistory = in_array($effectiveContext, ['edit', 'reset', 'self_change'], true);

        $requireConfirmation = (bool) $settings['require_password_confirmation'];
        $showGenerate = (bool) $settings['show_generate_button'];
        $allowCopy = $showGenerate && (bool) $settings['allow_copy_generated_password'];
        $allowReveal = (bool) $settings['allow_reveal_password'];
        $showStrength = (bool) $settings['show_strength_indicator'];

        $components = [];

        if ($this->includeCurrentPassword && (bool) $settings['require_current_password']) {
            $guard = $this->guardName ?: Filament::getAuthGuard();

            $currentPassword = TextInput::make($this->currentPasswordField)
                ->label(__('filament-password-policy::password-policy.fields.current_password'))
                ->password()
                ->revealable($allowReveal)
                ->autocomplete('current-password')
                ->afterStateHydrated(static fn (TextInput $component) => $component->state(null))
                ->rule('bail')
                ->string()
                ->currentPassword(guard: $guard)
                ->validationMessages([
                    'current_password' => static fn (): string => $service->trans('validation.current_password_invalid'),
                    'required' => static fn (): string => $service->trans('validation.required'),
                ])
                ->dehydrated(false);

            if ($isRequired) {
                $currentPassword->required();
            } else {
                $passwordField = $this->passwordField;
                $currentPassword
                    ->required(static fn (Get $get): bool => filled($get($passwordField)))
                    ->visible(static fn (Get $get): bool => filled($get($passwordField)));
            }

            $components[] = $currentPassword;
        }

        $suffixActions = [];
        $passwordField = $this->passwordField;
        $confirmationField = $this->confirmationField;

        if ($showGenerate) {
            $suffixActions[] = Action::make("generate_{$passwordField}")
                ->label(__('filament-password-policy::password-policy.fields.generate'))
                ->tooltip(__('filament-password-policy::password-policy.fields.generate'))
                ->icon(Heroicon::OutlinedSparkles)
                ->color('primary')
                ->action(function (Set $set, ?LivewireComponent $livewire = null) use ($service, $passwordField, $confirmationField, $requireConfirmation): void {
                    $generated = $service->generate();
                    $set($passwordField, $generated);

                    if ($requireConfirmation) {
                        $set($confirmationField, $generated);
                    }

                    $livewire?->dispatch('fpp-password-generated', field: $passwordField);
                });
        }

        if ($allowCopy) {
            $copiedTitle = Js::from(__('filament-password-policy::password-policy.fields.copied'));
            $emptyTitle = Js::from(__('filament-password-policy::password-policy.fields.copy_empty'));

            $suffixActions[] = Action::make("copy_{$passwordField}")
                ->label(__('filament-password-policy::password-policy.fields.copy'))
                ->tooltip(__('filament-password-policy::password-policy.fields.copy'))
                ->icon(Heroicon::OutlinedClipboardDocument)
                ->color('gray')
                ->alpineClickHandler(
                    "(() => {
                        const input = \$el.closest('.fi-input-wrp')?.querySelector('input');
                        const val = input ? input.value : '';
                        if (! val) {
                            new FilamentNotification().title({$emptyTitle}).warning().send();
                            return;
                        }
                        if (navigator.clipboard && navigator.clipboard.writeText) {
                            navigator.clipboard.writeText(val);
                        } else {
                            const temp = document.createElement('textarea');
                            temp.value = val;
                            temp.setAttribute('readonly', '');
                            temp.style.position = 'absolute';
                            temp.style.left = '-9999px';
                            document.body.appendChild(temp);
                            temp.select();
                            document.execCommand('copy');
                            document.body.removeChild(temp);
                        }
                        new FilamentNotification().title({$copiedTitle}).success().send();
                    })()"
                );
        }

        $resolvedHelper = $this->helperTextOverride !== null
            ? $this->evaluate($this->helperTextOverride)
            : ($effectiveContext === 'edit' ? __('filament-password-policy::password-policy.fields.edit_helper') : null);

        $passwordInput = TextInput::make($passwordField)
            ->label($this->evaluate($this->labelOverride) ?? __('filament-password-policy::password-policy.fields.password'))
            ->helperText($resolvedHelper)
            ->password()
            ->revealable($allowReveal)
            ->autocomplete('new-password')
            ->extraInputAttributes(['data-fpp-field' => $passwordField])
            ->afterStateHydrated(static fn (TextInput $component) => $component->state(null))
            ->required($isRequired)
            ->validationMessages([
                'same' => static fn (): string => $service->trans('validation.password_mismatch'),
                'required' => static fn (): string => $service->trans('validation.required'),
            ])
            ->dehydrated($dehydrateOnlyWhenFilled ? static fn (#[SensitiveParameter] ?string $state): bool => filled($state) : true)
            ->rules(static fn (): array => $service->rules(
                targetUser: $resolvedTarget,
                checkCurrentPasswordReuse: $checkCurrentReuse,
                checkPasswordHistory: $checkHistory,
            ));

        if ($requireConfirmation) {
            $passwordInput->same($confirmationField);
        }

        if ($suffixActions !== []) {
            $passwordInput->suffixActions($suffixActions);
        }

        if ($showStrength) {
            $passwordInput->belowContent(
                View::make('filament-password-policy::components.password-strength-indicator')
                    ->viewData(static fn (Get $get): array => [
                        'passwordField' => $passwordField,
                        'currentValue' => (string) ($get($passwordField) ?? ''),
                        'minLength' => (int) $settings['min_length'],
                        'requireStrong' => (bool) $settings['require_strong_password'],
                    ])
            );
        }

        $components[] = $passwordInput;

        if ($requireConfirmation) {
            $confirmationInput = TextInput::make($confirmationField)
                ->label($this->evaluate($this->confirmationLabelOverride) ?? __('filament-password-policy::password-policy.fields.password_confirmation'))
                ->password()
                ->revealable($allowReveal)
                ->autocomplete('new-password')
                ->afterStateHydrated(static fn (TextInput $component) => $component->state(null))
                ->validationMessages([
                    'required' => static fn (): string => $service->trans('validation.required'),
                ])
                ->dehydrated(false);

            if ($isRequired) {
                $confirmationInput->required();
            } else {
                $confirmationInput->required(static fn (Get $get): bool => filled($get($passwordField)));
            }

            $components[] = $confirmationInput;
        }

        return $components;
    }
}
