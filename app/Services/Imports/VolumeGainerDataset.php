<?php

namespace App\Services\Imports;

class VolumeGainerDataset extends DailySnapshotDataset
{
    public function label(): string
    {
        return 'Volume gainers';
    }

    public function required(): array
    {
        return ['symbol', 'trade_date', 'volume', 'week1_change'];
    }

    protected function table(): string
    {
        return 'daily_volume_gainers';
    }

    public function dateColumn(): string
    {
        return 'trade_date';
    }

    protected function category(): string
    {
        return 'VG';
    }

    protected function archiveTotalColumn(): string
    {
        return 'total_vg';
    }

    protected function fields(): array
    {
        return [
            'volume' => ['number', 1.0e18],
            'week1_avg_volume' => ['number', 1.0e18],
            'week1_change' => ['number', 1.0e8],
            'week2_avg_volume' => ['number', 1.0e18],
            'week2_change' => ['number', 1.0e8],
            'ltp' => ['number', 1.0e10],
            'p_change' => ['number', 1.0e6],
            'turnover_lakhs' => ['number', 1.0e12],
            'sessions_seen' => ['int', 1],
            'confidence' => ['text', 10, '★'],
        ];
    }
}
