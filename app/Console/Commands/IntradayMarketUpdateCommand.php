<?php

namespace App\Console\Commands;

use App\Services\DailyAnalysisService;
use App\Services\SystemSyncService;
use App\Services\TradingCalendarService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Refresh today's 52-week highs and volume gainers straight from NSE, without the heavier Bhavcopy
 * download. This is the same cumulative capture the admin "Update 52W + Volume" button runs, so the
 * three-times-a-day schedule keeps the live site current without anyone clicking. Holiday-aware, and
 * safe to run repeatedly: symbols already stored for the day are kept, never deleted.
 */
class IntradayMarketUpdateCommand extends Command
{
    protected $signature = 'nse:intraday-update {--force : Run even on a non-trading day}';

    protected $description = "Refresh today's 52-week highs and volume gainers from NSE (intraday, no Bhavcopy)";

    public function handle(DailyAnalysisService $analysis, TradingCalendarService $calendar): int
    {
        $tradeDate = Carbon::now('Asia/Kolkata')->toDateString();

        if (! $this->option('force') && ! $calendar->isTradingDay($tradeDate)) {
            $reason = $calendar->getNonTradingReason($tradeDate) ?: 'non-trading day';
            $this->warn("NSE is closed on {$tradeDate} ({$reason}). Nothing to update.");

            return self::SUCCESS;
        }

        $lock = Cache::lock(SystemSyncService::GLOBAL_SYNC_LOCK_KEY, 180);

        if (! $lock->get()) {
            $this->warn('Another NSE sync is already running; this intraday update was skipped.');

            return self::SUCCESS;
        }

        try {
            $result = $analysis->runDailyAnalysis($tradeDate, ['cumulative' => true, 'intraday_only' => true]);
        } finally {
            $lock->release();
        }

        $captured52wh = (int) ($result['current_52wh_count'] ?? 0);
        $capturedVg = (int) ($result['current_vg_count'] ?? 0);
        $total52wh = (int) ($result['52wh_count'] ?? 0);
        $totalVg = (int) ($result['vg_count'] ?? 0);

        if ($captured52wh > 0 || $capturedVg > 0) {
            $this->info("Updated from NSE: {$captured52wh} current 52-week highs, {$capturedVg} current volume gainers. Today now holds {$total52wh} highs and {$totalVg} gainers.");

            return self::SUCCESS;
        }

        // Returning SUCCESS keeps the scheduler quiet: an empty feed is expected now and then. A warning
        // is logged so that a server which can never reach NSE shows up plainly in the logs.
        $this->warn("NSE returned no rows for {$tradeDate}; existing data was kept. If every run reports this, this server cannot reach NSE.");
        Log::warning("Intraday NSE update captured no 52-week highs or volume gainers for {$tradeDate}.");

        return self::SUCCESS;
    }
}
