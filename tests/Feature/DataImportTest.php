<?php

namespace Tests\Feature;

use App\Jobs\AssembleDataImport;
use App\Jobs\FinalizeDataImport;
use App\Models\DataImport;
use App\Models\User;
use App\Services\Imports\DataImportProcessor;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class DataImportTest extends TestCase
{
    use LazilyRefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Queue::fake();
        config(['queue.default' => 'database', 'imports.chunk_bytes' => 65536, 'imports.batch_rows' => 3]);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    public function test_only_admins_can_reach_imports_and_downloads(): void
    {
        $this->actingAs(User::factory()->subscribed('ELITE')->create());

        $this->get(route('admin.imports.index'))->assertRedirect(route('dashboard'));
        $this->get(route('admin.imports.export', '52wh'))->assertRedirect(route('dashboard'));
        $this->postJson(route('admin.imports.begin'), [])->assertRedirect(route('dashboard'));
    }

    public function test_the_admin_page_lists_months_that_can_be_downloaded(): void
    {
        $this->seedHigh('AAA', '2026-12-01');

        $this->actingAs($this->admin)->get(route('admin.imports.index'))
            ->assertOk()
            ->assertSeeText('Dec 2026')
            ->assertSee(route('admin.imports.export', ['dataset' => '52wh', 'month' => '2026-12']), false);
    }

    public function test_an_upload_resumes_where_it_stopped_and_ignores_a_repeated_piece(): void
    {
        $contents = str_repeat('x', 65536).str_repeat('y', 100);
        $import = $this->begin('52wh', $contents)->assertCreated()->json();
        $this->assertSame(2, $import['total_chunks']);

        $this->sendPiece($import['id'], 0, substr($contents, 0, 65536))->assertAccepted();
        $this->sendPiece($import['id'], 0, substr($contents, 0, 65536))->assertAccepted()->assertJsonPath('uploaded_chunks', 1);
        $this->begin('52wh', $contents)->assertOk()->assertJsonPath('id', $import['id'])->assertJsonPath('uploaded_chunks', 1);
        $this->begin('52wh', 'another file')->assertStatus(409);

        $this->sendPiece($import['id'], 1, substr($contents, 65536), hash('sha256', 'damaged'))
            ->assertStatus(422)->assertJsonPath('retry', true);
        $this->sendPiece($import['id'], 1, substr($contents, 65536))->assertAccepted()->assertJsonPath('status', 'uploaded');
    }

    public function test_downloaded_52_week_highs_load_again_without_duplicates(): void
    {
        $this->seedHigh('AAA', '2026-12-01', 3);
        $this->seedHigh('BBB', '2026-12-01');
        $this->seedHigh('AAA', '2026-12-02', 4);
        $this->seedHigh('AAA', '2026-11-30');
        $csv = $this->actingAs($this->admin)->get(route('admin.imports.export', ['dataset' => '52wh', 'month' => '2026-12']))
            ->assertOk()->streamedContent();
        $this->assertSame(3, substr_count($csv, "\r\n") - 1);

        // As on another server: the rows are not there, and one stock is unknown.
        DB::table('daily_52w_highs')->delete();
        DB::table('stocks')->where('symbol', 'BBB')->delete();

        $first = $this->import('52wh', $csv);
        $second = $this->import('52wh', $csv);

        $this->assertSame('completed', $first->status);
        $this->assertSame([3, 3, 0, 0], [$first->total_rows, $first->imported_rows, $first->updated_rows, $first->failed_rows]);
        $this->assertSame([3, 3], [$second->imported_rows, $second->updated_rows]);
        $this->assertSame(3, DB::table('daily_52w_highs')->count());
        $this->assertDatabaseHas('stocks', ['symbol' => 'BBB']);
        $this->assertDatabaseHas('daily_summaries', ['category' => '52WH', 'total_count' => 2]);
        $this->assertDatabaseHas('data_archives', ['total_52wh' => 2]);
    }

    public function test_a_narrow_file_updates_only_the_columns_it_has(): void
    {
        $this->seedHigh('AAA', '2026-12-01', 7);

        $this->import('52wh', "symbol,trade_date,consecutive_days\nAAA,2026-12-01,9\n");

        $this->assertDatabaseHas('daily_52w_highs', ['consecutive_days' => 9, 'ltp' => 100]);
    }

    public function test_unreadable_rows_are_reported_and_the_rest_are_imported(): void
    {
        $csv = "symbol,bar_date,close\n".implode('', array_map(fn (int $day): string => "AAA,2026-12-0{$day},10\n", range(1, 9)))
            ."AAA,not-a-date,10\nAAA,2026-12-01,11\n";

        $import = $this->import('ohlcv', $csv);

        $this->assertSame('completed_with_errors', $import->status);
        $this->assertSame([11, 1, 1], [$import->total_rows, $import->failed_rows, $import->duplicate_rows + $import->updated_rows]);
        $this->assertSame(9, DB::table('ohlcv_bars')->count());
        $report = $this->get(route('admin.imports.errors', $import))->assertOk()->streamedContent();
        $this->assertStringContainsString('not-a-date', $report);
        $this->assertStringContainsString('bar_date is not a date', $report);
    }

    public function test_a_mostly_broken_or_wrong_file_writes_nothing(): void
    {
        $broken = $this->import('ohlcv', "symbol,bar_date,close\nAAA,2026-12-01,10\nAAA,bad,1\nAAA,bad,1\n");
        $wrong = $this->import('volume_gainers', "symbol,bar_date,close\nAAA,2026-12-01,10\n");

        $this->assertSame(['failed', 'failed'], [$broken->status, $wrong->status]);
        $this->assertSame(0, DB::table('ohlcv_bars')->count());
    }

    public function test_processing_can_be_paused_and_resumed_and_a_stale_job_does_nothing(): void
    {
        $csv = "symbol,bar_date,close\n".implode('', array_map(fn (int $day): string => "AAA,2026-12-0{$day},10\n", range(1, 7)));
        $import = $this->uploaded('ohlcv', $csv);
        $processor = app(DataImportProcessor::class);
        while ($import->fresh()->status === 'validating') {
            $processor->processChunk($import->id, $import->fresh()->byte_offset, 'validating');
        }
        $processor->processChunk($import->id, 0, 'processing');
        $checkpoint = $import->fresh()->byte_offset;

        $this->postJson(route('admin.imports.control', [$import, 'pause']))->assertOk()->assertJsonPath('status', 'paused');
        $processor->processChunk($import->id, $checkpoint, 'processing');
        $this->assertSame(3, DB::table('ohlcv_bars')->count());

        $this->postJson(route('admin.imports.control', [$import, 'resume']))->assertOk()->assertJsonPath('status', 'processing');
        $processor->processChunk($import->id, 0, 'processing');
        $this->assertSame(3, $import->fresh()->processed_rows);
        $this->assertSame('completed', $this->drain($import)->status);
        $this->assertSame(7, DB::table('ohlcv_bars')->count());
    }

    public function test_mutual_fund_holdings_link_by_symbol_and_never_lose_an_existing_link(): void
    {
        $stockId = DB::table('stocks')->insertGetId(['symbol' => 'EXAMPLE', 'created_at' => now(), 'updated_at' => now()]);
        $head = 'recovery_format_version,schemecode,scheme_name,category,amc,fincode,symbol,stock_key,stock_name,month_label,shares,weight_pct,value_cr';
        $processor = app(DataImportProcessor::class);

        foreach (["{$head}\n1,1305,Fund,Mid Cap,AMC,100,EXAMPLE,FC:100,Example Ltd,Nov-26,10,1,2\n", "{$head}\n1,1305,Fund,Mid Cap,AMC,100,,FC:100,Example Ltd,Nov-26,20,1,2\n"] as $csv) {
            $import = $this->uploaded('mf_holdings', $csv);
            $processor->processChunk($import->id, 0, 'validating');
            $processor->processChunk($import->id, 0, 'processing');
            $this->assertSame('finalizing', $import->fresh()->status);
            $import->update(['status' => 'completed']);
        }

        $this->assertDatabaseHas('mutual_fund_holdings', ['stock_id' => $stockId, 'shares' => 20, 'holding_month' => '2026-11-01']);
        $this->assertSame(1, DB::table('mutual_fund_holdings')->count());
    }

    public function test_admin_can_change_import_limits_without_editing_env(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.index', ['group' => 'imports']))
            ->assertOk()
            ->assertSeeText('Upload piece size (MB)')
            ->assertSeeText('Piece size in use on this server');

        $this->put(route('admin.settings.update', 'imports'), ['chunk_bytes' => 3, 'max_file_bytes' => 2, 'batch_rows' => 500])
            ->assertSessionHasNoErrors();

        $this->assertSame(3 * 1048576, config('imports.chunk_bytes'));
        $this->assertSame(500, config('imports.batch_rows'));
        $this->assertDatabaseHas('settings', ['key' => 'max_file_bytes', 'value' => '2']);
        $this->begin('52wh', str_repeat('x', 2 * 1048576 + 1))->assertJsonValidationErrors('file_size');

        $this->put(route('admin.settings.update', 'imports'), ['batch_rows' => 50000])->assertSessionHasErrors('batch_rows');
        $this->put(route('admin.settings.update', 'imports'), [])->assertSessionHasNoErrors();
        $this->assertSame(65536, config('imports.chunk_bytes'));
    }

    public function test_the_list_says_when_nothing_is_processing_the_queue(): void
    {
        $this->actingAs($this->admin)->getJson(route('admin.imports.list'))->assertJsonPath('queue_stalled', false);

        DB::table('jobs')->insert(['queue' => 'default', 'payload' => '{}', 'attempts' => 0, 'available_at' => now()->subMinutes(5)->getTimestamp(), 'created_at' => now()->subMinutes(5)->getTimestamp()]);

        $this->getJson(route('admin.imports.list'))->assertJsonPath('queue_stalled', true);
    }

    private function begin(string $dataset, string $contents): TestResponse
    {
        return $this->actingAs($this->admin)->postJson(route('admin.imports.begin'), [
            'dataset' => $dataset,
            'filename' => 'data.csv',
            'file_size' => strlen($contents),
            'file_last_modified' => 1,
        ]);
    }

    private function sendPiece(int $importId, int $index, string $piece, ?string $hash = null): TestResponse
    {
        return $this->post(route('admin.imports.chunk', ['import' => $importId, 'index' => $index]), [
            'chunk' => UploadedFile::fake()->createWithContent('upload.part', $piece),
            'sha256' => $hash ?? hash('sha256', $piece),
        ], ['Accept' => 'application/json']);
    }

    /** Uploads a small file and assembles it. */
    private function uploaded(string $dataset, string $contents): DataImport
    {
        $id = $this->begin($dataset, $contents)->assertCreated()->json('id');
        $this->sendPiece($id, 0, $contents)->assertAccepted();
        app()->call([new AssembleDataImport($id), 'handle']);

        return DataImport::query()->findOrFail($id);
    }

    /** Runs the queued steps in this process until the import stops. */
    private function drain(DataImport $import): DataImport
    {
        for ($step = 0; $step < 50; $step++) {
            $import->refresh();
            if (in_array($import->status, ['validating', 'processing'], true)) {
                app(DataImportProcessor::class)->processChunk($import->id, $import->byte_offset, $import->status);
            } elseif ($import->status === 'finalizing') {
                (new FinalizeDataImport($import->id))->handle();
            } else {
                break;
            }
        }

        return $import;
    }

    private function import(string $dataset, string $contents): DataImport
    {
        return $this->drain($this->uploaded($dataset, $contents));
    }

    private function seedHigh(string $symbol, string $date, int $streak = 1): void
    {
        DB::table('stocks')->insertOrIgnore(['symbol' => $symbol, 'company_name' => "{$symbol} Ltd", 'created_at' => now(), 'updated_at' => now()]);
        DB::table('daily_52w_highs')->insert([
            'stock_id' => DB::table('stocks')->where('symbol', $symbol)->value('id'),
            'trade_date' => $date,
            'ltp' => 100,
            'consecutive_days' => $streak,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_mf_trends_and_system_health_lead_to_data_imports(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get(route('mutual-funds.index', ['market_category' => 'ALL']))
            ->assertOk()
            ->assertSee('Download holdings CSV (all months)')
            ->assertSee(route('admin.imports.export', 'mf_holdings'), false);

        $this->get(route('admin.system.index'))
            ->assertOk()
            ->assertSee(route('admin.imports.index'), false);
    }

    public function test_holdings_imported_on_a_site_without_the_stocks_show_on_mf_trends(): void
    {
        $header = "schemecode,scheme_name,category,fincode,symbol,stock_key,stock_name,month_label,shares,weight_pct,value_cr\n";

        // The first month names the stock only in the fund's own words, so it cannot be linked yet.
        $this->import('mf_holdings', $header."1,Scheme A,Mid Cap,5,,FC:5,Alpha Inds,Nov-26,10,2.5,7\n");
        $this->get(route('mutual-funds.index', ['market_category' => 'ALL']))->assertOk()->assertSeeText('Only Nov-26 is on file');

        $import = $this->import('mf_holdings', $header."1,Scheme A,Mid Cap,5,ALPHA,FC:5,Alpha Industries Ltd,Oct-26,8,1.5,5\n");

        $this->assertSame('completed', $import->status);
        $stockId = DB::table('stocks')->where('symbol', 'ALPHA')->value('id');
        $this->assertNotNull($stockId);
        $this->assertSame(2, DB::table('mutual_fund_holdings')->where('stock_id', $stockId)->count());
        $this->assertSame(1, DB::table('mutual_fund_flows')->count());

        // The page as it opens: Main Board, no filters, nothing run by hand.
        $this->get(route('mutual-funds.index'))
            ->assertOk()
            ->assertViewHas('matrix', fn (array $matrix): bool => $matrix['transitions'] === ['Nov-26'] && $matrix['stocks'][0]['values']['Nov-26'] === 1.0);
    }
}
