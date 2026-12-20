<?php

namespace App\Services\Imports;

class PriceHistoryDataset extends StockDailyDataset
{
    public function label(): string
    {
        return 'Price history (OHLCV)';
    }

    public function required(): array
    {
        return ['symbol', 'bar_date', 'close'];
    }

    protected function table(): string
    {
        return 'ohlcv_bars';
    }

    public function dateColumn(): string
    {
        return 'bar_date';
    }

    protected function fields(): array
    {
        return [
            'open' => ['number', 1.0e10],
            'high' => ['number', 1.0e10],
            'low' => ['number', 1.0e10],
            'close' => ['number', 1.0e10],
            'volume' => ['int', 0],
            'source' => ['text', 20, 'NSE'],
        ];
    }
}
