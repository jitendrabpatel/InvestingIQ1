<?php

namespace App\Console\Commands;

use App\Jobs\FinishMutualFundSync;
use App\Jobs\RunMutualFundSync;
use App\Models\DataImport;
use App\Models\MfSyncRun;
use App\Services\Imports\DataImportProcessor;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Recovers imports and holdings syncs whose queued step was lost (the host stopped the process),
 * and removes temporary files nobody needs any more.
 */
#[Signature('imports:tick')]
#[Description('Restart stalled data imports and holdings syncs, and clean up temporary files')]
class ImportsTickCommand extends Command
{
    private const MAX_RESTARTS = 5;

    public function handle(DataImportProcessor $processor): int
    {
        $stale = now()->subSeconds(config('imports.stale_seconds'));
        // Finalising rebuilds every derived view in one step, which may run for half an hour.
        $staleFinalising = now()->subMinutes(35);

        DataImport::query()->whereIn('status', ['uploaded', 'validating', 'processing', 'finalizing'])
            ->where('last_activity_at', '<', $stale)
            ->get()
            ->each(function (DataImport $import) use ($processor, $staleFinalising): void {
                if ($import->status === 'finalizing' && $import->last_activity_at->gt($staleFinalising)) {
                    return;
                }
                if ($import->retry_count >= self::MAX_RESTARTS) {
                    $import->fail('The server stopped this import '.self::MAX_RESTARTS.' times. Resume it when the cause is fixed.');

                    return;
                }
                $import->retry_count++;
                $import->note('No progress for a while; queued the next step again.');
                $processor->queueNext($import);
            });

        MfSyncRun::query()->whereIn('status', MfSyncRun::ACTIVE)->where('heartbeat_at', '<', $stale)->get()
            ->each(function (MfSyncRun $run) use ($staleFinalising): void {
                if ($run->status === 'finalizing') {
                    if ($run->heartbeat_at->lt($staleFinalising)) {
                        $run->update(['heartbeat_at' => now()]);
                        FinishMutualFundSync::dispatch($run->id);
                    }

                    return;
                }
                $run->update(['heartbeat_at' => now()]);
                RunMutualFundSync::dispatch($run->id);
            });

        $this->cleanUp();

        return self::SUCCESS;
    }

    private function cleanUp(): void
    {
        DataImport::query()->where('status', 'uploading')
            ->where('last_activity_at', '<', now()->subHours(config('imports.upload_expiry_hours')))
            ->get()
            ->each(function (DataImport $import): void {
                $import->deleteFiles();
                $import->fill(['status' => 'cancelled', 'finished_at' => now()]);
                $import->note('The unfinished upload expired.');
            });

        DataImport::query()->whereIn('status', ['failed', 'paused'])
            ->where('last_activity_at', '<', now()->subDays(config('imports.failed_retention_days')))
            ->whereNotNull('resume_status')
            ->get()
            ->each(function (DataImport $import): void {
                $import->deleteFiles();
                $import->fill(['status' => 'cancelled', 'resume_status' => null, 'finished_at' => now()]);
                $import->note('Not resumed in time; the uploaded file was removed.');
            });

        $disk = Storage::disk('local');
        $expired = now()->subDays(config('imports.mf_sync.raw_retention_days'))->getTimestamp();
        foreach ($disk->allFiles('mf-sync/raw') as $file) {
            if ($disk->lastModified($file) < $expired) {
                $disk->delete($file);
            }
        }
    }
}
