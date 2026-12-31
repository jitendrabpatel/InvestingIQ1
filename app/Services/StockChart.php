<?php

namespace App\Services;

use App\Models\Stock;
use App\Services\Brokers\AngelHistory;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

class StockChart
{
    private const MAX_SESSIONS = 6000;

    public function __construct(private readonly AngelHistory $history) {}

    /**
     * Group trading sessions before calculating the averages. A missing volume
     * makes the period's total unknown. A zero volume is a valid observation.
     *
     * @return list<array{time: string, end: string, open: float, high: float, low: float, close: float, volume: ?int, ema20: ?float, ema200: ?float}>
     */
    public function candles(Stock $stock, string $interval): array
    {
        $today = now('Asia/Kolkata')->toDateString();
        $sessions = DB::table('ohlcv_bars')
            ->where('stock_id', $stock->id)
            ->where('bar_date', '<=', $today)
            ->where('open', '>', 0)->where('low', '>', 0)->where('close', '>', 0)
            ->whereColumn('high', '>=', 'open')->whereColumn('high', '>=', 'close')
            ->whereColumn('low', '<=', 'open')->whereColumn('low', '<=', 'close')
            ->orderByDesc('bar_date')->limit(self::MAX_SESSIONS)
            ->get(['bar_date', 'open', 'high', 'low', 'close', 'volume'])
            ->keyBy('bar_date')->all();

        if ($this->history->enabled()) {
            foreach ($this->history->missingChartBars($stock, $sessions, $today) as $date => $bar) {
                $sessions[$date] = (object) ['bar_date' => $date, ...$bar];
            }
        }
        ksort($sessions);

        return $this->aggregate(array_slice($sessions, -self::MAX_SESSIONS), $interval);
    }

    /**
     * @param  iterable<object>  $sessions  One complete candle per date in chronological order.
     * @return list<array{time: string, end: string, open: float, high: float, low: float, close: float, volume: ?int, ema20: ?float, ema200: ?float}>
     */
    private function aggregate(iterable $sessions, string $interval): array
    {
        $periods = [];
        foreach ($sessions as $session) {
            $date = $session->bar_date;
            $key = match ($interval) {
                'week' => (new DateTimeImmutable($date))->format('o-W'),
                'month' => substr($date, 0, 7),
                default => $date,
            };
            $previous = $periods[$key] ?? null;
            $volume = $session->volume;
            $periods[$key] = [
                'time' => $previous['time'] ?? $date,
                'end' => $date,
                'open' => $previous['open'] ?? (float) $session->open,
                'high' => max($previous['high'] ?? 0, (float) $session->high),
                'low' => min($previous['low'] ?? INF, (float) $session->low),
                'close' => (float) $session->close,
                'volume' => $volume === null || $volume < 0 || ($previous && $previous['volume'] === null)
                    ? null : ($previous['volume'] ?? 0) + (int) $volume,
            ];
        }

        $candles = array_values($periods);
        foreach ([20, 200] as $length) {
            $sum = 0.0;
            $average = null;
            $weight = 2 / ($length + 1);
            foreach ($candles as $index => $bar) {
                if ($index < $length) {
                    $sum += $bar['close'];
                    if ($index + 1 === $length) {
                        $average = $sum / $length;
                    }
                } else {
                    $average += ($bar['close'] - $average) * $weight;
                }
                $candles[$index]['ema'.$length] = $average;
            }
        }

        return $candles;
    }
}
