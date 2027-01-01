<?php

namespace Tests\Feature;

use App\Models\Daily52wHigh;
use App\Models\Stock;
use App\Models\User;
use App\Services\FeatureAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TimeframeBreakoutScannerTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 18:00:00');
    }

    /** @param array<int, int|null> $highs Highs indexed by sessions back from the scan date. */
    private function prices(string $symbol, int $close, array $highs, string $series = 'EQ', bool $active = true): Stock
    {
        $stock = Stock::create(['symbol' => $symbol, 'company_name' => $symbol.' Industries', 'series' => $series, 'is_active' => $active]);
        $date = CarbonImmutable::parse('2026-12-18');
        $bars = [];
        foreach ([0 => $close + 50] + $highs as $offset => $high) {
            $bars[] = [
                'stock_id' => $stock->id, 'bar_date' => $date->subWeekdays($offset)->toDateString(),
                'high' => $high, 'close' => $offset === 0 ? $close : 80,
                'volume' => 42000, 'source' => 'ANGEL',
            ];
        }
        DB::table('ohlcv_bars')->insert($bars);

        return $stock;
    }

    public function test_subscriber_can_open_the_scanner_without_running_it_and_access_obeys_the_existing_gate(): void
    {
        $url = route('trading-engine.breakouts');
        $this->get($url.'?scan=1')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get($url)->assertOk()->assertSee('Run scan')->assertViewHas('scan', null)
            ->assertDontSee('No daily closing prices');
        $this->get($url.'?scan=1')->assertOk()->assertSee('No daily closing prices');

        app(FeatureAccess::class)->save('trading_engine', false, ['pro' => true]);
        $this->get($url.'?scan=1')->assertRedirect(route('dashboard'))->assertSessionHas('warning');
    }

    public function test_one_scan_checks_each_window_against_its_own_prior_high_without_lookahead(): void
    {
        $highs = [1 => 100, 5 => 110, 21 => 120, 252 => 125, 253 => 300, -1 => 400] + array_fill(1, 252, 95);
        $this->prices('YEARLY', 150, $highs);
        $this->prices('MONTHLY', 125, $highs);
        $this->prices('WEEKLY', 120, $highs);
        $this->prices('DAILY', 110, $highs);
        $this->prices('TOUCH', 100, $highs);
        $this->prices('WICK', 99, $highs);
        $this->prices('INACTIVE', 170, $highs, active: false);
        $this->prices('SMALL', 170, $highs, 'SM');

        $url = route('trading-engine.breakouts', ['scan' => 1]);
        $this->actingAs(User::factory()->subscribed('PRO')->create())->get($url)->assertOk()
            ->assertViewHas('scan', fn ($scan): bool => $scan['counts'] === ['day' => 4, 'week' => 3, 'month' => 2, 'year' => 1])
            ->assertViewHas('results', fn ($rows): bool => $rows->pluck('symbol')->all() === ['YEARLY', 'MONTHLY', 'WEEKLY', 'DAILY'])
            ->assertSee('Latest close · 18 Dec 2026')->assertSee('Day · Week · Month · Year');
        $this->get($url.'&frame=year')->assertOk()
            ->assertSeeInOrder(['YEARLY Industries', '+20.00%', '₹150.00', '₹125.00', '42,000'])
            ->assertDontSee('MONTHLY Industries');
        $this->get($url.'&frame=week&search=weekly%20ind')->assertOk()
            ->assertViewHas('results', fn ($rows): bool => $rows->pluck('symbol')->all() === ['WEEKLY'])
            ->assertSee('+9.09%');
        $this->get($url.'&market_category=SME&frame=month')->assertOk()->assertSee('SMALL Industries')->assertSee('₹120.00');
    }

    public function test_missing_and_invalid_highs_cannot_create_breakouts_and_short_history_is_distinguished_from_zero_matches(): void
    {
        $this->prices('GAP', 110, [1 => 100, 2 => 95, 4 => 105, 5 => 102]);
        $this->prices('INVALID', 110, [1 => 70, 2 => 100, 3 => 95, 4 => 105, 5 => 102]);
        $this->prices('NULLHIGH', 110, [1 => null]);
        $this->prices('FLAT', 100, array_fill(1, 5, 100));
        $url = route('trading-engine.breakouts', ['scan' => 1]);
        $this->actingAs(User::factory()->subscribed('ELITE')->create())->get($url)->assertOk()
            ->assertViewHas('results', fn ($rows): bool => $rows->pluck('symbol')->all() === ['GAP']);
        $this->get($url.'&frame=week')->assertOk()->assertSee('No breakouts match');
        $this->get($url.'&frame=year')->assertOk()->assertSee('Year needs 253 sessions')->assertSee('Only 6 recorded');
    }

    public function test_an_exchange_session_missing_from_the_price_archive_is_not_skipped(): void
    {
        $stock = $this->prices('GAPPED', 110, [2 => 100]);
        Daily52wHigh::create(['stock_id' => $stock->id, 'trade_date' => '2026-12-17', 'high_price' => 150, 'ltp' => 140]);

        $this->actingAs(User::factory()->subscribed('PRO')->create())->get(route('trading-engine.breakouts', ['scan' => 1]))
            ->assertOk()->assertSee('No Main Board stocks have')->assertDontSee('GAPPED Industries');
    }

    public function test_pagination_keeps_the_selected_list_and_search_and_new_prices_replace_the_cached_snapshot(): void
    {
        foreach (range(1, 31) as $index) {
            $this->prices(sprintf('ACME%02d', $index), 110, array_fill(1, 5, 100));
        }
        $this->prices('OTHER', 120, array_fill(1, 5, 100));
        $url = route('trading-engine.breakouts', ['scan' => 1, 'frame' => 'week', 'search' => 'acme']);
        $this->actingAs(User::factory()->subscribed('PRO')->create())->get($url)
            ->assertOk()->assertSee('31 matches')->assertSee('ACME01 Industries')->assertDontSee('ACME31 Industries')
            ->assertViewHas('results', fn ($rows): bool => $rows->nextPageUrl() === $url.'&page=2');
        $this->get($url.'&page=2')->assertOk()->assertSee('ACME31 Industries')->assertDontSee('OTHER Industries');

        $this->prices('ACME32', 120, array_fill(1, 5, 100));
        $this->travel(91)->seconds();
        $this->get($url)->assertOk()->assertSee('32 matches')->assertSeeInOrder(['ACME32 Industries', 'ACME01 Industries']);
    }

    public function test_invalid_scan_settings_are_rejected(): void
    {
        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.breakouts', ['frame' => 'invalid', 'scan' => 2, 'market_category' => 'invalid', 'search' => str_repeat('x', 51)]))
            ->assertSessionHasErrors(['scan', 'frame', 'market_category', 'search']);
    }
}
