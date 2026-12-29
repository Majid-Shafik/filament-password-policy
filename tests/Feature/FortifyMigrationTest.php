<?php

namespace MajidShafik\FilamentPasswordPolicy\Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use MajidShafik\FilamentPasswordPolicy\Tests\TestCase;

class FortifyMigrationTest extends TestCase
{
    private const FORTIFY_FILE = '2025_11_03_165707_add_two_factor_columns_to_users_table.php';

    private string $databaseDirectory;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        // The publisher chooses its destination at boot, so the old file must already exist.
        $this->databaseDirectory = sys_get_temp_dir().'/filament-policy-'.bin2hex(random_bytes(12));
        $app->useDatabasePath($this->databaseDirectory);
        File::ensureDirectoryExists(database_path('migrations'));
        File::put(database_path('migrations/'.self::FORTIFY_FILE), '<?php // Existing Fortify migration');
    }

    protected function setUpDatabase(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->text('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
        });
    }

    protected function tearDown(): void
    {
        try {
            File::deleteDirectory($this->databaseDirectory);
        } finally {
            parent::tearDown();
        }
    }

    public function test_publishing_and_running_the_migration_preserves_fortify_and_existing_policy_data(): void
    {
        $fortify = database_path('migrations/'.self::FORTIFY_FILE);
        $existing = [
            'two_factor_secret' => 'fixture-secret',
            'two_factor_recovery_codes' => 'fixture-codes',
            'two_factor_confirmed_at' => '2026-01-01 12:00:00',
        ];
        DB::table('users')->insert($existing);

        foreach ([false, true] as $force) {
            $this->assertSame(0, Artisan::call('vendor:publish', [
                '--tag' => 'filament-password-policy-migrations',
                '--force' => $force,
            ]));
            $this->assertSame('<?php // Existing Fortify migration', File::get($fortify));
            $files = File::glob(database_path('migrations/*_add_filament_password_policy_two_factor_columns_to_users_table.php'));
            $this->assertCount(1, $files);
            $this->assertSame(0, Artisan::call('migrate', ['--path' => $files[0], '--realpath' => true]));
            $this->assertTrue(Schema::hasColumns('users', [
                'app_authentication_secret', 'app_authentication_recovery_codes', 'has_email_authentication',
            ]));
            $this->assertDatabaseHas('users', $existing);
            if (! $force) {
                DB::table('users')->update(['app_authentication_secret' => 'policy-fixture']);
            }
        }

        $this->assertDatabaseHas('users', ['app_authentication_secret' => 'policy-fixture']);
        $this->assertDatabaseCount('migrations', 1);
    }
}
