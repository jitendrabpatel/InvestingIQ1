<?php

namespace App\Services\Imports;

use App\Models\DataArchive;
use App\Models\DataImport;
use App\Services\DailyAnalysisService;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** A daily list (52-week highs, volume gainers) that has date-wise summaries and archive entries. */
abstract class DailySnapshotDataset extends StockDailyDataset
{
    abstract protected function category(): string;

    abstract protected function archiveTotalColumn(): string;

    public function finalise(DataImport $import): void
    {
        if ($import->period_from === null) {
            return;
        }

        $from = $import->period_from->toDateString();
        $to = $import->period_to->toDateString();
        $dates = $this->storedDates()->whereDate('trade_date', '>=', $from)->whereDate('trade_date', '<=', $to)->pluck('trade_date');
        // The next stored day compares itself with the last imported one.
        $next = $this->storedDates()->whereDate('trade_date', '>', $to)->limit(1)->pluck('trade_date');

        $daily = app(DailyAnalysisService::class);
        foreach ($dates->merge($next) as $value) {
            $date = substr((string) $value, 0, 10);
            $daily->deriveDailySummary($date, $this->category());

            $archive = DataArchive::query()->whereDate('trade_date', $date)->first()
                ?? new DataArchive(['trade_date' => $date, 'source' => 'UPLOAD', 'status' => 'COMPLETE']);
            $archive->{$this->archiveTotalColumn()} = DB::table($this->table())->whereDate('trade_date', $date)->count();
            $archive->save();
        }
    }

    private function storedDates(): Builder
    {
        return DB::table($this->table())->select('trade_date')->distinct()->orderBy('trade_date');
    }
}
