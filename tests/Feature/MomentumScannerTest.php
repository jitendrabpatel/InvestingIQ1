<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Models\User;
use App\Services\MomentumMetrics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MomentumScannerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const DATES = ['2026-12-17', '2026-12-18', '2026-12-21', '2026-12-22', '2026-12-23', '2026-12-24'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 12:00:00');
    }

    /** @param list<float|int|null> $prices
     * @param  list<string>  $dates
     */
    private function prices(string $symbol, array $prices, string $sector = 'Power', array $dates = self::DATES): Stock
    {
        $stock = Stock::create(['symbol' => $symbol, 'company_name' => $symbol.' Limited', 'sector' => $sector, 'series' => 'EQ']);
        $bars = [];
        foreach ($prices as $i => $close) {
            if ($close !== null) {
                $bars[] = [
                    'stock_id' => $stock->id, 'bar_date' => $dates[$i], 'close' => $close,
                    'high' => $close + 1, 'low' => $close - 1, 'volume' => $i < 4 ? 100 : 200,
                ];
            }
        }
        DB::table('ohlcv_bars')->insert($bars);

        return $stock;
    }

    private function login(): void
    {
        $this->travelTo('2026-12-31 12:00:00');
        $this->actingAs(User::factory()->subscribed('STARTER')->create());
    }

    public function test_both_directions_inherit_dashboard_access_and_menu_links(): void
    {
        foreach (['momentum.gainers', 'momentum.losers'] as $route) {
            $this->get(route($route))->assertRedirect(route('login'));
        }
        $this->actingAs(User::factory()->create());
        $this->get(route('momentum.gainers'))->assertRedirect();
        $this->get(route('momentum.losers'))->assertRedirect();
        $this->login();
        $this->get(route('dashboard'))->assertOk()->assertSee(route('momentum.gainers'))->assertSee(route('momentum.losers'));
        $this->get(route('momentum.gainers'))->assertOk()->assertSeeText('20 sessions and one prior close');
    }

    public function test_gainers_require_frequency_direction_and_slope_and_use_complete_peer_returns_before_search(): void
    {
        $this->prices('ALPHA', [100, 110, 99, 99, 110, 121]);
        $this->prices('FLAT', [100, 100, 100, 100, 100, 100]);
        $this->prices('SPIKE', [100, 100, 100, 100, 100, 150], 'Retail');
        $this->prices('FADING', [100, 150, 140, 110, 111, 112], 'Retail');
        $this->prices('LOSS', [100, 101, 102, 103, 90, 80], 'Retail');
        $this->prices('GAP', [100, 110, null, 115, 120, 125]);
        $this->login();

        $response = $this->get(route('momentum.gainers', ['period' => 5, 'search' => 'alpha', 'benchmark' => 'symbol', 'benchmark_symbol' => 'flat']))
            ->assertOk()->assertSeeText('ALPHA Limited')->assertSeeText('Sector Leaders')->assertSeeText('Volume-Confirmed Gainers');
        $scan = $response->viewData('scan');
        $this->assertSame(1, $scan['qualified']);
        $this->assertSame(5, $scan['complete']);
        $this->assertSame(1, $scan['incomplete']);
        $row = $response->viewData('results')->sole();
        $this->assertSame(3, $row['up']);
        $this->assertSame(1, $row['down']);
        $this->assertSame(2, $row['streak']);
        $this->assertSame(2, $row['longest']);
        $this->assertEqualsWithDelta(21, $row['return'], 0.0001);
        $this->assertEqualsWithDelta(-10, $row['drawdown'], 0.0001);
        $this->assertEqualsWithDelta(-10, $row['avg_down'], 0.0001);
        $this->assertEqualsWithDelta(10.37037, $row['avg_up'], 0.0001);
        $this->assertEqualsWithDelta(21, $row['sector_relative'], 0.0001);
        $this->assertEqualsWithDelta(21, $row['relative'], 0.0001);
        $this->assertEqualsWithDelta(71.42857, $row['participation'], 0.0001);
        $this->assertNull($row['high']);
        $this->assertNull($row['averages'][20]);
        $this->get(route('momentum.gainers', ['period' => 5, 'minimum' => 61]))->assertSeeText('No matching stocks');
    }

    public function test_losers_compare_recorded_sessions_across_a_weekend_with_no_future_data_or_later_sector_updates(): void
    {
        $dates = [...self::DATES, '2026-12-28'];
        $stock = $this->prices('DECLINE', [100, 90, 80, 85, 80, 75, 250], 'Power', $dates);
        $this->prices('PEER', [100, 100, 100, 100, 100, 100, 80], 'Power', $dates);
        $this->prices('SHOCK', [100, 100, 100, 100, 100, 40, 30], 'Retail', $dates);
        $this->login();
        $stock->update(['sector' => 'Retail']);
        $query = ['period' => 'range', 'from' => '2026-12-18', 'as_of' => '2026-12-27'];
        $response = $this->get(route('momentum.losers', $query))->assertOk()->assertSeeText('DECLINE')->assertDontSeeText('DECLINE Limited')
            ->assertDontSeeText('SHOCK Limited')->assertDontSeeText('Open price chart');
        $scan = $response->viewData('scan');
        $this->assertSame(5, $scan['sessions']);
        $this->assertSame('2026-12-24', $scan['through']);
        $this->assertSame('2026-12-17', $scan['base']);
        $row = $response->viewData('results')->sole();
        $this->assertEquals(-25, $row['return']);
        $this->assertSame(4, $row['down']);
        $this->assertSame(2, $row['longest']);
        $this->assertNull($row['sector_relative']);
        $this->assertEqualsWithDelta(-28.33333, $scan['benchmarkReturn'], 0.0001);
        $this->assertNotContains('benchmark', $row['tags']);
        $custom = $this->get(route('momentum.losers', ['as_of' => '2026-12-24', 'period' => 'custom', 'sessions' => 5, 'benchmark' => 'symbol', 'benchmark_symbol' => 'PEER']))->assertOk();
        $this->assertContains('benchmark', $custom->viewData('results')->sole()['tags']);
    }

    public function test_all_windows_count_rolling_appearances_and_long_period_indicators_only_when_covered(): void
    {
        $dates = [];
        $start = CarbonImmutable::parse('2025-10-01');
        for ($i = 0; $i <= 261; $i++) {
            $dates[] = $start->addWeekdays($i)->toDateString();
        }
        $this->prices('STRONG', range(100, 361), 'Retail', $dates);
        $this->prices('WEAK', range(361, 100), 'Retail', $dates);
        $this->login();
        foreach (MomentumMetrics::PERIODS as $length) {
            $result = $this->get(route('momentum.gainers', ['period' => $length]))->assertOk();
            $row = $result->viewData('results')->sole();
            $this->assertSame($length, $row['streak']);
            $this->assertSame(10, $row['appearances']);
            $this->assertSame([5, 20, 60], $row['frames']);
            $this->assertEquals(362, $row['high']);
            $this->assertEquals(109, $row['low']);
            $this->assertEquals(261.5, $row['averages'][200]);
            $this->assertContains('persistent', $row['tags']);
            $this->assertContains('multi', $row['tags']);
        }
        $this->get(route('momentum.losers', ['tag' => 'persistent', 'benchmark' => 'median']))
            ->assertOk()->assertSeeText('Persistent Losers')->assertSeeText('Sector Laggards');
    }

    public function test_a_matching_snapshot_prevents_treating_a_market_wide_gap_as_a_single_return(): void
    {
        $stock = $this->prices('MISSING', [100, 102, null, 104, 106, 108]);
        DB::table('daily_volume_gainers')->insert(['trade_date' => '2026-12-21', 'stock_id' => $stock->id]);
        $this->login();
        $this->get(route('momentum.gainers', ['period' => 5]))
            ->assertOk()->assertSeeText('daily closes are missing')->assertDontSeeText('MISSING Limited');
    }

    public function test_large_daily_moves_can_be_excluded_and_missing_benchmarks_do_not_create_signals(): void
    {
        $this->prices('JUMP', [100, 130, 135, 140, 145, 150]);
        $this->prices('STEADY', [100, 101, 102, 103, 104, 105]);
        $this->login();
        $query = ['period' => 5, 'benchmark' => 'symbol', 'benchmark_symbol' => 'ABSENT'];
        $this->get(route('momentum.gainers', $query))
            ->assertOk()->assertSeeText('Check 30.0% daily move')->assertSeeText('No matching history');
        $response = $this->get(route('momentum.gainers', $query + ['exclude_jumps' => 1, 'board' => 'MAIN_BOARD', 'sector' => 'Power']))->assertOk();
        $row = $response->viewData('results')->sole();
        $this->assertSame('STEADY', $row['symbol']);
        $this->assertNull($row['relative']);
        $this->assertNotContains('benchmark', $row['tags']);
        $this->assertContains('stable', $row['tags']);
        $this->assertEqualsWithDelta(0.98, $row['slope'], 0.01);
        $this->assertGreaterThan(0.99, $row['stability']);
    }

    public function test_emerging_and_accelerating_trends_can_overlap_without_counting_unavailable_windows(): void
    {
        $dates = [...self::DATES, '2026-12-28', '2026-12-29', '2026-12-30', '2026-12-31'];
        $this->prices('RISING', [104, 103, 102, 101, 100, 99, 98, 99, 104, 112], 'Retail', $dates);
        $this->login();
        $row = $this->get(route('momentum.gainers', ['period' => 5, 'tag' => 'emerging']))
            ->assertOk()->viewData('results')->sole();
        $this->assertSame(5, $row['observations']);
        $this->assertSame(1, $row['appearances']);
        $this->assertContains('accelerating', $row['tags']);
        $this->assertNotContains('persistent', $row['tags']);
    }

    public function test_market_wide_scan_fits_the_database_cache_packet_limit_for_both_pages(): void
    {
        config(['cache.default' => 'database']);
        $this->login();
        for ($i = 1; $i <= 1200; $i++) {
            $prices = $i % 2 === 0 ? [100, 101, 102, 103, 104, 105] : [105, 104, 103, 102, 101, 100];
            $this->prices('TEST'.$i, $prices);
        }

        $gainers = $this->get(route('momentum.gainers', ['period' => 5]))->assertOk();
        $this->assertSame(600, $gainers->viewData('results')->total());
        $largest = DB::table('cache')->where('key', 'like', '%momentum:%')->max(DB::raw('length(value)'));
        $this->assertNotNull($largest);
        $this->assertLessThan(1048576, $largest);

        $losers = $this->get(route('momentum.losers', ['period' => 5, 'page' => 2]))->assertOk();
        $this->assertSame(600, $losers->viewData('results')->total());
        $this->assertEqualsWithDelta(-4.7619, $losers->viewData('results')->first()['return'], 0.0001);
    }

    public function test_partial_latest_session_flags_unpriced_stocks_and_counts_angel_prices_on_losers(): void
    {
        $this->prices('DOWN', [106, 105, 104, 103, 102, 101]);
        $this->prices('WAITING', [116, 115, 114, 113, 112, null]);
        DB::table('ohlcv_bars')->where('bar_date', '2026-12-24')->update(['source' => 'ANGEL']);
        $this->login();
        $response = $this->get(route('momentum.losers', ['period' => 5]))
            ->assertOk()->assertSeeText('View previous session')->assertDontSeeText('Manage Angel One history')
            ->assertSeeText('DOWN Limited')->assertDontSeeText('WAITING Limited');
        $this->assertSame(1, $response->viewData('scan')['missingLatest']);
        $this->assertSame(1, $response->viewData('results')->sole()['angelBars']);
        $this->assertSame(1, $response->viewData('scan')['withAngel']);
        $this->assertSame('2026-12-23', $response->viewData('scan')['previous']);
    }

    public function test_bad_windows_and_unsafe_sort_parameters_are_rejected(): void
    {
        $this->login();
        $this->getJson(route('momentum.gainers', ['period' => 'custom', 'sessions' => 1, 'sort' => 'symbol desc', 'minimum' => 10, 'as_of' => '2027-01-01']))
            ->assertUnprocessable()->assertJsonValidationErrors(['sessions', 'sort', 'minimum', 'as_of']);
        $this->getJson(route('momentum.losers', ['period' => 'range', 'from' => '2026-12-22', 'as_of' => '2026-12-20', 'benchmark' => 'symbol']))
            ->assertUnprocessable()->assertJsonValidationErrors(['from', 'benchmark_symbol']);
    }
}
