<?php

namespace App\Console\Commands;

use App\Services\Brokers\AngelHistory;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('angel:history')]
#[Description('Process pending private Angel One price downloads and daily updates')]
class SyncAngelHistory extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(AngelHistory $history): int
    {
        if (! $history->enabled()) {
            $this->warn('Angel One downloads require the production environment and the history migration.');

            return self::FAILURE;
        }
        $this->info('Processed '.$history->process().' price history windows.');

        return self::SUCCESS;
    }
}
