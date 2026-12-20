<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class DataImport extends Model
{
    /** Statuses in which the import is still working, or waiting for the rest of its upload. */
    public const ACTIVE = ['uploading', 'uploaded', 'validating', 'processing', 'finalizing'];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'headers' => 'array',
            'events' => 'array',
            'file_size' => 'integer',
            'file_last_modified' => 'integer',
            'chunk_bytes' => 'integer',
            'total_chunks' => 'integer',
            'uploaded_chunks' => 'integer',
            'byte_offset' => 'integer',
            'total_rows' => 'integer',
            'processed_rows' => 'integer',
            'imported_rows' => 'integer',
            'updated_rows' => 'integer',
            'duplicate_rows' => 'integer',
            'failed_rows' => 'integer',
            'retry_count' => 'integer',
            'period_from' => 'date',
            'period_to' => 'date',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'last_activity_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    public function directory(): string
    {
        return "data-imports/{$this->id}";
    }

    /** Saves the import with a line added to its own log, keeping the newest 100. */
    public function note(string $message): void
    {
        $events = $this->events ?? [];
        $events[] = ['at' => now()->toIso8601String(), 'message' => mb_substr($message, 0, 500)];
        $this->events = array_slice($events, -100);
        $this->last_activity_at = now();
        $this->save();
    }

    public function fail(string $message): void
    {
        $this->resume_status = $this->status;
        $this->status = 'failed';
        $this->error = mb_substr($message, 0, 2000);
        $this->finished_at = now();
        $this->note('Failed: '.$message);
    }

    public function deleteFiles(): void
    {
        Storage::disk('local')->deleteDirectory($this->directory());
    }
}
