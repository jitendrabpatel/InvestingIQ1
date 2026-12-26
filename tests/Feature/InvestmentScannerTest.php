<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Models\StockEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InvestmentScannerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_scan_imports_watchlist_events_and_surfaces_unavailable_sources(): void
    {
        $this->freezeTime();
        config(['services.groq.key' => null]);
        $user = User::factory()->create();
        $list = $user->watchlists()->create(['name' => 'Long term']);
        $stock = $this->stock('ACME');
        $list->stocks()->attach($stock->id);
        Http::fake([
            'www.bseindia.com/*' => Http::response('<rss><channel><item><title>ACME Industries Limited (500000)</title><link>https://example.org/filing</link><description>Resignation of Chief Financial Officer</description><pubDate>'.now('Asia/Kolkata')->format('d-M-Y H:i:s').'</pubDate></item></channel></rss>'),
            'nsearchives.nseindia.com/content/equities/bulk.csv' => Http::response("Date,Symbol,Security Name,Client Name,Buy/Sell,Quantity Traded,Trade Price\n".today('Asia/Kolkata')->format('d-M-Y').',ACME,Acme Industries,SBI MUTUAL FUND,BUY,10000,200'),
            '*' => Http::response('Unavailable', 503),
        ]);
        $this->actingAs($user)->get(route('watchlists.index'))->assertOk()->assertSee(route('watchlists.scanner'));
        $this->postJson(route('watchlists.scanner.run', $list->id))->assertAccepted()->assertJsonPath('total', 1);
        $this->getJson(route('watchlists.scanner.status', $list->id))->assertOk()->assertJsonPath('state', 'done');
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'ACME.NS'));
        $this->assertDatabaseHas('stock_events', ['stock_id' => $stock->id, 'source' => 'announcement']);
        $this->get(route('watchlists.scanner'))->assertOk()->assertSee('Partial update')->assertSee('SBI MUTUAL FUND');
        $this->get(route('watchlists.scanner', ['type' => 'resignation']))->assertOk()
            ->assertSee('Resignation of Chief Financial Officer')->assertDontSee('SBI MUTUAL FUND');
    }

    public function test_stock_and_topic_filters_never_expand_the_watchlist(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $list = $user->watchlists()->create(['name' => 'Ideas']);
        $stock = $this->stock('ACME');
        $other = $this->stock('HIDDEN');
        $list->stocks()->attach($stock->id);
        $this->event($other, 'Private selection');
        $this->event($stock, 'QIP placement approved');
        $this->event($stock, 'Receipt of order for a new contract');
        $this->event($stock, 'Court order on disputed contract');
        $this->event($stock, 'Sub-division of shares');
        $this->event($stock, 'Dividend and bonus shares', 'news', -1);
        $this->actingAs($user)->get(route('watchlists.scanner', ['type' => 'qip']))->assertOk()
            ->assertSee('QIP placement approved')->assertDontSee('Dividend and bonus shares');
        $this->get(route('watchlists.scanner', ['type' => 'news', 'sentiment' => 'negative']))->assertOk()
            ->assertSee('Dividend and bonus shares')->assertDontSee('QIP placement approved');
        $this->get(route('watchlists.scanner', ['type' => 'order']))->assertOk()
            ->assertSee('Receipt of order for a new contract')->assertDontSee('Court order on disputed contract');
        $this->get(route('watchlists.scanner', ['type' => 'split']))->assertOk()
            ->assertSee('Sub-division of shares')->assertDontSee('Dividend and bonus shares');
        foreach (['bonus', 'dividend'] as $type) {
            $this->get(route('watchlists.scanner', ['type' => $type]))->assertOk()
                ->assertSee('Dividend and bonus shares')->assertDontSee('QIP placement approved');
        }
        $this->get(route('watchlists.scanner', ['stock' => $other->id]))->assertOk()
            ->assertDontSee('Private selection')->assertSee('No saved events');
        $this->get(route('watchlists.scanner', ['type' => 'invalid']))->assertSessionHasErrors('type');
    }

    public function test_portfolio_scan_skips_closed_positions_even_when_held_elsewhere(): void
    {
        $this->freezeTime();
        $user = User::factory()->create();
        $portfolio = $user->portfolios()->create(['name' => 'Growth', 'portfolio_type' => 'EQUITY']);
        $other = $user->portfolios()->create(['name' => 'Other', 'portfolio_type' => 'EQUITY']);
        $held = $this->stock('HELD');
        $sold = $this->stock('SOLD');
        foreach ([[$portfolio, $held, 'BUY'], [$portfolio, $sold, 'BUY'], [$portfolio, $sold, 'SELL'], [$other, $sold, 'BUY']] as [$account, $stock, $side]) {
            $account->transactions()->create([
                'stock_id' => $stock->id, 'asset_type' => 'EQUITY', 'transaction_type' => $side,
                'instrument_key' => 'STOCK:'.$stock->id, 'symbol' => $stock->symbol, 'instrument_name' => $stock->company_name,
                'transaction_date' => today(), 'quantity' => 10, 'unit_price' => 100, 'amount' => 1000,
            ]);
        }
        $this->event($held, 'Rights issue announced');
        $this->event($sold, 'Rights issue cancelled');
        $this->actingAs($user)->get(route('portfolio.scanner', ['selection' => $portfolio->id, 'type' => 'rights']))
            ->assertOk()->assertSee('Rights issue announced')->assertDontSee('Rights issue cancelled');
        Http::fake([
            'nsearchives.nseindia.com/content/equities/block.csv' => Http::response("Date,Symbol,Security Name,Client Name,Buy/Sell,Quantity Traded,Trade Price\n".today('Asia/Kolkata')->format('d-M-Y').',HELD,Held Industries,Example Buyer,BUY,10000,200'),
            '*' => Http::response('Unavailable', 503),
        ]);
        $this->postJson(route('portfolio.scanner.run', $portfolio->id))->assertAccepted()->assertJsonPath('total', 1);
        $this->get(route('portfolio.scanner', ['selection' => $portfolio->id, 'type' => 'block_deal']))
            ->assertOk()->assertSee('Example Buyer')->assertSee('Bulk deals —')->assertDontSee('Rights issue announced');
        Http::assertSent(fn ($request): bool => str_contains($request->url(), 'HELD.NS'));
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'SOLD.NS'));
    }

    public function test_only_owners_can_view_start_or_poll_a_scan(): void
    {
        $owner = User::factory()->create();
        $list = $owner->watchlists()->create(['name' => 'Ideas']);
        $portfolio = $owner->portfolios()->create(['name' => 'Portfolio', 'portfolio_type' => 'EQUITY']);
        $this->get(route('watchlists.scanner'))->assertRedirect();
        $this->actingAs(User::factory()->create());
        foreach (['watchlists' => $list->id, 'portfolio' => $portfolio->id] as $module => $id) {
            $this->get(route($module.'.scanner', ['selection' => $id]))->assertNotFound();
            $this->postJson(route($module.'.scanner.run', $id))->assertNotFound();
            $this->getJson(route($module.'.scanner.status', $id))->assertNotFound();
        }
        $this->actingAs($owner)->postJson(route('watchlists.scanner.run', $list->id))->assertUnprocessable();
    }

    private function stock(string $symbol): Stock
    {
        return Stock::create(['symbol' => $symbol, 'company_name' => $symbol.' Industries Limited', 'asset_class' => 'EQUITY', 'series' => 'EQ']);
    }

    private function event(Stock $stock, string $headline, string $source = 'announcement', int $score = 1): void
    {
        StockEvent::create(['stock_id' => $stock->id, 'source' => $source, 'headline' => $headline,
            'external_id' => sha1($headline), 'event_date' => today('Asia/Kolkata')->toDateString(), 'sentiment' => $score]);
    }
}
