<?php

namespace App\Services;

use App\Models\Stock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TimeframeBreakoutScanner
{
    public const WINDOWS = ['day' => 1, 'week' => 5, 'month' => 21, 'year' => 252];

    public const BOARDS = ['MAIN_BOARD' => 'Main Board', 'SME' => 'SME'];

    public function __construct(private readonly StockSessionCalendar $calendar) {}

    /**
     * @return array{dates: list<string>, eligible: array<string,int>, counts: array<string,int>, rows: Collection}
     */
    public function scan(string $board, string $frame, string $search): array
    {
        $today = now('Asia/Kolkata')->toDateString();
        $snapshot = CompressedCache::remember("breakouts:v1:{$today}:{$board}", 90, fn (): array => $this->snapshot($today, $board));
        $counts = array_fill_keys(array_keys(self::WINDOWS), 0);
        $rows = collect();

        foreach ($snapshot['matches'] as $match) {
            if ($search !== '' && mb_stripos($match['symbol'].' '.$match['company_name'], $search) === false) {
                continue;
            }
            foreach ($match['highs'] as $key => $high) {
                $counts[$key]++;
            }
            if (isset($match['highs'][$frame])) {
                $high = $match['highs'][$frame];
                $rows->push($match + ['high' => $high, 'above' => ($match['close'] - $high) / $high * 100]);
            }
        }

        return [
            'dates' => $snapshot['dates'],
            'eligible' => $snapshot['eligible'],
            'counts' => $counts,
            'rows' => $rows->sortBy([['above', 'desc'], ['symbol', 'asc']])->values(),
        ];
    }

    /**
     * @return array{dates: list<string>, eligible: array<string,int>, matches: list<array{symbol: string, company_name: ?string, close: float, volume: ?int, highs: array<string,float>}>}
     */
    private function snapshot(string $today, string $board): array
    {
        [$sessions] = $this->calendar->sessions($today);
        $dates = array_slice($sessions, 0, max(self::WINDOWS) + 1);
        $eligible = array_fill_keys(array_keys(self::WINDOWS), 0);
        $matches = [];
        if (count($dates) < 2) {
            return compact('dates', 'eligible', 'matches');
        }

        $through = $dates[0];
        $windows = array_filter(self::WINDOWS, static fn (int $days): bool => isset($dates[$days]));
        $history = DB::table('ohlcv_bars')->select('stock_id')
            ->where('bar_date', '>=', $dates[max($windows)])->where('bar_date', '<', $through)
            ->where('close', '>', 0)->whereColumn('high', '>=', 'close')
            ->groupBy('stock_id');

        // One bar per stock and date. Require every prior high before using a window.
        foreach ($windows as $key => $days) {
            $history->selectRaw("CASE WHEN COUNT(CASE WHEN bar_date >= ? THEN 1 END) = ?
                THEN MAX(CASE WHEN bar_date >= ? THEN high END) END AS high_{$key}",
                [$dates[$days], $days, $dates[$days]]);
        }

        $stocks = Stock::query()->marketCategory($board)->where('is_active', true)
            ->join('ohlcv_bars as current_bar', 'current_bar.stock_id', '=', 'stocks.id')
            ->joinSub($history, 'prior', 'prior.stock_id', '=', 'stocks.id')
            ->where('current_bar.bar_date', '>=', $through)
            ->where('current_bar.bar_date', '<', CarbonImmutable::parse($through)->addDay()->toDateString())
            ->where('current_bar.close', '>', 0)
            ->select(['stocks.symbol', 'stocks.company_name', 'current_bar.close', 'current_bar.volume', 'prior.*'])
            ->toBase()->get();

        foreach ($stocks as $stock) {
            $highs = [];
            foreach (array_keys($windows) as $key) {
                $high = $stock->{'high_'.$key};
                if ($high !== null) {
                    $eligible[$key]++;
                    if ($stock->close > $high) {
                        $highs[$key] = (float) $high;
                    }
                }
            }
            if ($highs !== []) {
                $matches[] = [
                    'symbol' => $stock->symbol, 'company_name' => $stock->company_name,
                    'close' => (float) $stock->close, 'volume' => $stock->volume, 'highs' => $highs,
                ];
            }
        }

        return compact('dates', 'eligible', 'matches');
    }
}
