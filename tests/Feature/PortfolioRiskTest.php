<?php

namespace Tests\Feature;

use App\Models\Portfolio;
use App\Models\Stock;
use App\Models\StockEvent;
use App\Models\TradeSetup;
use App\Models\User;
use App\Services\FeatureAccess;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PortfolioRiskTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-18 11:30:00');
        Http::preventStrayRequests();
        config(['services.groq.key' => null, 'services.gemini.key' => null]);
    }

    private function portfolio(User $user, string $name = 'Growth'): Portfolio
    {
        return $user->portfolios()->create(['name' => $name, 'portfolio_type' => 'EQUITY']);
    }

    private function trade(Portfolio $portfolio, string $symbol, string $side = 'BUY'): Stock
    {
        $stock = Stock::firstOrCreate(['symbol' => $symbol], ['company_name' => $symbol.' Industries Limited', 'series' => 'EQ']);
        $portfolio->transactions()->create([
            'stock_id' => $stock->id, 'asset_type' => 'EQUITY', 'transaction_type' => $side,
            'instrument_key' => 'STOCK:'.$stock->id, 'symbol' => $symbol, 'instrument_name' => $stock->company_name,
            'transaction_date' => today(), 'quantity' => 10, 'unit_price' => 100, 'amount' => 1000,
        ]);

        return $stock;
    }

    private function story(Stock $stock, string $title, int $score, int $daysAgo): void
    {
        StockEvent::create([
            'stock_id' => $stock->id, 'source' => 'news', 'headline' => $title, 'sentiment' => $score,
            'event_date' => today('Asia/Kolkata')->subDays($daysAgo)->toDateString(),
            'external_id' => sha1($title), 'publisher' => 'Company Wire', 'url' => 'https://example.com/story',
        ]);
    }

    public function test_the_portfolio_link_shows_only_held_companies_and_their_own_risk_flags(): void
    {
        Http::fake();
        $user = User::factory()->subscribed('PRO')->create(['insights_scanned_on' => today('Asia/Kolkata')]);
        $portfolio = $this->portfolio($user);
        $held = $this->trade($portfolio, 'ACME');
        $this->trade($portfolio, 'QUIET');
        $sold = $this->trade($portfolio, 'SOLD');
        $this->trade($portfolio, 'SOLD', 'SELL');
        $this->trade($this->portfolio($user, 'Income'), 'SOLD');

        $this->story($held, 'ACME reports revenue growth', 1, 0);
        $this->story($held, 'ACME future news', -1, -1);
        $this->story($held, 'ACME CEO resigns', -2, 6);
        $this->story($held, 'Older event', -2, 7);
        $this->story($sold, 'SOLD investigation', -1, 1);
        foreach ([$held, $sold] as $stock) {
            TradeSetup::create(['stock_id' => $stock->id, 'trade_date' => '2026-12-18', 'entry_price' => 100,
                'stop_loss' => 90, 'status' => 'REJECTED', 'rejection_reason' => $stock->symbol.' low volume']);
        }

        $url = route('trading-engine.avoid.portfolio', $portfolio->id);
        $this->actingAs($user)->get(route('portfolio.index', ['portfolio' => $portfolio->id]))->assertOk()->assertSee($url);
        $this->get(route('trading-engine.avoid'))->assertOk()->assertSee($url)->assertDontSee('ACME CEO resigns');
        $this->get($url.'?reason=volume')->assertOk()
            ->assertSee('Scan portfolio & market')->assertSee('1 of 2 holdings with news')->assertSee('2 stories')
            ->assertSeeInOrder(['ACME CEO resigns', 'QUIET', 'No recent company news saved.'])
            ->assertSee(route('portfolio.scanner', ['selection' => $portfolio->id, 'stock' => $held->id, 'type' => 'news', 'days' => 7]))
            ->assertSee('ACME low volume')->assertViewHas('totalRejected', 1)
            ->assertDontSee('SOLD investigation')->assertDontSee('SOLD low volume')->assertDontSee('Older event')->assertDontSee('ACME future news');
        Http::assertNothingSent();
    }

    public function test_one_background_scan_refreshes_both_company_and_market_news_and_skips_sold_stocks(): void
    {
        $user = User::factory()->subscribed('ELITE')->create();
        $portfolio = $this->portfolio($user);
        $this->trade($portfolio, 'ACME');
        $this->trade($portfolio, 'CLOSED');
        $this->trade($portfolio, 'CLOSED', 'SELL');
        Http::fake(function (Request $request) {
            if (! str_contains($request->url(), 'news.google.com/rss/')) {
                return Http::response('Unavailable', 503);
            }
            parse_str(parse_url($request->url(), PHP_URL_QUERY), $query);
            $title = str_contains($query['q'], 'ACME') ? 'ACME Industries CEO resigns' : 'Nifty falls on tariffs';

            return Http::response('<rss><channel><item><title>'.$title.'</title><link>https://example.com/rss</link><pubDate>'
                .now()->subHour()->toRfc7231String().'</pubDate></item></channel></rss>');
        });

        $this->actingAs($user)->postJson(route('trading-engine.avoid.portfolio.run', $portfolio->id))
            ->assertAccepted()->assertJsonPath('total', 1);
        $this->getJson(route('portfolio.scanner.status', $portfolio->id))->assertOk()->assertJsonPath('state', 'done');
        $this->get(route('trading-engine.avoid.portfolio', $portfolio->id))->assertOk()
            ->assertSee('ACME Industries CEO resigns')->assertSee('1 with negative headlines')
            ->assertSee('Nifty falls on tariffs')->assertSee('Partial update');
        $this->get(route('trading-engine.avoid'))->assertOk()->assertSee('Nifty falls on tariffs')->assertDontSee('ACME Industries CEO resigns');
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'CLOSED'));
    }

    public function test_empty_or_inaccessible_portfolios_never_start_a_scan(): void
    {
        Http::fake();
        $user = User::factory()->subscribed('PRO')->create();
        $portfolio = $this->portfolio($user);
        $url = route('trading-engine.avoid.portfolio', $portfolio->id);
        $run = route('trading-engine.avoid.portfolio.run', $portfolio->id);
        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->subscribed('PRO')->create())->get($url)->assertNotFound();
        $this->postJson($run)->assertNotFound();
        $this->actingAs($user)->get($url)->assertOk()->assertSee('no open equity positions')->assertDontSee('Scan portfolio & market');
        $this->postJson($run)->assertUnprocessable();
        app(FeatureAccess::class)->save('portfolio_insights', false, ['pro' => true]);
        $this->get($url)->assertRedirect(route('dashboard'));
        $this->postJson($run)->assertStatus(503);
        $this->get(route('trading-engine.avoid'))->assertOk()->assertDontSee($url);
        Http::assertNothingSent();
    }
}
