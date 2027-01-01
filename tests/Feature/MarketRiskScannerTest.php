<?php

namespace Tests\Feature;

use App\Models\Daily52wHigh;
use App\Models\OhlcvBar;
use App\Models\Stock;
use App\Models\User;
use App\Services\FeatureAccess;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MarketRiskScannerTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 15:30:00');
        Http::preventStrayRequests();
    }

    /** @param list<array{0: string, 1: string, 2?: string}> $stories */
    private function rss(array $stories): string
    {
        $rss = '<rss><channel>';
        foreach ($stories as $story) {
            [$title, $url] = $story;
            $date = $story[2] ?? now()->subHour()->toRfc7231String();
            $rss .= '<item><title>'.htmlspecialchars($title).' - Market Wire</title><link>'.htmlspecialchars($url).'</link>'
                .'<source>Market Wire</source><pubDate>'.$date.'</pubDate></item>';
        }

        return $rss.'</channel></rss>';
    }

    public function test_reading_the_page_never_starts_a_download_and_manual_scans_are_protected(): void
    {
        Http::fake();
        $url = route('trading-engine.avoid.news');
        $this->post($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.avoid'))->assertOk()->assertSee('Scan market news');
        $this->post($url, ['market_category' => 'invalid', 'reason' => [], 'search' => str_repeat('x', 101)])
            ->assertSessionHasErrors(['market_category', 'reason', 'search']);
        app(FeatureAccess::class)->save('trading_engine', false, ['pro' => true]);
        $this->post($url)->assertRedirect(route('dashboard'));

        Http::assertNothingSent();
    }

    public function test_market_headlines_are_scored_even_with_zero_stock_flags_and_shared_without_repeating_requests(): void
    {
        Http::fake(function (Request $request) {
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $items = match ($query['gl']) {
                'IN' => [
                    ['Nifty falls as inflation rises', 'https://example.com/slide'],
                    ['Sensex gains as inflation cools', 'https://example.com/gains'],
                    ['Will the rupee fall next week?', 'https://example.com/question'],
                    ['NIFTY falls as inflation rises!', 'https://example.com/repeat'],
                ],
                'GB' => [['Asian markets rise as oil prices surge', 'https://example.com/mixed']],
                'US' => [['Wall Street slumps on new tariffs', 'https://example.com/pressure']],
            };

            return Http::response($this->rss($items));
        });

        $filters = ['search' => 'EXAMPLE', 'reason' => 'volume', 'market_category' => 'SME'];
        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->post(route('trading-engine.avoid.news'), $filters)->assertRedirect(route('trading-engine.avoid', $filters));
        $this->get(route('trading-engine.avoid', $filters))->assertOk()->assertViewHas('totalRejected', 0)
            ->assertSee('Market Wire')->assertSee('Equity decline · Inflation pressure')->assertSee('Energy supply pressure')
            ->assertSee('https://example.com/pressure')->assertDontSee('https://example.com/repeat')
            ->assertViewHas('marketNews', fn ($news): bool => $news['groups']['India']['counts'] === ['negative' => 1, 'positive' => 1, 'unclear' => 1]
                && $news['groups']['Global']['counts'] === ['negative' => 1, 'mixed' => 1]);

        $this->actingAs(User::factory()->subscribed('ELITE')->create())
            ->post(route('trading-engine.avoid.news'))->assertSessionHas('news_reused', true);
        $this->artisan('insights:market-risk')->assertSuccessful();
        Http::assertSentCount(5);
    }

    public function test_expired_future_undated_and_unsafe_stories_are_excluded_and_html_is_escaped(): void
    {
        Http::fake(['news.google.com/*' => Http::response($this->rss([
            ['Future', 'https://example.com/future', now()->addHour()->toRfc7231String()],
            ['Old', 'https://example.com/old', now()->subHours(25)->toRfc7231String()],
            ['Missing', 'https://example.com/missing', ''],
            ['Invalid', 'javascript:alert(1)'],
            ['<script>unsafe()</script> Sensex rises', 'https://example.com/recent'],
        ]))]);

        $this->artisan('insights:market-risk')->assertSuccessful();
        $this->actingAs(User::factory()->subscribed('PRO')->create())->get(route('trading-engine.avoid'))
            ->assertOk()->assertSee('https://example.com/recent')->assertDontSee('<script>unsafe()', false)
            ->assertDontSee('https://example.com/future')->assertDontSee('https://example.com/old')
            ->assertDontSee('https://example.com/missing')->assertDontSee('javascript:alert');
        Http::assertSentCount(5);
    }

    public function test_partial_failures_preserve_recent_results_without_extending_their_age(): void
    {
        Http::fake(function (Request $request) {
            if (now()->minute === 30) {
                return Http::response($this->rss([['Rupee weakens', 'https://example.com/earlier', now()->subHours(23)->toRfc7231String()]]));
            }

            return str_contains($request->url(), 'gl=IN')
                ? Http::response('<html>Unavailable</html>')
                : Http::response($this->rss([['Nasdaq rises', 'https://example.com/new']]));
        });

        $this->artisan('insights:market-risk')->assertSuccessful();
        $this->travel(6)->minutes();
        $this->artisan('insights:market-risk')->assertSuccessful();
        $this->actingAs(User::factory()->subscribed('PRO')->create())->get(route('trading-engine.avoid'))
            ->assertOk()->assertSee('Partial coverage')->assertSee('Indian equities')
            ->assertSee('Rupee weakens')->assertSee('Saved')->assertSee('Nasdaq rises');
        $this->travel(65)->minutes();
        $this->get(route('trading-engine.avoid'))->assertOk()->assertDontSee('Rupee weakens')
            ->assertSee('Last check was over an hour ago')->assertSee('Nasdaq rises');
        Http::assertSentCount(10);
    }

    public function test_breadth_compares_only_main_board_stocks_with_both_closes_independently_of_stock_filters(): void
    {
        foreach (['UP' => 105, 'DOWN' => 90, 'FLAT' => 100, 'MISSING' => 0, 'SMALL' => 115] as $symbol => $close) {
            $stock = Stock::create(['symbol' => $symbol, 'series' => $symbol === 'SMALL' ? 'SM' : 'EQ']);
            OhlcvBar::create(['stock_id' => $stock->id, 'bar_date' => '2026-12-17', 'close' => 100]);
            OhlcvBar::create(['stock_id' => $stock->id, 'bar_date' => '2026-12-18', 'close' => $close]);
            OhlcvBar::create(['stock_id' => $stock->id, 'bar_date' => '2026-12-21', 'close' => 200]);
        }
        $this->actingAs(User::factory()->subscribed('PRO')->create())
            ->get(route('trading-engine.avoid', ['market_category' => 'SME', 'search' => 'SMALL']))
            ->assertOk()->assertSee('18 Dec 2026 vs 17 Dec 2026')->assertSee('3 of 4 stocks')
            ->assertSee('1 advanced')->assertSee('1 declined')->assertSee('1 unchanged');
    }

    public function test_a_missing_market_session_does_not_create_a_multi_day_breadth_reading(): void
    {
        $stock = Stock::create(['symbol' => 'GAP', 'series' => 'EQ']);
        OhlcvBar::create(['stock_id' => $stock->id, 'bar_date' => '2026-12-16', 'close' => 100]);
        OhlcvBar::create(['stock_id' => $stock->id, 'bar_date' => '2026-12-18', 'close' => 110]);
        Daily52wHigh::create(['stock_id' => $stock->id, 'trade_date' => '2026-12-17', 'high_price' => 105, 'ltp' => 104]);

        $this->actingAs(User::factory()->subscribed('ELITE')->create())->get(route('trading-engine.avoid'))
            ->assertOk()->assertSee('Waiting for two consecutive sessions')->assertDontSee('1 advanced');
    }

    public function test_outages_are_reported_without_disabling_technical_risk_flags(): void
    {
        Http::fake(['*gl=IN*' => Http::failedConnection(), '*' => Http::response('unavailable', 503)]);
        $this->artisan('insights:market-risk')->assertFailed();
        $this->actingAs(User::factory()->subscribed('PRO')->create())->get(route('trading-engine.avoid'))
            ->assertOk()->assertSee('All feeds unavailable')->assertSee('Risk flags from the screening rules');
    }
}
