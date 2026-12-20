<?php

namespace App\Services\Imports;

use App\Exceptions\InvalidImportRowException;
use App\Jobs\AssembleDataImport;
use App\Jobs\FinalizeDataImport;
use App\Jobs\ProcessDataImportChunk;
use App\Models\DataImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Reads an uploaded CSV a batch at a time. The first pass ("validating") only checks every row and
 * counts them; the second ("processing") writes. Each batch is one transaction that also moves the
 * byte offset, so a job that dies or runs twice can neither skip nor double a batch.
 */
class DataImportProcessor
{
    public function processChunk(int $importId, int $expectedOffset, string $phase): void
    {
        DB::transaction(function () use ($importId, $expectedOffset, $phase): void {
            $import = DataImport::query()->whereKey($importId)->lockForUpdate()->firstOrFail();
            if ($import->status !== $phase || $import->byte_offset !== $expectedOffset) {
                return;
            }

            $dataset = DatasetRegistry::get($import->dataset);
            $stream = Storage::disk('local')->readStream("{$import->directory()}/data.csv");
            if (! is_resource($stream)) {
                throw new RuntimeException('The uploaded CSV file is no longer available.');
            }

            try {
                $headers = $import->headers;
                if ($expectedOffset === 0) {
                    $headers = $this->readHeaders($stream, $dataset);
                    if ($headers === null) {
                        $import->fail("This file is not a {$dataset->label()} CSV: it needs the columns ".implode(', ', $dataset->required()).'. Use a file from "Download CSV" on the Data Imports page; table exports from other pages cannot be imported.');
                        // The same file would fail again, so there is nothing to retry.
                        $import->update(['resume_status' => null]);

                        return;
                    }
                } elseif (fseek($stream, $expectedOffset) !== 0) {
                    throw new RuntimeException('Unable to return to the last checkpoint.');
                }

                $records = [];
                $errors = [];
                $read = $duplicates = $invalid = 0;
                $rowNumber = $import->processed_rows + 1;
                $from = $import->period_from?->toDateString();
                $to = $import->period_to?->toDateString();
                $eof = false;

                while ($read < config('imports.batch_rows')) {
                    $cells = fgetcsv($stream, null, ',', '"', '');
                    if ($cells === false) {
                        $eof = true;
                        break;
                    }
                    $rowNumber++;
                    if ($cells === [null]) {
                        continue;
                    }
                    $read++;

                    try {
                        $record = $dataset->normalise($this->decode($headers, $cells));
                    } catch (InvalidImportRowException $exception) {
                        $invalid++;
                        $errors[] = [
                            'data_import_id' => $import->id,
                            'row_number' => $rowNumber,
                            'reason' => mb_substr($exception->getMessage(), 0, 500),
                            'cells' => json_encode($cells, JSON_INVALID_UTF8_SUBSTITUTE),
                        ];

                        continue;
                    }

                    $date = $record[$dataset->dateColumn()];
                    $from = $from === null ? $date : min($from, $date);
                    $to = $to === null ? $date : max($to, $date);
                    $key = $dataset->key($record);
                    if (isset($records[$key])) {
                        $duplicates++;
                        $record = $dataset->merge($records[$key], $record);
                    }
                    $records[$key] = $record;
                }

                $offset = ftell($stream);
            } finally {
                fclose($stream);
            }

            $import->fill(['headers' => $headers, 'byte_offset' => $offset, 'period_from' => $from, 'period_to' => $to, 'last_activity_at' => now()]);
            $import->processed_rows += $read;

            if ($phase === 'validating') {
                $this->finishValidationBatch($import, $errors, $invalid, $eof);

                return;
            }

            $records = array_values($records);
            if ($records !== []) {
                $existing = $dataset->write($records);
                $import->imported_rows += count($records);
                $import->updated_rows += $existing;
            }
            $import->duplicate_rows += $duplicates;

            if ($eof) {
                $import->status = 'finalizing';
                $import->note('All rows written. Rebuilding derived data.');
            } else {
                $import->save();
            }
            $this->queueNext($import);
        });
    }

    /** Queues whatever the import needs next. Safe to call again after a crash. */
    public function queueNext(DataImport $import): void
    {
        $job = match ($import->status) {
            'uploaded' => new AssembleDataImport($import->id),
            'validating', 'processing' => new ProcessDataImportChunk($import->id, $import->byte_offset, $import->status),
            'finalizing' => new FinalizeDataImport($import->id),
            default => null,
        };

        if ($job !== null) {
            dispatch($job)->afterCommit();
        }
    }

    /**
     * @param  list<array<string, mixed>>  $errors
     */
    private function finishValidationBatch(DataImport $import, array $errors, int $invalid, bool $eof): void
    {
        $room = config('imports.max_stored_errors') - $import->failed_rows;
        if ($errors !== [] && $room > 0) {
            DB::table('data_import_errors')->insertOrIgnore(array_slice($errors, 0, $room));
        }
        $import->failed_rows += $invalid;

        if (! $eof) {
            $import->save();
            $this->queueNext($import);

            return;
        }

        $total = $import->processed_rows;
        if ($total === 0 || $import->failed_rows > $total * config('imports.max_error_ratio')) {
            $import->total_rows = $total;
            $import->fail($total === 0
                ? 'The file has no data rows.'
                : "{$import->failed_rows} of {$total} rows cannot be read, so nothing was imported. Download the error report.");
            // A file that fails its check fails again, so there is nothing to resume.
            $import->update(['resume_status' => null]);

            return;
        }

        $import->fill(['status' => 'processing', 'total_rows' => $total, 'processed_rows' => 0, 'byte_offset' => 0]);
        $import->note("Checked {$total} rows; {$import->failed_rows} cannot be used. Writing to the database.");
        $this->queueNext($import);
    }

    /**
     * @param  resource  $stream
     * @return list<string>|null null when the header does not fit the dataset
     */
    private function readHeaders($stream, ImportDataset $dataset): ?array
    {
        $row = fgetcsv($stream, null, ',', '"', '');
        if ($row === false) {
            return null;
        }
        $headers = array_map(static fn (?string $header): string => mb_strtolower(trim(ltrim((string) $header, "\xEF\xBB\xBF"))), $row);

        return count(array_unique($headers)) === count($headers) && array_diff($dataset->required(), $headers) === [] ? $headers : null;
    }

    /**
     * @param  list<string>  $headers
     * @param  list<?string>  $cells
     * @return array<string, ?string>
     */
    private function decode(array $headers, array $cells): array
    {
        if (count($cells) !== count($headers)) {
            throw new InvalidImportRowException('The row has '.count($cells).' columns instead of '.count($headers).'.');
        }
        foreach ($cells as $cell) {
            if ($cell !== null && ! mb_check_encoding($cell, 'UTF-8')) {
                throw new InvalidImportRowException('The row is not valid UTF-8 text.');
            }
        }

        $row = array_combine($headers, $cells);
        if (($row['recovery_format_version'] ?? null) === '1') {
            // Undo DatasetRegistry::spreadsheetSafe().
            $row = array_map(static fn (?string $value): ?string => $value !== null && preg_match("/^'['=+\\-@\\t\\r\\n]/", $value) === 1 ? substr($value, 1) : $value, $row);
        }

        return $row;
    }
}
