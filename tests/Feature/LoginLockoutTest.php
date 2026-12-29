<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Filament\Auth\Pages\Login as FilamentLogin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use MajidShafik\FilamentPasswordPolicy\Events\LoginLockedOut;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class LoginLockoutTest extends TestCase
{
    public function test_filament_login_warns_user_locks_out_after_max_attempts_blocks_even_valid_password_and_unlocks_after_duration(): void
    {
        Event::fake([LoginLockedOut::class]);

        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'lockout_on_failed_logins' => true,
            'max_failed_login_attempts' => 3,
            'login_lockout_minutes' => 10,
        ]));

        $user = $this->makeUser([
            'email' => 'locked@example.com',
            'password' => 'Correct#1234',
        ]);

        // Attempt 1 (wrong): remaining warning notification + normal failure validation
        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => 'locked@example.com',
                'password' => 'Wrong#1',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email'])
            ->assertNotified('Invalid password attempt');

        // Attempt 2 (wrong): 1 remaining
        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => 'locked@example.com',
                'password' => 'Wrong#2',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email'])
            ->assertNotified('Invalid password attempt');

        $this->assertFalse($service->isLoginLockedOut(['email' => 'locked@example.com'], 'web'));

        // Attempt 3 (wrong): triggers lockout + danger alert + validation error
        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => 'locked@example.com',
                'password' => 'Wrong#3',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email'])
            ->assertNotified('Login temporarily blocked');

        $this->assertTrue($service->isLoginLockedOut(['email' => 'locked@example.com'], 'web'));
        $this->assertGreaterThan(500, $service->getLoginLockoutRemainingSeconds(['email' => 'locked@example.com'], 'web'));

        Event::assertDispatched(LoginLockedOut::class, function (LoginLockedOut $event) use ($user): bool {
            return $event->user?->getAuthIdentifier() === $user->getAuthIdentifier()
                && $event->attempts === 3
                && $event->lockoutMinutes === 10;
        });

        // Attempt 4 with the CORRECT password while locked out: still blocked with lockout notification
        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => 'locked@example.com',
                'password' => 'Correct#1234',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email'])
            ->assertNotified('Login temporarily blocked');

        $this->assertGuest();

        // Advance time past the 10-minute lockout window
        $this->travel(11)->minutes();
        $this->assertFalse($service->isLoginLockedOut(['email' => 'locked@example.com'], 'web'));

        // Now valid password logs in cleanly
        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => 'locked@example.com',
                'password' => 'Correct#1234',
            ])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertRedirect('/admin');

        $this->assertAuthenticatedAs($user);
    }

    public function test_account_limit_above_five_survives_filaments_ip_window_and_supports_arabic_alerts(): void
    {
        app()->setLocale('ar');

        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'lockout_on_failed_logins' => true,
            'max_failed_login_attempts' => 6,
            'login_lockout_minutes' => 15,
        ]));

        $this->makeUser([
            'email' => 'arabic-lock@example.com',
            'password' => 'Secret#999',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            Livewire::test(FilamentLogin::class)
                ->fillForm([
                    'email' => 'arabic-lock@example.com',
                    'password' => 'Wrong#'.$i,
                ])
                ->call('authenticate')
                ->assertHasFormErrors(['email'])
                ->assertNotified('تنبيه محاولة دخول خاطئة');
        }

        $this->assertFalse($service->isLoginLockedOut(['email' => 'arabic-lock@example.com'], 'web'));

        // Filament throttles this IP even when the next submission targets another account.
        Livewire::test(FilamentLogin::class)
            ->fillForm(['email' => 'other@example.com', 'password' => 'Wrong#6'])
            ->call('authenticate')
            ->assertHasNoFormErrors()
            ->assertNotified(__('filament-panels::auth/pages/login.notifications.throttled.title'));

        $this->travel(61)->seconds();

        // The account counter survives the IP limit's expiry.
        Livewire::test(FilamentLogin::class)
            ->fillForm([
                'email' => 'arabic-lock@example.com',
                'password' => 'Wrong#6',
            ])
            ->call('authenticate')
            ->assertHasFormErrors(['email'])
            ->assertNotified('تم منع تسجيل الدخول مؤقتًا');

        $this->assertTrue($service->isLoginLockedOut(['email' => 'arabic-lock@example.com'], 'web'));
    }

    public function test_concurrent_failed_logins_read_the_latest_counter_after_acquiring_the_cache_lock(): void
    {
        Event::fake([LoginLockedOut::class]);
        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'lockout_on_failed_logins' => true,
            'max_failed_login_attempts' => 2,
        ]));

        $credentials = ['email' => 'concurrent@example.com'];
        $key = config('filament-password-policy.login_lockout.cache_prefix').hash('sha256', 'web|concurrent@example.com');
        $lock = Cache::lock($key.':lock', 10);
        $this->assertTrue($lock->get());

        // Finish the first request while the second waits for the same account lock.
        Sleep::fake();
        Sleep::whenFakingSleep(function () use ($key, $lock): void {
            Cache::put($key, ['attempts' => 1, 'locked_until' => null], 900);
            $lock->release();
        });

        try {
            $service->handleFailedLoginAttempt($credentials, guard: 'web');
            $this->fail('Expected the second failure to lock the account.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        } finally {
            Sleep::fake(false);
            $lock->release();
        }

        $this->assertTrue($service->isLoginLockedOut($credentials, 'web'));
        Event::assertDispatchedTimes(LoginLockedOut::class, 1);
    }

    public function test_standard_auth_attempt_lockout_resets_on_login_and_admin_password_reset_and_skips_when_disabled(): void
    {
        Log::spy();

        $service = app(PasswordPolicyService::class);
        $user = $this->makeUser([
            'email' => 'api-lock@example.com',
            'password' => 'ApiPass#123',
        ]);
        $manager = $this->makeManager();

        // Disabled by default -> repeated failures never lock out
        for ($i = 1; $i <= 6; $i++) {
            $this->assertFalse(Auth::attempt(['email' => 'api-lock@example.com', 'password' => 'Nope#'.$i]));
        }
        $this->assertFalse($service->isLoginLockedOut($user, 'web'));

        // Enable with max 2 attempts for 5 minutes
        $service->saveSettings(array_merge($service->defaults(), [
            'lockout_on_failed_logins' => true,
            'max_failed_login_attempts' => 2,
            'login_lockout_minutes' => 5,
        ]));

        // 1 wrong attempt, then valid login -> counter clears
        $this->assertFalse(Auth::attempt(['email' => 'api-lock@example.com', 'password' => 'WrongOnce']));
        $this->assertTrue(Auth::attempt(['email' => 'api-lock@example.com', 'password' => 'ApiPass#123']));
        Auth::logout();

        // 2 consecutive wrong attempts -> 2nd throws ValidationException with lockout message
        $this->assertFalse(Auth::attempt(['email' => 'api-lock@example.com', 'password' => 'Wrong1']));
        try {
            Auth::attempt(['email' => 'api-lock@example.com', 'password' => 'Wrong2']);
            $this->fail('Expected ValidationException on lockout.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }

        // Subsequent attempt even with right password throws ValidationException
        try {
            Auth::attempt(['email' => 'api-lock@example.com', 'password' => 'ApiPass#123']);
            $this->fail('Expected ValidationException while locked out.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('email', $e->errors());
        }

        // Admin reset clears lockout immediately
        $service->resetPasswordByAdmin($user, $manager, 'FreshAdmin#777');
        $this->assertFalse($service->isLoginLockedOut($user, 'web'));
        $this->assertTrue(Auth::attempt(['email' => 'api-lock@example.com', 'password' => 'FreshAdmin#777']));

        Log::shouldHaveReceived('info')
            ->withArgs(function (string $message, array $context): bool {
                return $message === 'PASSWORD_POLICY_EVENT'
                    && ($context['event'] ?? null) === 'login_locked_out'
                    && ! str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'Wrong2');
            })
            ->once();
    }
}
