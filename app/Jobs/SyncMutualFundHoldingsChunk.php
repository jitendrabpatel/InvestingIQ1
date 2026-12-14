<?php

namespace App\Jobs;

use App\Services\MutualFundHoldingsSyncService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One slice of the monthly holdings sync: downloads the latest portfolio of a few dozen schemes.
 */
class SyncMutualFundHoldingsChunk implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /**
     * @param  list<int>  $schemeCodes
     */
    public function __construct(public array $schemeCodes) {}

    public function handle(MutualFundHoldingsSyncService $sync): void
    {
        // A chunk makes dozens of slow web calls; the CLI's default execution limit must not cut it short.
        set_time_limit(0);

        if ($this->batch()?->cancelled()) {
            return;
        }

        $sync->recordResult($sync->syncSchemes($this->schemeCodes));
    }
}
