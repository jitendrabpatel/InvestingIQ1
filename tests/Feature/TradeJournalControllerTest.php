<?php

namespace Tests\Feature;

use App\Models\Daily52wHigh;
use App\Models\DailyVolumeGainer;
use App\Models\OhlcvBar;
use App\Models\Stock;
use App\Models\TradeJournal;
use App\Models\User;
use App\Services\ArchiveMarketDataService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Tests\TestCase;

class TradeJournalControllerTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_open_journal_trade_shows_mark_to_market_from_latest_archive_quote(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $stock = Stock::create(['symbol' => 'JSONJOURNAL', 'company_name' => 'JSON Journal Ltd', 'series' => 'EQ']);
        Daily52wHigh::create([
            'stock_id' => $stock->id,
            'trade_date' => '2026-11-23',
            'ltp' => 120,
            'p_change' => 2,
        ]);
        TradeJournal::create([
            'stock_id' => $stock->id,
            'entry_date' => '2026-11-20',
            'entry_price' => 100,
            'stop_loss' => 95,
            'quantity' => 5,
            'status' => 'OPEN',
        ]);

        $response = $this->actingAs($admin)->get(route('journal.index'));

        $response->assertOk()
            ->assertSee('JSONJOURNAL')
            ->assertSee('120.00')
            ->assertViewHas('trades', function ($trades): bool {
                $trade = $trades->getCollection()->first();

                return $trade->market_price === 120.0
                    && $trade->market_price_date === '2026-11-23'
                    && $trade->unrealized_pnl === 100.0;
            });
    }

    public function test_latest_quote_lookup_reads_only_the_latest_positive_price_and_prefers_same_day_ohlcv(): void
    {
        $stock = Stock::create(['symbol' => 'LATESTQUOTE', 'company_name' => 'Latest Quote Ltd', 'series' => 'EQ']);
        Daily52wHigh::create(['stock_id' => $stock->id, 'trade_date' => '2026-11-20', 'ltp' => 110]);
        Daily52wHigh::create(['stock_id' => $stock->id, 'trade_date' => '2026-11-23', 'ltp' => 0]);
        DailyVolumeGainer::create(['stock_id' => $stock->id, 'trade_date' => '2026-11-21', 'ltp' => 115]);
        OhlcvBar::create(['stock_id' => $stock->id, 'bar_date' => '2026-11-21', 'close' => 117, 'high' => 118, 'low' => 114]);

        $quote = app(ArchiveMarketDataService::class)->latestQuotesForStockIds([$stock->id])->get($stock->id);

        $this->assertSame(117.0, $quote->price);
        $this->assertSame('2026-11-21', $quote->price_date);
        $this->assertSame('OHLCV close', $quote->source);
    }

    public function test_trade_journal_can_filter_by_market_category(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $etf = Stock::create([
            'symbol' => 'BANKETF',
            'company_name' => 'Mirae Asset Nifty Bank ETF',
            'series' => 'EQ',
            'asset_class' => 'EQUITY',
        ]);
        $ordinaryStock = Stock::create([
            'symbol' => 'JETFREIGHT',
            'company_name' => 'Jet Freight Logistics',
            'series' => 'EQ',
            'asset_class' => 'EQUITY',
        ]);

        foreach ([$etf, $ordinaryStock] as $stock) {
            TradeJournal::create([
                'stock_id' => $stock->id,
                'entry_date' => '2026-11-20',
                'entry_price' => 100,
                'stop_loss' => 95,
                'quantity' => 1,
                'status' => 'OPEN',
            ]);
        }

        $response = $this->actingAs($admin)->get(route('journal.index', [
            'market_category' => 'ETF',
        ]));

        $response->assertOk()
            ->assertSee('BANKETF')
            ->assertDontSee('JETFREIGHT')
            ->assertViewHas('trades', fn ($trades): bool => $trades->total() === 1);
    }

    public function test_users_only_see_and_change_their_own_journal_entries(): void
    {
        $owner = $this->starterUser();
        $otherUser = $this->starterUser();
        $ownerStock = Stock::create(['symbol' => 'OWNERSTOCK', 'company_name' => 'Owner Stock Ltd', 'series' => 'EQ']);
        $otherStock = Stock::create(['symbol' => 'OTHERSTOCK', 'company_name' => 'Other Stock Ltd', 'series' => 'EQ']);
        $ownerTrade = $this->tradeFor($owner, $ownerStock);
        $otherTrade = $this->tradeFor($otherUser, $otherStock);

        $this->actingAs($owner)->get(route('journal.index'))
            ->assertOk()
            ->assertSee('OWNERSTOCK')
            ->assertDontSee('OTHERSTOCK')
            ->assertViewHas('totalTrades', 1);

        $this->actingAs($owner)->put(route('journal.update', $otherTrade), [
            'status' => 'WON',
            'exit_price' => 120,
        ])->assertNotFound();

        $this->actingAs($owner)->delete(route('journal.destroy', $otherTrade))
            ->assertNotFound();

        $this->assertDatabaseHas('trade_journal', ['id' => $otherTrade->id, 'status' => 'OPEN']);
    }

    public function test_legacy_unassigned_journal_entries_are_visible_only_to_admins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $user = $this->starterUser();
        $stock = Stock::create(['symbol' => 'LEGACYTRADE', 'company_name' => 'Legacy Trade Ltd', 'series' => 'EQ']);
        $legacyTrade = $this->tradeFor(null, $stock);

        $this->actingAs($user)->get(route('journal.index'))
            ->assertOk()
            ->assertDontSee('LEGACYTRADE')
            ->assertViewHas('totalTrades', 0);

        $this->actingAs($admin)->get(route('journal.index'))
            ->assertOk()
            ->assertSee('LEGACYTRADE')
            ->assertViewHas('totalTrades', 1);

        $this->actingAs($user)->put(route('journal.update', $legacyTrade), [
            'status' => 'WON',
            'exit_price' => 120,
        ])->assertNotFound();
    }

    public function test_new_journal_entries_are_attached_to_the_signed_in_user(): void
    {
        $user = $this->starterUser();

        $this->actingAs($user)->post(route('journal.store'), [
            'symbol' => 'NEWJOURNAL',
            'entry_date' => '2026-11-20',
            'entry_price' => 100,
            'stop_loss' => 95,
            'quantity' => 2,
            'status' => 'OPEN',
        ])->assertRedirect(route('journal.index'));

        $this->assertDatabaseHas('trade_journal', [
            'user_id' => $user->id,
            'stock_id' => Stock::query()->where('symbol', 'NEWJOURNAL')->value('id'),
        ]);
    }

    private function starterUser(): User
    {
        return User::factory()->create([
            'role' => 'starter',
            'subscription_tier' => 'STARTER',
            'subscription_status' => 'ACTIVE',
            'subscription_ends_at' => now()->addMonth(),
        ]);
    }

    private function tradeFor(?User $user, Stock $stock): TradeJournal
    {
        return TradeJournal::create([
            'user_id' => $user?->id,
            'stock_id' => $stock->id,
            'entry_date' => '2026-11-20',
            'entry_price' => 100,
            'stop_loss' => 95,
            'quantity' => 1,
            'status' => 'OPEN',
        ]);
    }
}
