<?php

namespace App\Jobs;

use App\Services\MutualFundHoldingsSyncService;
use Illuminate\Bus\Batchable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One slice of scheme discovery: checks catalog schemes the trend database has never seen and adds
 * those that hold equity.
 */
class DiscoverMutualFundSchemesChunk implements ShouldQueue
{
    use Batchable;
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    /**
     * @param  list<array{scheme_code: int, scheme_name: string, amc: ?string}>  $entries
     */
    public function __construct(public array $entries) {}

    public function handle(MutualFundHoldingsSyncService $sync): void
    {
        // A chunk makes dozens of slow web calls; the CLI's default execution limit must not cut it short.
        set_time_limit(0);

        if ($this->batch()?->cancelled()) {
            return;
        }

        $sync->recordResult($sync->discoverSchemes($this->entries));
    }
}
