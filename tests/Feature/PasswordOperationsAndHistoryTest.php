<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Livewire\Component;
use Livewire\Livewire;
use MajidShafik\FilamentPasswordPolicy\Actions\ForcePasswordChangeAction;
use MajidShafik\FilamentPasswordPolicy\Actions\ResetPasswordAction;
use MajidShafik\FilamentPasswordPolicy\Events\AdminPasswordReset;
use MajidShafik\FilamentPasswordPolicy\Events\ForcePasswordChangeEnabled;
use MajidShafik\FilamentPasswordPolicy\Events\PasswordSetOnUserCreated;
use MajidShafik\FilamentPasswordPolicy\Events\UserPasswordChanged;
use MajidShafik\FilamentPasswordPolicy\Models\PasswordHistory;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Tests\Fixtures\User;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class PasswordOperationsAndHistoryTest extends TestCase
{
    public function test_user_creation_handles_force_change_on_first_login_and_timestamp(): void
    {
        Event::fake([PasswordSetOnUserCreated::class]);

        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'force_change_on_first_login' => true,
            'record_password_changed_at' => true,
        ]));

        $manager = $this->makeManager();
        $created = $this->makeUser(['password' => 'CreatedPass#1']);
        $service->handleUserCreated($created, $manager, passwordWasProvided: true);

        $created->refresh();
        $this->assertTrue((bool) $created->must_change_password);
        $this->assertNotNull($created->password_changed_at);

        Event::assertDispatched(PasswordSetOnUserCreated::class, function (PasswordSetOnUserCreated $event) use ($created): bool {
            return $event->user->getAuthIdentifier() === $created->getAuthIdentifier()
                && $event->forceChangeApplied === true;
        });
    }

    public function test_password_history_prevents_reuse_prunes_excess_and_skips_when_disabled(): void
    {
        $service = app(PasswordPolicyService::class);
        $service->saveSettings(array_merge($service->defaults(), [
            'prevent_password_reuse' => true,
            'password_history_count' => 2,
            'record_password_changed_at' => true,
        ]));

        $user = $this->makeUser(['password' => 'HistOne#1', 'password_changed_at' => null]);

        // Change #1 -> HistTwo#2 (retains HistOne#1 and HistTwo#2)
        $service->changePassword($user, 'HistTwo#2');
        $user->refresh();
        $this->assertNotNull($user->password_changed_at);
        $this->assertSame(2, PasswordHistory::query()->where('user_id', $user->id)->count());
        $this->assertTrue($service->matchesHistory($user, 'HistOne#1'));
        $this->assertTrue($service->matchesHistory($user, 'HistTwo#2'));

        // Change #2 -> HistThree#3 (prunes HistOne#1, retains HistTwo#2 and HistThree#3)
        $service->changePassword($user, 'HistThree#3');
        $this->assertSame(2, PasswordHistory::query()->where('user_id', $user->id)->count());
        $this->assertFalse($service->matchesHistory($user, 'HistOne#1'));
        $this->assertTrue($service->matchesHistory($user, 'HistTwo#2'));
        $this->assertTrue($service->matchesHistory($user, 'HistThree#3'));

        // Disable history -> no new history rows created
        $service->saveSettings(array_merge($service->defaults(), [
            'prevent_password_reuse' => false,
            'record_password_changed_at' => false,
        ]));
        $user->forceFill(['password_changed_at' => null])->save();

        $service->changePassword($user, 'HistFour#4');
        $user->refresh();
        $this->assertNull($user->password_changed_at);
        $this->assertSame(2, PasswordHistory::query()->where('user_id', $user->id)->count());
    }

    public function test_forgot_password_broker_helper_applies_policy_and_updates_user(): void
    {
        Event::fake([UserPasswordChanged::class]);

        $user = $this->makeUser(['password' => 'OldBroker#1', 'must_change_password' => true]);

        app(PasswordPolicyService::class)->resetPasswordViaBroker($user, 'BrokerNew#2');

        $user->refresh();
        $this->assertTrue(Hash::check('BrokerNew#2', (string) $user->password));
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertNotNull($user->password_changed_at);

        Event::assertDispatched(UserPasswordChanged::class);
    }

    public function test_admin_reset_and_force_change_filament_actions_and_authorization(): void
    {
        Event::fake([AdminPasswordReset::class, ForcePasswordChangeEnabled::class]);

        $manager = $this->makeManager();
        $target = $this->makeUser(['password' => 'TargetOld#1']);
        $regular = $this->makeUser();

        app(PasswordPolicyService::class)->saveSettings(array_merge(
            app(PasswordPolicyService::class)->defaults(),
            ['require_strong_password' => true, 'force_change_after_admin_reset' => true],
        ), $manager);

        $host = new class extends Component implements HasActions, HasSchemas
        {
            use InteractsWithActions;
            use InteractsWithSchemas;

            public User $record;

            public function mount(User $record): void
            {
                $this->record = $record;
            }

            public function reset_password(): ResetPasswordAction
            {
                return ResetPasswordAction::make()->record($this->record);
            }

            public function force_password_change(): ForcePasswordChangeAction
            {
                return ForcePasswordChangeAction::make()->record($this->record);
            }

            public function render(): string
            {
                return '<div></div>';
            }
        };

        // ResetPasswordAction
        Livewire::actingAs($manager)
            ->test($host::class, ['record' => $target])
            ->callAction('reset_password', [
                'new_password' => 'AdminReset#99',
                'new_password_confirmation' => 'AdminReset#99',
            ])
            ->assertHasNoErrors()
            ->assertNotified();

        $target->refresh();
        $this->assertTrue(Hash::check('AdminReset#99', (string) $target->password));
        $this->assertTrue((bool) $target->must_change_password);
        Event::assertDispatched(AdminPasswordReset::class);

        // ForcePasswordChangeAction without modifying password
        $target->forceFill(['must_change_password' => false])->save();
        $hashBeforeForce = (string) $target->password;

        Livewire::actingAs($manager)
            ->test($host::class, ['record' => $target])
            ->callAction('force_password_change')
            ->assertNotified();

        $target->refresh();
        $this->assertTrue((bool) $target->must_change_password);
        $this->assertSame($hashBeforeForce, $target->password);
        Event::assertDispatched(ForcePasswordChangeEnabled::class);

        // Unauthorized regular user cannot reset password
        $this->expectException(AuthorizationException::class);
        app(PasswordPolicyService::class)->resetPasswordByAdmin($target, $regular, 'ValidPass#123');
    }

    public function test_logs_never_leak_plaintext_passwords_or_hashes(): void
    {
        Log::spy();

        $manager = $this->makeManager();
        $target = $this->makeUser(['password' => 'OldPlain#1']);
        $newPlain = 'SuperSecretPlain#987';

        app(PasswordPolicyService::class)->resetPasswordByAdmin($target, $manager, $newPlain);

        $target->refresh();
        $hash = (string) $target->password;

        Log::shouldHaveReceived('info')
            ->withArgs(function (string $message, array $context) use ($newPlain, $hash): bool {
                if ($message !== 'PASSWORD_POLICY_EVENT') {
                    return false;
                }

                $encoded = json_encode($context, JSON_THROW_ON_ERROR);

                return ! str_contains($encoded, $newPlain)
                    && ! str_contains($encoded, $hash)
                    && ($context['event'] ?? null) === 'admin_password_reset';
            })
            ->once();
    }

    public function test_operations_and_expiration_remain_safe_when_user_policy_columns_are_not_migrated_yet(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['must_change_password', 'password_changed_at']);
        });

        $service = app(PasswordPolicyService::class);
        $service->clearCache();

        $service->saveSettings(array_merge($service->defaults(), [
            'force_change_after_days' => true,
            'force_change_on_first_login' => true,
            'force_change_after_admin_reset' => true,
        ]));

        $user = User::create([
            'name' => 'NoCols User',
            'email' => 'nocols@example.com',
            'password' => 'BeforeCols#123',
        ]);
        $user->forceFill(['created_at' => now()->subDays(120)])->saveQuietly();
        $manager = $this->makeManager();

        $this->assertFalse($service->isPasswordExpired($user));
        $this->assertFalse($service->shouldForcePasswordChange($user));

        $service->handleUserCreated($user, $manager, passwordWasProvided: true);
        $service->changePassword($user, 'UpdatedNoCols#456');

        $user->refresh();
        $this->assertTrue(Hash::check('UpdatedNoCols#456', (string) $user->password));

        $service->resetPasswordByAdmin($user, $manager, 'AdminNoCols#789');
        $user->refresh();
        $this->assertTrue(Hash::check('AdminNoCols#789', (string) $user->password));
    }
}
