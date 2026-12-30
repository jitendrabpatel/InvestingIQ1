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
     *
     * @param  array<string, Bar>  $bars
     * @return list<array{date: string, high: float, close: float, previous: float, previous_date: string}>
     */
    public function highs(array $bars): array
    {
        $highs = [];
        $dates = array_keys($bars);
        $left = 0;
        $peaks = [];
        $utc = new DateTimeZone('UTC');
        foreach ($dates as $i => $date) {
            $start = (new DateTimeImmutable($date, $utc))->modify('-52 weeks')->format('Y-m-d');
            while ($dates[$left] < $start) {
                $left++;
            }
            while ($peaks && $peaks[0] < $left) {
                array_shift($peaks);
            }
            $bar = $bars[$date];
            if ($dates[0] <= $start && $i - $left >= 200 && $bar['high'] > $bars[$dates[$peaks[0]]]['high']) {
                $previous = $dates[$peaks[0]];
                $highs[] = [
                    'date' => $date, 'high' => $bar['high'], 'close' => $bar['close'],
                    'previous' => $bars[$previous]['high'], 'previous_date' => $previous,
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
