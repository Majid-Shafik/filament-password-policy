<?php

namespace MajidShafik\FilamentPasswordPolicy;

use Illuminate\Auth\Events\Login;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use MajidShafik\FilamentPasswordPolicy\Commands\InstallCommand;
use MajidShafik\FilamentPasswordPolicy\Http\Middleware\EnsurePasswordIsChanged;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordGenerator;
use MajidShafik\FilamentPasswordPolicy\Services\PasswordPolicyService;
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

        Event::listen(Login::class, function (): void {
            if ($this->app->bound('request')) {
                $request = request();

                if ($request->hasSession()) {
                    $key = (string) config('filament-password-policy.sessions.session_login_at_key', 'filament_password_policy.login_at');
                    $request->session()->put($key, (int) floor(microtime(true) * 1000));
                }
            }
        });
    }
}
