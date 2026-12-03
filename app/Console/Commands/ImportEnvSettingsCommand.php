<?php

namespace App\Console\Commands;

use App\Services\Settings\SystemSettings;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('settings:import-env {--group= : Only this group, e.g. mail}')]
#[Description('Copy the settings this server has in .env into the settings tables (values already saved there are kept)')]
class ImportEnvSettingsCommand extends Command
{
    public function handle(SystemSettings $settings): int
    {
        $group = $this->option('group') ?: null;
        if ($group !== null && ! array_key_exists($group, $settings->groups())) {
            $this->error("Unknown group [{$group}]. Groups: ".implode(', ', array_keys($settings->groups())));

            return self::FAILURE;
        }

        $copied = $settings->importFromEnv(null, $group);
        $this->info("Copied {$copied} values from .env into the settings tables.");

        return self::SUCCESS;
    }
}
