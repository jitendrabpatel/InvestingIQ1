<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Models\User;
use App\Services\FundFlows\FundFlowBuilder;
use App\Services\FundFlows\FundFlowSignals;
use App\Services\Insights\StockDirectoryImporter;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class RecentIpoTrackerTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-14 10:00:00');
    }

    public function test_the_directory_import_saves_official_listing_dates(): void
    {
        Stock::query()->create(['symbol' => 'OLDCO', 'company_name' => 'Old Co Limited', 'series' => 'EQ']);
        $csv = "SYMBOL,NAME OF COMPANY, SERIES, DATE OF LISTING, PAID UP VALUE, MARKET LOT, ISIN NUMBER, FACE VALUE\n"
            ."OLDCO,Old Co Limited,EQ,06-OCT-2008,5,1,INE144J01027,5\n"
            ."NEWIPO,New Ipo Limited,EQ,10-SEP-2026,10,1,INE999Z01018,10\n";

        app(StockDirectoryImporter::class)->importCsv($csv);

        $this->assertSame('2008-10-06', Stock::query()->where('symbol', 'OLDCO')->first()->listing_date->toDateString());
        $this->assertSame('2026-09-10', Stock::query()->where('symbol', 'NEWIPO')->first()->listing_date->toDateString());
    }

    public function test_recent_ipos_show_who_held_and_traded_them_after_listing(): void
    {
        $ipo = $this->stock('NEWIPO', 'New Ipo Limited', '2026-09-20');
        $this->stock('QUIETIPO', 'Quiet Ipo Limited', '2026-10-05');
        $this->stock('OLDCO', 'Old Co Limited', '2020-01-15');
        $this->stock('SMEIPO', 'Sme Ipo Limited', '2026-10-01', 'SM');

        foreach ([1, 2, 3] as $scheme) {
            $this->hold("Scheme {$scheme}", 'FC:1', '2026-08-01', 1000, null);
            $this->hold("Scheme {$scheme}", 'FC:1', '2026-09-01', 1000, null);
            $this->hold("Scheme {$scheme}", 'FC:1', '2026-10-01', 1000, null);
            $this->hold("Scheme {$scheme}", 'FC:50', '2026-09-01', 500, $ipo->id, 'New Ipo Limited');
        }
        $this->hold('Scheme 1', 'FC:50', '2026-10-01', 900, $ipo->id, 'New Ipo Limited');
        $this->hold('Scheme 2', 'FC:50', '2026-10-01', 500, $ipo->id, 'New Ipo Limited');
        app(FundFlowBuilder::class)->rebuild();

        $buying = app(FundFlowSignals::class)->recentIpos(3, null, false, 'buying');

        $this->assertSame(2, $buying['listed'], 'The old listing and the SME listing are not recent main-board IPOs.');
        $this->assertSame(1, $buying['not_held']);
        $this->assertCount(1, $buying['rows']);
        $row = $buying['rows'][0];
        $this->assertSame('NEWIPO', $row['symbol']);
        $this->assertSame(3, $row['holders_first']);
        $this->assertSame(2, $row['holders_now']);
        $this->assertSame(['Sep-26', 'Oct-26'], array_column($row['timeline'], 'label'));
        $this->assertSame(1, $row['buyers']);
        $this->assertSame(1, $row['sellers']);
        $this->assertSame(3, $row['opened']);

        $this->assertSame([], app(FundFlowSignals::class)->recentIpos(3, null, false, 'selling')['rows']);
    }

    public function test_a_wider_window_includes_older_listings(): void
    {
        $this->stock('OLDERIPO', 'Older Ipo Limited', '2026-07-01');

        $this->assertSame(0, app(FundFlowSignals::class)->recentIpos(3, null, false, 'buying')['listed']);
        $this->assertSame(1, app(FundFlowSignals::class)->recentIpos(6, null, false, 'buying')['listed']);
    }

    public function test_ipo_groups_use_the_listing_month_even_when_funds_first_report_them_later(): void
    {
        $this->hold('Scheme 1', 'FC:1', '2026-09-01', 1000, null);
        $this->hold('Scheme 1', 'FC:1', '2026-10-01', 1000, null);
        foreach ([
            ['JUL', '2026-07-20', 900],
            ['OCTA', '2026-10-05', 500],
            ['SEP', '2026-09-12', 300],
            ['OCTB', '2026-10-12', 200],
        ] as [$symbol, $date, $shares]) {
            $stock = $this->stock($symbol, $symbol.' Limited', $date);
            $this->hold('Scheme 1', 'FC:'.$symbol, '2026-10-01', $shares, $stock->id, $stock->company_name);
        }
        app(FundFlowBuilder::class)->rebuild();

        $this->actingAs(User::factory()->subscribed('ELITE')->create())
            ->get(route('mutual-funds.signals', ['view' => 'ipos']))
            ->assertOk()
            ->assertSeeTextInOrder([
                'Listed in October 2026', '2 stocks', 'OCTA Limited', 'OCTB Limited',
                'Listed in September 2026', '1 stock', 'SEP Limited',
                'Listed in July 2026', '1 stock', 'JUL Limited',
            ]);
    }

    public function test_the_page_lists_recent_ipos_for_the_advanced_plan_only(): void
    {
        $ipo = $this->stock('NEWIPO', 'New Ipo Limited', '2026-09-20');
        foreach ([1, 2] as $scheme) {
            $this->hold("Scheme {$scheme}", 'FC:1', '2026-08-01', 1000, null);
            $this->hold("Scheme {$scheme}", 'FC:50', '2026-09-01', 500, $ipo->id, 'New Ipo Limited');
        }
        app(FundFlowBuilder::class)->rebuild();

        $this->actingAs(User::factory()->subscribed('ELITE')->create())
            ->get(route('mutual-funds.signals', ['view' => 'ipos', 'ipo_window' => 3]))
            ->assertOk()
            ->assertSee('Recent IPOs')
            ->assertSee('New Ipo Limited')
            ->assertSee('Net flow since listing')
            ->assertSee('Scheme pattern')
            ->assertSee('id="ipo-history"', false)
            ->assertDontSee('Refresh IPO list');

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('mutual-funds.signals', ['view' => 'ipos']))
            ->assertOk()
            ->assertSee('Refresh IPO list');

        $this->actingAs(User::factory()->subscribed('STARTER')->create())
            ->get(route('mutual-funds.signals', ['view' => 'ipos']))
            ->assertRedirect();

        $this->actingAs(User::factory()->subscribed('ELITE')->create())
            ->get(route('mutual-funds.signals', ['view' => 'ipos', 'ipo_window' => 99]))
            ->assertSessionHasErrors('ipo_window');
    }

    public function test_the_ipo_dialog_data_shows_each_schemes_month_by_month_pattern(): void
    {
        $ipo = $this->stock('NEWIPO', 'New Ipo Limited', '2026-09-20');
        foreach ([1, 2, 3] as $scheme) {
            $this->hold("Scheme {$scheme}", 'FC:1', '2026-08-01', 1000, null);
            $this->hold("Scheme {$scheme}", 'FC:1', '2026-09-01', 1000, null);
            $this->hold("Scheme {$scheme}", 'FC:1', '2026-10-01', 1000, null);
            $this->hold("Scheme {$scheme}", 'FC:50', '2026-09-01', 500, $ipo->id, 'New Ipo Limited');
        }
        $this->hold('Scheme 1', 'FC:50', '2026-10-01', 900, $ipo->id, 'New Ipo Limited');
        $this->hold('Scheme 2', 'FC:50', '2026-10-01', 500, $ipo->id, 'New Ipo Limited');
        app(FundFlowBuilder::class)->rebuild();

        $response = $this->actingAs(User::factory()->subscribed('ELITE')->create())
            ->getJson(route('mutual-funds.signals.history', ['stock_key' => 'FC:50', 'from' => '2026-09-20', 'months' => 6]))
            ->assertOk()
            ->assertJsonPath('data.stock.name', 'New Ipo Limited')
            ->assertJsonPath('data.stock.listed', '20 Sep 2026')
            ->assertJsonPath('data.months.0.label', 'Sep-26')
            ->assertJsonPath('data.months.0.holders', 3)
            ->assertJsonPath('data.months.1.label', 'Oct-26')
            ->assertJsonPath('data.months.1.holders', 2);

        $schemes = collect($response->json('data.schemes'))->keyBy('scheme');
        $this->assertSame('Accumulating', $schemes['Scheme 1']['pattern']);
        $this->assertSame('Holding', $schemes['Scheme 2']['pattern']);
        $this->assertSame('Exited', $schemes['Scheme 3']['pattern']);
        $this->assertSame(900, $schemes['Scheme 1']['points']['2026-10-01']['shares']);
        $this->assertSame('add', $schemes['Scheme 1']['points']['2026-10-01']['action']);
        $this->assertSame('exit', $schemes['Scheme 3']['points']['2026-10-01']['action']);

        $this->actingAs(User::factory()->subscribed('STARTER')->create())
            ->getJson(route('mutual-funds.signals.history', ['stock_key' => 'FC:50']))
            ->assertRedirect();
    }

    public function test_only_admins_can_queue_an_ipo_refresh(): void
    {
        Queue::fake();

        $this->actingAs(User::factory()->subscribed('ELITE')->create())
            ->post(route('admin.fund-flows.refresh-ipos'))
            ->assertRedirect(route('dashboard'));
        Queue::assertNothingPushed();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.fund-flows.refresh-ipos'))
            ->assertRedirect(route('mutual-funds.signals', ['view' => 'ipos']));
        Queue::assertPushed(QueuedCommand::class);
    }

    private function stock(string $symbol, string $name, string $listed, string $series = 'EQ'): Stock
    {
        return Stock::query()->create(['symbol' => $symbol, 'company_name' => $name, 'series' => $series, 'listing_date' => $listed]);
    }

    private function hold(string $scheme, string $stockKey, string $month, int $shares, ?int $stockId, string $name = 'Other Stock'): void
    {
        DB::table('mutual_fund_holdings')->insert([
            'scheme_code' => crc32($scheme) % 100000,
            'scheme_name' => $scheme,
            'category' => 'Small Cap',
            'amc' => 'House '.substr($scheme, -1),
            'stock_id' => $stockId,
            'stock_key' => $stockKey,
            'stock_name' => $name,
            'month_label' => date('M-y', strtotime($month)),
            'holding_month' => $month,
            'shares' => $shares,
            'weight_pct' => 1,
            'value_cr' => $shares / 100,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
