<?php

namespace App\Services\Brokers;

use App\Exceptions\BrokerAuthException;
use App\Exceptions\BrokerException;
use App\Models\AppSetting;
use App\Models\Stock;
use App\Services\BackgroundTasks;
use App\Services\PortalDiagnostics;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use JsonException;
use stdClass;
use Throwable;

class AngelHistory
{
    public const TABLE = 'angel_price_histories';

    private const BACKFILL = 'angel_history_backfill';

    private const DISCOVER = 'angel_momentum_new_listings';

    private const LOCK = 'angel-history:process';

    private const LAST_RUN = 'angel-history:last-run';

    private string $outcome = '';

    /** @var list<string> */
    public const SHARE_SERIES = ['EQ', 'BE', 'BZ', 'SM', 'ST'];

    public function __construct(
        private readonly BrokerManager $brokers,
        private readonly AngelCandles $candles,
        private readonly AngelDownloadManager $manager,
        private readonly PortalDiagnostics $diagnostics,
    ) {}

    public function provider(): AngelOneProvider
    {
        return $this->brokers->provider('angelone');
    }

    /** @return array{ok: bool, message: string} */
    public function checkConnection(): array
    {
        $provider = $this->provider()->forShortRequests();
        if (! $this->enabled() || ! $provider->supportsDirectLogin()) {
            return ['ok' => false, 'message' => 'Complete the active admin credentials on the live server first.'];
        }

        $startedAt = hrtime(true);
        $result = Cache::lock(self::LOCK, 45)->get(function () use ($provider, $startedAt): array {
            $stage = 'login';
            try {
                $token = $provider->directLogin()->accessToken;
                $stage = 'NSE symbol lookup';
                $instrument = $provider->instrumentToken($token, 'SBIN', 'EQ');
                $stage = 'historical prices';
                $end = $this->lastCompletedDate();
                $from = $end->subDays(14)->toDateString();
                $to = $end->toDateString();
                $rows = $provider->dailyHistory($token, $instrument, $from, $to);
                $bars = $this->candles->parse($rows, $from, $to);
            } catch (BrokerException $exception) {
                $this->diagnostics->record('angel_history.connection_check_failed', [
                    'facility' => 'admin.angel.check',
                    'stage' => $stage,
                    'exception_type' => class_basename($exception),
                    'exception_code' => is_numeric($exception->getCode()) ? (int) $exception->getCode() : null,
                    'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                ]);
                $hint = match (true) {
                    $exception->getCode() === 429 => 'Rate limit reached. Wait a minute before testing again.',
                    $exception->getCode() >= 500 || $exception->getCode() === 408 => 'The server could not reach Angel One reliably. Check outbound connectivity and try later.',
                    $stage === 'login' => 'Check the active API key, client ID, MPIN, TOTP setup secret, server clock and registered public IP.',
                    $exception instanceof BrokerAuthException => 'Login succeeded but market data access was refused. Verify the custom admin API key and its permissions.',
                    $stage === 'NSE symbol lookup' => 'Login succeeded but the NSE search did not return a unique SBIN-EQ match.',
                    default => 'Login and symbol lookup succeeded. Check historical data access for this API key.',
                };

                return ['ok' => false, 'message' => 'Angel One check failed at '.$stage.'. '.$hint];
            }

            if (! $bars) {
                return ['ok' => false, 'message' => 'Login and symbol lookup succeeded, but no recent SBIN candles were returned.'];
            }

            return ['ok' => true, 'message' => 'Angel One login and history verified. Received '.count($bars).' SBIN candles through '.max(array_keys($bars)).'. No prices saved or downloads started.'];
        });

        if ($result === false) {
            $this->diagnostics->record('angel_history.connection_check_busy', [
                'facility' => 'admin.angel.check',
                'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            ]);

            return ['ok' => false, 'message' => 'An Angel One download or check is already running. Try again after the batch finishes.'];
        }

        return $result;
    }

    public function outcome(): string
    {
        return $this->outcome;
    }

    public function lastRun(): ?string
    {
        return Cache::get(self::LAST_RUN);
    }

    public function lastCompletedDate(): CarbonImmutable
    {
        $now = CarbonImmutable::now('Asia/Kolkata');

        return ($now->hour >= 18 ? $now : $now->subDay())->startOfDay();
    }

    public function enabled(): bool
    {
        return config('app.env') === 'production' && Schema::hasTable(self::TABLE);
    }

    /**
     * Distinct NSE equity symbols recorded in daily_52w_highs within the date range.
     *
     * @return list<string>
     */
    public function fiftyTwoWeekHighSymbols(string $fromDate, string $toDate): array
    {
        return DB::table('daily_52w_highs as h')
            ->join('stocks as s', 's.id', '=', 'h.stock_id')
            ->whereDate('h.trade_date', '>=', $fromDate)
            ->whereDate('h.trade_date', '<=', $toDate)
            ->whereIn('s.series', self::SHARE_SERIES)
            ->distinct()
            ->orderBy('s.symbol')
            ->pluck('s.symbol')
            ->map(static fn (mixed $symbol): string => strtoupper((string) $symbol))
            ->values()
            ->all();
    }

    /**
     * Summary counts for the 52-week high list selector on the admin page.
     *
     * @return array{unique_symbols: int, earliest_date: ?string, latest_date: ?string}
     */
    public function fiftyTwoWeekHighStats(string $fromDate, string $toDate): array
    {
        if (! Schema::hasTable('daily_52w_highs')) {
            return ['unique_symbols' => 0, 'earliest_date' => null, 'latest_date' => null];
        }

        $range = DB::table('daily_52w_highs')
            ->selectRaw('MIN(trade_date) as earliest_date, MAX(trade_date) as latest_date')
            ->first();

        $unique = DB::table('daily_52w_highs as h')
            ->join('stocks as s', 's.id', '=', 'h.stock_id')
            ->whereDate('h.trade_date', '>=', $fromDate)
            ->whereDate('h.trade_date', '<=', $toDate)
            ->whereIn('s.series', self::SHARE_SERIES)
            ->distinct()
            ->count('s.symbol');

        return [
            'unique_symbols' => $unique,
            'earliest_date' => $range?->earliest_date !== null ? substr((string) $range->earliest_date, 0, 10) : null,
            'latest_date' => $range?->latest_date !== null ? substr((string) $range->latest_date, 0, 10) : null,
        ];
    }

    /**
     * @param  list<string>  $symbols
     * @return array{queued: int, skipped: int}
     */
    public function request(array $symbols, int $years, bool $auto, bool $skipUnavailable = false): array
    {
        $symbols = array_values(array_unique(array_filter(array_map('strtoupper', $symbols))));
        if ($symbols === []) {
            throw ValidationException::withMessages(['symbols' => 'Enter at least one valid NSE stock symbol.']);
        }

        $stocks = collect();
        foreach (array_chunk($symbols, 500) as $chunk) {
            $batch = Stock::query()
                ->whereIn('symbol', $chunk)
                ->whereIn('series', self::SHARE_SERIES)
                ->get(['id', 'symbol', 'series', 'listing_date']);
            $stocks = $stocks->concat($batch);
        }
        $stocks = $stocks->keyBy('symbol');

        $missing = array_values(array_diff($symbols, $stocks->keys()->all()));
        if (! $skipUnavailable && $missing !== []) {
            $sample = implode(', ', array_slice($missing, 0, 20));
            $suffix = count($missing) > 20 ? ' and '.(count($missing) - 20).' more' : '';
            throw ValidationException::withMessages(['symbols' => 'Enter valid NSE stock symbols. Unavailable symbols include '.$sample.$suffix]);
        }

        $end = $this->lastCompletedDate();
        $endDate = $end->toDateString();
        $start = $end->subYearsNoOverflow($years)->toDateString();
        $rows = [];
        $skipped = count($missing);

        foreach ($stocks as $stock) {
            $from = max($start, substr((string) $stock->getRawOriginal('listing_date'), 0, 10));
            if ($from > $endDate) {
                if (! $skipUnavailable) {
                    throw ValidationException::withMessages(['symbols' => $stock->symbol.' has no completed sessions yet.']);
                }
                $skipped++;

                continue;
            }
            $rows[] = $this->pendingRow($stock, $from, $endDate, $auto);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['symbols' => 'No eligible NSE equity stocks with completed sessions were found to queue.']);
        }

        foreach (array_chunk($rows, 200) as $chunk) {
            DB::table(self::TABLE)->upsert(
                $chunk,
                ['stock_id'],
                ['from_date', 'to_date', 'next_end', 'status', 'auto_update', 'error', 'retries', 'retry_at', 'requested_at', 'updated_at']
            );
        }

        return ['queued' => count($rows), 'skipped' => $skipped];
    }

    /** @return array<string,mixed> */
    private function pendingRow(Stock $stock, string $from, string $to, bool $auto): array
    {
        $now = now();

        return [
            'stock_id' => $stock->id,
            'symbol' => $stock->symbol,
            'series' => $stock->series,
            'from_date' => $from,
            'to_date' => $to,
            'next_end' => $to,
            'status' => 'pending',
            'auto_update' => $auto,
            'error' => null,
            'retries' => 0,
            'retry_at' => null,
            'requested_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    /** @return EloquentBuilder<Stock> */
    private function momentumListings(string $through): EloquentBuilder
    {
        return Stock::query()->leftJoin(self::TABLE.' as h', 'h.stock_id', '=', 'stocks.id')
            ->where('stocks.is_active', true)->where('stocks.asset_class', 'EQUITY')
            ->whereIn('stocks.series', self::SHARE_SERIES)
            ->whereNotIn('stocks.id', Stock::query()->marketCategory('ETF')->select('id'))
            ->where(function (EloquentBuilder $query) use ($through): void {
                $query->whereNull('stocks.listing_date')->orWhere('stocks.listing_date', '<', CarbonImmutable::parse($through)->addDay()->toDateString());
            });
    }

    /** @return array{eligible:int,untracked:int,discover:bool} */
    public function momentumCoverage(): array
    {
        $counts = $this->momentumListings($this->lastCompletedDate()->toDateString())
            ->selectRaw('count(*) as eligible, count(*) - count(h.stock_id) as untracked')->first();

        return [
            'eligible' => (int) $counts->eligible,
            'untracked' => (int) $counts->untracked,
            'discover' => (bool) AppSetting::get(self::DISCOVER, false),
        ];
    }

    /**
     * Keep the full directory independent of the daily high and volume screens.
     * Only an explicit admin action can change the schedule of an existing stock.
     */
    public function queueMomentum(bool $daily, bool $newOnly = false): int
    {
        $end = $this->lastCompletedDate();
        $to = $end->toDateString();
        $start = $end->subYearsNoOverflow(2)->toDateString();
        $listings = $this->momentumListings($to)
            ->when($newOnly, fn (EloquentBuilder $query) => $query->whereNull('h.stock_id'))
            ->select(['stocks.id', 'stocks.symbol', 'stocks.series', 'stocks.listing_date',
                'h.status', 'h.from_date', 'h.to_date', 'h.first_date', 'h.last_date', 'h.auto_update']);
        $queued = 0;
        foreach ($listings->lazyById(400, 'stocks.id', 'id')->chunk(400) as $group) {
            $new = $refresh = $extend = $enable = [];
            foreach ($group as $stock) {
                $from = max($start, substr((string) $stock->getRawOriginal('listing_date'), 0, 10));
                if ($stock->status === null) {
                    $new[] = $this->pendingRow($stock, $from, $to, $daily);

                    continue;
                }
                if ($daily && ! $stock->auto_update && in_array($stock->status, ['pending', 'ready', 'failed'], true)) {
                    $enable[] = $stock->id;
                }
                $needsHistory = $stock->from_date > $from && ($stock->first_date === null || $stock->first_date > $from);
                if (in_array($stock->status, ['pending', 'failed'], true) && $needsHistory) {
                    $extend[$from][] = $stock->id;
                }
                if ($stock->status === 'ready' && ($needsHistory || $stock->to_date < $to)) {
                    $since = $needsHistory ? $from : max($from, (string) $stock->last_date);
                    $refresh[$since][] = $stock->id;
                }
            }
            foreach (array_chunk($new, 100) as $rows) {
                $queued += DB::table(self::TABLE)->insertOrIgnore($rows);
            }
            if ($enable) {
                DB::table(self::TABLE)->whereIn('stock_id', $enable)->whereIn('status', ['ready', 'pending', 'failed'])
                    ->update(['auto_update' => true]);
            }
            foreach ($extend as $from => $ids) {
                DB::table(self::TABLE)->whereIn('stock_id', $ids)->whereIn('status', ['pending', 'failed'])
                    ->where('from_date', '>', $from)->update(['from_date' => $from]);
            }
            foreach ($refresh as $from => $ids) {
                $queued += DB::table(self::TABLE)->whereIn('stock_id', $ids)->where('status', 'ready')
                    ->update(['from_date' => $from, 'to_date' => $to, 'next_end' => $to,
                        'status' => 'pending', 'requested_at' => now(), 'updated_at' => now()]);
            }
        }
        if (! $newOnly) {
            AppSetting::set(self::DISCOVER, (int) $daily);
        }

        return $queued;
    }

    public function startMarketSync(): int
    {
        $queued = $this->queueMomentum(daily: true);
        if (AppSetting::get(self::BACKFILL) === null) {
            $last = DB::table(self::TABLE)->where('sessions', '>', 0)->max('stock_id');
            AppSetting::set(self::BACKFILL, ['cursor' => 0, 'last' => (int) $last, 'checked' => 0]);
        }
        $this->manager->start();

        return $queued;
    }

    /** @return array{marketStarted:bool,checkingSaved:bool,savedChecked:int} */
    public function syncStatus(): array
    {
        $check = AppSetting::get(self::BACKFILL);

        return [
            'marketStarted' => $check !== null,
            'savedChecked' => $check['checked'] ?? 0,
            'checkingSaved' => $check && $check['cursor'] < $check['last'],
        ];
    }

    /**
     * Older downloads may predate the shared price table. Work under the same
     * lock as downloads and keep this pass bounded even when the queue is empty.
     */
    private function backfillSavedPrices(): void
    {
        $check = AppSetting::get(self::BACKFILL);
        if (! $check || $check['cursor'] >= $check['last']) {
            return;
        }
        $stocks = Stock::query()->join(self::TABLE.' as h', 'h.stock_id', '=', 'stocks.id')
            ->where('h.sessions', '>', 0)->where('h.stock_id', '>', $check['cursor'])
            ->where('h.stock_id', '<=', $check['last'])->orderBy('h.stock_id')
            ->limit(12)->get(['stocks.id', 'stocks.symbol', 'stocks.series']);
        $through = $this->lastCompletedDate()->toDateString();
        $started = microtime(true);
        foreach ($stocks as $stock) {
            $known = DB::table('ohlcv_bars')->where('stock_id', $stock->id)->pluck('bar_date')->flip()->all();
            $missing = iterator_to_array($this->missingChartBars($stock, $known, $through));
            $this->syncOhlcvBars($stock->id, $missing, missingOnly: true);
            $check['cursor'] = $stock->id;
            $check['checked']++;
            if (microtime(true) - $started >= 2) {
                break;
            }
        }
        if ($stocks->isEmpty()) {
            $check['cursor'] = $check['last'];
        }
        AppSetting::set(self::BACKFILL, $check);
    }

    private function queueUpdates(): void
    {
        if (AppSetting::get(self::DISCOVER, false) && Cache::add('angel-history:discover', true, 3600)) {
            $this->queueMomentum(daily: true, newOnly: true);
        }

        $end = $this->lastCompletedDate();
        if ($end->isWeekend()) {
            return;
        }
        $end = $end->toDateString();
        DB::table(self::TABLE)->where('auto_update', true)->where('status', 'ready')
            ->where('to_date', '<', $end)->update([
                'from_date' => DB::raw('last_date'), 'to_date' => $end, 'next_end' => $end, 'status' => 'pending', 'updated_at' => now(),
            ]);
    }

    /**
     * One login per batch. A failed login stops the batch until an administrator retries.
     */
    public function process(int $limit = 10, string $source = 'cli'): int
    {
        $web = in_array($source, ['browser', 'external'], true);
        if ((! $web && ! app()->runningInConsole()) || BackgroundTasks::$runningFromWeb || ! $this->enabled()) {
            return 0;
        }

        $this->outcome = '';
        $startedAt = hrtime(true);
        $savedWindows = 0;
        try {
            $result = Cache::lock(self::LOCK, 240)->get(function () use ($limit, $web, $source, &$savedWindows): ?int {
                if (! $this->manager->allows($source)) {
                    $this->outcome = 'Use Start in the download manager to resume.';

                    return null;
                }
                $this->backfillSavedPrices();
                $this->queueUpdates();
                $pending = DB::table(self::TABLE)->where('status', 'pending')
                    ->where(function (Builder $query): void {
                        $query->whereNull('retry_at')->orWhere('retry_at', '<=', now());
                    });
                if (! $pending->exists()) {
                    $this->outcome = DB::table(self::TABLE)->where('status', 'pending')->exists()
                        ? 'Pending stocks are waiting for their retry time.'
                        : 'No stocks are pending. Check failed or paused stocks.';

                    return null;
                }
                // One shared login cadence even with several tabs and an external scheduler.
                if ($this->manager->mode() === 'running' && ! Cache::add('angel-history:batch', true, 50)) {
                    $this->outcome = 'Waiting for the next batch.';

                    return null;
                }
                $started = microtime(true);
                $provider = $web ? $this->provider()->forShortRequests() : $this->provider();
                try {
                    $session = $provider->directLogin();
                } catch (BrokerException $exception) {
                    $this->diagnostics->record('angel_history.login_failed', [
                        'facility' => 'angel_history.process',
                        'source' => $source,
                        'stage' => 'login',
                        'exception_type' => class_basename($exception),
                        'exception_code' => is_numeric($exception->getCode()) ? (int) $exception->getCode() : null,
                    ]);

                    if ($exception->getCode() >= 500 || in_array($exception->getCode(), [408, 429], true)) {
                        $this->outcome = 'Angel One is temporarily unavailable. Retrying on the next run.';

                        return 0;
                    }
                    $this->manager->stop(blocked: true);
                    $this->outcome = 'Angel One login failed. Test saved credentials in Broker apps before retrying.';

                    return 0;
                }

                $processed = 0;
                while ($processed < $limit && ($processed === 0 || microtime(true) - $started < ($web ? 8 : 30))) {
                    $row = (clone $pending)->orderBy('updated_at')->orderBy('stock_id')->first();
                    if (! $row) {
                        break;
                    }
                    if ($processed > 0 && ! app()->runningUnitTests()) {
                        usleep(1100000);
                    }
                    if (! $this->manager->allows($source)) {
                        break;
                    }
                    $current = (clone $pending)->where('stock_id', $row->stock_id)->where('next_end', $row->next_end)
                        ->where('from_date', $row->from_date)->where('to_date', $row->to_date);
                    $incoming = [];
                    $this->manager->beginWindow((string) $row->symbol, $source);
                    try {
                        $downloaded = $this->download($provider, $session->accessToken, $row);
                        $values = $downloaded['values'];
                        $incoming = $downloaded['incoming'];
                    } catch (BrokerAuthException $exception) {
                        $this->diagnostics->record('angel_history.window_failed', [
                            'facility' => 'angel_history.process',
                            'source' => $source,
                            'stage' => 'history',
                            'symbol' => $row->symbol,
                            'exception_type' => class_basename($exception),
                            'exception_code' => is_numeric($exception->getCode()) ? (int) $exception->getCode() : null,
                            'retry_count' => $row->retries,
                            'retry_scheduled' => false,
                        ]);
                        $this->manager->stop(blocked: true);
                        $this->outcome = 'Market data access refused. Test the selected API key in Broker apps.';
                        break;
                    } catch (BrokerException $exception) {
                        $transient = in_array($exception->getCode(), [408, 429], true) || $exception->getCode() >= 500;
                        $retryScheduled = ($transient || $this->manager->mode() === 'running') && $row->retries < 3;
                        $this->diagnostics->record('angel_history.window_failed', [
                            'facility' => 'angel_history.process',
                            'source' => $source,
                            'stage' => 'history',
                            'symbol' => $row->symbol,
                            'exception_type' => class_basename($exception),
                            'exception_code' => is_numeric($exception->getCode()) ? (int) $exception->getCode() : null,
                            'retry_count' => $row->retries + (int) $retryScheduled,
                            'retry_scheduled' => $retryScheduled,
                        ]);

                        if ($retryScheduled) {
                            $delay = [1, 3, 10][$row->retries];
                            $this->outcome = $row->symbol.' could not be downloaded. Automatic retry scheduled.';
                            $current->update([
                                'retries' => $row->retries + 1, 'retry_at' => now()->addMinutes($delay),
                                'error' => mb_substr($exception->getMessage(), 0, 170).' Automatic retry '.($row->retries + 1).' of 3 scheduled.',
                                'updated_at' => now(),
                            ]);
                            if ($transient) {
                                break;
                            }
                            $processed++;

                            continue;
                        }
                        $this->outcome = $row->symbol.' failed. Check the Failed filter in the download manager.';
                        $values = ['status' => 'failed', 'error' => $exception->getMessage()];
                    } finally {
                        $this->manager->endWindow();
                    }
                    $savedWindows += DB::transaction(function () use ($current, $values, $row, $incoming): int {
                        $updated = $current->update($values + ['updated_at' => now()]);
                        if ($updated > 0 && $incoming !== []) {
                            $this->syncOhlcvBars((int) $row->stock_id, $incoming);

                            return 1;
                        }

                        return 0;
                    });
                    $processed++;
                }

                $this->manager->record($savedWindows);

                return $processed;
            });
        } catch (Throwable $exception) {
            $this->diagnostics->record('angel_history.batch_exception', [
                'facility' => 'angel_history.process',
                'source' => $source,
                'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
                'exception_type' => class_basename($exception),
                'exception_code' => is_numeric($exception->getCode()) ? (int) $exception->getCode() : null,
            ]);

            throw $exception;
        }

        if ($result === false) {
            $this->outcome = 'Another Angel One worker or connection check holds the lock.';
            $this->diagnostics->record('angel_history.batch_locked', [
                'facility' => 'angel_history.process',
                'source' => $source,
                'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
            ]);

            return 0;
        }

        if ($result === null) {
            return 0;
        }
        $this->outcome = trim('Processed '.$result.' price history windows. '.$this->outcome);
        Cache::put(self::LAST_RUN, now('Asia/Kolkata')->format('d M H:i:s').' IST · '.ucfirst($source).' · '.$this->outcome, now()->addDay());
        $this->diagnostics->record('angel_history.batch_completed', [
            'facility' => 'angel_history.process',
            'source' => $source,
            'result' => $result > 0 ? 'processed' : 'no_progress',
            'processed_windows' => $result,
            'saved_windows' => $savedWindows,
            'duration_ms' => (int) round((hrtime(true) - $startedAt) / 1_000_000),
        ]);

        return $result;
    }

    /**
     * Work backwards so recent candles are immediately useful. Each step commits its
     * candles and cursor in the same update. A retry resumes at the failed window.
     *
     * @return array{values: array<string, mixed>, incoming: array<string, array{open: float, high: float, low: float, close: float, volume: int}>}
     */
    private function download(AngelOneProvider $provider, string $token, stdClass $row): array
    {
        $stock = Stock::query()->find($row->stock_id);
        if (! $stock || $stock->symbol !== $row->symbol || $stock->series !== $row->series) {
            throw new BrokerException('The NSE symbol or series changed. Check the listing before continuing.');
        }
        $instrument = $provider->instrumentToken($token, $row->symbol, $row->series);
        if ($row->instrument !== null && $row->instrument !== $instrument) {
            throw new BrokerException('The NSE instrument changed. Previous prices were kept separate.');
        }
        $end = CarbonImmutable::parse($row->next_end);
        $from = $end->subDays(729)->toDateString();
        if ($end->subDays(760)->toDateString() <= $row->from_date) {
            $from = $row->from_date;
        }
        $data = $provider->dailyHistory($token, $instrument, $from, $row->next_end);
        $incoming = $this->candles->parse($data, $from, $row->next_end);
        if (! $incoming) {
            throw new BrokerException('No candles for '.$from.' to '.$row->next_end.'. Try a shorter history or check listing dates.');
        }

        $bars = $incoming + json_decode($row->bars ?? '[]', true, flags: JSON_THROW_ON_ERROR);
        ksort($bars);
        $complete = $from === $row->from_date;

        return [
            'values' => [
                'instrument' => $instrument,
                'bars' => json_encode($bars, JSON_THROW_ON_ERROR),
                'sessions' => count($bars),
                'first_date' => array_key_first($bars),
                'last_date' => array_key_last($bars),
                'next_end' => $complete ? $row->next_end : CarbonImmutable::parse($from)->subDay()->toDateString(),
                'status' => $complete ? 'ready' : 'pending',
                'error' => null,
                'retries' => 0,
                'retry_at' => null,
            ],
            'incoming' => $incoming,
        ];
    }

    /**
     * Write Angel One daily bars into ohlcv_bars so subscriber TradingView charts
     * can display them, without overwriting existing official NSE rows.
     *
     * @param  array<string, array{open: float, high: float, low: float, close: float, volume: int}>  $bars
     */
    public function syncOhlcvBars(int $stockId, array $bars, bool $missingOnly = false): int
    {
        if ($bars === []) {
            return 0;
        }

        $written = 0;
        $now = now();
        foreach (array_chunk($bars, 500, true) as $chunk) {
            $dates = array_keys($chunk);
            $nseDates = DB::table('ohlcv_bars')
                ->where('stock_id', $stockId)
                ->whereIn('bar_date', $dates)
                ->where('source', 'NSE')
                ->pluck('bar_date')
                ->map(static fn (mixed $date): string => substr((string) $date, 0, 10))
                ->flip()
                ->all();

            $rows = [];
            foreach ($chunk as $date => $bar) {
                if (isset($nseDates[$date])) {
                    continue;
                }
                $rows[] = [
                    'stock_id' => $stockId,
                    'bar_date' => $date,
                    'open' => $bar['open'],
                    'high' => $bar['high'],
                    'low' => $bar['low'],
                    'close' => $bar['close'],
                    'volume' => $bar['volume'],
                    'source' => 'ANGEL',
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }

            if ($missingOnly && $rows !== []) {
                $written += DB::table('ohlcv_bars')->insertOrIgnore($rows);
            } elseif ($rows !== []) {
                DB::table('ohlcv_bars')->upsert(
                    $rows,
                    ['stock_id', 'bar_date'],
                    ['open', 'high', 'low', 'close', 'volume', 'source', 'updated_at']
                );
                $written += count($rows);
            }
        }

        return $written;
    }

    /**
     * Backfill all saved Angel One candles into ohlcv_bars (preserving official NSE rows).
     *
     * @return array{stocks: int, bars: int}
     */
    public function syncAllSavedOhlcv(): array
    {
        $stocks = 0;
        $barsWritten = 0;

        DB::table(self::TABLE.' as a')
            ->join('stocks as s', function ($join): void {
                $join->on('s.id', '=', 'a.stock_id')
                    ->on('s.symbol', '=', 'a.symbol')
                    ->on('s.series', '=', 'a.series');
            })
            ->where('a.sessions', '>', 0)
            ->orderBy('a.stock_id')
            ->select(['a.stock_id', 'a.bars'])
            ->chunkById(50, function ($rows) use (&$stocks, &$barsWritten): void {
                foreach ($rows as $row) {
                    $bars = json_decode($row->bars ?? '[]', true, flags: JSON_THROW_ON_ERROR);
                    if (! is_array($bars) || $bars === []) {
                        continue;
                    }
                    $barsWritten += $this->syncOhlcvBars((int) $row->stock_id, $bars);
                    $stocks++;
                }
            }, 'a.stock_id', 'stock_id');

        return ['stocks' => $stocks, 'bars' => $barsWritten];
    }

    /**
     * Older downloads can predate automatic sync. Fill gaps without modifying
     * shared prices or making broker requests when someone views a chart.
     *
     * @param  array<string,object|int>  $sessions
     * @return iterable<string,array{open: float, high: float, low: float, close: float, volume: int}>
     */
    public function missingChartBars(Stock $stock, array $sessions, string $through): iterable
    {
        try {
            $bars = $this->bars($stock);
        } catch (JsonException) {
            return;
        }

        foreach ($bars as $date => $bar) {
            if (isset($sessions[$date]) || ! is_string($date) || $date > $through || ! is_array($bar)) {
                continue;
            }
            $row = [$date, $bar['open'] ?? null, $bar['high'] ?? null, $bar['low'] ?? null, $bar['close'] ?? null, $bar['volume'] ?? null];
            try {
                yield from $this->candles->parse([$row], $date, $date);
            } catch (BrokerException) {
                continue;
            }
        }
    }

    /** @return array<string, array{open: float, high: float, low: float, close: float, volume: int}> */
    public function bars(Stock $stock): array
    {
        $json = DB::table(self::TABLE)->where('stock_id', $stock->id)
            ->where('symbol', $stock->symbol)->where('series', $stock->series)->value('bars');

        $bars = json_decode($json ?? '[]', true, flags: JSON_THROW_ON_ERROR);

        return is_array($bars) ? $bars : [];
    }
}
