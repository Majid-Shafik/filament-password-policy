<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordPolicySetting;
use MajidShafik\FilamentPasswordPolicy\Pages\PasswordPolicySettingsPage;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class PasswordPolicySettingsTest extends TestCase
{
    public function test_default_settings_match_all_configured_values(): void
    {
        $service = app(PasswordPolicyService::class);

        $this->assertSame([
            'min_length' => 8,
            'require_strong_password' => false,
            'show_generate_button' => true,
            'generated_password_length' => 20,
            'force_change_on_first_login' => false,
            'force_change_after_admin_reset' => false,
            'force_change_after_days' => false,
            'password_expiration_days' => 90,
            'require_current_password' => true,
            'require_password_confirmation' => true,
            'prevent_current_password_reuse' => true,
            'record_password_changed_at' => true,
            'logout_other_sessions_on_change' => true,
            'prevent_password_reuse' => false,
            'password_history_count' => 5,
            'show_strength_indicator' => true,
            'allow_reveal_password' => true,
            'allow_copy_generated_password' => true,
            'log_password_events' => true,
            'lockout_on_failed_logins' => false,
            'max_failed_login_attempts' => 5,
            'login_lockout_minutes' => 15,
            'mfa_enabled' => false,
            'mfa_scope' => 'all',
            'mfa_roles' => [],
            'mfa_challenge_outside_scope' => false,
            'mfa_required' => false,
            'mfa_allow_app' => true,
            'mfa_allow_email' => true,
            'mfa_app_recoverable' => true,
        ], $service->settings());
    }

    public function test_settings_page_saves_updates_cache_prevents_invalid_generation_length_and_resets_defaults(): void
    {
        $manager = $this->makeManager();

        Livewire::actingAs($manager)
            ->test(PasswordPolicySettingsPage::class)
            ->fillForm([
                'min_length' => 12,
                'require_strong_password' => true,
                'show_generate_button' => true,
                'generated_password_length' => 24,
                'force_change_on_first_login' => true,
                'force_change_after_admin_reset' => true,
                'force_change_after_days' => true,
                'password_expiration_days' => 45,
                'require_current_password' => false,
                'require_password_confirmation' => false,
                'prevent_current_password_reuse' => false,
                'record_password_changed_at' => false,
                'logout_other_sessions_on_change' => false,
                'prevent_password_reuse' => true,
                'password_history_count' => 3,
                'show_strength_indicator' => false,
                'allow_reveal_password' => false,
                'allow_copy_generated_password' => false,
                'log_password_events' => false,
                'lockout_on_failed_logins' => true,
                'max_failed_login_attempts' => 3,
                'login_lockout_minutes' => 20,
                'mfa_enabled' => true,
                'mfa_scope' => 'roles',
                'mfa_roles' => ['finance', 'super_admin'],
                'mfa_challenge_outside_scope' => true,
                'mfa_required' => true,
                'mfa_allow_app' => true,
                'mfa_allow_email' => false,
                'mfa_app_recoverable' => false,
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertNotified();

        $resolved = app(PasswordPolicyService::class)->settings();
        $this->assertSame(12, $resolved['min_length']);
        $this->assertTrue($resolved['require_strong_password']);
        $this->assertSame(24, $resolved['generated_password_length']);
        $this->assertTrue($resolved['force_change_after_days']);
        $this->assertSame(45, $resolved['password_expiration_days']);
        $this->assertTrue($resolved['prevent_password_reuse']);
        $this->assertSame(3, $resolved['password_history_count']);
        $this->assertTrue($resolved['lockout_on_failed_logins']);
        $this->assertSame(3, $resolved['max_failed_login_attempts']);
        $this->assertSame(20, $resolved['login_lockout_minutes']);
        $this->assertTrue($resolved['mfa_enabled']);
        $this->assertSame('roles', $resolved['mfa_scope']);
        $this->assertSame(['finance', 'super_admin'], $resolved['mfa_roles']);
        $this->assertTrue($resolved['mfa_challenge_outside_scope']);
        $this->assertTrue($resolved['mfa_required']);
        $this->assertTrue($resolved['mfa_allow_app']);
        $this->assertFalse($resolved['mfa_allow_email']);
        $this->assertFalse($resolved['mfa_app_recoverable']);

        // Reject generated_password_length < min_length
        Livewire::actingAs($manager)
            ->test(PasswordPolicySettingsPage::class)
            ->fillForm([
                'min_length' => 14,
                'generated_password_length' => 10,
            ])
            ->call('save')
            ->assertHasFormErrors(['generated_password_length']);

        // Reset defaults
        Livewire::actingAs($manager)
            ->test(PasswordPolicySettingsPage::class)
            ->call('resetPasswordPolicyDefaults')
            ->assertNotified();

        $this->assertSame(
            app(PasswordPolicyService::class)->defaults(),
            app(PasswordPolicyService::class)->settings(),
        );
        $this->assertNotNull(PasswordPolicySetting::query()->first());
    }

    public function test_settings_page_is_protected_by_permission_and_does_not_force_existing_users(): void
    {
        $regular = $this->makeUser();
        $manager = $this->makeManager();

        $this->actingAs($regular)
            ->get('/admin/password-policy')
            ->assertForbidden();

        $this->flushSession();

        $this->actingAs($manager)
            ->get('/admin/password-policy')
            ->assertOk();

        // Changing policy settings does NOT retroactively force existing users
        app(PasswordPolicyService::class)->saveSettings(array_merge(
            app(PasswordPolicyService::class)->defaults(),
            ['force_change_on_first_login' => true, 'force_change_after_admin_reset' => true],
        ), $manager);

        $regular->refresh();
        $this->assertFalse((bool) $regular->must_change_password);
    }

    public function test_install_command_is_safe_and_idempotent(): void
    {
        $configTarget = config_path('filament-password-policy.php');
        if (File::exists($configTarget)) {
            File::delete($configTarget);
        }

        try {
            $exit1 = Artisan::call('password-policy:install');
            $exit2 = Artisan::call('password-policy:install');

            $this->assertSame(0, $exit1);
            $this->assertSame(0, $exit2);
            $this->assertFileExists($configTarget);
        } finally {
            if (File::exists($configTarget)) {
                File::delete($configTarget);
            }
            foreach (File::glob(database_path('migrations/*password*')) as $published) {
                File::delete($published);
            }
        }
    }
}
