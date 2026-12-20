<?php

namespace App\Jobs;

use App\Services\MutualFundSyncRunner;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Superseded by RunMutualFundSync. Kept so a job queued before an upgrade still runs: it starts (or
 * joins) a checkpointed sync.
 */
class DiscoverMutualFundSchemesChunk implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public function handle(MutualFundSyncRunner $runner): void
    {
        $runner->start();
    }
}
