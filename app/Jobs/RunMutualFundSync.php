<?php

namespace App\Jobs;

use App\Services\MutualFundSyncRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** A short slice of a holdings sync. It queues the next slice itself. */
class RunMutualFundSync implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 3;

    public int $backoff = 60;

    public function __construct(public int $runId) {}

    public function handle(MutualFundSyncRunner $runner): void
    {
        set_time_limit(0);
        $runner->work($this->runId);
    }
}
