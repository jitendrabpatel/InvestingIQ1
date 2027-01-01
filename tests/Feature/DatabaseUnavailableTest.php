<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\BackgroundTasks;
use App\Services\SystemSyncService;
use App\Support\ResilientMySqlConnector;
use Illuminate\Database\Connectors\MariaDbConnector;
use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Sleep;
use PDO;
use PDOException;
use Tests\TestCase;

class DatabaseUnavailableTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_sign_in_dashboard_and_admin_recover_from_a_brief_session_database_refusal(): void
    {
        Sleep::fake();
        $this->mock(SystemSyncService::class)->shouldReceive('needsDailySyncToday')->andReturnFalse();
        $admin = User::factory()->create(['role' => 'admin', 'password' => bcrypt('secret-pass')]);
        $database = DB::connection()->getPdo();
        config(['session.driver' => 'database', 'session.connection' => 'mysql']);
        $driver = $this->mock(MySqlConnector::class);
        foreach (range(1, 3) as $request) {
            $driver->shouldReceive('connect')->once()->andThrow($this->unavailable());
            $driver->shouldReceive('connect')->once()->andReturn($database);
        }
        $this->post(route('login.post'), ['email' => $admin->email, 'password' => 'secret-pass'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);
        foreach (['dashboard', 'admin.dashboard'] as $route) {
            DB::disconnect('mysql');
            $this->get(route($route))->assertOk();
        }
        Sleep::assertSleptTimes(3);
    }

    public function test_a_failed_session_read_returns_a_safe_portfolio_page_even_with_debug_on(): void
    {
        config(['app.debug' => true, 'session.driver' => 'database', 'session.connection' => 'mysql']);
        Sleep::fake();
        $connector = $this->mock(MySqlConnector::class);
        $connector->shouldReceive('connect')->twice()->andThrow($this->unavailable());

        $this->post('/portfolio/1/transactions', ['symbol' => 'EXAMPLE'])
            ->assertStatus(503)->assertHeader('Retry-After', '30')
            ->assertSeeText('Check my portfolio')->assertSeeText('before trying again')
            ->assertDontSee('127.0.0.1')->assertDontSee('sessions')->assertDontSee('SQLSTATE')
            ->assertDontSee('EXAMPLE')->assertDontSee('QueryException');
    }

    public function test_api_connection_failures_hide_the_query_and_its_values(): void
    {
        Log::spy();
        Route::post('/api/test-outage', static function (): never {
            throw new QueryException('mysql', 'select * from sessions where id = ?', ['private-id'], new PDOException('Connection unavailable', 2002));
        });

        $this->postJson('/api/test-outage')->assertStatus(503)->assertJsonPath('success', false)
            ->assertDontSee('private-id')->assertDontSee('sessions')->assertDontSee('trace');
        Log::shouldHaveReceived('error')->once()->withArgs(
            fn (string $message, array $context): bool => $message === 'Database unavailable'
                && $context['driver_code'] === 2002
                && ! str_contains(json_encode($context), 'private-id')
        );
    }

    public function test_an_initial_denied_connection_can_recover_before_any_sql_is_sent(): void
    {
        Sleep::fake();
        $pdo = new PDO('sqlite::memory:');
        foreach (['mysql' => MySqlConnector::class, 'mariadb' => MariaDbConnector::class] as $driver => $type) {
            $connector = $this->mock($type);
            $connector->shouldReceive('connect')->once()->andThrow($this->unavailable());
            $connector->shouldReceive('connect')->once()->andReturn($pdo);
            $this->assertSame($pdo, app('db.connector.'.$driver)->connect(['driver' => $driver]));
        }
        Sleep::assertSleptTimes(2);
    }

    public function test_a_refusal_during_settings_loading_does_not_start_a_second_retry_cycle_for_sessions(): void
    {
        Sleep::fake();
        $driver = $this->mock(MySqlConnector::class);
        $driver->shouldReceive('connect')->twice()->andThrow($this->unavailable());
        $connector = new ResilientMySqlConnector($driver, true);
        foreach (['settings', 'sessions'] as $step) {
            try {
                $connector->connect(['name' => 'mysql', 'host' => '127.0.0.1']);
                $this->fail("Expected connection failure at {$step}.");
            } catch (PDOException $error) {
                $this->assertSame(2002, $error->getCode());
            }
        }
        Sleep::assertSleptTimes(1);
    }

    public function test_capacity_errors_get_one_delayed_retry_but_authentication_errors_do_not(): void
    {
        Sleep::fake();
        foreach ([1040 => 2, 1203 => 2, 1045 => 1] as $code => $attempts) {
            $driver = $this->mock(MySqlConnector::class);
            $failure = new PDOException('Database connection failed', $code);
            $driver->shouldReceive('connect')->times($attempts)->andThrow($failure);
            try {
                (new ResilientMySqlConnector($driver, false))->connect([]);
                $this->fail('Expected a database connection failure.');
            } catch (PDOException $error) {
                $this->assertSame($failure, $error);
            }
        }
        Sleep::assertSleptTimes(2);
    }

    public function test_connection_reuse_honours_configuration_and_is_limited_to_web_workers(): void
    {
        foreach ([[true, true], [true, false], [false, true]] as [$web, $enabled]) {
            $driver = $this->mock(MySqlConnector::class);
            $driver->shouldReceive('connect')->once()->withArgs(fn (array $config): bool => ($config['options'][PDO::ATTR_PERSISTENT] ?? false) === ($web && $enabled)
                && $config['options'][PDO::ATTR_TIMEOUT] === 4
            )->andReturn(new PDO('sqlite::memory:'));
            (new ResilientMySqlConnector($driver, $web))->connect([
                'persistent_web' => $enabled, 'options' => [PDO::ATTR_TIMEOUT => 4],
            ]);
        }
    }

    public function test_a_database_failure_does_not_start_background_work_or_repeat_a_submission(): void
    {
        $this->mock(BackgroundTasks::class)->shouldNotReceive('runFromWebIfDue');
        $calls = 0;
        Route::post('/test-unavailable', function () use (&$calls): never {
            $calls++;
            throw new PDOException('SQLSTATE[HY000] [2002] Operation not permitted');
        })->middleware('web');

        $this->post('/test-unavailable')->assertStatus(503)->assertSeeText('before trying again')
            ->assertDontSeeText('Operation not permitted');
        $this->assertSame(1, $calls);
    }

    private function unavailable(): PDOException
    {
        return new PDOException('SQLSTATE[HY000] [2002] Operation not permitted', 2002);
    }
}
