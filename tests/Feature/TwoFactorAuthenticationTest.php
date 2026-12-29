<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\MultiFactor\Email\EmailAuthentication;
use Filament\Auth\Pages\Login as FilamentLogin;
use Filament\Facades\Filament;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Livewire;
use MajidShafik\FilamentPasswordPolicy\Actions\ResetTwoFactorAction;
use MajidShafik\FilamentPasswordPolicy\Events\TwoFactorAuthenticationReset;
use MajidShafik\FilamentPasswordPolicy\Http\Middleware\EnsurePasswordIsChanged;
use MajidShafik\FilamentPasswordPolicy\Pages\PasswordPolicySettingsPage;
use MajidShafik\FilamentPasswordPolicy\Pages\TwoFactorSetupPage;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Tests\Fixtures\User;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class TwoFactorAuthenticationTest extends TestCase
{
    public function test_two_factor_is_disabled_by_default_and_optional_when_enabled_without_requirement(): void
    {
        $service = app(PasswordPolicyService::class);
        $user = $this->makeUser(['password' => 'Pass#1234']);

        $this->assertSame([], $service->resolveActiveMfaProviders());
        $this->assertFalse(Filament::getPanel('admin')->hasMultiFactorAuthentication());
        $this->assertFalse($service->shouldForceTwoFactorSetup($user));

        // Optional mode: mfa_enabled = true, mfa_required = false
        $service->saveSettings(array_merge($service->defaults(), [
            'mfa_enabled' => true,
            'mfa_required' => false,
            'mfa_allow_app' => true,
            'mfa_allow_email' => true,
        ]));

        $providers = Filament::getPanel('admin')->getMultiFactorAuthenticationProviders();
        $this->assertArrayHasKey('app', $providers);
        $this->assertArrayHasKey('email_code', $providers);
        $this->assertFalse($service->shouldForceTwoFactorSetup($user));

        // User without 2FA can still access admin directly when optional
        $this->actingAs($user, 'web')
            ->get('/admin')
            ->assertOk();

        // User WITH 2FA enabled is challenged on Filament Login
        auth()->logout();
        $this->flushSession();
        Notification::fake();
        $user->toggleEmailAuthentication(true);

        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => $user->email,
                'password' => 'Pass#1234',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertNoRedirect()
            ->assertSet('userUndertakingMultiFactorAuthentication', fn ($val): bool => is_string($val) && $val !== '');

        $this->assertGuest();
    }

    public function test_required_two_factor_enforces_setup_page_blocks_api_allows_subdirectory_exempts_sso_and_unlocks_after_setup(): void
    {
        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'mfa_enabled' => true,
            'mfa_required' => true,
            'mfa_allow_app' => true,
            'mfa_allow_email' => true,
        ]));

        $user = $this->makeUser(['password' => 'Pass#1234']);

        // 1. Visiting panel redirects to TwoFactorSetupPage
        $this->actingAs($user, 'web')
            ->get('/admin')
            ->assertRedirect('/admin/two-factor-setup');

        // 2. TwoFactorSetupPage loads cleanly without redirect loops
        $this->actingAs($user, 'web')
            ->get('/admin/two-factor-setup')
            ->assertOk();

        // 3. JSON/API blocked with 403
        $this->actingAs($user, 'web')
            ->getJson('/admin')
            ->assertStatus(403)
            ->assertJson(['two_factor_setup_required' => true]);

        // 4. Subdirectory URL does not loop
        config(['app.url' => 'https://example.org/sub/public']);
        app('url')->forceRootUrl('https://example.org/sub/public');
        $subdirRequest = Request::create(
            'https://example.org/sub/public/admin/two-factor-setup',
            'GET',
            [],
            [],
            [],
            [
                'SCRIPT_NAME' => '/sub/public/index.php',
                'SCRIPT_FILENAME' => '/var/www/sub/public/index.php',
                'PHP_SELF' => '/sub/public/index.php',
            ],
        );
        $subdirResponse = app(EnsurePasswordIsChanged::class)->handle(
            $subdirRequest,
            static fn () => response('two-factor-ok', 200),
        );
        $this->assertSame(200, $subdirResponse->getStatusCode());
        app('url')->forceRootUrl(null);
        config(['app.url' => 'http://localhost']);

        // 5. Priority: Force password change runs BEFORE 2FA setup
        $this->flushSession();
        $mustChangeUser = $this->makeUser(['must_change_password' => true]);
        $this->actingAs($mustChangeUser, 'web')
            ->get('/admin')
            ->assertRedirect('/admin/force-password-change');

        // 6. External SSO user is exempt
        $this->flushSession();
        $externalUser = $this->makeUser(['is_external' => true]);
        $this->actingAs($externalUser, 'web')
            ->get('/admin')
            ->assertOk();

        // 7. Enabling 2FA unlocks the panel and TwoFactorSetupPage continue action redirects cleanly
        $this->flushSession();
        $user->saveAppAuthenticationSecret(app(AppAuthentication::class)->generateSecret());
        $this->assertTrue($service->userHasTwoFactorEnabled($user));
        $this->assertFalse($service->shouldForceTwoFactorSetup($user));

        Livewire::actingAs($user, 'web')
            ->test(TwoFactorSetupPage::class)
            ->assertRedirect('/admin');

        $this->actingAs($user, 'web')
            ->get('/admin')
            ->assertOk();
    }

    public function test_admin_reset_two_factor_action_clears_credentials_dispatches_event_and_enforces_permissions(): void
    {
        Event::fake([TwoFactorAuthenticationReset::class]);

        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'mfa_enabled' => true,
            'mfa_required' => false,
            'mfa_allow_app' => true,
            'mfa_allow_email' => true,
        ]));

        $manager = $this->makeManager();
        $regular = $this->makeUser();
        $target = $this->makeUser();

        $appAuth = app(AppAuthentication::class);
        $secret = $appAuth->generateSecret();
        $target->saveAppAuthenticationSecret($secret);
        $target->saveAppAuthenticationRecoveryCodes(['CODE1-ABCD', 'CODE2-EFGH']);
        app(EmailAuthentication::class)->enableEmailAuthentication($target);

        $this->assertTrue($service->userHasTwoFactorEnabled($target));
        $this->assertTrue($service->hasAnyTwoFactorCredentials($target));

        $host = new class extends Component implements HasActions, HasSchemas
        {
            use InteractsWithActions;
            use InteractsWithSchemas;

            public User $record;

            public function mount(User $record): void
            {
                $this->record = $record;
            }

            public function reset_two_factor(): ResetTwoFactorAction
            {
                return ResetTwoFactorAction::make()->record($this->record);
            }

            public function render(): string
            {
                return '<div></div>';
            }
        };

        Livewire::actingAs($manager)
            ->test($host::class, ['record' => $target])
            ->assertActionVisible('reset_two_factor')
            ->callAction('reset_two_factor')
            ->assertHasNoErrors()
            ->assertNotified();

        $target->refresh();
        $this->assertNull($target->getAppAuthenticationSecret());
        $this->assertNull($target->getAppAuthenticationRecoveryCodes());
        $this->assertFalse($target->hasEmailAuthentication());
        $this->assertFalse($service->hasAnyTwoFactorCredentials($target));

        Event::assertDispatched(TwoFactorAuthenticationReset::class, function (TwoFactorAuthenticationReset $event) use ($target, $manager): bool {
            return $event->targetUser->getAuthIdentifier() === $target->getAuthIdentifier()
                && $event->actor->getAuthIdentifier() === $manager->getAuthIdentifier()
                && $event->clearedProviders === ['app', 'email_code'];
        });

        // Unauthorized regular user cannot reset 2FA
        $this->expectException(AuthorizationException::class);
        $service->resetTwoFactorByAdmin($target, $regular);
    }

    public function test_enabling_mfa_validates_methods_and_missing_database_columns(): void
    {
        $service = app(PasswordPolicyService::class);

        try {
            $service->saveSettings(array_merge($service->defaults(), [
                'mfa_enabled' => true,
                'mfa_allow_app' => false,
                'mfa_allow_email' => false,
            ]));
            $this->fail('Expected ValidationException when no MFA method is allowed.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.mfa_allow_app', $e->errors());
        }

        try {
            $service->saveSettings(array_merge($service->defaults(), [
                'mfa_enabled' => true,
                'mfa_scope' => 'roles',
                'mfa_roles' => [],
            ]));
            $this->fail('Expected ValidationException when mfa_scope is roles and mfa_roles is empty.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data.mfa_roles', $e->errors());
        }

        // Drop 2FA columns and verify saving mfa_enabled fails cleanly instead of crashing later
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn([
                'app_authentication_secret',
                'app_authentication_recovery_codes',
                'has_email_authentication',
            ]);
        });
        $service->clearCache();

        $this->expectException(ValidationException::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'mfa_enabled' => true,
            'mfa_allow_app' => true,
            'mfa_allow_email' => true,
        ]));
    }

    public function test_role_scoped_two_factor_applies_only_to_selected_job_roles_and_supports_settings_ui(): void
    {
        $manager = $this->makeManager(['role' => 'super_admin']);
        $financeUser = $this->makeUser(['role' => 'finance']);
        $staffUser = $this->makeUser(['role' => 'staff']);

        Livewire::actingAs($manager, 'web')
            ->test(PasswordPolicySettingsPage::class)
            ->fillForm([
                'mfa_enabled' => true,
                'mfa_scope' => 'roles',
                'mfa_roles' => ['finance', 'super_admin'],
                'mfa_required' => true,
                'mfa_allow_app' => true,
                'mfa_allow_email' => true,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $service = app(PasswordPolicyService::class);
        $this->assertSame('roles', $service->get('mfa_scope'));
        $this->assertSame(['finance', 'super_admin'], $service->get('mfa_roles'));

        // Finance user matches scope -> providers active & forced to setup 2FA
        $this->assertTrue($service->userMatchesMfaScope($financeUser));
        $this->assertNotSame([], $service->resolveActiveMfaProviders($financeUser));
        $this->assertTrue($service->shouldForceTwoFactorSetup($financeUser));

        $this->flushSession();
        $this->actingAs($financeUser, 'web')
            ->get('/admin')
            ->assertRedirect('/admin/two-factor-setup');

        // Staff user is OUTSIDE selected roles -> no MFA providers shown & allowed into panel directly
        $this->assertFalse($service->userMatchesMfaScope($staffUser));
        $this->assertSame([], $service->resolveActiveMfaProviders($staffUser));
        $this->assertFalse($service->shouldForceTwoFactorSetup($staffUser));

        $this->flushSession();
        $this->actingAs($staffUser, 'web')
            ->get('/admin')
            ->assertOk();

        // Custom programmatic override via requireTwoFactorUsing()
        $service->requireTwoFactorUsing(static fn ($user): bool => $user->email === $staffUser->email);
        $this->assertTrue($service->shouldForceTwoFactorSetup($staffUser));
        $this->assertFalse($service->shouldForceTwoFactorSetup($financeUser));
        $service->requireTwoFactorUsing(null);
    }
}
