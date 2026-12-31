<?php

namespace App\Services;

class MomentumMetrics
{
    public const HISTORY = 10;

    public const PERIODS = [5, 10, 15, 20, 30, 60, 90, 120, 252];

    /** @return array<string, string> */
    public static function labels(bool $gaining): array
    {
        $noun = $gaining ? 'Gainers' : 'Losers';

        return [
            'emerging' => 'Emerging '.$noun,
            'persistent' => 'Persistent '.$noun,
            'accelerating' => 'Accelerating '.$noun,
            'stable' => 'Stable Trend '.$noun,
            'volume' => 'Volume-Confirmed '.$noun,
            'benchmark' => $gaining ? 'Benchmark Outperformers' : 'Benchmark Underperformers',
            'sector' => $gaining ? 'Sector Leaders' : 'Sector Laggards',
            'multi' => 'Multi-Timeframe '.$noun,
            'extended' => 'Overextended '.$noun,
            'weakening' => 'Weakening '.$noun,
        ];
    }

    /**
     * Fit log closes against session number, including the prior close.
     *
     * @param  list<float>  $prices
     * @return array{direction:int, slope:float, stability:float, up:int, down:int}|null
     */
    private function trend(array $prices): ?array
    {
        $n = count($prices) - 1;
        $direction = $prices[$n] <=> $prices[0];
        if (! $direction) {
            return null;
        }

        $up = $down = 0;
        $xy = $sum = $squares = 0.0;
        foreach ($prices as $i => $price) {
            if ($i > 0) {
                $up += (int) ($price > $prices[$i - 1]);
                $down += (int) ($price < $prices[$i - 1]);
            }
            $y = log($price / $prices[0]);
            $sum += $y;
            $squares += $y * $y;
            $xy += ($i - $n / 2) * $y;
        }

        if (5 * ($direction > 0 ? $up : $down) < 3 * $n || $direction * $xy <= 0) {
            return null;
        }

        $xx = $n * ($n + 1) * ($n + 2) / 12;
        $yy = $squares - $sum ** 2 / ($n + 1);

        return [
            'direction' => $direction,
            'slope' => expm1($xy / $xx) * 100,
            'stability' => $yy > 0 ? min(1, $xy ** 2 / ($xx * $yy)) : 0,
            'up' => $up, 'down' => $down,
        ];
    }

    /**
     * The input is the uninterrupted suffix ending on the requested session.
     *
     * @param  list<float>  $closes
     * @param  list<int>  $volumes
     * @param  list<float>  $highs
     * @param  list<float>  $lows
     * @return array<string,mixed>|null
     */
    public function analyze(array $closes, array $volumes, array $highs, array $lows, int $n): ?array
    {
        $prices = array_slice($closes, -($n + 1));
        $trend = $this->trend($prices);
        if (! $trend) {
            return null;
        }

        $sign = $trend['direction'];
        $matches = $sign > 0 ? $trend['up'] : $trend['down'];
        $volume = array_slice($volumes, -$n);
        $peak = $prices[0];
        $streak = $longest = $matchingVolume = 0;
        $drawdown = $positive = $negative = $largest = 0.0;
        $changes = [];
        for ($i = 1; $i <= $n; $i++) {
            $change = ($prices[$i] / $prices[$i - 1] - 1) * 100;
            $changes[] = $change;
            $positive += max(0, $change);
            $negative += min(0, $change);
            $largest = max($largest, abs($change));
            $peak = max($peak, $prices[$i]);
            $drawdown = min($drawdown, ($prices[$i] / $peak - 1) * 100);
            if ($change * $sign > 0) {
                $streak++;
                $matchingVolume += $volume[$i - 1];
                $longest = max($longest, $streak);
            } else {
                $streak = 0;
            }
        }

        $half = intdiv($n, 2);
        $acceleration = $sign * (array_sum(array_slice($changes, -$half)) - array_sum(array_slice($changes, 0, $half))) / $half;
        $priorVolume = array_sum(array_slice($volume, 0, $half));
        $recentVolume = array_sum(array_slice($volume, -$half));
        $validVolume = min($volume) > 0;
        $appearances = 1;
        $observations = min(self::HISTORY, count($closes) - $n);
        for ($offset = 1; $offset < $observations; $offset++) {
            $earlier = array_slice($closes, -($n + 1 + $offset), $n + 1);
            if (($this->trend($earlier)['direction'] ?? 0) === $sign) {
                $appearances++;
            }
        }

        $frames = [];
        foreach ([5, 20, 60] as $length) {
            if (count($closes) > $length && ($this->trend(array_slice($closes, -($length + 1)))['direction'] ?? 0) === $sign) {
                $frames[] = $length;
            }
        }
        $averages = [];
        foreach ([20, 50, 200] as $length) {
            $averages[$length] = count($closes) >= $length ? array_sum(array_slice($closes, -$length)) / $length : null;
        }
        $yearHighs = array_slice($highs, -252);
        $yearLows = array_slice($lows, -252);
        $high = count($yearHighs) === 252 && min($yearHighs) > 0 ? max($yearHighs) : null;
        $low = count($yearLows) === 252 && min($yearLows) > 0 ? min($yearLows) : null;
        $step = max(1, (int) ceil($n / 60));
        $line = [];
        foreach ($prices as $i => $price) {
            if ($i % $step === 0 || $i === $n) {
                $line[] = $price;
            }
        }

        return $trend + [
            'matches' => $matches, 'percent' => 100 * $matches / $n,
            'start' => $prices[0], 'close' => $prices[$n],
            'streak' => $streak, 'longest' => $longest, 'drawdown' => $drawdown,
            'avg_up' => $trend['up'] ? $positive / $trend['up'] : null,
            'avg_down' => $trend['down'] ? $negative / $trend['down'] : null,
            'acceleration' => $acceleration, 'largest' => $largest, 'jump' => round($largest, 6) >= 30,
            'participation' => $validVolume ? 100 * $matchingVolume / array_sum($volume) : null,
            'volume_ratio' => $validVolume ? $recentVolume / $priorVolume : null,
            'appearances' => $appearances, 'observations' => $observations, 'frames' => $frames,
            'averages' => $averages, 'high' => $high, 'low' => $low, 'line' => $line,
        ];
    }

    /**
     * @param  array<string,mixed>  $row
     * @return list<string>
     */
    public function classifications(array $row): array
    {
        $sign = $row['direction'];
        $average = $row['averages'][20];
        $enough = $row['observations'] >= 5;

        return array_keys(array_filter([
            'emerging' => $enough && $row['appearances'] <= 2 && $row['streak'] >= 2,
            'persistent' => $enough && $row['appearances'] >= 0.8 * $row['observations'],
            'accelerating' => $row['acceleration'] >= 0.1,
            'stable' => $row['stability'] >= 0.8,
            'volume' => $row['participation'] >= 60 && $row['volume_ratio'] >= 1.25,
            'benchmark' => $row['relative'] !== null && round($sign * $row['relative'], 8) > 0,
            'sector' => $row['sector_relative'] !== null && round($sign * $row['sector_relative'], 8) > 0,
            'multi' => count($row['frames']) >= 2,
            'extended' => $average && $sign * ($row['close'] / $average - 1) >= 0.1,
            'weakening' => $row['acceleration'] <= -0.1,
        ]));
    }
}
