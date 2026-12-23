<?php

namespace Tests\Feature;

use App\Models\Daily52wHigh;
use App\Models\OhlcvBar;
use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HighPullbackScannerTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function high(string $symbol, string $date, float $price = 200, string $series = 'EQ'): Stock
    {
        $stock = Stock::firstOrCreate(['symbol' => $symbol], ['company_name' => $symbol.' & Co', 'series' => $series]);
        Daily52wHigh::create(['stock_id' => $stock->id, 'trade_date' => $date, 'high_price' => $price, 'ltp' => 150]);

        return $stock;
    }

    private function close(Stock $stock, string $date, float $price): void
    {
        OhlcvBar::create(['stock_id' => $stock->id, 'bar_date' => $date, 'close' => $price]);
    }

    public function test_latest_uses_last_high_and_common_close_with_inclusive_bounds_and_no_stale_or_future_prices(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $stock = $this->high('EXACT', '2026-12-14', 180);
        $this->high('EXACT', '2026-12-15');
        $this->close($stock, '2026-12-18', 180);
        $this->close($stock, '2026-12-21', 150);
        $this->close($this->high('BOUNDARY', '2026-12-11'), '2026-12-18', 189.5);
        $this->close($this->high('OUTSIDE', '2026-12-10'), '2026-12-18', 185);
        $this->close($this->high('STALE', '2026-12-11'), '2026-12-17', 185);
        $this->close($this->high('TODAY', '2026-12-11'), '2026-12-18', 185);
        $this->high('TODAY', '2026-12-18', 201);
        $this->close($this->high('ROUNDED', '2026-12-14', 500), '2026-12-18', 449.99);
        $this->close($this->high('SMALL', '2026-12-14', 200, 'SM'), '2026-12-18', 185);

        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.pullbacks', ['period' => 'week', 'min_drop' => 5.25, 'max_drop' => 10]))
            ->assertOk()->assertViewHas('asOf', '2026-12-18')->assertViewHas('missing', 1)
            ->assertViewHas('results', fn ($rows): bool => $rows->pluck('symbol')->all() === ['EXACT', 'BOUNDARY'])
            ->assertSeeInOrder(['EXACT & Co', '10.00%', '₹180.00', '₹200.00', '15 Dec 2026', 'BOUNDARY', '5.25%']);
    }

    public function test_week_checks_each_historical_high_on_the_next_recorded_session_when_needed(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $stock = $this->high('ALPHA', '2026-12-01');
        $this->high('ALPHA', '2026-12-02', 210);
        $this->high('ALPHA', '2026-12-15', 220);
        $this->close($stock, '2026-12-07', 100);
        $this->close($stock, '2026-12-09', 189);
        $this->close($stock, '2026-12-18', 140);

        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.pullbacks', ['mode' => 'after', 'period' => 'week', 'sort' => 'nearest']))
            ->assertOk()->assertViewHas('results', fn ($rows): bool => $rows->pluck('drop_pct')->all() === [5.5, 10.0])
            ->assertSeeInOrder(['5.50%', '9 Dec 2026', '1 Dec 2026', '10.00%', '9 Dec 2026', '2 Dec 2026']);
    }

    public function test_month_clamps_to_month_end_and_accepts_plain_archive_dates(): void
    {
        $this->travelTo('2026-05-05 12:00:00');
        $stock = Stock::create(['symbol' => 'CLAMP', 'series' => 'EQ']);
        DB::table('daily_52w_highs')->insert(['stock_id' => $stock->id, 'trade_date' => '2026-03-31', 'high_price' => 100]);
        DB::table('ohlcv_bars')->insert(['stock_id' => $stock->id, 'bar_date' => '2026-04-30', 'close' => 95]);
        $this->close($stock, '2026-05-04', 80);

        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.pullbacks', ['mode' => 'after', 'period' => 'month']))
            ->assertOk()->assertSeeInOrder(['CLAMP', '5.00%', '30 Apr 2026', '31 Mar 2026']);
    }

    public function test_custom_period_filters_by_board_company_and_excludes_missing_and_invalid_quotes(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        foreach (['ONE' => 180, 'TWO' => 0, 'THREE' => 201] as $symbol => $price) {
            $this->close($this->high($symbol, '2026-12-01', 200, 'SM'), '2026-12-04', $price);
        }
        $this->close($this->high('OTHER', '2026-12-01'), '2026-12-04', 185);
        $this->close($this->high('OLD', '2026-11-02', 200, 'SM'), '2026-12-04', 190);

        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.pullbacks', ['mode' => 'after', 'period' => 'custom', 'days' => 3, 'search' => '& Co', 'market_category' => 'SME']))
            ->assertOk()->assertViewHas('missing', 2)
            ->assertViewHas('results', fn ($rows): bool => $rows->pluck('symbol')->all() === ['ONE']);
    }

    public function test_pagination_preserves_filters_and_orders_equal_drops_by_symbol(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        for ($index = 31; $index > 0; $index--) {
            $this->close($this->high(sprintf('STOCK%02d', $index), '2026-12-14'), '2026-12-18', 180);
        }

        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.pullbacks', ['period' => 'custom', 'days' => 4, 'min_drop' => 10, 'max_drop' => 10, 'page' => 2]))
            ->assertOk()->assertViewHas('results', fn ($rows): bool => $rows->total() === 31 && $rows->pluck('symbol')->all() === ['STOCK31'])
            ->assertSee('period=custom&amp;days=4&amp;min_drop=10&amp;max_drop=10&amp;page=1', false);
    }

    public function test_as_of_defaults_to_today_in_india_and_shows_the_last_available_close(): void
    {
        $this->travelTo('2026-12-22 20:00:00 UTC');
        $this->close($this->high('EXAMPLE', '2026-12-10'), '2026-12-14', 180);
        $this->actingAs(User::factory()->subscribed('PRO')->create());

        $this->get(route('trading-engine.pullbacks'))
            ->assertOk()
            ->assertViewHas('asOf', '2026-12-23')
            ->assertSee('value="2026-12-23" selected>23 Dec 2026', false)
            ->assertSeeText('Daily closes through 14 Dec 2026')
            ->assertSeeText('EXAMPLE');

        $this->get(route('trading-engine.pullbacks', ['as_of' => '2026-12-23']))
            ->assertOk()->assertViewHas('scanDate', '2026-12-14');
        $this->get(route('trading-engine.pullbacks', ['as_of' => '2026-12-24']))
            ->assertSessionHasErrors('as_of');
    }

    public function test_no_closes_shows_missing_data_message(): void
    {
        $this->actingAs(User::factory()->subscribed('PRO')->create())->get(route('trading-engine.pullbacks'))
            ->assertOk()->assertSee('No daily closing prices available yet');
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $this->actingAs(User::factory()->subscribed('PRO')->create());
        $this->get(route('trading-engine.pullbacks', ['period' => 'custom', 'days' => 365, 'min_drop' => -1, 'max_drop' => 101, 'sort' => 'invalid', 'search' => ['bad']]))
            ->assertSessionHasErrors(['days', 'min_drop', 'max_drop', 'sort', 'search']);
        $this->get(route('trading-engine.pullbacks', ['min_drop' => 12, 'max_drop' => 10]))
            ->assertSessionHasErrors(['max_drop' => 'Maximum drop must be at least the minimum drop.']);
    }

    public function test_scanner_requires_sign_in_and_a_qualifying_plan(): void
    {
        $this->get(route('trading-engine.pullbacks'))->assertRedirect(route('login'));
        $this->actingAs(User::factory()->subscribed('STARTER')->create())->get(route('trading-engine.pullbacks'))
            ->assertRedirect(route('pricing.index', ['required_tier' => 'PRO']));
    }

    public function test_lowest_close_uses_only_the_completed_window_and_the_final_high_of_the_signal_day(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $stock = $this->high('DIP', '2026-12-01', 195);
        OhlcvBar::create(['stock_id' => $stock->id, 'bar_date' => '2026-12-01', 'high' => 200, 'close' => 150]);
        $this->close($stock, '2026-12-02', 180);
        $this->close($stock, '2026-12-03', 180);
        $this->close($stock, '2026-12-08', 197);
        $this->close($stock, '2026-12-09', 160);
        $this->high('DIP', '2026-12-03', 210);

        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.pullbacks', ['mode' => 'lowest', 'period' => 'week']))
            ->assertOk()->assertViewHas('results', fn ($rows): bool => $rows->total() === 1)
            ->assertSeeInOrder(['DIP & Co', '10.00%', '₹180.00', '2 Dec 2026', '₹200.00', '1 Dec 2026']);
    }

    public function test_as_of_limits_the_scan_and_reports_dates_without_high_lists(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $stock = $this->high('EARLIER', '2026-12-01');
        $this->close($stock, '2026-12-02', 190);
        $this->high('EARLIER', '2026-12-03', 210);
        $this->close($stock, '2026-12-04', 205);

        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.pullbacks', ['as_of' => '2026-12-02']))
            ->assertOk()->assertViewHas('gaps', ['2026-12-02'])
            ->assertSee('5.00%')->assertDontSee('₹210.00');
    }
}
