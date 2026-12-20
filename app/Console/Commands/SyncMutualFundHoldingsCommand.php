<?php

namespace App\Console\Commands;

use App\Services\MutualFundSyncRunner;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('mutual-funds:sync-holdings')]
#[Description('Queue a download of the newest monthly mutual-fund holdings')]
class SyncMutualFundHoldingsCommand extends Command
{
    public function handle(MutualFundSyncRunner $runner): int
    {
        $run = $runner->start('schedule');
        if ($run === null) {
            $this->warn('No schemes are tracked yet.');

            return self::SUCCESS;
        }

        $this->info("Holdings sync #{$run->id} is queued.");

        return self::SUCCESS;
    }
}
