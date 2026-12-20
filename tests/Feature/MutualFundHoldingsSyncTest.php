<?php

namespace Tests\Feature;

use App\Jobs\RunMutualFundSync;
use App\Models\MfSyncRun;
use App\Models\MutualFundHolding;
use App\Models\User;
use App\Services\MutualFundHoldingsSyncService;
use App\Services\MutualFundSyncRunner;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class MutualFundHoldingsSyncTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Sleep::fake();
    }

    public function test_sync_stores_the_latest_month_and_drops_stocks_the_fund_exited(): void
    {
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');
        $this->seedHolding('FC:999', 'Exited Corp', '2026-11-01', 'Nov-26');
        Http::fake(['*get_search_data*' => Http::response(['search_data' => []]), '*rupeevest.com/*' => Http::response($this->portfolioPayload())]);

        $run = $this->runSync();

        $this->assertSame('completed', $run->status);
        $this->assertDatabaseHas('mf_sync_items', ['mf_sync_run_id' => $run->id, 'scheme_code' => 1305, 'status' => 'done', 'rows' => 2]);
        $november = MutualFundHolding::query()->where('holding_month', '2026-11-01')->orderBy('stock_key')->get();
        $this->assertSame(['FC:100', 'FC:200'], $november->pluck('stock_key')->all());
        $this->assertSame('Mid Cap', $november->first()->category);
        $this->assertSame('HDFC AMC', $november->first()->amc);
        $this->assertSame(1000000, $november->first()->shares);
        $this->assertEquals('1000.00', $november->first()->value_cr);
        $this->assertSame(1, MutualFundHolding::query()->where('holding_month', '2026-10-01')->count());
    }

    public function test_a_failing_scheme_is_retried_then_listed_without_stopping_the_others(): void
    {
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26', 1400, 'Broken Fund');
        Http::fake([
            '*get_search_data*' => Http::response(['search_data' => []]),
            '*schemecode=1400*' => Http::response('busy', 500),
            '*rupeevest.com/*' => Http::response($this->portfolioPayload()),
        ]);

        $run = $this->runSync();

        $this->assertSame('completed_with_errors', $run->status);
        $this->assertDatabaseHas('mf_sync_items', ['scheme_code' => 1305, 'status' => 'done']);
        $this->assertDatabaseHas('mf_sync_items', ['scheme_code' => 1400, 'status' => 'failed', 'attempts' => 4]);
        $summary = app(MutualFundSyncRunner::class)->summary($run);
        $this->assertSame(1, $summary['summary']['failed']);
        $this->assertSame([1400], array_column($summary['failures'], 'scheme_code'));
    }

    public function test_only_the_failed_schemes_are_retried(): void
    {
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26', 1400, 'Broken Fund');
        $calls = [];
        $broken = true;
        Http::fake(function ($request) use (&$calls, &$broken) {
            if (str_contains($request->url(), 'get_search_data')) {
                return Http::response(['search_data' => []]);
            }
            $code = (int) $request['schemecode'];
            $calls[] = $code;

            return $code === 1400 && $broken ? Http::response('gone', 404) : Http::response($this->portfolioPayload());
        });
        $run = $this->runSync();
        $this->assertDatabaseHas('mf_sync_items', ['scheme_code' => 1400, 'status' => 'failed', 'attempts' => 1]);

        $broken = false;
        $calls = [];
        $runner = app(MutualFundSyncRunner::class);
        $this->assertTrue($runner->retryFailed($run));
        $runner->work($run->id);
        $runner->finish($run->id);

        $this->assertSame([1400], $calls);
        $this->assertSame('completed', $run->fresh()->status);
    }

    public function test_an_interrupted_sync_continues_with_the_schemes_not_yet_done(): void
    {
        config(['imports.mf_sync.job_seconds' => 0]);
        $this->seedHolding('FC:100', 'Old Corp', '2026-10-01', 'Oct-26');
        Http::fake(['*get_search_data*' => Http::response(['search_data' => []]), '*rupeevest.com/*' => Http::response($this->portfolioPayload())]);
        Queue::fake();
        $runner = app(MutualFundSyncRunner::class);
        $run = $runner->start();

        $runner->work($run->id);
        $this->assertDatabaseHas('mf_sync_items', ['scheme_code' => 1305, 'status' => 'pending']);
        Queue::assertPushed(RunMutualFundSync::class, 2);

        config(['imports.mf_sync.job_seconds' => 30]);
        $this->travel(10)->minutes();
        $this->artisan('imports:tick')->assertSuccessful();
        Queue::assertPushed(RunMutualFundSync::class, 3);
        $runner->work($run->id);

        $this->assertDatabaseHas('mf_sync_items', ['scheme_code' => 1305, 'status' => 'done']);
        $this->assertSame('finalizing', $run->fresh()->status);
        $this->assertSame($run->id, $runner->start()->id);
    }

    public function test_a_cut_short_answer_does_not_delete_stored_holdings(): void
    {
        for ($fincode = 1; $fincode <= 12; $fincode++) {
            $this->seedHolding("FC:{$fincode}", "Company {$fincode}", '2026-11-01', 'Nov-26');
        }
        Http::fake(['*get_search_data*' => Http::response(['search_data' => []]), '*rupeevest.com/*' => Http::response($this->portfolioPayload())]);

        $run = $this->runSync();

        $this->assertSame('completed_with_errors', $run->status);
        $this->assertSame(12, DB::table('mutual_fund_holdings')->count());
    }

    public function test_only_admins_can_start_the_sync(): void
    {
        Queue::fake();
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
            '*get_mf_portfolio_tracker*' => Http::response($this->portfolioPayload()),
        ]);
        $service = app(MutualFundHoldingsSyncService::class);

        $this->assertSame([777, 888], array_column($service->undiscoveredSchemes(), 'scheme_code'));

        $run = $this->runSync();

        $summary = app(MutualFundSyncRunner::class)->summary($run)['summary'];
        $this->assertSame(1, $summary['discovered']);
        $this->assertSame(1, $summary['skipped']);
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

    /** Runs a whole sync in this process, letting the retry waits pass. */
    private function runSync(): MfSyncRun
    {
        Queue::fake();
        $runner = app(MutualFundSyncRunner::class);
        $run = $runner->start();
        for ($pass = 0; $pass < 8 && $run->fresh()->status !== 'finalizing'; $pass++) {
            $runner->work($run->id);
            $this->travel(1)->hours();
        }
        $runner->finish($run->id);

        return $run->fresh();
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

    private function seedHolding(string $stockKey, string $stockName, string $month, string $label, int $schemeCode = 1305, string $schemeName = 'HDFC Mid Cap Fund-Reg(G)'): void
    {
        DB::table('mutual_fund_holdings')->insert([
            'created_at' => now(),
            'updated_at' => now(),
            'scheme_code' => $schemeCode,
            'scheme_name' => $schemeName,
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
