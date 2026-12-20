<?php

namespace App\Services\Imports;

class FiftyTwoWeekHighDataset extends DailySnapshotDataset
{
    public function label(): string
    {
        return '52-week highs';
    }

    public function required(): array
    {
        return ['symbol', 'trade_date', 'consecutive_days'];
    }

    protected function table(): string
    {
        return 'daily_52w_highs';
    }

    public function dateColumn(): string
    {
        return 'trade_date';
    }

    protected function category(): string
    {
        return '52WH';
    }

    protected function archiveTotalColumn(): string
    {
        return 'total_52wh';
    }

    protected function fields(): array
    {
        return [
            'ltp' => ['number', 1.0e10],
            'high_price' => ['number', 1.0e10],
            'prev_close' => ['number', 1.0e10],
            'change_val' => ['number', 1.0e10],
            'p_change' => ['number', 1.0e6],
            'prev_52w_high' => ['number', 1.0e10],
            'prev_52w_date' => ['text', 30],
            'consecutive_days' => ['int', 1],
            'total_appearances_30d' => ['int', 1],
            'is_new' => ['bool'],
        ];
    }
}
