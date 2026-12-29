<?php

namespace MajidShafik\FilamentPasswordPolicy;

use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use MajidShafik\FilamentPasswordPolicy\Commands\InstallCommand;
use MajidShafik\FilamentPasswordPolicy\Http\Middleware\EnsurePasswordIsChanged;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordGenerator;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
use MajidShafik\FilamentPasswordPolicy\Services\SessionWatermark;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class FilamentPasswordPolicyServiceProvider extends PackageServiceProvider
{
    public static string $name = 'filament-password-policy';

    public function configurePackage(Package $package): void
    {
        $package
            ->name(static::$name)
            ->hasConfigFile()
            ->hasViews()
            ->hasTranslations()
            ->hasMigrations([
                'create_password_policy_settings_table',
                'add_password_policy_columns_to_users_table',
                'add_filament_password_policy_two_factor_columns_to_users_table',
                'create_password_histories_table',
            ])
            ->hasCommand(InstallCommand::class);
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(PasswordGenerator::class);
        $this->app->singleton(PasswordPolicyService::class);
    }

    public function packageBooted(): void
    {
        if ($this->app->bound(Router::class)) {
            $this->app->make(Router::class)->aliasMiddleware('password.policy', EnsurePasswordIsChanged::class);
        }

        Event::listen(Attempting::class, function (Attempting $event): void {
            app(PasswordPolicyService::class)->ensureLoginNotLockedOut(
                $event->credentials,
                $event->guard ?: null,
            );
        });

        Event::listen(Failed::class, function (Failed $event): void {
            app(PasswordPolicyService::class)->handleFailedLoginAttempt(
                $event->credentials,
                $event->user,
                $event->guard ?: null,
            );
        });

        Event::listen(Login::class, function (Login $event): void {
            app(PasswordPolicyService::class)->clearLoginLockout(
                $event->user,
                $event->guard ?: null,
            );

            if ($this->app->bound('request')) {
                $request = request();

                if ($request->hasSession()) {
                    SessionWatermark::recordLogin($request->session(), $event->user, $event->guard);
                }
            }
        });
    }
}
