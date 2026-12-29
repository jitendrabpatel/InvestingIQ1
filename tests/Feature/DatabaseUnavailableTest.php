<?php

namespace Tests\Feature;

use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Route;
use PDO;
use PDOException;
use Tests\TestCase;

class DatabaseUnavailableTest extends TestCase
{
    public function test_a_failed_session_read_returns_a_safe_portfolio_page_even_with_debug_on(): void
    {
        config(['app.debug' => true, 'session.driver' => 'database', 'session.connection' => 'mysql']);
        $connector = $this->mock(MySqlConnector::class);
        $connector->shouldReceive('connect')->twice()->andThrow($this->unavailable());
        $this->app->instance('db.connector.mysql', $connector);

        $this->post('/portfolio/1/transactions', ['symbol' => 'EXAMPLE'])
            ->assertStatus(503)->assertHeader('Retry-After', '30')
            ->assertSeeText('Check my portfolio')->assertSeeText('before trying again')
            ->assertDontSee('127.0.0.1')->assertDontSee('sessions')->assertDontSee('SQLSTATE')
            ->assertDontSee('EXAMPLE')->assertDontSee('QueryException');
    }

    public function test_api_connection_failures_hide_the_query_and_its_values(): void
    {
        Route::post('/api/test-outage', static function (): never {
            throw new QueryException('mysql', 'select * from sessions where id = ?', ['private-id'], new PDOException('Connection unavailable', 2002));
        });

        $this->postJson('/api/test-outage')->assertStatus(503)->assertJsonPath('success', false)
            ->assertDontSee('private-id')->assertDontSee('sessions')->assertDontSee('trace');
    }

    public function test_an_initial_denied_connection_can_recover_before_any_sql_is_sent(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $connector = $this->partialMock(MySqlConnector::class)->shouldAllowMockingProtectedMethods();
        $connector->shouldReceive('createPdoConnection')->once()->andThrow($this->unavailable());
        $connector->shouldReceive('createPdoConnection')->once()->andReturn($pdo);

        $this->assertSame($pdo, $connector->createConnection('mysql:host=127.0.0.1', [], []));
    }

    private function unavailable(): PDOException
    {
        return new PDOException('SQLSTATE[HY000] [2002] Operation not permitted', 2002);
    }
}
