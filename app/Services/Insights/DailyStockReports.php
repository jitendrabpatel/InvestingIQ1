<?php

namespace App\Services\Insights;

use App\Models\Stock;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class DailyStockReports
{
    public const LIMIT = 10;

    /**
     * Return the number of distinct reports opened today, or null for an eleventh stock.
     * Serialize requests on the account so two devices cannot both take the last slot.
     */
    public function open(User $user, Stock $stock): ?int
    {
        return DB::transaction(function () use ($user, $stock): ?int {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail(['id']);
            $date = now('Asia/Kolkata')->toDateString();
            $reports = DB::table('daily_stock_reports')->where('user_id', $user->id);
            $opened = (clone $reports)->where('report_date', $date)->pluck('stock_id');
            if ($opened->contains($stock->id)) {
                return $opened->count();
            }
            if ($opened->count() >= self::LIMIT) {
                return null;
            }

            if ($opened->isEmpty()) {
                $reports->where('report_date', '<', $date)->delete();
            }
            DB::table('daily_stock_reports')->insert([
                'user_id' => $user->id,
                'report_date' => $date,
                'stock_id' => $stock->id,
            ]);

            return $opened->count() + 1;
        });
    }

    /** @return list<string> */
    public function symbols(User $user): array
    {
        return DB::table('daily_stock_reports')
            ->join('stocks', 'stocks.id', '=', 'daily_stock_reports.stock_id')
            ->where('daily_stock_reports.user_id', $user->id)
            ->where('report_date', now('Asia/Kolkata')->toDateString())
            ->orderBy('stocks.symbol')->pluck('stocks.symbol')->all();
    }
}
