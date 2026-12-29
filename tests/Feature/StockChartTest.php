<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockChartTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Stock $stock;

    protected function setUp(): void
    {
        parent::setUp();
        $this->stock = Stock::create(['symbol' => 'CHARTCO', 'company_name' => 'Chart Company', 'series' => 'EQ', 'asset_class' => 'EQUITY']);
    }

    public function test_stock_charts_require_login_and_do_not_consume_a_daily_report(): void
    {
        $url = route('stocks.chart', $this->stock->symbol);
        $this->getJson($url)->assertUnauthorized();
        $user = User::factory()->subscribed('PRO')->create();
        $list = $user->watchlists()->create(['name' => 'Momentum']);
        $list->stocks()->attach($this->stock->id);

        $this->actingAs($user)->get(route('watchlists.index'))->assertOk()
            ->assertSee($url)->assertSee('id="stock-chart"', false);
        $this->get($url)->assertOk()->assertSeeText('Weekly')->assertSeeText('Monthly')
            ->assertSeeText('EMA 20')->assertSeeText('EMA 200')->assertSeeText('TradingView Lightweight Charts')
            ->assertDontSeeText('Import price history');
        $this->getJson($url)->assertOk()->assertJsonPath('symbol', 'CHARTCO')->assertJsonPath('candles', []);
        $this->getJson($url.'?interval=minute')->assertUnprocessable();
        $this->getJson(route('stocks.chart', 'MISSING'))->assertNotFound();
        $this->assertDatabaseEmpty('daily_stock_reports');
    }

    public function test_admin_chart_links_to_the_price_history_import(): void
    {
        $importUrl = route('admin.imports.index', ['dataset' => 'ohlcv']);
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('stocks.chart', $this->stock->symbol))->assertOk()->assertSee($importUrl.'#import-panel');
        $this->get($importUrl)->assertOk()->assertSee('value="ohlcv" selected', false);
    }

    public function test_weekly_and_monthly_candles_use_the_trading_sessions_and_iso_week_year(): void
    {
        foreach ([
            ['2021-01-04', 133, 139, 129, 136, 45],
            ['2020-12-31', 120, 150, 98, 135, 60],
            ['2020-12-30', 100, 125, 91, 120, 40],
            ['2021-01-01', 135, 138, 128, 130, 80],
            ['2021-01-05', null, 120, 90, 110, 11],
            ['2021-01-06', 90, 100, 91, 115, 20],
        ] as [$date, $open, $high, $low, $close, $volume]) {
            DB::table('ohlcv_bars')->insert(compact('open', 'high', 'low', 'close', 'volume') + [
                'bar_date' => $date, 'stock_id' => $this->stock->id,
            ]);
        }

        $this->actingAs(User::factory()->subscribed('PRO')->create());
        $url = route('stocks.chart', $this->stock->symbol);
        $this->getJson($url)->assertOk()->assertJsonCount(4, 'candles')->assertJsonPath('candles.0.time', '2020-12-30');
        $this->getJson($url.'?interval=week')->assertOk()->assertJsonCount(2, 'candles')
            ->assertJsonPath('candles.0', ['time' => '2020-12-30', 'end' => '2021-01-01', 'open' => 100, 'high' => 150,
                'low' => 91, 'close' => 130, 'volume' => 180, 'ema20' => null, 'ema200' => null]);
        $this->getJson($url.'?interval=month')->assertOk()->assertJsonCount(2, 'candles')
            ->assertJsonPath('candles.0.volume', 100)->assertJsonPath('candles.1.volume', 125)
            ->assertJsonPath('candles.1.open', 135)->assertJsonPath('candles.1.close', 136);
    }

    public function test_averages_are_seeded_only_after_the_required_number_of_candles_and_then_weighted(): void
    {
        $rows = [];
        foreach (range(0, 200) as $index) {
            $price = $index === 200 ? 201 : 100;
            $rows[] = [
                'stock_id' => $this->stock->id, 'bar_date' => now()->subDays(201 - $index)->toDateString(),
                'open' => $price, 'high' => $price, 'low' => $price, 'close' => $price, 'volume' => 0,
            ];
        }
        DB::table('ohlcv_bars')->insert($rows);
        $url = route('stocks.chart', $this->stock->symbol);
        $result = $this->actingAs(User::factory()->subscribed()->create())->getJson($url)
            ->assertOk()->assertJsonPath('candles.18.ema20', null)->assertJsonPath('candles.19.ema20', 100)
            ->assertJsonPath('candles.198.ema200', null)->assertJsonPath('candles.199.ema200', 100);
        $this->assertEqualsWithDelta(100 + 202 / 201, $result->json('candles.200.ema200'), 0.000001);
        $this->assertEqualsWithDelta(100 + 202 / 21, $result->json('candles.200.ema20'), 0.000001);
        $this->getJson($url.'?interval=week')->assertJsonPath('candles.19.ema20', 100)->assertJsonPath('candles.19.ema200', null);
    }
}
