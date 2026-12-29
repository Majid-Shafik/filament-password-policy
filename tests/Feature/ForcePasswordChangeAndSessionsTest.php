<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use MajidShafik\FilamentPasswordPolicy\Http\Middleware\EnsurePasswordIsChanged;
use MajidShafik\FilamentPasswordPolicy\Pages\ForcePasswordChangePage;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class ForcePasswordChangeAndSessionsTest extends TestCase
{
    public function test_forced_password_change_redirects_blocks_direct_routes_livewire_and_api_and_unlocks_on_save(): void
    {
        $user = $this->makeUser([
            'password' => 'TempPass#123',
            'must_change_password' => true,
        ]);

        // 1. Direct panel access redirects to ForcePasswordChangePage
        $this->actingAs($user)
            ->get('/admin')
            ->assertRedirect('/admin/force-password-change');

        // 2. ForcePasswordChangePage itself loads cleanly without redirect loops
        $this->actingAs($user)
            ->get('/admin/force-password-change')
            ->assertOk();

        // 3. JSON/API request blocked with 403
        $this->actingAs($user)
            ->getJson('/admin')
            ->assertStatus(403)
            ->assertJson(['must_change_password' => true]);

        // 4. Unauthorized Livewire update blocked with 403
        $this->actingAs($user, 'web');
        $livewireRequest = Request::create('/livewire/update', 'POST', [
            'components' => [
                [
                    'snapshot' => json_encode([
                        'memo' => ['name' => 'some.other.component'],
                    ], JSON_THROW_ON_ERROR),
                ],
            ],
        ]);
        $livewireRequest->headers->set('X-Livewire', 'true');

        $livewireResponse = app(EnsurePasswordIsChanged::class)->handle(
            $livewireRequest,
            static fn () => response('ok', 200),
        );
        $this->assertSame(403, $livewireResponse->getStatusCode());

        // 5. Logout remains allowed
        $this->actingAs($user)
            ->post('/admin/logout')
            ->assertRedirect();

        // 6. Completing ForcePasswordChangePage validates current password, confirmation, updates password & clears flag
        Livewire::actingAs($user)
            ->test(ForcePasswordChangePage::class)
            ->fillForm([
                'current_password' => 'WrongCurrent#1',
                'password' => 'BrandNew#456',
                'password_confirmation' => 'BrandNew#456',
            ])
            ->call('save')
            ->assertHasFormErrors(['current_password']);

        Livewire::actingAs($user)
            ->test(ForcePasswordChangePage::class)
            ->fillForm([
                'current_password' => 'TempPass#123',
                'password' => 'BrandNew#456',
                'password_confirmation' => 'Mismatch#999',
            ])
            ->call('save')
            ->assertHasFormErrors(['password']);

        Livewire::actingAs($user)
            ->test(ForcePasswordChangePage::class)
            ->fillForm([
                'current_password' => 'TempPass#123',
                'password' => 'BrandNew#456',
                'password_confirmation' => 'BrandNew#456',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin');

        $user->refresh();
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertTrue(Hash::check('BrandNew#456', (string) $user->password));

        $this->actingAs($user)
            ->withSession(['filament_password_policy.login_at' => (int) floor(microtime(true) * 1000) + 1000])
            ->get('/admin')
            ->assertOk();
    }

    public function test_session_termination_invalidates_other_sessions_and_supports_database_driver(): void
    {
        config(['session.driver' => 'database']);

        $user = $this->makeUser(['password' => 'SessionOld#1']);
        $manager = $this->makeManager();

        DB::table('sessions')->insert([
            'id' => 'other-device-session',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.5',
            'user_agent' => 'OtherDevice',
            'payload' => base64_encode(serialize([])),
            'last_activity' => time(),
        ]);

        $oldLoginAt = (int) floor(microtime(true) * 1000) - 60_000;

        $this->actingAs($user)
            ->withSession(['filament_password_policy.login_at' => $oldLoginAt])
            ->get('/admin')
            ->assertOk();

        $result = app(PasswordPolicyService::class)->changePassword($user, 'SessionNew#2', request());

        $this->assertTrue($result['sessions']['supported']);
        $this->assertTrue($result['sessions']['terminated']);
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session']);

        // Stale session is terminated by middleware watermark check
        $this->actingAs($user)
            ->withSession(['filament_password_policy.login_at' => $oldLoginAt])
            ->get('/admin')
            ->assertRedirect('/admin/login');

        // Admin reset terminates target user's sessions
        DB::table('sessions')->insert([
            'id' => 'target-session-2',
            'user_id' => $user->id,
            'ip_address' => '10.0.0.6',
            'user_agent' => 'TargetBrowser',
            'payload' => base64_encode(serialize([])),
            'last_activity' => time(),
        ]);

        app(PasswordPolicyService::class)->resetPasswordByAdmin($user, $manager, 'SessionAdmin#3');
        $this->assertDatabaseMissing('sessions', ['id' => 'target-session-2']);
    }

    public function test_multi_panel_and_custom_guard_enforce_forced_change_and_external_sso_users_are_exempt(): void
    {
        $staffUser = $this->makeUser(['must_change_password' => true]);

        // Secondary panel ('staff') uses 'staff' guard
        $this->actingAs($staffUser, 'staff')
            ->get('/staff')
            ->assertRedirect('/staff/force-password-change');

        $this->actingAs($staffUser, 'staff')
            ->get('/staff/force-password-change')
            ->assertOk();

        // External SSO user via trait is exempt
        $this->flushSession();
        auth()->shouldUse('web');
        $externalUser = $this->makeUser(['is_external' => true, 'must_change_password' => true]);

        $this->actingAs($externalUser, 'web')
            ->get('/admin')
            ->assertOk();

        // External user cannot be manually forced
        $manager = $this->makeManager();
        $this->expectException(ValidationException::class);
        app(PasswordPolicyService::class)->forcePasswordChange($externalUser, $manager);
    }

    public function test_periodic_password_expiration_forces_change_after_configured_days_and_unlocks_after_update(): void
    {
        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'force_change_after_days' => true,
            'record_password_changed_at' => false,
        ]));

        $this->assertSame(90, $service->get('password_expiration_days'));

        $freshUser = $this->makeUser([
            'password' => 'FreshPass#123',
            'password_changed_at' => now()->subDays(89),
        ]);

        $this->assertFalse($service->isPasswordExpired($freshUser));
        $this->actingAs($freshUser)
            ->get('/admin')
            ->assertOk();

        $this->flushSession();

        $expiredUser = $this->makeUser([
            'password' => 'ExpiredPass#123',
            'password_changed_at' => now()->subDays(90),
        ]);

        $this->assertTrue($service->isPasswordExpired($expiredUser));
        $this->actingAs($expiredUser)
            ->get('/admin')
            ->assertRedirect('/admin/force-password-change');

        Livewire::actingAs($expiredUser)
            ->test(ForcePasswordChangePage::class)
            ->fillForm([
                'current_password' => 'ExpiredPass#123',
                'password' => 'RenewedPass#456',
                'password_confirmation' => 'RenewedPass#456',
            ])
            ->call('save')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin');

        $expiredUser->refresh();
        $this->assertNotNull($expiredUser->password_changed_at);
        $this->assertFalse($service->isPasswordExpired($expiredUser));

        $this->flushSession();

        $this->actingAs($expiredUser, 'web')
            ->withSession(['filament_password_policy.login_at' => (int) floor(microtime(true) * 1000) + 1000])
            ->get('/admin')
            ->assertOk();

        // Accounts without a change date get a full period from policy activation.
        $legacyUser = $this->makeUser(['password_changed_at' => null]);
        $legacyUser->forceFill(['created_at' => now()->subDays(95)])->saveQuietly();
        $this->assertFalse($service->shouldForcePasswordChange($legacyUser));
        $this->travel(89)->days();
        $service->saveSettings(array_merge($service->settings(), [
            'min_length' => 9,
            'expiration_started_at' => now()->toIso8601String(),
        ]));
        $this->assertFalse($service->isPasswordExpired($legacyUser));
        $this->travel(1)->days();
        $this->assertTrue($service->isPasswordExpired($legacyUser));
        $this->travelBack();

        // External SSO user remains exempt
        $externalExpired = $this->makeUser([
            'is_external' => true,
            'password_changed_at' => now()->subDays(120),
        ]);
        $this->assertFalse($service->isPasswordExpired($externalExpired));
        $this->assertFalse($service->shouldForcePasswordChange($externalExpired));
    }

    public function test_subdirectory_deployment_does_not_cause_redirect_loop_on_force_password_change_page(): void
    {
        config(['app.url' => 'https://esmp.sfd-yemen.org/esmp-test/public']);
        app('url')->forceRootUrl('https://esmp.sfd-yemen.org/esmp-test/public');

        $user = $this->makeUser([
            'password' => 'TempPass#123',
            'must_change_password' => true,
        ]);

        $this->actingAs($user, 'web');

        // Subdirectory request where Laravel's $request->path() is 'admin/force-password-change'
        // while parse_url($forceUrl, PHP_URL_PATH) is 'esmp-test/public/admin/force-password-change'
        $subdirRequest = Request::create(
            'https://esmp.sfd-yemen.org/esmp-test/public/admin/force-password-change',
            'GET',
            [],
            [],
            [],
            [
                'SCRIPT_NAME' => '/esmp-test/public/index.php',
                'SCRIPT_FILENAME' => '/var/www/esmp-test/public/index.php',
                'PHP_SELF' => '/esmp-test/public/index.php',
            ],
        );

        $response = app(EnsurePasswordIsChanged::class)->handle(
            $subdirRequest,
            static fn () => response('force-change-page-ok', 200),
        );

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('force-change-page-ok', $response->getContent());

        // Other panel pages under subdirectory still redirect once to the subdirectory force-change URL
        $adminRequest = Request::create(
            'https://esmp.sfd-yemen.org/esmp-test/public/admin',
            'GET',
            [],
            [],
            [],
            [
                'SCRIPT_NAME' => '/esmp-test/public/index.php',
                'SCRIPT_FILENAME' => '/var/www/esmp-test/public/index.php',
                'PHP_SELF' => '/esmp-test/public/index.php',
            ],
        );

        $redirectResponse = app(EnsurePasswordIsChanged::class)->handle(
            $adminRequest,
            static fn () => response('dashboard', 200),
        );

        $this->assertSame(302, $redirectResponse->getStatusCode());
        $this->assertStringEndsWith('/esmp-test/public/admin/force-password-change', (string) $redirectResponse->headers->get('Location'));
    }
}
