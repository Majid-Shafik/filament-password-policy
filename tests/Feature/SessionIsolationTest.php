<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Tests\Fixtures\User;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class SessionIsolationTest extends TestCase
{
    public function test_revocation_is_limited_to_the_user_source_when_ids_overlap(): void
    {
        config(['session.driver' => 'database']);
        $web = $this->makeUser();
        $staff = $this->makeStaffWithId($web->id);
        DB::table('sessions')->insert([
            'id' => 'staff-device',
            'user_id' => $staff->id,
            'payload' => base64_encode(serialize([])),
            'last_activity' => time(),
        ]);

        $this->actingAs($staff, 'staff')
            ->withSession(['filament_password_policy.login_at' => 1])
            ->get('/staff')
            ->assertOk();

        app(PasswordPolicyService::class)->terminateSessions($web, guard: 'web');

        $this->assertDatabaseHas('sessions', ['id' => 'staff-device']);
        $this->get('/staff')->assertOk();
        $this->assertAuthenticatedAs($staff, 'staff');
        $this->actingAs($web, 'web')->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest('web');
        $this->get('/staff')->assertOk();
    }

    public function test_guard_login_does_not_refresh_another_guard_for_the_same_account(): void
    {
        $user = $this->makeUser();
        $this->get('/admin/login')->assertOk();
        Auth::guard('staff')->login($user);
        $this->get('/staff')->assertOk();

        app(PasswordPolicyService::class)->terminateSessions($user, guard: 'web');
        Auth::guard('web')->login($user);

        $this->get('/admin')->assertOk();
        $this->get('/staff')->assertRedirect('/staff/login');
        $this->assertGuest('staff');
        $this->assertNull(session(Auth::guard('staff')->getName()));
        $this->assertSame($user->id, session(Auth::guard('web')->getName()));
        Auth::forgetGuards();
        $this->get('/admin')->assertOk();
    }

    public function test_preserving_the_current_session_does_not_refresh_another_guard(): void
    {
        $user = $this->makeUser();
        $this->get('/admin/login')->assertOk();
        Auth::guard('web')->login($user);
        Auth::guard('staff')->login($user);
        $previousId = request()->session()->getId();

        app(PasswordPolicyService::class)->terminateSessions($user, true, request(), 'web');

        $this->assertNotSame($previousId, request()->session()->getId());
        $this->get('/admin')->assertOk();
        $this->get('/staff')->assertRedirect('/staff/login');
        $this->assertGuest('staff');
        $this->get('/admin')->assertOk();
    }

    public function test_preservation_requires_the_target_to_be_authenticated_on_the_requested_guard(): void
    {
        $actor = $this->makeUser();
        $target = $this->makeUser();
        $this->actingAs($actor)->get('/admin')->assertOk();
        $sessionId = request()->session()->getId();

        app(PasswordPolicyService::class)->terminateSessions($target, true, request(), 'web');

        $this->assertSame($sessionId, request()->session()->getId());
        $this->get('/admin')->assertOk();
        $this->actingAs($target)->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_same_table_and_id_on_another_connection_are_independent(): void
    {
        config(['database.connections.other' => config('database.connections.testing')]);
        $web = $this->makeUser();
        $other = (clone $web)->setConnection('other');

        app(PasswordPolicyService::class)->terminateSessions($web, guard: 'web');

        $this->actingAs($other, 'staff')->get('/staff')->assertOk();
        $this->actingAs($web, 'web')->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_legacy_watermark_is_honored_for_a_single_source_with_custom_keys(): void
    {
        config([
            'filament-password-policy.sessions.force_logout_cache_prefix' => 'test:logout:',
            'filament-password-policy.sessions.session_login_at_key' => 'test.login_at',
        ]);
        $user = $this->makeUser();
        Cache::put('test:logout:'.$user->id, 2000);

        $this->actingAs($user, 'staff')->withSession(['test.login_at' => 1000])
            ->get('/staff')->assertRedirect('/staff/login');
        $this->actingAs($user, 'web')->withSession(['test.login_at' => 3000])
            ->get('/admin')->assertOk();
    }

    public function test_ambiguous_legacy_watermark_requires_a_fresh_login_only_for_legacy_sessions(): void
    {
        $web = $this->makeUser();
        $staff = $this->makeStaffWithId($web->id);
        Cache::put('filament_password_policy:force_logout_at:'.$web->id, 2000);

        $this->actingAs($staff, 'staff')->withSession(['filament_password_policy.login_at' => 3000])
            ->get('/staff')->assertRedirect('/staff/login');

        Auth::guard('staff')->login($staff);
        $this->get('/staff')->assertOk();
    }

    public function test_admin_reset_does_not_preserve_the_target_session_when_only_ids_match(): void
    {
        $manager = $this->makeManager();
        $staff = $this->makeStaffWithId($manager->id);
        $this->actingAs($manager, 'web')->get('/admin')->assertOk();
        $sessionId = request()->session()->getId();

        app(PasswordPolicyService::class)->resetPasswordByAdmin($staff, $manager, 'Replacement#123', request(), 'web');

        $this->assertSame($sessionId, request()->session()->getId());
        $this->get('/admin')->assertOk();
        $this->actingAs($staff->fresh(), 'staff')->get('/staff')->assertRedirect('/staff/login');
    }

    private function makeStaffWithId(int $id): User
    {
        DB::statement('CREATE TABLE staff_members AS SELECT * FROM users WHERE 0');
        config([
            'auth.providers.staff_only' => ['driver' => 'eloquent', 'model' => StaffUser::class],
            'auth.guards.staff.provider' => 'staff_only',
        ]);
        $staff = new StaffUser;
        $staff->forceFill([
            'id' => $id,
            'email' => 'staff@example.test',
            'name' => 'Staff',
            'password' => 'FixtureOnly#123',
            'must_change_password' => false,
        ])->save();

        return $staff->fresh();
    }
}

class StaffUser extends User
{
    protected $table = 'staff_members';
}
