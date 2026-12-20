<?php

namespace App\Http\Controllers;

use App\Models\DataImport;
use App\Services\Imports\DataImportProcessor;
use App\Services\Imports\DatasetRegistry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Admin > Data Imports: resumable CSV uploads in small pieces, processed by the queue.
 */
class DataImportController extends Controller
{
    public function __construct(private readonly DataImportProcessor $processor) {}

    public function index(): View
    {
        $datasets = [];
        foreach (DatasetRegistry::keys() as $key) {
            $dataset = DatasetRegistry::get($key);
            $datasets[$key] = ['label' => $dataset->label(), 'months' => $dataset->months()];
        }

        return view('admin.imports.index', ['datasets' => $datasets]);
    }

    public function list(): JsonResponse
    {
        // A job that has waited this long with none running means no cron or worker is there to take it.
        $queueStalled = DB::table('jobs')->whereNull('reserved_at')->where('available_at', '<', now()->subSeconds(90)->getTimestamp())->exists()
            && ! DB::table('jobs')->whereNotNull('reserved_at')->exists();

        return response()->json([
            'imports' => DataImport::query()->latest('id')->limit(15)->get()->map($this->payload(...)),
            'queue_stalled' => $queueStalled,
        ])->header('Cache-Control', 'private, no-store');
    }

    public function status(DataImport $import): JsonResponse
    {
        return response()->json($this->payload($import) + ['events' => $import->events ?? []])
            ->header('Cache-Control', 'private, no-store');
    }

    /** Starts an upload, or hands back the unfinished one for the same file so it can resume. */
    public function begin(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dataset' => ['required', Rule::in(DatasetRegistry::keys())],
            'filename' => ['required', 'string', 'max:255', 'regex:/\.csv$/i'],
            'file_size' => ['required', 'integer', 'min:1', 'max:'.config('imports.max_file_bytes')],
            'file_last_modified' => ['required', 'integer', 'min:0'],
        ]);

        if (config('queue.default') === 'sync') {
            return response()->json(['message' => 'Set QUEUE_CONNECTION=database before importing; a sync queue would time out.'], 503);
        }

        return Cache::lock('data-imports.begin', 10)->block(5, function () use ($validated, $request): JsonResponse {
            $filename = basename(str_replace('\\', '/', $validated['filename']));
            $active = DataImport::query()->whereIn('status', DataImport::ACTIVE)->latest('id')->first();
            if ($active !== null) {
                $sameFile = $active->status === 'uploading' && $active->dataset === $validated['dataset']
                    && $active->original_filename === $filename && $active->file_size === (int) $validated['file_size']
                    && $active->file_last_modified === (int) $validated['file_last_modified'];

                return $sameFile
                    ? response()->json($this->payload($active))
                    : response()->json(['message' => "Import #{$active->id} ({$active->original_filename}) is still in progress. Wait for it, resume it with the same file, or cancel it."], 409);
            }

            $free = @disk_free_space(storage_path('app'));
            if ($free !== false && $free < $validated['file_size'] * 2.5) {
                return response()->json(['message' => 'Not enough free disk space on the server for this file.'], 507);
            }

            $chunkBytes = self::chunkBytes();
            $import = DataImport::query()->create([
                'dataset' => $validated['dataset'],
                'original_filename' => $filename,
                'file_path' => '',
                'status' => 'uploading',
                'file_size' => (int) $validated['file_size'],
                'file_last_modified' => (int) $validated['file_last_modified'],
                'chunk_bytes' => $chunkBytes,
                'total_chunks' => (int) ceil($validated['file_size'] / $chunkBytes),
                'started_by' => $request->user()->id,
            ]);
            $import->file_path = "{$import->directory()}/data.csv";
            $import->note('Upload started by '.$request->user()->email.'.');

            return response()->json($this->payload($import->refresh()), 201);
        });
    }

    public function uploadChunk(Request $request, DataImport $import, int $index): JsonResponse
    {
        $validated = $request->validate([
            'chunk' => ['required', 'file', 'max:'.(int) ceil($import->chunk_bytes / 1024)],
            'sha256' => ['nullable', 'string', 'size:64'],
        ]);
        $chunk = $validated['chunk'];

        if ($index < 0 || $index >= $import->total_chunks
            || $chunk->getSize() !== min($import->chunk_bytes, $import->file_size - $index * $import->chunk_bytes)) {
            throw ValidationException::withMessages(['chunk' => 'This upload piece has the wrong number or size.']);
        }
        if (isset($validated['sha256']) && ! hash_equals(strtolower($validated['sha256']), hash_file('sha256', $chunk->getRealPath()))) {
            return response()->json(['message' => 'The piece arrived damaged.', 'retry' => true], 422);
        }

        $import = DB::transaction(function () use ($import, $index, $chunk): DataImport {
            $locked = DataImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();
            if ($index < $locked->uploaded_chunks) {
                return $locked;
            }
            if ($locked->status !== 'uploading' || $index !== $locked->uploaded_chunks) {
                throw ValidationException::withMessages(['chunk' => 'Upload pieces must arrive in order.']);
            }
            if ($chunk->storeAs("{$locked->directory()}/parts", "{$index}.part", 'local') === false) {
                throw new RuntimeException('Unable to store an upload piece.');
            }

            $locked->uploaded_chunks++;
            $locked->last_activity_at = now();
            if ($locked->uploaded_chunks === $locked->total_chunks) {
                $locked->status = 'uploaded';
            }
            $locked->save();
            $this->processor->queueNext($locked);

            return $locked;
        });

        return response()->json($this->payload($import), 202);
    }

    public function control(DataImport $import, string $action): JsonResponse
    {
        $message = DB::transaction(function () use ($import, $action): ?string {
            $locked = DataImport::query()->whereKey($import->id)->lockForUpdate()->firstOrFail();

            if ($action === 'pause' && in_array($locked->status, ['validating', 'processing'], true)) {
                $locked->resume_status = $locked->status;
                $locked->status = 'paused';
                $locked->note('Paused.');
            } elseif ($action === 'resume' && in_array($locked->status, ['paused', 'failed'], true) && $locked->resume_status !== null) {
                if (DataImport::query()->whereIn('status', DataImport::ACTIVE)->whereKeyNot($locked->id)->exists()) {
                    return 'Another import is running. Resume this one when it has finished.';
                }
                if ($locked->resume_status !== 'finalizing' && ! Storage::disk('local')->exists($locked->directory())) {
                    return 'The uploaded file has been cleaned up. Upload it again.';
                }
                $locked->fill(['status' => $locked->resume_status, 'error' => null, 'finished_at' => null, 'retry_count' => 0]);
                $locked->note('Resumed from the last checkpoint.');
                $this->processor->queueNext($locked);
            } elseif ($action === 'cancel' && ($locked->isActive() || in_array($locked->status, ['paused', 'failed'], true))) {
                $locked->fill(['status' => 'cancelled', 'resume_status' => null, 'finished_at' => now()]);
                $locked->note('Cancelled. Rows already written stay in the database.');
                $locked->deleteFiles();
            } else {
                return "That is not possible while the import is {$locked->status}.";
            }

            return null;
        });

        return $message === null
            ? response()->json($this->payload($import->refresh()))
            : response()->json(['message' => $message], 409);
    }

    public function errors(DataImport $import): StreamedResponse
    {
        abort_if($import->failed_rows === 0, 404);

        return response()->streamDownload(function () use ($import): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, [...($import->headers ?? []), 'error_row', 'error_reason'], ',', '"', '');
            DB::table('data_import_errors')->where('data_import_id', $import->id)->orderBy('id')->chunkById(1000, function ($errors) use ($output): void {
                foreach ($errors as $error) {
                    $cells = array_map(
                        static fn (mixed $cell): mixed => is_string($cell) && str_starts_with($cell, "'") ? $cell : DatasetRegistry::spreadsheetSafe($cell),
                        (array) json_decode($error->cells, true)
                    );
                    fputcsv($output, [...$cells, $error->row_number, $error->reason], ',', '"', '');
                }
            });
            fclose($output);
        }, "import-{$import->id}-errors.csv", ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    /** The configured piece size, lowered to what this PHP will accept. */
    public static function chunkBytes(): int
    {
        $bytes = static function (string $setting): int {
            $value = trim((string) ini_get($setting));
            $number = (int) $value;

            return $number <= 0 ? PHP_INT_MAX : $number * match (strtoupper(substr($value, -1))) {
                'G' => 1 << 30, 'M' => 1 << 20, 'K' => 1 << 10, default => 1,
            };
        };

        return max(65536, min((int) config('imports.chunk_bytes'), $bytes('upload_max_filesize'), $bytes('post_max_size') - 65536));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(DataImport $import): array
    {
        $rows = match (true) {
            str_starts_with($import->status, 'completed'), $import->status === 'finalizing' => 100,
            default => $import->file_size > 0 ? (int) floor(min(1, $import->byte_offset / $import->file_size) * 100) : 0,
        };

        return [
            'id' => $import->id,
            'dataset' => $import->dataset,
            'dataset_label' => DatasetRegistry::get($import->dataset)->label(),
            'filename' => $import->original_filename,
            'status' => $import->status,
            'phase' => in_array($import->status, ['paused', 'failed'], true) ? $import->resume_status : $import->status,
            'period' => $import->period_from === null ? null : $import->period_from->format('j M Y').' – '.$import->period_to->format('j M Y'),
            'file_size' => $import->file_size,
            'chunk_size' => $import->chunk_bytes,
            'uploaded_chunks' => $import->uploaded_chunks,
            'total_chunks' => $import->total_chunks,
            'upload_progress' => (int) floor($import->uploaded_chunks / max(1, $import->total_chunks) * 100),
            'row_progress' => $rows,
            'total_rows' => $import->total_rows,
            'processed_rows' => $import->processed_rows,
            'imported_rows' => $import->imported_rows,
            'updated_rows' => $import->updated_rows,
            'duplicate_rows' => $import->duplicate_rows,
            'failed_rows' => $import->failed_rows,
            'checkpoint' => $import->byte_offset,
            'started_at' => $import->created_at?->toIso8601String(),
            'elapsed_seconds' => (int) $import->created_at?->diffInSeconds($import->finished_at ?? now()),
            'last_activity' => $import->last_activity_at?->diffForHumans(),
            'resumable' => $import->resume_status !== null && in_array($import->status, ['paused', 'failed'], true),
            'error' => $import->error,
            'chunk_url' => route('admin.imports.chunk', ['import' => $import, 'index' => '__INDEX__']),
            'status_url' => route('admin.imports.status', $import),
            'control_url' => route('admin.imports.control', ['import' => $import, 'action' => '__ACTION__']),
            'errors_url' => $import->failed_rows > 0 ? route('admin.imports.errors', $import) : null,
        ];
    }
}
