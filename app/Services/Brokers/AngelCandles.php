<?php

namespace App\Services\Brokers;

use App\Exceptions\BrokerException;
use DateTimeImmutable;
use DateTimeZone;

/**
 * @phpstan-type Bar array{open: float, high: float, low: float, close: float, volume: int}
 */
class AngelCandles
{
    /**
     * Validate the entire response before replacing any stored prices.
     *
     * @param  list<array<int, mixed>>  $rows
     * @return array<string, Bar>
     */
    public function parse(array $rows, string $from, string $to): array
    {
        $bars = [];
        foreach ($rows as $row) {
            if (! is_array($row) || ! array_is_list($row) || count($row) !== 6 || ! is_string($row[0])
                || ! preg_match('/^(\d{4}-\d\d-\d\d)(?:T\d\d:\d\d:\d\d(?:\.\d+)?(?:\+05:30)?)?$/D', $row[0], $matches)
                || count(array_filter(array_slice($row, 1), 'is_numeric')) !== 5) {
                throw new BrokerException('Unexpected daily candle format. The download was stopped.');
            }
            $date = $matches[1];
            $prices = array_map('floatval', array_slice($row, 1, 4));
            [$open, $high, $low, $close] = $prices;
            $volume = filter_var($row[5], FILTER_VALIDATE_INT);
            if ($date < $from || $date > $to || isset($bars[$date])
                || DateTimeImmutable::createFromFormat('!Y-m-d', $date)?->format('Y-m-d') !== $date
                || min($prices) <= 0 || ! is_finite(max($prices)) || max($prices) !== $high || min($prices) !== $low
                || $volume === false || $volume < 0) {
                throw new BrokerException('Invalid, duplicate or out-of-range candle. Check the requested period.');
            }
            $bars[$date] = compact('open', 'high', 'low', 'close', 'volume');
        }

        return $bars;
    }

    /**
     * A strict breakout above the preceding 364 calendar days of reported highs.
     * Keep the most recent previous high on ties. Reject short or sparse windows.
     * Also computes 52-week-high list fields (change, % change, streak, 30-session
     * appearances and is_new) matching the daily_52w_highs format.
     *
     * @param  array<string, Bar>  $bars
     * @return list<array{
     *     date: string,
     *     high: float|int,
     *     close: float|int,
     *     previous: float|int,
     *     previous_date: string,
     *     ltp: float,
     *     high_price: float,
     *     prev_close: ?float,
     *     change_val: ?float,
     *     p_change: ?float,
     *     prev_52w_high: float,
     *     prev_52w_date: string,
     *     consecutive_days: int,
     *     total_appearances_30d: int,
     *     is_new: bool,
     * }>
     */
    public function highs(array $bars): array
    {
        $highs = [];
        $dates = array_keys($bars);
        $left = 0;
        $peaks = [];
        $recentHighIndices = [];
        $lastHighIndex = null;
        $consecutive = 0;
        $utc = new DateTimeZone('UTC');
        foreach ($dates as $i => $date) {
            $start = (new DateTimeImmutable($date, $utc))->modify('-52 weeks')->format('Y-m-d');
            while ($dates[$left] < $start) {
                $left++;
            }
            while ($peaks && $peaks[0] < $left) {
                array_shift($peaks);
            }
            while ($recentHighIndices && $recentHighIndices[0] < $i - 29) {
                array_shift($recentHighIndices);
            }
            $bar = $bars[$date];
            if ($dates[0] <= $start && $i - $left >= 200 && $bar['high'] > $bars[$dates[$peaks[0]]]['high']) {
                $previous = $dates[$peaks[0]];
                $prevHigh = $bars[$previous]['high'];
                $prevClose = $i > 0 ? (float) $bars[$dates[$i - 1]]['close'] : null;
                $close = (float) $bar['close'];
                $changeVal = $prevClose !== null ? round($close - $prevClose, 2) : null;
                $pChange = ($prevClose !== null && $prevClose > 0) ? round(($close - $prevClose) / $prevClose * 100, 2) : null;
                $consecutive = $lastHighIndex === $i - 1 ? $consecutive + 1 : 1;
                $lastHighIndex = $i;
                $recentHighIndices[] = $i;

                $highs[] = [
                    'date' => $date,
                    'high' => $bar['high'],
                    'close' => $bar['close'],
                    'previous' => $prevHigh,
                    'previous_date' => $previous,
                    'ltp' => round($close, 2),
                    'high_price' => round((float) $bar['high'], 2),
                    'prev_close' => $prevClose !== null ? round($prevClose, 2) : null,
                    'change_val' => $changeVal,
                    'p_change' => $pChange,
                    'prev_52w_high' => round((float) $prevHigh, 2),
                    'prev_52w_date' => $previous,
                    'consecutive_days' => $consecutive,
                    'total_appearances_30d' => count($recentHighIndices),
                    'is_new' => $consecutive === 1,
                ];
            }
            while ($peaks && $bars[$dates[end($peaks)]]['high'] <= $bar['high']) {
                array_pop($peaks);
            }
            $peaks[] = $i;
        }

        return array_reverse($highs);
    }
}
