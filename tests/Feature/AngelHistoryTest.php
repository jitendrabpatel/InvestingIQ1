<?php

namespace Tests\Feature;

use App\Models\Stock;
use App\Models\User;
use App\Services\BackgroundTasks;
use App\Services\Brokers\AngelCandles;
use App\Services\Brokers\AngelHistory;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AngelHistoryTest extends TestCase
{
    use LazilyRefreshDatabase;

    private Stock $stock;

    private bool $invalidBar = false;

    private bool $unavailable = false;

    protected function setUp(): void
    {
        parent::setUp();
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

    private function fakeBroker(): void
    {
        Http::fake([
            'broker.test/*loginByPassword' => Http::response(['status' => true, 'data' => ['jwtToken' => 'session']]),
            'broker.test/*getProfile' => Http::response(['status' => true, 'data' => ['clientcode' => 'CLIENT']]),
            'broker.test/*searchScrip' => Http::response(['status' => true, 'data' => [
                ['exchange' => 'NSE', 'tradingsymbol' => 'SAMPLE-BE', 'symboltoken' => '2'],
                ['exchange' => 'NSE', 'tradingsymbol' => 'SAMPLE-EQ', 'symboltoken' => '3'],
            ]]),
            'broker.test/*getCandleData' => function (Request $request) {
                $date = substr($request['todate'], 0, 10);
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

    public function test_only_live_admins_can_queue_and_read_private_history(): void
    {
        $this->fakeBroker();
        config(['app.env' => 'local']);
        $this->get(route('admin.angel.index'))->assertOk()->assertSeeText('Downloads are disabled');
        $this->post(route('admin.angel.start'), ['symbols' => 'SAMPLE', 'years' => 3])->assertForbidden();
        $this->get(route('admin.angel.progress'))->assertForbidden();
        $this->artisan('angel:history')->assertFailed();
        config(['app.env' => 'production']);
        $this->actingAs(User::factory()->subscribed('PRO')->create());
        $this->get(route('admin.angel.index'))->assertRedirect();
        $this->post(route('admin.angel.start'), ['symbols' => 'SAMPLE', 'years' => 3])->assertRedirect();
        $this->get(route('admin.angel.progress'))->assertRedirect();
        $this->post(route('admin.angel.control', [$this->stock->id, 'resume']))->assertRedirect();
        $this->getJson(route('stocks.chart', ['stock' => 'SAMPLE', 'source' => 'angel']))->assertForbidden();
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
        $this->get($url)->assertOk()->assertSeeText('Admin only')->assertSee($url);
        $this->getJson($url)->assertOk()->assertJsonCount(2, 'candles')->assertJsonPath('candles.1.volume', 999);
        $this->getJson(route('stocks.chart', 'SAMPLE'))->assertJsonCount(0, 'candles');
        $this->assertDatabaseEmpty('daily_52w_highs');
        $this->assertDatabaseEmpty('ohlcv_bars');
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
        $this->get(route('admin.angel.progress'))->assertSeeText('Automatic retry 1 of 3');
        $this->unavailable = false;
        $this->assertSame(0, $history->process());
        $this->travel(2)->minutes();
        $this->assertSame(2, $history->process());
        $this->assertDatabaseHas(AngelHistory::TABLE, ['status' => 'ready', 'sessions' => 3, 'retries' => 0, 'retry_at' => null]);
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
        $this->get(route('admin.angel.progress'))->assertSeeText('Angel One login failed')
            ->assertSeeText('Retry')->assertDontSee('private failure detail');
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
    }
}
