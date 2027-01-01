<?php

namespace App\Services\Insights;

use App\Models\Stock;
use App\Services\StockSessionCalendar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\Cache;

class MarketBreadth
{
    public function __construct(private readonly StockSessionCalendar $calendar) {}

    /** @return array{current: string, previous: string, total: int, compared: int, up: int, down: int, flat: int}|array{} */
    public function latest(): array
    {
        $today = now('Asia/Kolkata')->toDateString();

        return Cache::remember('market-breadth:main:'.$today, 300, function () use ($today): array {
            [$dates, $gaps] = $this->calendar->sessions($today);
            if (! isset($dates[1]) || in_array($dates[1], $gaps, true)) {
                return [];
            }

            $stocks = Stock::query()->marketCategory('MAIN_BOARD')->where('is_active', true);
            foreach (['latest_bar' => $dates[0], 'earlier_bar' => $dates[1]] as $alias => $date) {
                $stocks->leftJoin('ohlcv_bars as '.$alias, function (JoinClause $join) use ($alias, $date): void {
                    $join->on($alias.'.stock_id', '=', 'stocks.id')
                        ->where($alias.'.bar_date', '>=', $date)
                        ->where($alias.'.bar_date', '<', CarbonImmutable::parse($date)->addDay()->toDateString())
                        ->where($alias.'.close', '>', 0);
                });
            }

            $counts = $stocks->toBase()->selectRaw('COUNT(*) AS total,
                COUNT(CASE WHEN latest_bar.close > earlier_bar.close THEN 1 END) AS advancing,
                COUNT(CASE WHEN latest_bar.close < earlier_bar.close THEN 1 END) AS declining,
                COUNT(CASE WHEN latest_bar.close = earlier_bar.close THEN 1 END) AS unchanged')->first();

            return [
                'current' => $dates[0], 'previous' => $dates[1],
                'total' => (int) $counts->total,
                'compared' => $counts->advancing + $counts->declining + $counts->unchanged,
                'up' => (int) $counts->advancing, 'down' => (int) $counts->declining, 'flat' => (int) $counts->unchanged,
            ];
        });
    }
}
