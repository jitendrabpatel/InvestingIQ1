<?php

namespace Tests\Feature;

use App\Models\Daily52wHigh;
use App\Models\Stock;
use App\Models\User;
use App\Services\BackgroundTasks;
use App\Services\Brokers\AngelCandles;
use App\Services\Brokers\AngelDownloadManager;
use App\Services\Brokers\AngelHistory;
use App\Services\Imports\FiftyTwoWeekHighDataset;
use App\Services\PortalDiagnostics;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Console\QueuedCommand;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class AngelHistoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    private string $diagnosticsDirectory;

    private Stock $stock;

    private bool $invalidBar = false;

    private bool $unavailable = false;

    private bool $denied = false;

    private bool $stopWhileDownloading = false;

    private bool $inspectLiveProgressDuringRequest = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->diagnosticsDirectory = storage_path('framework/testing/angel-history-diagnostics-'.Str::uuid());
        File::ensureDirectoryExists($this->diagnosticsDirectory);
        config([
            'logging.channels.portal_diagnostics.path' => $this->diagnosticsDirectory.DIRECTORY_SEPARATOR.'portal.log',
        ]);
        Log::forgetChannel('portal_diagnostics');
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2026-12-29 19:00:00', 'Asia/Kolkata'));
        config([
            'app.env' => 'production',
            'brokers.providers.angelone.admin_source' => 'auto',
            'brokers.providers.angelone.api_url' => 'https://broker.test',
            'brokers.providers.angelone.admin_env' => [
                'api_key' => 'example-active-key', 'client_code' => 'CLIENT', 'pin' => '5678', 'totp_secret' => 'GEZDGNBVGY3TQOJQ',
            ],
            'brokers.providers.angelone.direct' => [
                'api_key' => 'old-key', 'client_code' => 'OLD', 'pin' => '4321', 'totp_secret' => 'OLD',
            ],
        ]);
        $this->stock = Stock::create(['symbol' => 'SAMPLE', 'company_name' => 'Sample', 'series' => 'EQ', 'asset_class' => 'EQUITY']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('portal_diagnostics');
        File::deleteDirectory($this->diagnosticsDirectory);

        parent::tearDown();
    }

    /** @param list<array{string,int,int,int,int,int}> $candles */
    private function fakeBroker(array $candles = []): void
    {
        Http::fake([
            'broker.test/*loginByPassword' => Http::response(['status' => true, 'data' => ['jwtToken' => 'session']]),
            'broker.test/*getProfile' => Http::response(['status' => true, 'data' => ['clientcode' => 'CLIENT']]),
            'broker.test/*searchScrip' => Http::response(['status' => true, 'data' => [
                ['exchange' => 'NSE', 'tradingsymbol' => 'SBIN-EQ', 'symboltoken' => '3045'],
                ['exchange' => 'NSE', 'tradingsymbol' => 'SAMPLE-BE', 'symboltoken' => '2'],
                ['exchange' => 'NSE', 'tradingsymbol' => 'SAMPLE-EQ', 'symboltoken' => '3'],
            ]]),
            'broker.test/*getCandleData' => function (Request $request) use ($candles) {
                if ($candles) {
                    return Http::response(['status' => true, 'data' => $candles]);
                }
                $date = substr($request['todate'], 0, 10);
                if ($this->inspectLiveProgressDuringRequest) {
                    $this->get(route('admin.angel.progress'))
                        ->assertOk()
                        ->assertSeeText('Current history window · SAMPLE · CLI');
                }
                if ($this->stopWhileDownloading) {
                    app(AngelDownloadManager::class)->stop();
                }
                if ($this->denied) {
                    return Http::response(['status' => false, 'message' => 'Invalid API key: private failure detail']);
                }
                if ($this->unavailable) {
                    return Http::response('Unavailable', 503);
                }
                if ($this->invalidBar) {
                    return Http::response(['status' => true, 'data' => [[$date, 10, 2, 1, 5, 100]]]);
                }

                return Http::response(['status' => true, 'data' => [[$date.'T00:00:00+05:30', 100, 110, 90, 105, 999]]]);
            },
        ]);
    }

    public function test_saved_custom_credentials_are_used_for_the_entire_admin_check_without_processing_pending_stocks(): void
    {
        $this->fakeBroker();
        $this->post(route('admin.angel.start'), ['symbols' => 'SAMPLE', 'years' => 1])->assertRedirect();
        $this->put(route('admin.settings.update', 'brokers'), [
            'angelone_admin_source' => 'custom',
            'angelone_direct_api_key' => 'saved-market-key',
            'angelone_client_code' => 'CLIENT',
            'angelone_pin' => '2345',
            'angelone_totp_secret' => 'GEZDGNBVGY3TQOJQ',
        ])->assertRedirect();
        $settings = route('admin.settings.index', ['group' => 'brokers']);
        $this->get($settings)->assertOk()->assertSeeText('Custom admin settings (ANGELONE_*)')
            ->assertSeeText('Test saved Angel One settings')->assertDontSee('saved-market-key');
        $this->from($settings)->post(route('admin.angel.check'))->assertRedirect($settings)
            ->assertSessionHas('success', fn (string $text): bool => str_contains($text, 'login and history verified'));
        Http::assertSentCount(4);
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), 'loginByPassword')
            && $r['password'] === '2345' && $r->hasHeader('X-PrivateKey', 'saved-market-key'));
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), 'getCandleData')
            && $r['symboltoken'] === '3045' && $r->hasHeader('X-PrivateKey', 'saved-market-key'));
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'pending', 'sessions' => 0, 'bars' => null]);
        $this->assertDatabaseEmpty('ohlcv_bars');
    }

    public function test_connection_check_distinguishes_a_market_data_refusal_from_a_login_error(): void
    {
        $this->fakeBroker();
        $this->denied = true;
        $this->post(route('admin.angel.check'))->assertSessionHas('error',
            fn (string $text): bool => str_contains($text, 'Login succeeded but market data access was refused')
                && ! str_contains($text, 'private failure detail'));
        $this->assertDatabaseEmpty(AngelHistory::TABLE);
    }

    public function test_connection_check_hides_private_details_on_login_failure_and_stops_before_price_requests(): void
    {
        Http::fake(['broker.test/*loginByPassword' => Http::response([
            'status' => false, 'message' => 'private failure detail', 'errorcode' => 'AB1007',
        ])]);
        $this->post(route('admin.angel.check'))->assertSessionHas('error',
            fn (string $text): bool => str_contains($text, 'failed at login')
                && ! str_contains($text, 'private failure detail'));
        Http::assertSentCount(1);
    }

    public function test_connection_check_is_production_admin_only_and_does_not_interrupt_a_download(): void
    {
        $this->fakeBroker();
        config(['app.env' => 'local']);
        $this->post(route('admin.angel.check'))->assertForbidden();
        config(['app.env' => 'production']);
        Cache::lock('angel-history:process', 10)->get(function (): void {
            $this->post(route('admin.angel.check'))->assertSessionHas('error', fn (string $text): bool => str_contains($text, 'already running'));
            $this->artisan('angel:history')->expectsOutputToContain('holds the lock')->assertSuccessful();
        });
        $this->actingAs(User::factory()->subscribed('PRO')->create())->post(route('admin.angel.check'))->assertRedirect();
        Http::assertNothingSent();
    }

    public function test_only_live_admins_can_queue_and_read_private_history(): void
    {
        $this->fakeBroker();
        config(['app.env' => 'local']);
        $this->get(route('admin.angel.index'))->assertOk()->assertSeeText('Downloads are disabled');
        $this->post(route('admin.angel.start'), ['symbols' => 'SAMPLE', 'years' => 3])->assertForbidden();
        $this->get(route('admin.angel.progress'))->assertForbidden();
        $this->get(route('admin.angel.export-52wh'))->assertForbidden();
        $this->post(route('admin.angel.sync-ohlcv'))->assertForbidden();
        $this->artisan('angel:history')->assertFailed();
        config(['app.env' => 'production']);
        $this->actingAs(User::factory()->subscribed('PRO')->create());
        $this->get(route('admin.angel.index'))->assertRedirect();
        $this->post(route('admin.angel.start'), ['symbols' => 'SAMPLE', 'years' => 3])->assertRedirect();
        $this->get(route('admin.angel.progress'))->assertRedirect();
        $this->get(route('admin.angel.export-52wh'))->assertRedirect();
        $this->post(route('admin.angel.sync-ohlcv'))->assertRedirect();
        $this->post(route('admin.angel.control', [$this->stock->id, 'resume']))->assertRedirect();
        $this->getJson(route('stocks.chart', ['stock' => 'SAMPLE', 'source' => 'angel']))
            ->assertOk()->assertJsonPath('candles', [])->assertJsonMissingPath('bars');
        $this->assertDatabaseEmpty(AngelHistory::TABLE);
        Http::assertNothingSent();
    }

    public function test_admin_settings_hide_pin_and_prices_download_only_from_the_scheduler(): void
    {
        $this->fakeBroker();
        $this->get(route('admin.settings.index', ['group' => 'brokers']))->assertOk()->assertSeeText('ANGEL_* from .env')
            ->assertDontSee('••••4321')->assertDontSee('example-active-key');
        $this->post(route('admin.angel.start'), ['symbols' => 'SAMPLE, UNKNOWN', 'years' => 3])->assertSessionHasErrors('symbols');
        $this->assertDatabaseEmpty(AngelHistory::TABLE);
        $this->post(route('admin.angel.start'), ['symbols' => 'sample, SAMPLE', 'years' => 3, 'daily' => 1])->assertRedirect(route('admin.angel.index').'#angel-progress');
        $this->get(route('admin.angel.index'))->assertOk()->assertSeeText('No recent scheduler heartbeat')->assertSeeText('0%');
        $this->assertDatabaseCount(AngelHistory::TABLE, 1);
        $history = app(AngelHistory::class);
        BackgroundTasks::$runningFromWeb = true;
        try {
            $this->assertSame(0, $history->process());
        } finally {
            BackgroundTasks::$runningFromWeb = false;
        }
        Http::assertNothingSent();
        $this->assertSame(1, $history->process(1));
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), 'loginByPassword') && $r['password'] === '5678' && $r->hasHeader('X-PrivateKey', 'example-active-key'));
        Http::assertSent(fn (Request $r): bool => str_ends_with($r->url(), 'getCandleData') && $r['symboltoken'] === '3' && $r['interval'] === 'ONE_DAY' && $r->hasHeader('X-PrivateKey', 'example-active-key'));
        $this->get(route('admin.angel.progress'))->assertOk()->assertSeeText('66%')->assertSeeText('1 candle');
        $this->post(route('admin.angel.control', [$this->stock->id, 'pause']))->assertRedirect();
        $this->assertSame(0, $history->process());
        $this->post(route('admin.angel.control', [$this->stock->id, 'resume']))->assertRedirect();
        $this->artisan('angel:history')->assertSuccessful();
        $this->get(route('admin.angel.progress'))->assertOk()->assertSeeText('100%')->assertSeeText('2 candles');
        $this->assertSame(0, $history->process());
        $this->get(route('admin.angel.index', ['stock' => $this->stock->id]))->assertOk()->assertSeeText('No qualifying highs');
        $url = route('stocks.chart', ['stock' => 'SAMPLE', 'source' => 'angel']);
        $this->get($url)->assertRedirect(route('stocks.chart', 'SAMPLE'));
        $this->get(route('admin.angel.progress'))->assertOk()
            ->assertSee(route('stocks.chart', 'SAMPLE'))->assertSeeText('View chart')
            ->assertDontSeeText('Angel chart')->assertDontSeeText('Live chart')->assertDontSee('source=angel');
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'candles')->assertJsonPath('candles.1.volume', 999);
        $this->getJson(route('stocks.chart', 'SAMPLE'))->assertOk()->assertJsonCount(2, 'candles')->assertJsonPath('candles.1.volume', 999);
        $this->assertDatabaseEmpty('daily_52w_highs');
        $this->assertDatabaseCount('ohlcv_bars', 2);
        $this->assertDatabaseHas('ohlcv_bars', ['stock_id' => $this->stock->id, 'bar_date' => '2026-12-29', 'source' => 'ANGEL', 'close' => 105]);
        $this->travel(1)->day();
        $this->assertSame(1, $history->process());
        $this->assertDatabaseHas(AngelHistory::TABLE, ['sessions' => 3, 'last_date' => '2026-12-30']);
        $this->post(route('admin.angel.control', [$this->stock->id, 'manual']));
        $this->travel(1)->day();
        $this->assertSame(0, $history->process());
    }

    public function test_invalid_candle_does_not_overwrite_a_successful_chunk_and_retry_resumes(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 3, false);
        $history->process(1);
        $before = DB::table(AngelHistory::TABLE)->first();
        $this->invalidBar = true;
        $history->process(1);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'failed', 'bars' => $before->bars, 'next_end' => $before->next_end]);
        $this->post(route('admin.angel.control', [$this->stock->id, 'resume']));
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'pending', 'next_end' => $before->next_end]);
        $this->invalidBar = false;
        $history->process();
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'ready', 'sessions' => 2]);
    }

    public function test_temporary_failure_retries_in_a_later_run_without_replacing_saved_bars(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 5, false);
        $history->process(1);
        $this->unavailable = true;
        $history->process();
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'pending', 'sessions' => 1, 'retries' => 1]);
        $this->get(route('admin.angel.progress'))->assertSeeText('Automatic retry 1 of 3')
            ->assertSeeText('Recent download issues')->assertSeeText('Last Angel One run');
        $this->artisan('angel:history')->expectsOutputToContain('waiting for their retry time')->assertSuccessful();
        $this->unavailable = false;
        $this->assertSame(0, $history->process());
        $this->travel(2)->minutes();
        $this->assertSame(2, $history->process());
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'ready', 'sessions' => 3, 'retries' => 0, 'retry_at' => null]);
    }

    public function test_download_failures_are_logged_without_the_provider_response_body(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 1, false);
        $this->unavailable = true;

        $this->assertSame(0, $history->process());

        $logDate = CarbonImmutable::createFromTimestamp(time(), config('app.timezone'));
        $report = file_get_contents(app(PortalDiagnostics::class)->logPathFor($logDate));

        $this->assertIsString($report);
        $this->assertStringContainsString('angel_history.window_failed', $report);
        $this->assertStringContainsString('"exception_code":503', $report);
        $this->assertStringContainsString('"retry_scheduled":true', $report);
        $this->assertStringContainsString('angel_history.batch_completed', $report);
        $this->assertStringNotContainsString('Unavailable', $report);
    }

    public function test_twenty_year_download_resumes_across_runs_and_requeuing_keeps_older_candles(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 20, false);
        $this->assertSame(4, $history->process(4));
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'pending', 'sessions' => 4]);
        $this->assertSame(6, $history->process());
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'ready', 'sessions' => 10]);
        $windows = Http::recorded(fn (Request $r): bool => str_ends_with($r->url(), 'getCandleData'));
        $end = CarbonImmutable::parse('2026-12-29');
        foreach ($windows as [$request]) {
            $this->assertSame($end->toDateString().' 15:30', $request['todate']);
            $end = CarbonImmutable::parse($request['fromdate'])->subDay();
        }
        $this->assertSame('2006-12-28', $end->toDateString());
        $history->request(['SAMPLE'], 1, false);
        $history->process();
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'ready', 'sessions' => 10]);
    }

    public function test_login_refusal_stops_automatic_attempts_and_hides_the_broker_response(): void
    {
        Http::fake(['broker.test/*loginByPassword' => Http::response([
            'status' => false, 'errorcode' => 'AB1007', 'message' => 'private failure detail',
        ])]);
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 1, true);
        $history->process();
        $this->travel(1)->day();
        $history->process();
        Http::assertSentCount(1);
        $this->assertSame('blocked', app(AngelDownloadManager::class)->mode());
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'pending', 'sessions' => 0]);
        $this->get(route('admin.angel.progress'))->assertSeeText('Angel One login failed')
            ->assertSeeText('Start downloads')->assertDontSee('private failure detail');
    }

    public function test_manager_shares_one_batch_across_tabs_and_resumes_saved_windows_after_stop(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 20, false);
        $tick = route('admin.angel.tick');
        $this->postJson($tick)->assertOk()->assertJsonPath('processed', 0);
        $this->post(route('admin.angel.manager', 'start'))->assertRedirect();
        Http::assertNothingSent();
        $this->get(route('admin.angel.index'))->assertOk()->assertSeeText('Download manager')->assertSeeText('Generate token');
        $this->assertSame(1, $history->process(1, 'browser'));
        $this->postJson($tick)->assertOk()->assertJsonPath('processed', 0);
        $this->assertSame(0, $history->process());
        $this->travel(1)->minute();
        $this->postJson($tick)->assertOk()->assertJsonPath('processed', 5);
        $stats = app(AngelDownloadManager::class)->stats();
        $this->assertEquals(5, $stats['speed']);
        $this->assertSame(4, $stats['remaining']);
        $this->assertSame(1, $stats['minutes']);
        $this->post(route('admin.angel.manager', 'stop'))->assertRedirect();
        $this->travel(2)->minutes();
        $this->assertSame(0, $history->process());
        $this->postJson($tick)->assertOk()->assertJson(['processed' => 0, 'mode' => 'stopped']);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'pending', 'sessions' => 6]);
        $this->post(route('admin.angel.manager', 'start'))->assertRedirect();
        $this->postJson($tick)->assertOk()->assertJsonPath('processed', 4);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'ready', 'sessions' => 10]);
        $this->assertDatabaseCount('ohlcv_bars', 10);
        $this->get(route('admin.angel.progress', ['filter' => 'ready']))->assertSeeText('SAMPLE');
        $this->get(route('admin.angel.progress', ['filter' => 'failed']))->assertDontSee('id="angel-stock-'.$this->stock->id.'"', false);
    }

    public function test_history_window_progress_updates_before_the_stock_is_ready(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 20, false);

        $this->get(route('admin.angel.progress'))
            ->assertOk()
            ->assertSeeText('History windows · 0 / 10 complete');

        $this->inspectLiveProgressDuringRequest = true;
        $this->assertSame(1, $history->process(1));
        $this->inspectLiveProgressDuringRequest = false;
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'pending', 'sessions' => 1]);

        $this->get(route('admin.angel.progress'))
            ->assertOk()
            ->assertSeeText('History windows · 1 / 10 complete')
            ->assertDontSeeText('Current history window · SAMPLE · CLI');
    }

    public function test_stopping_in_flight_saves_the_current_window_and_skips_the_rest_of_the_batch(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 5, false);
        $this->post(route('admin.angel.manager', 'start'))->assertRedirect();
        $this->stopWhileDownloading = true;
        $this->postJson(route('admin.angel.tick'))->assertExactJson(['mode' => 'stopped', 'processed' => 1]);
        $this->assertDatabaseCount('ohlcv_bars', 1);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['sessions' => 1, 'status' => 'pending']);
        $this->travel(1)->minute();
        $this->assertSame(0, $history->process());
        $this->stopWhileDownloading = false;
        $this->post(route('admin.angel.manager', 'start'))->assertRedirect();
        $this->assertSame(2, $history->process());
        $this->assertDatabaseHas(AngelHistory::TABLE, ['sessions' => 3, 'status' => 'ready']);
        $this->assertDatabaseCount('ohlcv_bars', 3);
    }

    public function test_manager_retries_failures_with_backoff_and_allows_manual_retry_after_exhaustion(): void
    {
        $this->fakeBroker();
        $this->invalidBar = true;
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 1, false);
        $history->process();
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'failed']);
        $this->post(route('admin.angel.manager', 'start'))->assertRedirect();
        foreach ([1, 3, 10] as $index => $minutes) {
            $history->process();
            $this->assertDatabaseHas(AngelHistory::TABLE, [
                'status' => 'pending', 'retries' => $index + 1, 'retry_at' => now()->addMinutes($minutes),
            ]);
            $this->travel($minutes * 60 - 1)->seconds();
            $this->assertSame(0, $history->process());
            $this->travel(1)->second();
        }
        $history->process();
        $this->get(route('admin.angel.progress', ['filter' => 'failed']))->assertSeeText('SAMPLE');
        $this->get(route('admin.angel.progress', ['filter' => 'ready']))->assertDontSee('id="angel-stock-'.$this->stock->id.'"', false);
        $this->travel(20)->minutes();
        $this->assertSame(0, $history->process());
        $this->invalidBar = false;
        $this->post(route('admin.angel.manager', 'retry'))->assertRedirect();
        $history->process();
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'ready', 'sessions' => 1, 'retries' => 0]);
    }

    public function test_external_scheduler_uses_a_revocable_token_without_an_admin_session_and_respects_stop(): void
    {
        $this->fakeBroker();
        app(AngelHistory::class)->request(['SAMPLE'], 1, false);
        $url = route('angel.external');
        $issue = route('admin.angel.token', 'issue');
        $old = $this->postJson($issue)->assertOk()->json('token');
        $token = $this->postJson($issue)->assertOk()->json('token');
        $this->assertSame(64, strlen($token));
        $this->assertDatabaseMissing('app_settings', ['value' => $token]);
        $this->get(route('admin.angel.index'))->assertDontSee($token);
        $this->postJson($url)->assertForbidden();
        $this->postJson($url.'?token='.$token)->assertForbidden();
        $this->postJson($url, [], ['Authorization' => 'Bearer '.$old])->assertForbidden();
        $headers = ['Authorization' => 'Bearer '.$token];
        $this->post(route('admin.angel.manager', 'stop'))->assertRedirect();
        $this->postJson($url, [], $headers)->assertOk()->assertJsonPath('processed', 0);
        Http::assertNothingSent();
        $this->post(route('admin.angel.manager', 'start'))->assertRedirect();
        $this->app['auth']->forgetGuards();
        $this->postJson($url, [], $headers)->assertOk()->assertExactJson(['processed' => 1, 'mode' => 'running']);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'ready']);
        $this->actingAs(User::factory()->create(['role' => 'admin']));
        $this->get(route('admin.angel.progress'))->assertSeeText('Last external scheduler call');
        $this->postJson(route('admin.angel.token', 'revoke'))->assertOk()->assertJsonPath('token', null);
        $this->postJson($url, [], $headers)->assertForbidden();
    }

    public function test_manager_controls_are_production_admin_only(): void
    {
        $this->fakeBroker();
        $actions = [route('admin.angel.manager', 'start'), route('admin.angel.tick'), route('admin.angel.token', 'issue')];
        config(['app.env' => 'local']);
        foreach ($actions as $url) {
            $this->post($url)->assertForbidden();
        }
        config(['app.env' => 'production']);
        $this->actingAs(User::factory()->subscribed('PRO')->create());
        foreach ($actions as $url) {
            $this->post($url)->assertRedirect();
        }
        $this->assertFalse(app(AngelDownloadManager::class)->hasToken());
        Http::assertNothingSent();
    }

    public function test_highs_require_a_full_lookback_ignore_ties_and_drop_old_peaks(): void
    {
        $bars = [];
        $start = CarbonImmutable::parse('2020-01-01');
        for ($i = 0; $i <= 366; $i++) {
            $bars[$start->addDays($i)->toDateString()] = ['high' => match ($i) {
                0 => 150, 364 => 110,365 => 110,366 => 120,default => 100
            }, 'close' => 90];
        }
        $results = app(AngelCandles::class)->highs($bars);
        $this->assertCount(1, $results);
        $this->assertSame('2021-01-01', $results[0]['date']);
        $this->assertSame('2020-12-31', $results[0]['previous_date']);
        $this->assertSame(110, $results[0]['previous']);
        $this->assertSame(1, $results[0]['consecutive_days']);
        $this->assertSame(1, $results[0]['total_appearances_30d']);
        $this->assertTrue($results[0]['is_new']);
    }

    public function test_market_download_uses_the_saved_admin_provider_and_includes_a_gainer_on_neither_signal_list(): void
    {
        $this->fakeBroker([
            ['2026-12-21', 100, 101, 99, 100, 100],
            ['2026-12-22', 100, 102, 99, 101, 101],
            ['2026-12-23', 101, 103, 100, 102, 102],
            ['2026-12-24', 102, 122, 101, 120, 103],
            ['2026-12-28', 103, 105, 102, 104, 104],
            ['2026-12-29', 104, 106, 103, 105, 105],
        ]);
        DB::table('ohlcv_bars')->insert([
            'stock_id' => $this->stock->id, 'bar_date' => '2026-12-24', 'close' => 103, 'volume' => 110, 'source' => 'NSE',
        ]);
        $this->get(route('admin.angel.index'))->assertOk()->assertSeeText('Download & sync');
        $this->post(route('admin.angel.start'), ['source' => 'momentum', 'daily' => 1])->assertRedirect();
        Http::assertNothingSent();
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'SAMPLE', 'auto_update' => 1, 'from_date' => '2024-12-29']);
        $this->artisan('angel:history')->assertSuccessful();
        Http::assertSent(fn (Request $request): bool => str_ends_with($request->url(), 'getCandleData')
            && $request['interval'] === 'ONE_DAY' && $request['symboltoken'] === '3'
            && $request->hasHeader('X-PrivateKey', 'example-active-key'));
        $this->assertDatabaseEmpty('daily_52w_highs');
        $this->assertDatabaseEmpty('daily_volume_gainers');
        $this->assertDatabaseCount('ohlcv_bars', 6);
        $this->assertDatabaseHas('ohlcv_bars', ['bar_date' => '2026-12-24', 'close' => 103, 'source' => 'NSE']);
        $page = $this->get(route('momentum.gainers', ['period' => 5]))->assertOk()->assertSeeText('SAMPLE');
        $this->assertSame(1, $page->viewData('scan')['withAngel']);
        $this->assertSame(5, $page->viewData('results')->sole()['angelBars']);
        $this->assertSame(5, $page->viewData('results')->sole()['streak']);
    }

    public function test_market_queue_preserves_checkpoints_pauses_and_excludes_inactive_and_future_listings(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 5, false);
        $history->process(1);
        $cursor = DB::table(AngelHistory::TABLE)->value('next_end');
        Stock::create(['symbol' => 'PAUSED', 'series' => 'EQ']);
        $history->request(['PAUSED'], 1, false);
        DB::table(AngelHistory::TABLE)->where('symbol', 'PAUSED')->update(['status' => 'paused']);
        Stock::create(['symbol' => 'UNLISTED', 'series' => 'EQ', 'listing_date' => '2027-01-01']);
        Stock::create(['symbol' => 'INACTIVE', 'series' => 'BE', 'is_active' => false]);
        Stock::create(['symbol' => 'INDEXETF', 'series' => 'EQ']);
        Stock::create(['symbol' => 'SMALL', 'series' => 'SM', 'listing_date' => '2026-11-02']);
        $this->assertSame(1, $history->queueMomentum(true));
        $this->assertSame(0, $history->queueMomentum(true));
        $this->assertDatabaseCount(AngelHistory::TABLE, 3);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'SAMPLE', 'sessions' => 1, 'next_end' => $cursor, 'auto_update' => true]);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'PAUSED', 'status' => 'paused', 'auto_update' => false]);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'SMALL', 'from_date' => '2026-11-02']);
    }

    public function test_daily_market_coverage_adds_new_directory_entries_but_respects_manual_opt_out_and_stop(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->queueMomentum(true);
        $this->post(route('admin.angel.control', [$this->stock->id, 'manual']))->assertRedirect();
        Stock::create(['symbol' => 'NEWISSUE', 'series' => 'BZ']);
        $this->post(route('admin.angel.manager', 'stop'));
        $history->process();
        $this->assertDatabaseMissing(AngelHistory::TABLE, ['symbol' => 'NEWISSUE']);
        $this->post(route('admin.angel.manager', 'start'));
        $history->process(1);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'NEWISSUE', 'auto_update' => true]);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'SAMPLE', 'auto_update' => false]);
        $history->queueMomentum(false);
        Stock::create(['symbol' => 'LATER', 'series' => 'EQ']);
        $this->travel(2)->hours();
        $history->process(1);
        $this->assertDatabaseMissing(AngelHistory::TABLE, ['symbol' => 'LATER']);
    }

    public function test_directory_refresh_queues_the_existing_exchange_sync_only_on_the_live_portal(): void
    {
        Queue::fake();
        $url = route('admin.fund-flows.refresh-ipos');
        config(['app.env' => 'local']);
        $this->post($url, ['from' => 'angel-history'])->assertForbidden();
        Queue::assertNothingPushed();
        config(['app.env' => 'production']);
        $this->post($url, ['from' => 'angel-history'])->assertRedirect(route('admin.angel.index').'#momentum-coverage');
        Queue::assertPushed(QueuedCommand::class);
        Http::assertNothingSent();
    }

    public function test_market_coverage_batches_the_whole_directory_and_extends_shorter_completed_requests_once(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 1, false);
        $history->process(1);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'SAMPLE', 'status' => 'ready']);
        foreach (array_chunk(range(1, 405), 100) as $numbers) {
            DB::table('stocks')->insert(array_map(fn (int $id): array => [
                'symbol' => 'SHARE'.$id, 'series' => 'EQ', 'asset_class' => 'EQUITY', 'is_active' => true,
            ], $numbers));
        }
        $this->assertSame(405, $history->momentumCoverage()['untracked']);
        $this->assertSame(406, $history->queueMomentum(true));
        $this->assertSame(0, $history->queueMomentum(true));
        $this->assertSame(0, $history->momentumCoverage()['untracked']);
        $this->assertDatabaseCount(AngelHistory::TABLE, 406);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'SAMPLE', 'from_date' => '2024-12-29', 'sessions' => 1]);
    }

    public function test_market_queue_extends_a_pending_year_and_refreshes_only_the_tail_of_complete_history(): void
    {
        $this->fakeBroker([
            ['2024-12-30', 100, 103, 99, 101, 105],
            ['2026-12-29', 110, 113, 109, 111, 100],
        ]);
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 1, false);
        $this->assertSame(0, $history->queueMomentum(true));
        $this->assertDatabaseHas(AngelHistory::TABLE, [
            'symbol' => 'SAMPLE', 'status' => 'pending', 'from_date' => '2024-12-29', 'next_end' => '2026-12-29',
        ]);
        $history->process(1);
        $this->assertSame(0, $history->queueMomentum(true));
        $this->travel(1)->day();
        $this->assertSame(1, $history->queueMomentum(true));
        $this->assertDatabaseHas(AngelHistory::TABLE, [
            'symbol' => 'SAMPLE', 'status' => 'pending', 'from_date' => '2026-12-29', 'next_end' => '2026-12-30', 'sessions' => 2,
        ]);
    }

    public function test_one_action_starts_market_downloads_and_keeps_new_prices_available_to_scans_and_charts(): void
    {
        $this->fakeBroker();
        $url = route('admin.angel.start');
        $this->post($url, ['source' => 'market'])->assertRedirect(route('admin.angel.index').'#angel-progress');
        $this->assertSame('running', app(AngelDownloadManager::class)->mode());
        $this->assertTrue(app(AngelHistory::class)->momentumCoverage()['discover']);
        $this->assertDatabaseHas(AngelHistory::TABLE, [
            'symbol' => 'SAMPLE', 'from_date' => '2024-12-29', 'status' => 'pending', 'auto_update' => true,
        ]);
        Http::assertNothingSent();
        $this->postJson(route('admin.angel.tick'))->assertOk()->assertJsonPath('processed', 1);
        $this->assertDatabaseHas('ohlcv_bars', ['stock_id' => $this->stock->id, 'close' => 105]);
        $this->getJson(route('stocks.chart', 'SAMPLE'))->assertJsonPath('candles.0.close', 105);
        $this->get(route('admin.angel.progress'))->assertOk()->assertSeeText('Daily updates on')->assertSeeText('Pause');
        $this->travel(1)->day();
        $this->postJson(route('admin.angel.tick'))->assertOk()->assertJsonPath('processed', 1);
        $this->assertDatabaseCount('ohlcv_bars', 2);
    }

    public function test_market_sync_repairs_older_saved_prices_in_resumable_batches_without_overwriting_nse(): void
    {
        $history = app(AngelHistory::class);
        $symbols = ['SAMPLE'];
        foreach (range(1, 24) as $number) {
            $symbols[] = Stock::create(['symbol' => 'OLD'.$number, 'series' => 'EQ'])->symbol;
        }
        $history->request($symbols, 2, false);
        $bar = ['open' => 100, 'high' => 110, 'low' => 98, 'close' => 105, 'volume' => 150];
        DB::table(AngelHistory::TABLE)->update([
            'status' => 'ready', 'sessions' => 2, 'first_date' => '2026-12-28', 'last_date' => '2026-12-29',
            'bars' => json_encode(['2026-12-28' => $bar, '2026-12-29' => $bar], JSON_THROW_ON_ERROR),
        ]);
        DB::table('ohlcv_bars')->insert(['stock_id' => $this->stock->id, 'bar_date' => '2026-12-29', 'source' => 'NSE', 'close' => 110]);
        $this->post(route('admin.angel.start'), ['source' => 'market'])->assertRedirect();
        $this->assertDatabaseCount('ohlcv_bars', 1);
        $this->postJson(route('admin.angel.tick'))->assertOk();
        $partial = DB::table('ohlcv_bars')->count();
        $this->assertGreaterThan(1, $partial);
        $this->assertLessThan(50, $partial);
        $this->get(route('admin.angel.progress'))->assertSeeText('Checking older downloads');
        $this->post(route('admin.angel.manager', 'stop'));
        $this->postJson(route('admin.angel.tick'))->assertOk();
        $this->assertDatabaseCount('ohlcv_bars', $partial);
        $this->post(route('admin.angel.manager', 'start'));
        foreach (range(1, 4) as $batch) {
            $this->postJson(route('admin.angel.tick'))->assertOk();
        }
        $this->assertDatabaseCount('ohlcv_bars', 50);
        $this->assertDatabaseHas('ohlcv_bars', ['stock_id' => $this->stock->id, 'source' => 'NSE', 'close' => 110]);
        $this->get(route('admin.angel.progress'))->assertDontSeeText('Checking older downloads');
        Http::assertNothingSent();
    }

    public function test_market_page_distinguishes_a_completed_partial_queue_from_market_coverage(): void
    {
        $this->fakeBroker();
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 2, false);
        $history->process(1);
        Stock::create(['symbol' => 'NEWCO', 'series' => 'EQ']);
        $this->get(route('admin.angel.index'))->assertOk()->assertSeeText('Current queue')
            ->assertSeeText('Sync will add 1 more stock')->assertSeeText('Advanced options');
        $this->post(route('admin.angel.start'), ['source' => 'market'])->assertRedirect();
        $this->get(route('admin.angel.progress'))->assertSeeText('1 / 2')->assertDontSeeText('Sync will add');
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'SAMPLE', 'status' => 'ready', 'auto_update' => true]);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'NEWCO', 'status' => 'pending', 'auto_update' => true]);
    }

    public function test_switching_to_market_sync_keeps_pauses_and_enrols_retryable_stocks_in_daily_updates(): void
    {
        $this->fakeBroker();
        Stock::create(['symbol' => 'ONHOLD', 'series' => 'EQ']);
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE', 'ONHOLD'], 1, false);
        DB::table(AngelHistory::TABLE)->where('symbol', 'SAMPLE')->update(['status' => 'failed', 'retries' => 1]);
        DB::table(AngelHistory::TABLE)->where('symbol', 'ONHOLD')->update(['status' => 'paused']);
        $this->post(route('admin.angel.start'), ['source' => 'market'])->assertRedirect();
        $this->assertDatabaseHas(AngelHistory::TABLE, [
            'symbol' => 'SAMPLE', 'status' => 'pending', 'from_date' => '2024-12-29', 'auto_update' => true,
        ]);
        $this->assertDatabaseHas(AngelHistory::TABLE, [
            'symbol' => 'ONHOLD', 'status' => 'paused', 'from_date' => '2025-12-29', 'auto_update' => false,
        ]);
        $this->postJson(route('admin.angel.tick'))->assertOk()->assertJsonPath('processed', 1);
        $this->travel(1)->day();
        $this->postJson(route('admin.angel.tick'))->assertOk()->assertJsonPath('processed', 1);
        $this->assertDatabaseHas(AngelHistory::TABLE, ['symbol' => 'SAMPLE', 'sessions' => 2]);
    }

    public function test_market_sync_cannot_start_without_live_admin_access_and_credentials(): void
    {
        $url = route('admin.angel.start');
        config(['app.env' => 'local']);
        $this->post($url, ['source' => 'market'])->assertForbidden();
        config(['app.env' => 'production', 'brokers.providers.angelone.admin_env' => [], 'brokers.providers.angelone.direct' => []]);
        $this->post($url, ['source' => 'market'])->assertSessionHas('error');
        $this->actingAs(User::factory()->subscribed('PRO')->create())->post($url, ['source' => 'market'])->assertRedirect();
        $this->assertDatabaseEmpty(AngelHistory::TABLE);
        $this->assertSame('scheduled', app(AngelDownloadManager::class)->mode());
        Http::assertNothingSent();
    }

    public function test_market_queue_is_production_admin_only(): void
    {
        config(['app.env' => 'local']);
        $this->post(route('admin.angel.start'), ['source' => 'momentum'])->assertForbidden();
        config(['app.env' => 'production']);
        $this->actingAs(User::factory()->subscribed('PRO')->create());
        $this->post(route('admin.angel.start'), ['source' => 'momentum'])->assertRedirect();
        $this->assertDatabaseEmpty(AngelHistory::TABLE);
        Http::assertNothingSent();
    }

    public function test_queueing_from_52w_high_list_allows_more_than_50_stocks_and_defaults_to_two_years(): void
    {
        $now = now();
        $stocks = [];
        for ($i = 1; $i <= 60; $i++) {
            $stocks[] = [
                'symbol' => sprintf('HIGH%02d', $i),
                'company_name' => "High Co {$i}",
                'series' => 'EQ',
                'asset_class' => 'EQUITY',
                'listing_date' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        $stocks[] = [
            'symbol' => 'OLDHIGH',
            'company_name' => 'Old High',
            'series' => 'EQ',
            'asset_class' => 'EQUITY',
            'listing_date' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $stocks[] = [
            'symbol' => 'FUTURECO',
            'company_name' => 'Future Co',
            'series' => 'EQ',
            'asset_class' => 'EQUITY',
            'listing_date' => '2027-01-15',
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $stocks[] = [
            'symbol' => 'ETFONE',
            'company_name' => 'ETF One',
            'series' => 'MF',
            'asset_class' => 'ETF',
            'listing_date' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        DB::table('stocks')->insert($stocks);

        $idsBySymbol = Stock::query()->pluck('id', 'symbol');
        $highRows = [];
        for ($i = 1; $i <= 60; $i++) {
            $highRows[] = [
                'stock_id' => $idsBySymbol[sprintf('HIGH%02d', $i)],
                'trade_date' => '2026-10-15',
                'consecutive_days' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        // Duplicate appearance on another date in the same year should only queue once.
        $highRows[] = [
            'stock_id' => $idsBySymbol['HIGH01'],
            'trade_date' => '2026-12-20',
            'consecutive_days' => 2,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $highRows[] = [
            'stock_id' => $idsBySymbol['OLDHIGH'],
            'trade_date' => '2025-12-01',
            'consecutive_days' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $highRows[] = [
            'stock_id' => $idsBySymbol['FUTURECO'],
            'trade_date' => '2026-12-20',
            'consecutive_days' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        $highRows[] = [
            'stock_id' => $idsBySymbol['ETFONE'],
            'trade_date' => '2026-12-20',
            'consecutive_days' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ];
        Daily52wHigh::query()->insert($highRows);

        $this->get(route('admin.angel.index'))
            ->assertOk()
            ->assertSeeText('61 unique stocks')
            ->assertSee('value="2" selected', false);

        $this->post(route('admin.angel.start'), [
            'source' => '52wh',
            'from_date' => '2025-12-29',
            'to_date' => '2026-12-29',
            'years' => 2,
        ])->assertRedirect(route('admin.angel.index').'#angel-progress')
            ->assertSessionHas('success', '60 stocks queued for the next scheduler run. 1 skipped (no completed sessions or ineligible series).');

        $this->assertDatabaseCount(AngelHistory::TABLE, 60);
        $this->assertDatabaseHas(AngelHistory::TABLE, [
            'symbol' => 'HIGH01',
            'from_date' => '2024-12-29',
            'to_date' => '2026-12-29',
        ]);
        $this->assertDatabaseMissing(AngelHistory::TABLE, ['symbol' => 'OLDHIGH']);
        $this->assertDatabaseMissing(AngelHistory::TABLE, ['symbol' => 'FUTURECO']);
        $this->assertDatabaseMissing(AngelHistory::TABLE, ['symbol' => 'ETFONE']);

        // Manual mode also accepts >50 symbols.
        $manualSymbols = collect(range(1, 55))->map(fn (int $i): string => sprintf('HIGH%02d', $i))->implode(', ');
        $this->post(route('admin.angel.start'), [
            'source' => 'manual',
            'symbols' => $manualSymbols,
            'years' => 2,
        ])->assertRedirect(route('admin.angel.index').'#angel-progress')
            ->assertSessionHas('success', '55 stocks queued for the next scheduler run.');
    }

    public function test_sync_ohlcv_preserves_official_nse_rows_and_backfills_missing_dates(): void
    {
        DB::table('ohlcv_bars')->insert([
            'stock_id' => $this->stock->id,
            'bar_date' => '2026-12-29',
            'open' => 990,
            'high' => 1010,
            'low' => 980,
            'close' => 999,
            'volume' => 5000,
            'source' => 'NSE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table(AngelHistory::TABLE)->insert([
            'stock_id' => $this->stock->id,
            'symbol' => 'SAMPLE',
            'series' => 'EQ',
            'status' => 'ready',
            'requested_at' => now(),
            'auto_update' => false,
            'from_date' => '2026-12-28',
            'to_date' => '2026-12-29',
            'next_end' => '2026-12-29',
            'first_date' => '2026-12-28',
            'last_date' => '2026-12-29',
            'sessions' => 2,
            'bars' => json_encode([
                '2026-12-28' => ['open' => 100, 'high' => 104, 'low' => 99, 'close' => 101, 'volume' => 1200],
                '2026-12-29' => ['open' => 101, 'high' => 108, 'low' => 100, 'close' => 105, 'volume' => 1500],
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $url = route('stocks.chart', 'SAMPLE');
        $beforeSync = $this->getJson($url)->assertOk()->assertJsonCount(2, 'candles')
            ->assertJsonPath('candles.0.close', 101)->assertJsonPath('candles.1.close', 999)
            ->assertJsonPath('candles.1.volume', 5000)->json();
        $this->assertDatabaseCount('ohlcv_bars', 1);
        $this->post(route('admin.angel.sync-ohlcv'))
            ->assertRedirect(route('admin.angel.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('ohlcv_bars', [
            'stock_id' => $this->stock->id,
            'bar_date' => '2026-12-29',
            'source' => 'NSE',
            'close' => 999,
        ]);
        $this->assertDatabaseHas('ohlcv_bars', [
            'stock_id' => $this->stock->id,
            'bar_date' => '2026-12-28',
            'source' => 'ANGEL',
            'close' => 101,
        ]);
        $this->getJson($url)->assertExactJson($beforeSync);
    }

    public function test_both_plans_and_admin_share_one_chart_with_valid_missing_sessions_and_no_broker_requests(): void
    {
        $history = app(AngelHistory::class);
        $history->request(['SAMPLE'], 2, false);
        $bar = ['open' => 100, 'high' => 110, 'low' => 98, 'close' => 105, 'volume' => 150];
        DB::table(AngelHistory::TABLE)->where('stock_id', $this->stock->id)->update([
            'bars' => json_encode([
                '2026-12-30' => $bar,
                '2026-12-29' => $bar,
                '2026-12-28' => $bar,
                '2026-12-24' => ['high' => 90] + $bar,
            ], JSON_THROW_ON_ERROR),
            'sessions' => 4,
        ]);
        DB::table('ohlcv_bars')->insert([
            'stock_id' => $this->stock->id, 'bar_date' => '2026-12-29', 'source' => 'NSE',
            'open' => 106, 'high' => 113, 'low' => 105, 'close' => 112, 'volume' => 210,
        ]);
        $url = route('stocks.chart', 'SAMPLE');
        $daily = $this->getJson($url)->assertOk()->assertJsonCount(2, 'candles')
            ->assertJsonPath('candles.0.time', '2026-12-28')->assertJsonPath('candles.1.close', 112)->json();
        foreach (['PRO', 'ELITE'] as $plan) {
            $this->actingAs(User::factory()->subscribed($plan)->create());
            $this->get($url.'?source=angel')->assertRedirect($url);
            $this->get($url)->assertOk()->assertDontSeeText('Angel One history')
                ->assertDontSeeText('Import price history')->assertDontSee('source=angel');
            $this->getJson($url)->assertExactJson($daily);
            $this->getJson($url.'?source=angel')->assertExactJson($daily);
            foreach (['week', 'month'] as $interval) {
                $this->getJson($url.'?interval='.$interval)->assertOk()->assertJsonCount(1, 'candles')
                    ->assertJsonPath('candles.0.open', 100)->assertJsonPath('candles.0.close', 112)
                    ->assertJsonPath('candles.0.volume', 360);
            }
        }
        DB::table(AngelHistory::TABLE)->update(['series' => 'BE']);
        $this->getJson($url)->assertJsonCount(1, 'candles')->assertJsonPath('candles.0.close', 112);
        DB::table(AngelHistory::TABLE)->update(['series' => 'EQ', 'bars' => '{broken']);
        $this->getJson($url)->assertJsonCount(1, 'candles')->assertJsonPath('candles.0.close', 112);
        $this->assertDatabaseCount('ohlcv_bars', 1);
        Http::assertNothingSent();
    }

    public function test_export_52w_highs_matches_dataset_format_and_calculates_streaks(): void
    {
        $bars = [];
        $start = CarbonImmutable::parse('2025-01-01');
        // 365 days of baseline bars (high = 100, close = 95) followed by two consecutive breakouts.
        for ($i = 0; $i <= 367; $i++) {
            $date = $start->addDays($i)->toDateString();
            $bars[$date] = match ($i) {
                365 => ['open' => 100, 'high' => 110, 'low' => 99, 'close' => 105, 'volume' => 1000],
                366 => ['open' => 105, 'high' => 120, 'low' => 104, 'close' => 115.5, 'volume' => 2000],
                367 => ['open' => 115, 'high' => 118, 'low' => 110, 'close' => 112, 'volume' => 900],
                default => ['open' => 95, 'high' => 100, 'low' => 90, 'close' => 95, 'volume' => 500],
            };
        }

        DB::table(AngelHistory::TABLE)->insert([
            'stock_id' => $this->stock->id,
            'symbol' => 'SAMPLE',
            'series' => 'EQ',
            'status' => 'ready',
            'requested_at' => now(),
            'auto_update' => false,
            'from_date' => '2025-01-01',
            'to_date' => '2026-01-03',
            'next_end' => '2026-01-03',
            'first_date' => '2025-01-01',
            'last_date' => '2026-01-03',
            'sessions' => count($bars),
            'bars' => json_encode($bars, JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->get(route('admin.angel.index', ['stock' => $this->stock->id]))
            ->assertOk()
            ->assertSeeText('Download CSV')
            ->assertSeeText('Streak')
            ->assertSeeText('2026-01-02')
            ->assertSeeText('2026-01-01');

        $response = $this->get(route('admin.angel.export-52wh', [
            'stock' => $this->stock->id,
            'from' => '2026-01-01',
            'to' => '2026-01-03',
        ]))->assertOk();

        $csv = $response->streamedContent();
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, $csv);
        rewind($stream);
        $header = fgetcsv($stream, 0, ',', '"', '');
        $rows = [];
        while (($line = fgetcsv($stream, 0, ',', '"', '')) !== false) {
            $rows[] = array_combine($header, $line);
        }
        fclose($stream);

        $this->assertSame((new FiftyTwoWeekHighDataset)->columns(), $header);
        $this->assertCount(2, $rows);

        // Returned newest first: 2026-01-02 (streak 2) then 2026-01-01 (streak 1, new).
        $this->assertSame('1', $rows[0]['recovery_format_version']);
        $this->assertSame('SAMPLE', $rows[0]['symbol']);
        $this->assertSame('2026-01-02', $rows[0]['trade_date']);
        $this->assertSame('115.5', $rows[0]['ltp']);
        $this->assertSame('120', $rows[0]['high_price']);
        $this->assertSame('105', $rows[0]['prev_close']);
        $this->assertSame('10.5', $rows[0]['change_val']);
        $this->assertSame('10', $rows[0]['p_change']);
        $this->assertSame('110', $rows[0]['prev_52w_high']);
        $this->assertSame('2026-01-01', $rows[0]['prev_52w_date']);
        $this->assertSame('2', $rows[0]['consecutive_days']);
        $this->assertSame('2', $rows[0]['total_appearances_30d']);
        $this->assertSame('0', $rows[0]['is_new']);

        $this->assertSame('2026-01-01', $rows[1]['trade_date']);
        $this->assertSame('1', $rows[1]['consecutive_days']);
        $this->assertSame('1', $rows[1]['total_appearances_30d']);
        $this->assertSame('1', $rows[1]['is_new']);
    }
}
