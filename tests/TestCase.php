<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Livewire\LivewireServiceProvider;
use MajidShafik\FilamentPasswordPolicy\Facades\PasswordPolicy;
use MajidShafik\FilamentPasswordPolicy\FilamentPasswordPolicyServiceProvider;
use MajidShafik\FilamentPasswordPolicy\Tests\Fixtures\SecondaryPanelProvider;
use MajidShafik\FilamentPasswordPolicy\Tests\Fixtures\TestPanelProvider;
use MajidShafik\FilamentPasswordPolicy\Tests\Fixtures\User;
use Orchestra\Testbench\TestCase as Orchestra;

abstract class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->setUpDatabase();
        PasswordPolicy::clearCache();
        auth()->shouldUse('web');
    }

    protected function getPackageProviders($app): array
    {
        return [
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            LivewireServiceProvider::class,
            SupportServiceProvider::class,
            SchemasServiceProvider::class,
            FormsServiceProvider::class,
            TablesServiceProvider::class,
            InfolistsServiceProvider::class,
            NotificationsServiceProvider::class,
            ActionsServiceProvider::class,
            WidgetsServiceProvider::class,
            FilamentServiceProvider::class,
            FilamentPasswordPolicyServiceProvider::class,
            TestPanelProvider::class,
            SecondaryPanelProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        $app['config']->set('app.key', 'base64:2fl+Ktvkfl+Fuz4Qp/A75G2RTiWVA/ZoKZvp6fiiM10=');
        $app['config']->set('app.locale', 'en');
        $app['config']->set('app.fallback_locale', 'en');
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);

        $app['config']->set('auth.providers.users.model', User::class);
        $app['config']->set('auth.guards.staff', [
            'driver' => 'session',
            'provider' => 'users',
        ]);

        $app['config']->set('filament-password-policy.user_model', User::class);
    }

    protected function setUpDatabase(): void
    {
        if (! Schema::hasTable('users')) {
            Schema::create('users', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('email')->unique();
                $table->string('password');
                $table->boolean('is_external')->default(false);
                $table->json('permissions')->nullable();
                $table->string('role')->nullable();
                $table->rememberToken();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('password_reset_tokens')) {
            Schema::create('password_reset_tokens', function (Blueprint $table): void {
                $table->string('email')->primary();
                $table->string('token');
                $table->timestamp('created_at')->nullable();
            });
        }

        if (! Schema::hasTable('sessions')) {
            Schema::create('sessions', function (Blueprint $table): void {
                $table->string('id')->primary();
                $table->foreignId('user_id')->nullable()->index();
                $table->string('ip_address', 45)->nullable();
                $table->text('user_agent')->nullable();
                $table->longText('payload');
                $table->integer('last_activity')->index();
            });
        }

        foreach ([
            __DIR__.'/../database/migrations/create_password_policy_settings_table.php.stub',
            __DIR__.'/../database/migrations/add_password_policy_columns_to_users_table.php.stub',
            __DIR__.'/../database/migrations/add_filament_password_policy_two_factor_columns_to_users_table.php.stub',
            __DIR__.'/../database/migrations/create_password_histories_table.php.stub',
        ] as $stub) {
            $migration = include $stub;
            $migration->up();
        }
    }

    protected function makeManager(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Policy Manager',
            'email' => 'manager_'.uniqid().'@example.com',
            'password' => 'Manager#1234',
            'permissions' => [
                'manage_password_policy',
                'reset_user_password',
                'force_user_password_change',
                'reset_user_two_factor',
            ],
        ], $overrides));
    }

    protected function makeUser(array $overrides = []): User
    {
        return User::create(array_merge([
            'name' => 'Standard User',
            'email' => 'user_'.uniqid().'@example.com',
            'password' => 'Current#1234',
            'must_change_password' => false,
        ], $overrides));
    }
}
