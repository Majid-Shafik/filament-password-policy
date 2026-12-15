<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;
use Livewire\Livewire;
use MajidShafik\FilamentPasswordPolicy\Facades\PasswordPolicy;
use MajidShafik\FilamentPasswordPolicy\Forms\Components\PasswordInput;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordGenerator;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Tests\Fixtures\User;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class PasswordValidationAndGeneratorTest extends TestCase
{
    public function test_validation_enforces_min_length_complexity_hash_limit_and_no_external_calls(): void
    {
        Http::fake();

        $service = app(PasswordPolicyService::class);

        // Default: min 8, strong off
        $this->assertTrue(Validator::make(['password' => '1234567'], ['password' => PasswordPolicy::rules()])->fails());
        $this->assertFalse(Validator::make(['password' => 'abcdefgh'], ['password' => PasswordPolicy::rules()])->fails());

        // Strong ON: requires uppercase, lowercase, number, symbol
        $service->saveSettings(array_merge($service->defaults(), [
            'min_length' => 10,
            'require_strong_password' => true,
        ]));

        $this->assertTrue(Validator::make(['password' => 'abcdefghij'], ['password' => PasswordPolicy::rules()])->fails());
        $this->assertTrue(Validator::make(['password' => 'Abcdefghij'], ['password' => PasswordPolicy::rules()])->fails());
        $this->assertTrue(Validator::make(['password' => 'Abcdefgh12'], ['password' => PasswordPolicy::rules()])->fails());
        $this->assertFalse(Validator::make(['password' => 'Abcdefg1!@'], ['password' => PasswordPolicy::rules()])->fails());

        // Bcrypt 72-byte upper limit enforced without silent truncation
        $tooLong = 'Aa1!'.str_repeat('x', 70);
        $this->assertTrue(Validator::make(['password' => $tooLong], ['password' => PasswordPolicy::rules()])->fails());

        Http::assertNothingSent();
    }

    public function test_validation_messages_follow_active_locale_and_fallback_to_env_app_locale(): void
    {
        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'min_length' => 10,
            'require_strong_password' => true,
        ]));

        app()->setLocale('ar');
        $arValidator = Validator::make(['password' => '12345'], ['password' => $service->rules()]);
        $this->assertTrue($arValidator->fails());
        $arMessages = implode(' ', $arValidator->errors()->all());
        $this->assertStringNotContainsString('The ', $arMessages);
        $this->assertStringContainsString('يجب', $arMessages);

        app()->setLocale('en');
        $enValidator = Validator::make(['password' => '12345'], ['password' => $service->rules()]);
        $this->assertTrue($enValidator->fails());
        $this->assertStringContainsString('at least 10 characters', implode(' ', $enValidator->errors()->all()));

        config(['app.locale' => 'ar']);
        app('translator')->setLocale('');
        $fallbackValidator = Validator::make(['password' => '12345'], ['password' => $service->rules()]);
        $this->assertTrue($fallbackValidator->fails());
        $this->assertStringContainsString('يجب', implode(' ', $fallbackValidator->errors()->all()));
    }

    public function test_password_generator_always_generates_strong_compliant_passwords_with_csprng(): void
    {
        $generator = app(PasswordGenerator::class);
        $service = app(PasswordPolicyService::class);

        $defaultPwd = $service->generate();
        $this->assertSame(20, strlen($defaultPwd));
        $this->assertMatchesRegularExpression('/[A-Z]/', $defaultPwd);
        $this->assertMatchesRegularExpression('/[a-z]/', $defaultPwd);
        $this->assertMatchesRegularExpression('/[0-9]/', $defaultPwd);
        $this->assertMatchesRegularExpression('/[^A-Za-z0-9\s]/', $defaultPwd);

        $service->saveSettings(array_merge($service->defaults(), [
            'min_length' => 12,
            'generated_password_length' => 28,
            'require_strong_password' => true,
        ]));

        $customPwd = $service->generate();
        $this->assertSame(28, strlen($customPwd));
        $this->assertFalse(Validator::make(['password' => $customPwd], ['password' => $service->rules()])->fails());

        $directPwd = $generator->generate(16, 8, 72);
        $this->assertSame(16, strlen($directPwd));
    }

    public function test_password_input_component_respects_generate_button_toggle_and_preserves_blank_on_edit(): void
    {
        $user = $this->makeUser(['password' => 'KeepMe#123']);
        $originalHash = (string) $user->password;

        $component = new class extends Component implements HasActions, HasSchemas
        {
            use InteractsWithActions;
            use InteractsWithSchemas;

            public ?array $data = [];

            public ?User $target = null;

            public function mount(?User $target = null): void
            {
                $this->target = $target;
                $this->form->fill(['name' => $target?->name]);
            }

            public function form(Schema $schema): Schema
            {
                return $schema
                    ->model($this->target)
                    ->operation('edit')
                    ->components([
                        TextInput::make('name')->required(),
                        PasswordInput::make('password')->forEdit($this->target),
                    ])
                    ->statePath('data');
            }

            public function submit(): void
            {
                $state = $this->form->getState();
                $this->target->update($state);
            }

            public function render(): string
            {
                return '<div>{{ $this->form }}</div>';
            }
        };

        // Generate button visible by default and dispatches strength-sync event
        $livewire = Livewire::test($component::class, ['target' => $user])
            ->assertActionExists(TestAction::make('generate_password')->schemaComponent('password'))
            ->callAction(TestAction::make('generate_password')->schemaComponent('password'))
            ->assertDispatched('fpp-password-generated', field: 'password');

        $generatedPassword = $livewire->get('data.password');
        $this->assertIsString($generatedPassword);
        $this->assertSame(20, strlen($generatedPassword));
        $this->assertSame($generatedPassword, $livewire->get('data.password_confirmation'));
        $livewire->assertSee('fpp-password-generated');

        Livewire::test($component::class, ['target' => $user])
            ->assertActionExists(TestAction::make('generate_password')->schemaComponent('password'))
            ->fillForm([
                'name' => 'Updated Name',
                'password' => null,
                'password_confirmation' => null,
            ])
            ->call('submit')
            ->assertHasNoFormErrors();

        $user->refresh();
        $this->assertSame('Updated Name', $user->name);
        $this->assertSame($originalHash, $user->password);

        // Disable generate button
        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), ['show_generate_button' => false]));

        Livewire::test($component::class, ['target' => $user])
            ->assertActionDoesNotExist(TestAction::make('generate_password')->schemaComponent('password'));
    }
}
