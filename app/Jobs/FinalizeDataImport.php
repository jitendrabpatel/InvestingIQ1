<?php

namespace App\Jobs;

use App\Models\DataImport;
use App\Services\Imports\DatasetRegistry;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** Rebuilds derived data, then marks the import complete. */
class FinalizeDataImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 1800;

    public int $tries = 2;

    public int $backoff = 60;

    public function __construct(public int $importId) {}

    public function handle(): void
    {
        set_time_limit(0);
        $import = DataImport::query()->findOrFail($this->importId);
        if ($import->status !== 'finalizing') {
            return;
        }

        DatasetRegistry::get($import->dataset)->finalise($import);

        $import->fill(['status' => $import->failed_rows > 0 ? 'completed_with_errors' : 'completed', 'finished_at' => now(), 'error' => null]);
        $import->note("Completed: {$import->imported_rows} rows saved ({$import->updated_rows} already existed), {$import->failed_rows} rejected.");
        $import->deleteFiles();
    }

    public function failed(?Throwable $exception): void
    {
        DataImport::query()->whereKey($this->importId)->where('status', 'finalizing')->first()
            ?->fail($exception?->getMessage() ?? 'The imported data could not be prepared.');
    }
}
