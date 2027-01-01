<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class StockSessionCalendar
{
    /** @return list<string> */
    public function closeDates(?string $asOf = null): array
    {
        return DB::table('ohlcv_bars')->where('close', '>', 0)
            ->where('bar_date', '<', ($asOf ? CarbonImmutable::parse($asOf) : now('Asia/Kolkata'))->addDay()->toDateString())
            ->distinct()->orderByDesc('bar_date')->pluck('bar_date')
            ->map(static fn (string $date): string => substr($date, 0, 10))->unique()->values()->all();
    }

    /**
     * Cross-check recorded trading days without inventing weekday sessions or
     * treating intraday snapshots more recent than the last close as final.
     *
     * @return array{list<string>,list<string>}
     */
    public function sessions(string $asOf): array
    {
        $dates = $this->closeDates($asOf);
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
}
