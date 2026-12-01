<?php

declare(strict_types=1);

namespace Laravel\Boost\Console;

use Illuminate\Console\Command;
use Symfony\Component\Console\Attribute\AsCommand;

#[AsCommand('boost:update', 'Update the Laravel Boost guidelines to the latest guidance')]
class UpdateCommand extends Command
{
    protected $name = 'boost:update';

    protected $description = 'Update the Laravel Boost guidelines to the latest guidance';

    public function handle(): void
    {
        $this->callSilently(InstallCommand::class, [
            '--no-interaction' => true,
            '--ignore-mcp' => true,
        ]);

        if (property_exists($this, 'components') && $this->components !== null) {
            $this->components->info('Boost guidelines updated successfully.');
        } else {
            $this->info('Boost guidelines updated successfully.');
        }
    }
}
