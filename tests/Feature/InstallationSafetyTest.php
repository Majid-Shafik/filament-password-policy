<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use MajidShafik\FilamentPasswordPolicy\Commands\InstallCommand;
use MajidShafik\FilamentPasswordPolicy\Tests\Fixtures\User;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

class InstallationSafetyTest extends TestCase
{
    public function test_rollback_and_reinstall_preserve_existing_schema_and_data(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config([
            'filament-password-policy.user_model' => LegacyAccount::class,
            'filament-password-policy.table_names.histories' => 'legacy_histories',
            'filament-password-policy.table_names.settings' => 'legacy_settings',
        ]);

        foreach (['legacy_histories', 'legacy_settings'] as $name) {
            Schema::create($name, function (Blueprint $table): void {
                $table->id();
                $table->string('marker');
            });
            DB::table($name)->insert(['marker' => 'existing']);
        }

        Schema::create('legacy_accounts', function (Blueprint $table): void {
            $table->id();
            $table->boolean('must_change_password');
            $table->timestamp('password_changed_at')->nullable();
            $table->text('app_authentication_secret');
            $table->text('app_authentication_recovery_codes');
            $table->boolean('has_email_authentication');
        });
        DB::table('legacy_accounts')->insert([
            'must_change_password' => true,
            'password_changed_at' => now(),
            'app_authentication_secret' => 'fixture',
            'app_authentication_recovery_codes' => '[]',
            'has_email_authentication' => true,
        ]);
        $before = DB::table('legacy_accounts')->first();
        $files = glob(__DIR__.'/../../database/migrations/*.php.stub');
        $this->assertCount(4, $files);
        foreach (['up', 'down', 'up'] as $direction) {
            foreach ($direction === 'down' ? array_reverse($files) : $files as $file) {
                (require $file)->$direction();
            }
            $this->assertEquals($before, DB::table('legacy_accounts')->first());
            foreach (['legacy_histories', 'legacy_settings'] as $name) {
                $this->assertSame('existing', DB::table($name)->value('marker'));
            }
        }
    }

    public function test_partial_schema_is_completed_once_and_preserved_on_rollback(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        config(['filament-password-policy.user_model' => LegacyAccount::class]);
        Schema::create('legacy_accounts', function (Blueprint $table): void {
            $table->id();
            $table->text('app_authentication_secret');
        });
        DB::table('legacy_accounts')->insert(['app_authentication_secret' => 'fixture']);
        $migration = require __DIR__.'/../../database/migrations/add_filament_password_policy_two_factor_columns_to_users_table.php.stub';
        $migration->up();
        $migration->down();
        $this->assertTrue(Schema::hasColumn('legacy_accounts', 'has_email_authentication'));
        $migration->up();
        $this->assertSame('fixture', DB::table('legacy_accounts')->value('app_authentication_secret'));
    }

    public function test_install_stops_at_first_nonzero_exit_code(): void
    {
        foreach ([1, 2, 3] as $failAt) {
            $command = new class extends InstallCommand
            {
                public int $failAt;

                public int $count = 0;

                public function call($command, array $arguments = []): int
                {
                    return ++$this->count === $this->failAt ? 7 : 0;
                }
            };
            $command->setLaravel(app());
            $command->failAt = $failAt;
            $output = new BufferedOutput;
            $exit = $command->run(new ArrayInput(['--migrate' => true]), $output);
            $this->assertSame(7, $exit);
            $this->assertSame($failAt, $command->count);
            $message = $output->fetch();
            $this->assertStringContainsString('Installation failed', $message);
            $this->assertStringNotContainsString('installed successfully', $message);
        }
    }
}

class LegacyAccount extends User
{
    protected $table = 'legacy_accounts';
}
