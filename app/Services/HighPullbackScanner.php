<?php

namespace App\Services;

use App\Models\Stock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HighPullbackScanner
{
    public const PERIODS = ['week' => '1 week', 'month' => '1 month', 'custom' => 'Custom days'];

    public const SORTS = ['drop' => 'Largest drop', 'nearest' => 'Closest to high', 'date' => 'Newest high', 'symbol' => 'Symbol A–Z'];

    /** @return list<string> */
    public function closeDates(?string $asOf = null): array
    {
        return DB::table('ohlcv_bars')->where('close', '>', 0)
            ->where('bar_date', '<', ($asOf ? CarbonImmutable::parse($asOf) : now('Asia/Kolkata'))->addDay()->toDateString())
            ->distinct()->orderByDesc('bar_date')->pluck('bar_date')
            ->map(static fn (string $date): string => substr($date, 0, 10))->unique()->values()->all();
    }

    /**
     * @param  array{mode: string, period: string, days: int, min_drop: float, max_drop: float, market_category: string, search: string, sort: string}  $filters
     * @param  list<string>  $closeDates
     * @return array{rows: Collection<int, object>, missing: int, from: string, gaps: list<string>}
     */
    public function scan(string $asOf, array $filters, array $closeDates): array
    {
        $end = CarbonImmutable::parse($asOf);
        $latest = $filters['mode'] === 'latest';
        $from = match (true) {
            ! $latest => $end->subWeeks(52),
            $filters['period'] === 'month' => $end->subMonthNoOverflow(),
            default => $end->subDays($filters['days']),
        };
        $highs = DB::table('daily_52w_highs')
            ->where('trade_date', '>=', $from->toDateString())
            ->where('trade_date', '<', $end->addDay()->toDateString());

        $highDates = (clone $highs)->distinct()->pluck('trade_date');
        $daysWithHighs = $highDates->map(static fn (string $date): string => substr($date, 0, 10))->all();
        $gaps = array_values(array_filter(array_diff($closeDates, $daysWithHighs),
            static fn (string $date): bool => $date >= $from->toDateString() && $date <= $asOf));

        if ($latest) {
            // Select the last event before checking price or age. A new high today resets the clock.
            $dates = $highs->select('stock_id')->selectRaw('MAX(trade_date) as high_date')
                ->groupBy('stock_id');
            $events = DB::table('daily_52w_highs as h')
                ->joinSub($dates, 'recent', function (JoinClause $join): void {
                    $join->on('recent.stock_id', '=', 'h.stock_id')->on('recent.high_date', '=', 'h.trade_date');
                })
                ->where('h.trade_date', '<', $asOf)
                ->leftJoin('ohlcv_bars as b', function (JoinClause $join) use ($asOf, $end): void {
                    $join->on('h.stock_id', '=', 'b.stock_id')
                        ->where('b.bar_date', '>=', $asOf)->where('b.bar_date', '<', $end->addDay()->toDateString());
                });
        } else {
            $lowest = $filters['mode'] === 'lowest';
            $pairs = $this->comparisonDates($highDates, $from, $end, $filters['period'], $filters['days'], $lowest);
            if ($pairs === null) {
                return ['rows' => collect(), 'missing' => 0, 'from' => $from->toDateString(), 'gaps' => $gaps];
            }
            $events = DB::table('daily_52w_highs as h')
                ->joinSub($pairs, 'dates', 'dates.high_date', '=', 'h.trade_date')
                ->leftJoin('ohlcv_bars as b', function (JoinClause $join) use ($lowest): void {
                    $join->on('h.stock_id', '=', 'b.stock_id');
                    if (! $lowest) {
                        $join->on('b.bar_date', '=', 'dates.close_date');

                        return;
                    }

                    $minimum = DB::table('ohlcv_bars as prices')->select('prices.id')
                        ->whereColumn('prices.stock_id', 'h.stock_id')
                        ->whereColumn('prices.bar_date', '>=', 'dates.first_day')
                        ->whereColumn('prices.bar_date', '<', 'dates.until_day')
                        ->where('prices.close', '>', 0)
                        ->orderBy('prices.close')->orderBy('prices.bar_date')->limit(1);
                    $join->where('b.id', '=', $minimum);
                });
        }

        $stocks = Stock::query()->marketCategory($filters['market_category'])->select('id', 'symbol', 'company_name');
        if ($filters['search'] !== '') {
            $term = '%'.$filters['search'].'%';
            $stocks->where(function (EloquentBuilder $query) use ($term): void {
                $query->where('symbol', 'like', $term)->orWhere('company_name', 'like', $term);
            });
        }

        $events->joinSub($stocks, 's', 's.id', '=', 'h.stock_id')
            ->leftJoin('ohlcv_bars as peak', function (JoinClause $join): void {
                $join->on('peak.stock_id', '=', 'h.stock_id')->on('peak.bar_date', '=', 'h.trade_date');
            })
            ->select('s.symbol', 's.company_name', 'h.trade_date', 'h.high_price', 'peak.high as day_high', 'b.close', 'b.bar_date');
        $rows = collect();
        $missing = 0;
        foreach ($events->cursor() as $event) {
            // An intraday high list may have been captured before the final high of that session.
            $event->high_price = max((float) $event->high_price, (float) $event->day_high);
            $high = (int) round((float) $event->high_price * 100);
            $close = (int) round((float) $event->close * 100);
            if ($high <= 0 || $close <= 0) {
                $missing++;

                continue;
            }

            // Compare paise against basis points before rounding the displayed percentage.
            $drop = ($high - $close) * 10000;
            if ($drop < $high * round($filters['min_drop'] * 100) || $drop > $high * round($filters['max_drop'] * 100)) {
                continue;
            }
            $event->drop_pct = $drop / ($high * 100.0);
            $event->trade_date = substr($event->trade_date, 0, 10);
            $event->bar_date = substr($event->bar_date, 0, 10);
            $rows->push($event);
        }

        $order = match ($filters['sort']) {
            'nearest' => ['drop_pct', 'asc'],
            'date' => ['trade_date', 'desc'],
            'symbol' => ['symbol', 'asc'],
            default => ['drop_pct', 'desc'],
        };

        return [
            'rows' => $rows->sortBy([$order, ['trade_date', 'desc'], ['symbol', 'asc']])->values(),
            'missing' => $missing,
            'gaps' => $gaps,
            'from' => $from->toDateString(),
        ];
    }

    /**
     * Build one small calendar join for all symbols, keeping the indexed stock/date lookups exact.
     * Use the next recorded market session within six days for end-of-period comparisons.
     *
     * @param  Collection<int, string>  $highDates
     */
    private function comparisonDates(Collection $highDates, CarbonImmutable $from, CarbonImmutable $end, string $period, int $days, bool $lowest): ?Builder
    {
        $sessions = $lowest ? collect() : DB::table('ohlcv_bars')->where('bar_date', '>=', $from->toDateString())
            ->where('bar_date', '<', $end->addDay()->toDateString())
            ->distinct()->pluck('bar_date')->keyBy(fn (string $day): string => substr($day, 0, 10));
        $pairs = null;
        foreach ($highDates as $date) {
            $high = CarbonImmutable::parse(substr($date, 0, 10));
            $target = $period === 'month' ? $high->addMonthNoOverflow() : $high->addDays($days);
            if ($target->gt($end)) {
                continue;
            }
            if ($lowest) {
                $pair = DB::query()->selectRaw('? as high_date, ? as first_day, ? as until_day', [
                    $date, $high->addDay()->toDateString(), $target->addDay()->toDateString(),
                ]);
            } else {
                $closeDate = null;
                for ($offset = 0; $offset < 7 && $closeDate === null; $offset++) {
                    $closeDate = $sessions->get($target->addDays($offset)->toDateString());
                }
                $pair = DB::query()->selectRaw('? as high_date, ? as close_date', [$date, $closeDate]);
            }
            $pairs = $pairs === null ? $pair : $pairs->unionAll($pair);
        }

        return $pairs;
    }
}
