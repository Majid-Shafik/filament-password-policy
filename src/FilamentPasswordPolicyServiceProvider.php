<?php

namespace MajidShafik\FilamentPasswordPolicy;

use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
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

        $this->registerTwoFactorGuideRoutes();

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

    protected function registerTwoFactorGuideRoutes(): void
    {
        if ($this->app->routesAreCached()) {
            return;
        }

        Route::middleware('web')->group(function (): void {
            Route::get('/password-policy/2fa-guide', function () {
                $htmlPath = __DIR__.'/../resources/guides/2fa/index.html';
                abort_unless(is_file($htmlPath), 404);

                $html = (string) file_get_contents($htmlPath);
                $imagesBase = rtrim(route('filament-password-policy.two-factor-guide.image', ['file' => '__FILE__']), '/');
                $imagesBase = str_replace('__FILE__', '', $imagesBase);
                $html = (string) preg_replace_callback(
                    '/src="images\/([^"]+)"/',
                    static fn (array $matches): string => 'src="'.$imagesBase.rawurlencode(rawurldecode($matches[1])).'"',
                    $html,
                );

                return response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']);
            })->name('filament-password-policy.two-factor-guide');

            Route::get('/password-policy/2fa-guide/images/{file}', function (string $file) {
                $decoded = rawurldecode($file);

                if (
                    $decoded === ''
                    || str_contains($decoded, '..')
                    || str_contains($decoded, '/')
                    || str_contains($decoded, '\\')
                    || str_contains($decoded, "\0")
                ) {
                    abort(404);
                }

                $imagesDir = realpath(__DIR__.'/../resources/guides/2fa/images');
                abort_unless(is_string($imagesDir), 404);

                $path = realpath($imagesDir.DIRECTORY_SEPARATOR.$decoded);
                abort_unless(
                    is_string($path)
                    && is_file($path)
                    && str_starts_with($path, $imagesDir.DIRECTORY_SEPARATOR),
                    404,
                );

                $mime = str_ends_with(strtolower($decoded), '.png') ? 'image/png' : 'image/jpeg';

                return response()->file($path, ['Content-Type' => $mime]);
            })->where('file', '[^/]+')->name('filament-password-policy.two-factor-guide.image');
        });
    }
}
