<?php

namespace App\Jobs;

use App\Models\MfSyncRun;
use App\Services\MutualFundSyncRunner;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Rebuilds the trend views after the last scheme of a sync. */
class FinishMutualFundSync implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public int $runId) {}

    public function handle(MutualFundSyncRunner $runner): void
    {
        set_time_limit(0);
        $runner->finish($this->runId);
    }

    public function failed(?Throwable $exception): void
    {
        MfSyncRun::query()->whereKey($this->runId)->where('status', 'finalizing')->update([
            'status' => 'completed_with_errors',
            'error' => mb_substr('Holdings are saved, but rebuilding the trend views failed: '.$exception?->getMessage(), 0, 1000),
            'finished_at' => now(),
        ]);
    }
}
