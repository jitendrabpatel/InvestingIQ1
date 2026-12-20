<?php

namespace App\Services;

use App\Exceptions\PortfolioSourceException;
use App\Jobs\FinishMutualFundSync;
use App\Jobs\RunMutualFundSync;
use App\Models\MfSyncItem;
use App\Models\MfSyncRun;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Works through a monthly holdings sync one scheme at a time, in short queued jobs. Every scheme is
 * a row in mf_sync_items, which is the checkpoint: a stopped run carries on where it was, one scheme
 * failing does not affect the others, and the failed ones can be retried on their own.
 */
class MutualFundSyncRunner
{
    public function __construct(private readonly MutualFundHoldingsSyncService $sync) {}

    /**
     * Starts a run, or returns the one already going. Null when no scheme is tracked yet.
     */
    public function start(string $trigger = 'manual', ?int $userId = null): ?MfSyncRun
    {
        return Cache::lock('mf-sync.start', 30)->block(10, function () use ($trigger, $userId): ?MfSyncRun {
            $active = $this->activeRun();
            if ($active !== null) {
                return $active;
            }

            $schemes = $this->sync->trackedSchemes();
            if ($schemes->isEmpty()) {
                return null;
            }

            $run = DB::transaction(function () use ($schemes, $trigger, $userId): MfSyncRun {
                $run = MfSyncRun::query()->create([
                    'status' => 'discovering',
                    'trigger' => $trigger,
                    'started_by' => $userId,
                    'heartbeat_at' => now(),
                ]);
                $this->addItems($run, $schemes->all(), discovery: false);

                return $run;
            });
            RunMutualFundSync::dispatch($run->id);

            return $run;
        });
    }

    public function activeRun(): ?MfSyncRun
    {
        return MfSyncRun::query()->whereIn('status', MfSyncRun::ACTIVE)->latest('id')->first();
    }

    /**
     * Handles schemes until the time for one job is used up, then queues the next job.
     */
    public function work(int $runId): void
    {
        $lock = Cache::lock("mf-sync.run.{$runId}", 150);
        if (! $lock->get()) {
            return;
        }

        $delay = 0;
        try {
            $run = MfSyncRun::query()->find($runId);
            if ($run === null || ! in_array($run->status, ['discovering', 'running'], true)) {
                return;
            }

            if ($run->status === 'discovering') {
                $this->addItems($run, $this->sync->undiscoveredSchemes(), discovery: true);
                MfSyncRun::query()->whereKey($run->id)->where('status', 'discovering')->update(['status' => 'running']);
            }

            $deadline = now()->addSeconds(config('imports.mf_sync.job_seconds'));
            while (now()->lt($deadline)) {
                // Cancelling takes effect between two schemes.
                if (MfSyncRun::query()->whereKey($run->id)->value('status') !== 'running') {
                    return;
                }
                $item = $this->nextItem($run);
                if ($item === null) {
                    break;
                }
                $this->process($item);
                $run->update(['heartbeat_at' => now()]);
                Sleep::for(config('imports.mf_sync.request_delay_ms'))->milliseconds();
            }

            if (! $run->items()->where('status', 'pending')->exists()) {
                if (MfSyncRun::query()->whereKey($run->id)->where('status', 'running')->update(['status' => 'finalizing', 'heartbeat_at' => now()])) {
                    FinishMutualFundSync::dispatch($run->id);
                }

                return;
            }

            if ($this->nextItem($run) === null) {
                // Only schemes waiting for their retry time are left.
                $delay = config('imports.mf_sync.backoff_seconds');
            }
        } finally {
            $lock->release();
        }

        RunMutualFundSync::dispatch($runId)->delay($delay);
    }

    public function finish(int $runId): void
    {
        $run = MfSyncRun::query()->find($runId);
        if ($run === null || $run->status !== 'finalizing') {
            return;
        }

        $rebuilt = $this->sync->rebuild();
        $failed = $run->items()->where('status', 'failed')->count();
        $run->update([
            'status' => $rebuilt && $failed === 0 ? 'completed' : 'completed_with_errors',
            'error' => $rebuilt ? null : 'Holdings are saved, but rebuilding the trend views failed; see the log.',
            'finished_at' => now(),
        ]);
    }

    /**
     * Puts only the failed schemes of a finished run back in the queue.
     */
    public function retryFailed(MfSyncRun $run): bool
    {
        if ($this->activeRun() !== null || ! $run->items()->where('status', 'failed')->exists()) {
            return false;
        }

        $run->items()->where('status', 'failed')->update(['status' => 'pending', 'attempts' => 0, 'available_at' => null, 'error' => null]);
        $run->update(['status' => 'running', 'finished_at' => null, 'error' => null, 'heartbeat_at' => now()]);
        RunMutualFundSync::dispatch($run->id);

        return true;
    }

    public function cancel(MfSyncRun $run): void
    {
        if ($run->isActive()) {
            $run->update(['status' => 'cancelled', 'finished_at' => now()]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(MfSyncRun $run): array
    {
        $counts = $run->items()
            // ROWS is a reserved word in MySQL and MariaDB.
            ->selectRaw('status, is_discovery, COUNT(*) AS schemes, SUM('.DB::getQueryGrammar()->wrap('rows').') AS holding_rows')
            ->groupBy('status', 'is_discovery')
            ->toBase()
            ->get();
        $count = static fn (callable $filter): int => (int) $counts->filter($filter)->sum('schemes');
        $total = $count(static fn (): bool => true);
        $pending = $count(static fn (object $row): bool => $row->status === 'pending');

        return [
            'run_id' => $run->id,
            'state' => match ($run->status) {
                'discovering', 'running' => 'running',
                'finalizing' => 'finishing',
                default => 'done',
            },
            'status' => $run->status,
            'progress' => $total > 0 ? (int) floor(($total - $pending) / $total * 100) : 0,
            'total' => $total,
            'pending' => $pending,
            'summary' => [
                'synced' => $count(static fn (object $row): bool => $row->status === 'done' && ! $row->is_discovery),
                'discovered' => $count(static fn (object $row): bool => $row->status === 'done' && (bool) $row->is_discovery),
                'skipped' => $count(static fn (object $row): bool => $row->status === 'skipped'),
                'failed' => $count(static fn (object $row): bool => $row->status === 'failed'),
                'rows' => (int) $counts->sum('holding_rows'),
                'rebuild_failed' => $run->error !== null,
            ],
            'error' => $run->error,
            'failures' => $run->items()->where('status', 'failed')->orderBy('scheme_name')->limit(100)
                ->get(['scheme_code', 'scheme_name', 'attempts', 'error'])->toArray(),
        ];
    }

    /**
     * @param  array<int, array{scheme_code: int, scheme_name: string, category?: string, amc: ?string}>  $schemes
     */
    private function addItems(MfSyncRun $run, array $schemes, bool $discovery): void
    {
        $now = now();
        foreach (array_chunk($schemes, 500) as $chunk) {
            MfSyncItem::query()->insertOrIgnore(array_map(static fn (array $scheme): array => [
                'mf_sync_run_id' => $run->id,
                'scheme_code' => $scheme['scheme_code'],
                'scheme_name' => $scheme['scheme_name'],
                'category' => $scheme['category'] ?? null,
                'amc' => $scheme['amc'],
                'is_discovery' => $discovery,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk));
        }
    }

    private function nextItem(MfSyncRun $run): ?MfSyncItem
    {
        return MfSyncItem::query()
            ->where('mf_sync_run_id', $run->id)
            ->where('status', 'pending')
            ->where(fn ($query) => $query->whereNull('available_at')->orWhere('available_at', '<=', now()))
            ->orderBy('attempts')
            ->orderBy('id')
            ->first();
    }

    private function process(MfSyncItem $item): void
    {
        $maxAttempts = config('imports.mf_sync.max_attempts');
        if ($item->attempts >= $maxAttempts) {
            $item->update(['status' => 'failed', 'error' => 'The worker stopped every time it reached this scheme.']);

            return;
        }

        // Counted before the work, so a scheme that kills the worker cannot do so for ever.
        $item->update(['attempts' => $item->attempts + 1]);
        $started = microtime(true);
        $rawPath = 'mf-sync/raw/'.now()->format('Y-m')."/{$item->scheme_code}.json.gz";

        try {
            $payload = $this->savedPayload($item, $rawPath);
            if ($payload === null) {
                $payload = $this->sync->fetchPortfolio($item->scheme_code);
                Storage::disk('local')->put($rawPath, (string) gzencode((string) json_encode($payload)));
            }

            $scheme = [
                'scheme_code' => $item->scheme_code,
                'scheme_name' => $item->scheme_name,
                'category' => (string) $item->category,
                'amc' => $item->amc,
            ];
            $rows = $item->is_discovery
                ? $this->sync->discoverScheme($scheme, $payload)
                : $this->sync->storePortfolio($scheme, $payload);

            $item->update([
                'status' => $rows > 0 ? 'done' : 'skipped',
                'rows' => $rows,
                'month_label' => mb_substr((string) ($payload['month_name'][0] ?? ''), 0, 20) ?: null,
                'error' => null,
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);
        } catch (Throwable $exception) {
            $permanent = ($exception instanceof PortfolioSourceException && $exception->permanent)
                || $exception instanceof \InvalidArgumentException;
            $final = $permanent || $item->attempts >= $maxAttempts;

            $item->update([
                'status' => $final ? 'failed' : 'pending',
                'available_at' => $final ? null : now()->addSeconds(config('imports.mf_sync.backoff_seconds') * 2 ** ($item->attempts - 1)),
                'error' => mb_substr($exception->getMessage(), 0, 500),
                'duration_ms' => (int) ((microtime(true) - $started) * 1000),
            ]);
            Log::warning('Mutual-fund scheme sync failed', [
                'run' => $item->mf_sync_run_id,
                'scheme_code' => $item->scheme_code,
                'attempt' => $item->attempts,
                'final' => $final,
                'reason' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * A retry re-reads the answer saved by an earlier attempt that failed while storing it.
     *
     * @return array<string, mixed>|null
     */
    private function savedPayload(MfSyncItem $item, string $path): ?array
    {
        $disk = Storage::disk('local');
        if ($item->attempts < 2 || ! $disk->exists($path) || $disk->lastModified($path) < now()->subDay()->getTimestamp()) {
            return null;
        }
        $payload = json_decode((string) @gzdecode((string) $disk->get($path)), true);

        return is_array($payload) ? $payload : null;
    }
}
