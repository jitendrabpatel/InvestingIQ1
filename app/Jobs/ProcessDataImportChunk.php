<?php

namespace App\Jobs;

use App\Models\DataImport;
use App\Services\Imports\DataImportProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/** One batch of an import. It queues the next batch itself. */
class ProcessDataImportChunk implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [10, 60];

    public function __construct(public int $importId, public int $expectedOffset, public string $phase) {}

    public function handle(DataImportProcessor $processor): void
    {
        $processor->processChunk($this->importId, $this->expectedOffset, $this->phase);
    }

    public function failed(?Throwable $exception): void
    {
        DataImport::query()->whereKey($this->importId)->where('status', $this->phase)->where('byte_offset', $this->expectedOffset)->first()
            ?->fail($exception?->getMessage() ?? 'The import failed.');
    }
}
