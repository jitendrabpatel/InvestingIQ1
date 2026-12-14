<?php

namespace Tests\Feature;

use App\Models\MutualFundHolding;
use App\Models\User;
use App\Services\MutualFundHoldingsSyncService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MutualFundHoldingsSyncTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sync_stores_the_latest_month_and_drops_stocks_the_fund_exited(): void
    {
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');
        $this->seedHolding('FC:999', 'Exited Corp', '2026-11-01', 'Nov-26');
        Http::fake(['*rupeevest.com/*' => Http::response($this->portfolioPayload())]);

        $result = app(MutualFundHoldingsSyncService::class)->syncSchemes([1305]);

        $this->assertSame(['synced' => 1, 'failed' => 0, 'rows' => 2], $result);
        $november = MutualFundHolding::query()->where('holding_month', '2026-11-01')->orderBy('stock_key')->get();
        $this->assertSame(['FC:100', 'FC:200'], $november->pluck('stock_key')->all());
        $this->assertSame('Mid Cap', $november->first()->category);
        $this->assertSame('HDFC AMC', $november->first()->amc);
        $this->assertSame(1000000, $november->first()->shares);
        $this->assertEquals('1000.00', $november->first()->value_cr);
        $this->assertSame(1, MutualFundHolding::query()->where('holding_month', '2026-10-01')->count());
    }

    public function test_a_failing_scheme_is_counted_and_does_not_stop_the_sync(): void
    {
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');
        Http::fake(['*rupeevest.com/*' => Http::response('error', 500)]);

        $result = app(MutualFundHoldingsSyncService::class)->syncSchemes([1305]);

        $this->assertSame(['synced' => 0, 'failed' => 1, 'rows' => 0], $result);
    }

    public function test_only_admins_can_start_the_sync(): void
    {
        Bus::fake();
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');

        $this->actingAs(User::factory()->subscribed('ELITE')->create())
            ->postJson(route('admin.mutual-funds.sync'))
            ->assertRedirect(route('dashboard'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)
            ->postJson(route('admin.mutual-funds.sync'))
            ->assertStatus(202)
            ->assertJsonPath('state', 'running');
    }

    public function test_the_sync_button_is_shown_to_admins_only(): void
    {
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');

        $this->actingAs(User::factory()->subscribed('ELITE')->create())
            ->get(route('mutual-funds.index', ['market_category' => 'ALL']))
            ->assertOk()
            ->assertDontSee('mf-sync-button', false);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('mutual-funds.index', ['market_category' => 'ALL']))
            ->assertOk()
            ->assertSee('mf-sync-button', false);
    }

    public function test_discovery_adds_new_equity_schemes_and_remembers_the_rest(): void
    {
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');
        Http::fake([
            '*get_search_data*' => Http::response(['search_data' => [
                ['schemecode' => 1305, 's_name1' => 'HDFC Mid Cap Fund-Reg(G)', 'fund_house' => 'HDFC AMC'],
                ['schemecode' => 777, 's_name1' => 'New Small Cap Fund-Reg(G)', 'fund_house' => 'New AMC'],
                ['schemecode' => 888, 's_name1' => 'Some Liquid Fund-Reg(G)', 'fund_house' => 'New AMC'],
            ]]),
            '*get_mf_portfolio_tracker*schemecode=777*' => Http::response($this->portfolioPayload('Equity : Small Cap')),
            '*get_mf_portfolio_tracker*schemecode=888*' => Http::response($this->portfolioPayload('Debt : Liquid')),
        ]);
        $service = app(MutualFundHoldingsSyncService::class);

        $entries = $service->undiscoveredSchemes();
        $this->assertSame([777, 888], array_column($entries, 'scheme_code'));

        $result = $service->discoverSchemes($entries);

        $this->assertSame(['discovered' => 1, 'failed' => 0, 'rows' => 2], $result);
        $added = MutualFundHolding::query()->where('scheme_code', 777)->get();
        $this->assertSame(['Small Cap'], $added->pluck('category')->unique()->values()->all());
        $this->assertSame('New AMC', $added->first()->amc);
        $this->assertSame(0, MutualFundHolding::query()->where('scheme_code', 888)->count());
        $this->assertSame([], array_column($service->undiscoveredSchemes(), 'scheme_code'));
    }

    public function test_classifications_map_to_the_existing_category_names(): void
    {
        $service = app(MutualFundHoldingsSyncService::class);

        $this->assertSame('Mid Cap', $service->categoryFor('Equity : Mid Cap'));
        $this->assertSame('Large & Mid Cap', $service->categoryFor('Equity : Large & Mid Cap'));
        $this->assertSame('Index Funds / ETFs', $service->categoryFor('Equity : ETFs'));
        $this->assertSame('Equity - Other', $service->categoryFor('Equity : Childrens Fund'));
        $this->assertNull($service->categoryFor('Hybrid : Aggressive Hybrid'));
        $this->assertNull($service->categoryFor('Debt : Liquid'));
    }

    /**
     * @return array<string, mixed>
     */
    private function portfolioPayload(string $classification = 'Equity : Mid Cap'): array
    {
        return [
            'fund_info' => [['s_name' => 'HDFC Mid Cap Fund', 'aumtotal' => 10000, 'classification' => $classification]],
            'month_name' => ['Nov-26', 'Oct-26'],
            'stock_mapping' => ['100' => 'Old Corp', '200' => 'New Corp'],
            'stock_data' => [
                [
                    ['fincode' => 100, 'noshares' => 1000000, 'percent_aum' => '10.00'],
                    ['fincode' => 200, 'noshares' => 500, 'percent_aum' => '1.50'],
                ],
                [
                    ['fincode' => 100, 'noshares' => 900000, 'percent_aum' => '9.00'],
                ],
            ],
        ];
    }

    private function seedHolding(string $stockKey, string $stockName, string $month, string $label): void
    {
        DB::table('mutual_fund_holdings')->insert([
            'created_at' => now(),
            'updated_at' => now(),
            'scheme_code' => 1305,
            'scheme_name' => 'HDFC Mid Cap Fund-Reg(G)',
            'category' => 'Mid Cap',
            'amc' => 'HDFC AMC',
            'stock_key' => $stockKey,
            'fincode' => substr($stockKey, 3),
            'stock_name' => $stockName,
            'month_label' => $label,
            'holding_month' => $month,
            'shares' => 10,
            'weight_pct' => 1,
            'value_cr' => 1,
        ]);
    }
}
