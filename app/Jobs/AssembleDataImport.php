<?php

namespace App\Jobs;

use App\Models\DataImport;
use App\Services\Imports\DataImportProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/** Joins the uploaded pieces into one file and checks its size. */
class AssembleDataImport implements ShouldQueue
{
    use Queueable;

    public int $timeout = 600;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(public int $importId) {}

    public function handle(DataImportProcessor $processor): void
    {
        set_time_limit(0);
        $import = DataImport::query()->findOrFail($this->importId);
        if ($import->status !== 'uploaded') {
            return;
        }

        $disk = Storage::disk('local');
        $path = $disk->path("{$import->directory()}/data.csv");
        $target = fopen($path, 'wb');
        if ($target === false) {
            throw new RuntimeException('Unable to create the import file.');
        }
        try {
            for ($index = 0; $index < $import->total_chunks; $index++) {
                $part = @fopen($disk->path("{$import->directory()}/parts/{$index}.part"), 'rb');
                if ($part === false) {
                    throw new RuntimeException("Upload piece {$index} is missing.");
                }
                $copied = stream_copy_to_stream($part, $target);
                fclose($part);
                if ($copied === false) {
                    throw new RuntimeException("Unable to add upload piece {$index}.");
                }
            }
        } finally {
            fclose($target);
        }

        clearstatcache(true, $path);
        if (filesize($path) !== $import->file_size) {
            throw new RuntimeException('The assembled file does not have the size of the original.');
        }

        $hash = hash_file('sha256', $path);
        $earlier = DataImport::query()->where('file_sha256', $hash)->whereKeyNot($import->id)->where('status', 'like', 'completed%')->latest('id')->first();

        $import->fill(['status' => 'validating', 'file_sha256' => $hash, 'byte_offset' => 0, 'started_at' => now()]);
        $import->note('Upload verified. Checking every row.'.($earlier ? " The same file was imported before (#{$earlier->id}); existing rows are updated, not duplicated." : ''));
        $disk->deleteDirectory("{$import->directory()}/parts");
        $processor->queueNext($import);
    }

    public function failed(?Throwable $exception): void
    {
        DataImport::query()->whereKey($this->importId)->where('status', 'uploaded')->first()
            ?->fail($exception?->getMessage() ?? 'The upload could not be assembled.');
    }
}
