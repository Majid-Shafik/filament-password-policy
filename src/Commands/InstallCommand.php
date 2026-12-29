<?php

namespace MajidShafik\FilamentPasswordPolicy\Commands;

use Illuminate\Console\Command;

class InstallCommand extends Command
{
    protected $signature = 'password-policy:install
        {--force : Overwrite existing configuration file}
        {--migrate : Run database migrations after publishing}';

    protected $description = 'Publish Filament Password Policy configuration and migrations safely.';

    public function handle(): int
    {
        $this->info('Installing Filament Password Policy...');

        $configParams = ['--tag' => 'filament-password-policy-config'];
        if ($this->option('force')) {
            $configParams['--force'] = true;
        }

        $steps = [
            ['vendor:publish', $configParams],
            ['vendor:publish', ['--tag' => 'filament-password-policy-migrations']],
        ];

        if ($this->option('migrate')) {
            $steps[] = ['migrate', []];
        }

        foreach ($steps as [$command, $arguments]) {
            $status = $this->call($command, $arguments);
            if ($status !== self::SUCCESS) {
                $this->error('Installation failed at '.($arguments['--tag'] ?? $command).'.');

                return $status;
            }
        }

        if (! $this->option('migrate')) {
            $this->comment('Migrations published. Review them and run `php artisan migrate` when ready.');
        }

        $this->newLine();
        $this->info('Filament Password Policy installed successfully.');
        $this->line('Next step: Register `PasswordPolicyPlugin::make()` in your Filament PanelProvider.');

        return self::SUCCESS;
    }
}
