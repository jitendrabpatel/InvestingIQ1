<?php

namespace App\Services;

use App\Models\Stock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class MomentumScanner
{
    /** Leave room for serialization and SQL on servers with a 1 MiB packet limit. */
    private const MAX_CACHE_BYTES = 900 * 1024;

    public function __construct(
        private readonly HighPullbackScanner $calendar,
        private readonly MomentumMetrics $metrics,
    ) {}

    /**
     * @param  array<string,mixed>  $filters
     * @return array<string,mixed>
     */
    public function scan(array $filters, bool $gaining): array
    {
        $asOf = $filters['as_of'];
        [$dates, $gaps] = Cache::remember('momentum:dates:'.$asOf, 120, fn (): array => $this->sessions($asOf));
        $period = $filters['period'];
        $n = match ($period) {
            'range' => count(array_filter($dates, fn (string $date): bool => $date >= $filters['from'])),
            'custom' => (int) $filters['sessions'],
            default => (int) $period,
        };
        $window = [
            'sessions' => $n, 'through' => $dates[0] ?? null,
            'from' => $n > 0 ? ($dates[$n - 1] ?? null) : null,
            'base' => $dates[$n] ?? null, 'available' => count($dates),
        ];
        if ($n < 2 || ! isset($dates[$n])) {
            return $window + ['notice' => $n < 2
                ? 'Choose a range with at least two recorded sessions.'
                : "This scan needs {$n} sessions and one prior close. There are ".count($dates).' recorded sessions through the selected date.'];
        }

        foreach ($gaps as $gap) {
            if ($gap >= $window['base']) {
                return $window + ['notice' => 'A market snapshot exists for '.$gap.' but daily closes are missing.'];
            }
        }
        $dates = array_reverse(array_slice($dates, 0, max(252, $n + MomentumMetrics::HISTORY)));
        $universe = $this->cachedUniverse($dates, $asOf, $n);
        $returns = $universe['returns'];
        $benchmark = match ($filters['benchmark']) {
            'symbol' => $universe['symbols'][mb_strtoupper(trim($filters['benchmark_symbol']))] ?? null,
            'median' => collect($returns)->median(),
            default => count($returns) ? array_sum($returns) / count($returns) : null,
        };
        $rows = collect();
        $qualified = 0;
        $sectors = [];
        $search = mb_strtolower(trim($filters['search'] ?? ''));
        foreach ($universe['matches'] as $row) {
            if (($row['direction'] === 1) !== $gaining) {
                continue;
            }
            $qualified++;
            $sector = $row['sector'];
            if ($sector !== null) {
                $sectors[$sector] = $sector;
            }
            $row['relative'] = $benchmark === null ? null : $row['return'] - $benchmark;
            $peers = $universe['peers'][$sector] ?? null;
            $row['peer_count'] = $peers ? $peers['count'] - 1 : 0;
            $row['sector_relative'] = $row['peer_count']
                ? $row['return'] - ($peers['sum'] - $row['return']) / $row['peer_count'] : null;
            $row['tags'] = $this->metrics->classifications($row);
            if (($search !== '' && ! str_contains(mb_strtolower($row['symbol'].' '.$row['name']), $search))
                || (filled($filters['sector'] ?? null) && $sector !== $filters['sector'])
                || (filled($filters['tag'] ?? null) && ! in_array($filters['tag'], $row['tags'], true))
                || ($filters['board'] !== 'ALL' && $filters['board'] !== $row['board'])
                || ($filters['exclude_jumps'] && $row['jump'])
                || $row['percent'] < $filters['minimum']) {
                continue;
            }
            $rows->push($row);
        }
        sort($sectors, SORT_NATURAL | SORT_FLAG_CASE);
        $sort = $filters['sort'];
        $direction = $sort === 'symbol' || ($sort === 'return' && ! $gaining) ? 'asc' : 'desc';

        return $window + [
            'rows' => $rows->sortBy([[$sort, $direction], ['percent', 'desc'], ['stability', 'desc'], ['symbol', 'asc']])->values(),
            'qualified' => $qualified, 'sectors' => $sectors, 'benchmarkReturn' => $benchmark,
            'complete' => count($returns), 'incomplete' => $universe['incomplete'],
            'withAngel' => $universe['withAngel'], 'missingLatest' => $universe['missingLatest'],
            'previous' => $dates[count($dates) - 2],
        ];
    }

    /**
     * Cross-check recorded trading days without inventing weekday sessions or
     * treating intraday snapshots more recent than the last close as final.
     *
     * @return array{list<string>,list<string>}
     */
    private function sessions(string $asOf): array
    {
        $dates = $this->calendar->closeDates($asOf);
        if (! $dates) {
            return [[], []];
        }

        $evidence = [];
        foreach (['daily_52w_highs', 'daily_volume_gainers'] as $table) {
            $days = DB::table($table)->whereBetween('trade_date', [end($dates), $dates[0]])
                ->distinct()->pluck('trade_date');
            foreach ($days as $day) {
                $evidence[substr($day, 0, 10)] = true;
            }
        }
        $gaps = array_values(array_diff(array_keys($evidence), $dates));
        $dates = array_merge($dates, $gaps);
        rsort($dates);

        return [$dates, $gaps];
    }

    /**
     * @param  list<string>  $dates
     * @return array<string,mixed>
     */
    private function cachedUniverse(array $dates, string $asOf, int $n): array
    {
        $key = 'momentum:z:v3:'.$asOf.':'.$n.':'.md5(implode(',', $dates));
        $cached = CompressedCache::get($key);
        if ($cached !== null) {
            return $cached;
        }

        $universe = $this->universe($dates, $asOf, $n);
        $encoded = CompressedCache::encode($universe);
        if (strlen($encoded) <= self::MAX_CACHE_BYTES) {
            Cache::put($key, $encoded, 120);
        }

        return $universe;
    }

    /**
     * Read bounded batches in stock/date index order. A gap resets the usable history for
     * that stock so a multi-session move never counts as a single daily price change.
     *
     * @param  list<string>  $dates
     * @return array<string,mixed>
     */
    private function universe(array $dates, string $asOf, int $n): array
    {
        $cutoff = CarbonImmutable::parse($asOf, 'Asia/Kolkata')->addDay()->setTimezone(config('app.timezone'))->toDateTimeString();
        $index = array_flip($dates);
        $last = count($dates) - 1;
        $matches = $returns = $peers = $symbols = [];
        $incomplete = $withAngel = $missingLatest = 0;
        $stocks = Stock::query()->select(['id', 'symbol', 'company_name', 'series', 'asset_class', 'sector', 'updated_at']);
        $batch = max(1, min(160, intdiv(32000, count($dates))));
        foreach ($stocks->lazyById($batch)->chunk($batch) as $group) {
            $listings = $group->collect()->keyBy('id');
            $previousOnly = [];
            $bars = DB::table('ohlcv_bars')->select(['stock_id', 'bar_date', 'close', 'volume', 'high', 'low', 'source'])
                ->whereIntegerInRaw('stock_id', $listings->keys()->all())
                ->whereBetween('bar_date', [$dates[0], $dates[$last]])->where('close', '>', 0)
                ->orderBy('stock_id')->orderBy('bar_date')->cursor();
            $previous = $stockId = null;
            foreach ($bars as $bar) {
                $i = $index[substr($bar->bar_date, 0, 10)] ?? null;
                if ($i === null) {
                    continue;
                }
                if ($stockId !== $bar->stock_id || $i !== $previous + 1) {
                    $closes = $volumes = $highs = $lows = [];
                    $angelBars = 0;
                    $stockId = $bar->stock_id;
                }
                $previous = $i;
                $closes[] = (float) $bar->close;
                $volumes[] = (int) $bar->volume;
                $highs[] = $bar->high >= $bar->close ? (float) $bar->high : 0;
                $lows[] = $bar->low <= $bar->close ? (float) $bar->low : 0;
                if ($i >= $last - $n && $bar->source === 'ANGEL') {
                    $angelBars++;
                }
                if ($i === $last - 1) {
                    $previousOnly[$stockId] = true;
                }
                if ($i !== $last) {
                    continue;
                }

                unset($previousOnly[$stockId]);
                $stock = $listings[$stockId];
                $board = $this->boardAt($stock, $cutoff);
                $known = $board !== null;
                $equity = in_array($board, ['MAIN_BOARD', 'SME', null], true);
                if (count($closes) <= $n) {
                    $incomplete += (int) $equity;

                    continue;
                }

                $return = (end($closes) / $closes[count($closes) - 1 - $n] - 1) * 100;
                $symbols[$stock->symbol] = $return;
                if (! $equity) {
                    continue;
                }
                $returns[] = $return;
                $withAngel += (int) ($angelBars > 0);
                $sector = $known ? trim((string) $stock->sector) : '';
                $sector = in_array(mb_strtolower($sector), ['', 'unclassified', 'unknown'], true) ? null : $sector;
                if ($sector !== null) {
                    $peers[$sector] ??= ['count' => 0, 'sum' => 0.0];
                    $peers[$sector]['count']++;
                    $peers[$sector]['sum'] += $return;
                }
                $metrics = $this->metrics->analyze($closes, $volumes, $highs, $lows, $n);
                if ($metrics) {
                    $matches[] = $metrics + [
                        'symbol' => $stock->symbol, 'name' => $known ? $stock->company_name : null, 'board' => $board,
                        'return' => $return, 'sector' => $sector, 'angelBars' => $angelBars,
                    ];
                }
            }
            foreach ($previousOnly as $id => $present) {
                if (in_array($this->boardAt($listings[$id], $cutoff), ['MAIN_BOARD', 'SME', null], true)) {
                    $missingLatest++;
                }
            }
        }

        return compact('matches', 'returns', 'symbols', 'peers', 'incomplete', 'withAngel', 'missingLatest');
    }

    private function boardAt(Stock $stock, string $cutoff): ?string
    {
        $updated = $stock->getRawOriginal('updated_at');

        return $updated && $updated < $cutoff ? $stock->marketCategoryKey() : null;
    }
}
