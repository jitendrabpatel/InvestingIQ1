<?php

namespace App\Services\Brokers;

use App\Models\AppSetting;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AngelDownloadManager
{
    private const MODE = 'angel_history_mode';

    private const TOKEN = 'angel_history_scheduler_digest';

    private const SAMPLES = 'angel-history:speed';

    private const ACTIVE_WINDOW = 'angel-history:active-window';

    private const EXTERNAL = 'angel-history:external';

    public function mode(): string
    {
        return AppSetting::get(self::MODE, 'scheduled');
    }

    public function allows(string $source): bool
    {
        $mode = $this->mode();

        return $mode === 'running' || ($mode === 'scheduled' && $source === 'cli');
    }

    public function start(): void
    {
        if ($this->mode() !== 'running') {
            Cache::forget(self::SAMPLES);
            DB::table(AngelHistory::TABLE)->where('status', 'failed')
                ->where(function (Builder $query): void {
                    $query->where('retries', '<', 3)
                        ->orWhere('error', 'like', 'Angel One login failed%')
                        ->orWhere('error', 'like', 'Market data access refused%');
                })->update(['status' => 'pending', 'error' => null, 'retry_at' => null, 'updated_at' => now()]);
            AppSetting::set(self::MODE, 'running');
        }
    }

    public function stop(bool $blocked = false): void
    {
        AppSetting::set(self::MODE, $blocked ? 'blocked' : 'stopped');
        Cache::forget(self::SAMPLES);
    }

    public function retryFailures(): int
    {
        return DB::table(AngelHistory::TABLE)->where('status', 'failed')->update([
            'status' => 'pending', 'error' => null, 'retry_at' => null, 'retries' => 0, 'updated_at' => now(),
        ]);
    }

    public function issueToken(): string
    {
        $token = Str::random(64);
        AppSetting::set(self::TOKEN, hash('sha256', $token));
        Cache::forget(self::EXTERNAL);

        return $token;
    }

    public function revokeToken(): void
    {
        AppSetting::query()->where('key', self::TOKEN)->delete();
        Cache::forget(self::EXTERNAL);
    }

    public function hasToken(): bool
    {
        return filled(AppSetting::get(self::TOKEN));
    }

    public function acceptToken(?string $token): bool
    {
        if (! $token || strlen($token) !== 64 || ! hash_equals((string) AppSetting::get(self::TOKEN, ''), hash('sha256', $token))) {
            return false;
        }

        Cache::put(self::EXTERNAL, now()->timestamp, now()->addDay());

        return true;
    }

    public function record(int $saved): void
    {
        if ($saved < 1) {
            return;
        }

        $samples = $this->samples();
        $samples[] = ['time' => now()->timestamp, 'saved' => $saved];
        Cache::put(self::SAMPLES, array_slice($samples, -20), now()->addMinutes(10));
    }

    public function beginWindow(string $symbol, string $source): void
    {
        Cache::put(self::ACTIVE_WINDOW, [
            'symbol' => $symbol,
            'source' => $source,
            'started_at' => now()->timestamp,
        ], now()->addSeconds(240));
    }

    public function endWindow(): void
    {
        Cache::forget(self::ACTIVE_WINDOW);
    }

    /** @return list<array{time:int,saved:int}> */
    private function samples(): array
    {
        return array_values(array_filter(Cache::get(self::SAMPLES, []),
            fn (array $sample): bool => $sample['time'] >= now()->timestamp - 600));
    }

    /** @return array{mode:string, speed:?float, minutes:?int, remaining:int, completed_windows:int, total_windows:int, active_window:?array{symbol:string,source:string,started_at:int}, external:?int, retrying:int} */
    public function stats(): array
    {
        $samples = $this->samples();
        $speed = null;
        if (count($samples) >= 2 && now()->timestamp - end($samples)['time'] <= 180) {
            $elapsed = end($samples)['time'] - $samples[0]['time'];
            if ($elapsed > 0) {
                $speed = array_sum(array_column(array_slice($samples, 1), 'saved')) * 60 / $elapsed;
            }
        }
        $queues = DB::table(AngelHistory::TABLE)
            ->selectRaw('status, from_date, to_date, next_end, count(*) as stocks, count(retry_at) as retrying, max(retry_at) as last_retry')
            ->groupBy('status', 'from_date', 'to_date', 'next_end')->get();
        $remaining = 0;
        $completedWindows = 0;
        $totalWindows = 0;
        $retrying = 0;
        $lastRetry = null;
        foreach ($queues as $row) {
            $stocks = (int) $row->stocks;
            $totalForStock = $this->windowsInRange($row->from_date, $row->to_date);
            $remainingForStock = $row->status === 'ready' ? 0 : $this->windowsInRange($row->from_date, $row->next_end);
            $totalWindows += $stocks * $totalForStock;
            $completedWindows += $stocks * max(0, $totalForStock - $remainingForStock);

            if ($row->status === 'pending') {
                $remaining += $stocks * $remainingForStock;
                $retrying += (int) $row->retrying;
                if ($row->last_retry !== null && ($lastRetry === null || $row->last_retry > $lastRetry)) {
                    $lastRetry = $row->last_retry;
                }
            }
        }

        $minutes = null;
        if ($remaining && $speed) {
            $wait = $lastRetry ? (strtotime($lastRetry) - now()->timestamp) / 60 : 0;
            $minutes = (int) ceil(max($remaining / $speed, $wait));
        }

        $activeWindow = Cache::get(self::ACTIVE_WINDOW);
        if (
            ! is_array($activeWindow)
            || ! is_string($activeWindow['symbol'] ?? null)
            || ! is_string($activeWindow['source'] ?? null)
            || ! is_int($activeWindow['started_at'] ?? null)
        ) {
            $activeWindow = null;
        }

        return [
            'mode' => $this->mode(),
            'speed' => $remaining ? $speed : null,
            'minutes' => $minutes,
            'remaining' => $remaining,
            'completed_windows' => $completedWindows,
            'total_windows' => $totalWindows,
            'active_window' => $activeWindow,
            'external' => Cache::get(self::EXTERNAL),
            'retrying' => $retrying,
        ];
    }

    private function windowsInRange(string $from, string $to): int
    {
        $days = (strtotime($to.' UTC') - strtotime($from.' UTC')) / 86400 + 1;

        // Each request covers 730 days, folding the last 31 days into the previous window.
        return max(1, (int) ceil(($days - 31) / 730));
    }
}
