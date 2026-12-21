<?php

namespace Tests\Feature;

use App\Services\DailyAnalysisService;
use App\Services\SystemSyncService;
use App\Services\TradingCalendarService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use Tests\TestCase;

class IntradayMarketUpdateCommandTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_it_runs_a_cumulative_intraday_capture_on_a_trading_day(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 11:30:00', 'Asia/Kolkata'));
        $calendar = Mockery::mock(TradingCalendarService::class);
        $calendar->shouldReceive('isTradingDay')->once()->with('2026-11-23')->andReturn(true);
        $analysis = Mockery::mock(DailyAnalysisService::class);
        $analysis->shouldReceive('runDailyAnalysis')
            ->once()
            ->with('2026-11-23', ['cumulative' => true, 'intraday_only' => true])
            ->andReturn(['current_52wh_count' => 4, 'current_vg_count' => 6, '52wh_count' => 40, 'vg_count' => 55]);
        $this->instance(TradingCalendarService::class, $calendar);
        $this->instance(DailyAnalysisService::class, $analysis);

        $this->artisan('nse:intraday-update')
            ->expectsOutputToContain('Updated from NSE: 4 current 52-week highs, 6 current volume gainers')
            ->assertSuccessful();
    }

    public function test_it_skips_on_a_non_trading_day(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 11:30:00', 'Asia/Kolkata'));
        $calendar = Mockery::mock(TradingCalendarService::class);
        $calendar->shouldReceive('isTradingDay')->once()->andReturn(false);
        $calendar->shouldReceive('getNonTradingReason')->andReturn('Weekend');
        $analysis = Mockery::mock(DailyAnalysisService::class);
        $analysis->shouldNotReceive('runDailyAnalysis');
        $this->instance(TradingCalendarService::class, $calendar);
        $this->instance(DailyAnalysisService::class, $analysis);

        $this->artisan('nse:intraday-update')
            ->expectsOutputToContain('NSE is closed')
            ->assertSuccessful();
    }

    public function test_force_runs_even_on_a_non_trading_day(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 11:30:00', 'Asia/Kolkata'));
        $calendar = Mockery::mock(TradingCalendarService::class);
        $calendar->shouldNotReceive('isTradingDay');
        $analysis = Mockery::mock(DailyAnalysisService::class);
        $analysis->shouldReceive('runDailyAnalysis')->once()
            ->andReturn(['current_52wh_count' => 1, 'current_vg_count' => 0, '52wh_count' => 1, 'vg_count' => 0]);
        $this->instance(TradingCalendarService::class, $calendar);
        $this->instance(DailyAnalysisService::class, $analysis);

        $this->artisan('nse:intraday-update --force')->assertSuccessful();
    }

    public function test_it_skips_when_another_sync_holds_the_lock(): void
    {
        config(['cache.default' => 'array']);
        $this->travelTo(Carbon::parse('2026-11-23 11:30:00', 'Asia/Kolkata'));
        $calendar = Mockery::mock(TradingCalendarService::class);
        $calendar->shouldReceive('isTradingDay')->once()->andReturn(true);
        $analysis = Mockery::mock(DailyAnalysisService::class);
        $analysis->shouldNotReceive('runDailyAnalysis');
        $this->instance(TradingCalendarService::class, $calendar);
        $this->instance(DailyAnalysisService::class, $analysis);

        $lock = Cache::lock(SystemSyncService::GLOBAL_SYNC_LOCK_KEY, 180);
        $lock->get();

        try {
            $this->artisan('nse:intraday-update')
                ->expectsOutputToContain('Another NSE sync is already running')
                ->assertSuccessful();
        } finally {
            $lock->release();
        }
    }

    public function test_an_empty_feed_keeps_existing_data_and_still_succeeds(): void
    {
        $this->travelTo(Carbon::parse('2026-11-23 11:30:00', 'Asia/Kolkata'));
        $calendar = Mockery::mock(TradingCalendarService::class);
        $calendar->shouldReceive('isTradingDay')->once()->andReturn(true);
        $analysis = Mockery::mock(DailyAnalysisService::class);
        $analysis->shouldReceive('runDailyAnalysis')->once()
            ->andReturn(['current_52wh_count' => 0, 'current_vg_count' => 0, '52wh_count' => 12, 'vg_count' => 30]);
        $this->instance(TradingCalendarService::class, $calendar);
        $this->instance(DailyAnalysisService::class, $analysis);

        $this->artisan('nse:intraday-update')
            ->expectsOutputToContain('NSE returned no rows')
            ->assertSuccessful();
    }
}
