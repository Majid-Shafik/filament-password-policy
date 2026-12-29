<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Auth\Pages\Login;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use MajidShafik\FilamentPasswordPolicy\Events\UserPasswordChanged;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordHistory;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordPolicySetting;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class PolicyEnforcementTest extends TestCase
{
    public function test_serialization_hides_mfa_fields_and_preserves_existing_hidden_attributes(): void
    {
        $user = $this->makeUser();
        $user->saveAppAuthenticationSecret('fixture-only');
        AppAuthentication::make()->recoverable()->saveRecoveryCodes($user, ['test-only']);
        $user = $user->fresh();
        $this->assertSame('fixture-only', $user->getAppAuthenticationSecret());
        $this->assertNotEmpty($user->getAppAuthenticationRecoveryCodes());
        foreach ([$user->toArray(), json_decode($user->toJson(), true)] as $data) {
            $this->assertArrayHasKey('email', $data);
            foreach (['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'] as $field) {
                $this->assertArrayNotHasKey($field, $data);
            }
        }

        config([
            'filament-password-policy.user_columns.app_authentication_secret' => 'custom_secret',
            'filament-password-policy.user_columns.app_authentication_recovery_codes' => 'custom_codes',
        ]);
        $data = $user->fresh()->forceFill(['custom_secret' => 'example', 'custom_codes' => 'example'])->toArray();
        $this->assertArrayNotHasKey('custom_secret', $data);
        $this->assertArrayNotHasKey('custom_codes', $data);
    }

    public function test_broker_rejects_history_before_writes_and_accepts_a_new_password(): void
    {
        $service = app(PasswordPolicyService::class);
        $service->saveSettings([...$service->defaults(), 'prevent_password_reuse' => true]);
        $user = $this->makeUser();
        $service->changePassword($user, 'Another#1234');
        $this->assertTrue($service->matchesHistory($user, 'Current#1234'));
        $before = $user->fresh()->getAttributes();
        $history = PasswordHistory::query()->pluck('password')->all();
        Event::fake([UserPasswordChanged::class]);
        $broker = Password::broker();
        $credentials = ['email' => $user->email, 'token' => $broker->createToken($user)];
        $save = fn ($owner, $value) => $service->resetPasswordViaBroker($owner, $value, request());
        try {
            $broker->reset([...$credentials, 'password' => 'Current#1234'], $save);
            $this->fail('A previously used password must be rejected.');
        } catch (ValidationException $error) {
            $this->assertArrayHasKey('password', $error->errors());
        }
        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->assertSame($history, PasswordHistory::query()->pluck('password')->all());
        Event::assertNotDispatched(UserPasswordChanged::class);

        $status = $broker->reset([...$credentials, 'password' => 'FreshChoice#452'], $save);
        $this->assertSame(Password::PASSWORD_RESET, $status);
        $this->assertTrue(Hash::check('FreshChoice#452', $user->fresh()->password));
    }

    public function test_direct_and_admin_changes_enforce_policy_on_the_persisted_account(): void
    {
        $service = app(PasswordPolicyService::class);
        $user = $this->makeUser();
        $manager = $this->makeManager();
        $stale = $user->fresh();
        $service->changePassword($user, 'Another#1234');
        $service->saveSettings([...$service->defaults(), 'prevent_password_reuse' => true]);
        $service->changePassword($user, 'Recent#1234');
        $before = $user->fresh()->password;
        foreach (['', 'short', 'Recent#1234', 'Another#1234'] as $candidate) {
            foreach ([
                fn () => $service->changePassword($stale, $candidate),
                fn () => $service->resetPasswordByAdmin($stale, $manager, $candidate),
            ] as $operation) {
                try {
                    $operation();
                    $this->fail('The password should be rejected.');
                } catch (ValidationException $error) {
                    $this->assertArrayHasKey('password', $error->errors());
                }
                $this->assertSame($before, $user->fresh()->password);
            }
        }
        config(['filament-password-policy.table_names.histories' => 'missing_history_table']);
        $this->expectException(ValidationException::class);
        $service->changePassword($user, 'NewSecret#876');
    }

    public function test_vetoed_password_save_rolls_back_history_and_does_not_report_success(): void
    {
        $service = app(PasswordPolicyService::class);
        $service->saveSettings([...$service->defaults(), 'prevent_password_reuse' => true]);
        $user = $this->makeUser();
        $before = $user->password;
        $user::saving(static fn () => false);
        try {
            $service->changePassword($user, 'NewSecret#876');
            $this->fail('A vetoed save must not report success.');
        } catch (\RuntimeException $error) {
            $this->assertSame('The account update was rejected.', $error->getMessage());
        }
        $this->assertSame($before, $user->fresh()->password);
        $this->assertDatabaseCount('password_histories', 0);
    }

    public function test_expiration_never_predates_account_creation_for_config_only_policies(): void
    {
        config([
            'filament-password-policy.defaults.force_change_after_days' => true,
            'filament-password-policy.force_change.expiration_started_at' => now()->subYear()->toIso8601String(),
        ]);
        $service = app(PasswordPolicyService::class);
        $user = $this->makeUser();
        $this->assertFalse($service->isPasswordExpired($user));
        $user->forceFill(['created_at' => now()->subDays(100)])->save();
        $this->assertTrue($service->isPasswordExpired($user));
    }

    public function test_update_permission_cannot_grant_credential_actions_or_exceed_target_scope(): void
    {
        $service = app(PasswordPolicyService::class);
        $editor = $this->makeUser();
        $manager = $this->makeManager();
        $resetOnly = $this->makeUser(['permissions' => ['reset_user_password']]);
        $allowed = $this->makeUser();
        $other = $this->makeUser();
        Gate::define('update', fn ($actor, $record) => $record->is($allowed));

        foreach (['canResetUserPassword', 'canResetUserTwoFactor', 'canForceUserPasswordChange'] as $check) {
            $this->assertFalse($service->$check($editor, $allowed));
            $this->assertTrue($service->$check($manager, $allowed));
            $this->assertFalse($service->$check($manager, $other));
        }
        $this->assertTrue($service->canResetUserPassword($resetOnly, $allowed));
        $this->assertFalse($service->canResetUserTwoFactor($resetOnly, $allowed));
        $this->assertFalse($service->canForceUserPasswordChange($resetOnly, $allowed));
        $this->expectException(AuthorizationException::class);
        $service->resetPasswordByAdmin($manager, $editor, 'NewSecret#876');
    }

    public function test_config_only_upgrade_keeps_enrolled_challenges_until_explicitly_disabled(): void
    {
        $service = app(PasswordPolicyService::class);
        $legacy = [...$service->defaults(), 'mfa_enabled' => true, 'mfa_scope' => 'roles', 'mfa_roles' => ['finance']];
        unset($legacy['mfa_challenge_outside_scope']);
        config(['filament-password-policy.defaults' => $legacy]);
        $service->clearCache();

        $user = $this->makeUser(['role' => 'staff', 'has_email_authentication' => true]);
        $this->assertFalse($service->userMatchesMfaScope($user));
        $this->assertTrue($service->allowsMfaChallenge($user));

        config(['filament-password-policy.defaults.mfa_challenge_outside_scope' => false]);
        $service->clearCache();
        $this->assertFalse($service->allowsMfaChallenge($user));
    }

    public function test_existing_enabled_policy_keeps_challenges_and_a_stable_expiration_start_on_upgrade(): void
    {
        $service = app(PasswordPolicyService::class);
        $legacy = [...$service->defaults(), 'force_change_after_days' => true, 'mfa_enabled' => true,
            'mfa_scope' => 'roles', 'mfa_roles' => ['finance']];
        unset($legacy['mfa_challenge_outside_scope']);
        $this->travel(-80)->days();
        PasswordPolicySetting::create(['settings' => $legacy]);
        $this->travelBack();
        $service->clearCache();
        $user = $this->makeUser(['role' => 'staff', 'has_email_authentication' => true]);
        $user->forceFill(['created_at' => now()->subYear()])->save();
        $this->assertTrue($service->allowsMfaChallenge($user));
        $this->assertFalse($service->isPasswordExpired($user));
        $service->saveSettings($legacy);
        $this->travel(11)->days();
        $this->assertTrue($service->isPasswordExpired($user));
        $this->assertTrue($service->allowsMfaChallenge($user));
        $service->saveSettings([...$legacy, 'mfa_challenge_outside_scope' => false]);
        $this->assertFalse($service->allowsMfaChallenge($user));
    }

    public function test_enrolled_login_candidate_is_checked_against_roles_for_both_providers(): void
    {
        Notification::fake();
        $service = app(PasswordPolicyService::class);
        $service->saveSettings([...$service->defaults(), 'mfa_enabled' => true, 'mfa_required' => true,
            'mfa_scope' => 'roles', 'mfa_roles' => ['finance']]);
        $staff = $this->makeUser(['role' => 'staff', 'has_email_authentication' => true]);
        $finance = $this->makeUser(['role' => 'finance', 'has_email_authentication' => true]);
        $staff->saveAppAuthenticationSecret(AppAuthentication::make()->generateSecret());
        $finance->saveAppAuthenticationSecret(AppAuthentication::make()->generateSecret());

        $providers = $service->resolveActiveMfaProviders();
        $this->assertCount(2, $providers);
        foreach ($providers as $provider) {
            $this->assertFalse($provider->isEnabled($staff));
            $this->assertTrue($provider->isEnabled($finance));
        }

        $login = fn ($user) => Livewire::test(Login::class)
            ->fillForm(['email' => $user->email, 'password' => 'Current#1234'])
            ->call('authenticate')->assertHasNoFormErrors();
        $login($staff)->assertRedirect('/admin');
        $this->assertAuthenticatedAs($staff);
        auth()->logout();
        $this->flushSession();
        $login($finance)->assertNoRedirect()->assertSet('userUndertakingMultiFactorAuthentication', fn ($value) => filled($value));
        $this->assertGuest();

        $service->saveSettings([...$service->settings(), 'mfa_challenge_outside_scope' => true]);
        $this->flushSession();
        $login($staff)->assertNoRedirect()->assertSet('userUndertakingMultiFactorAuthentication', fn ($value) => filled($value));
        $this->assertGuest();
    }
}
