<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PortalDiagnostics;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\WithConsoleEvents;
use Illuminate\Queue\Events\JobExceptionOccurred;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class AdminSystemDiagnosticsTest extends TestCase
{
    use LazilyRefreshDatabase;
    use WithConsoleEvents;

    private string $diagnosticsDirectory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->diagnosticsDirectory = storage_path('framework/testing/portal-diagnostics-'.Str::uuid());
        File::ensureDirectoryExists($this->diagnosticsDirectory);
        config([
            'logging.channels.portal_diagnostics.path' => $this->diagnosticsDirectory.DIRECTORY_SEPARATOR.'portal.log',
        ]);
        Log::forgetChannel('portal_diagnostics');
    }

    protected function tearDown(): void
    {
        Log::forgetChannel('portal_diagnostics');
        File::deleteDirectory($this->diagnosticsDirectory);

        parent::tearDown();
    }

    public function test_diagnostics_download_is_restricted_to_admins(): void
    {
        $this->get(route('admin.system.diagnostics.download'))->assertRedirect();

        $this->actingAs(User::factory()->create(['role' => 'user']))
            ->get(route('admin.system.diagnostics.download'))
            ->assertRedirect(route('dashboard'));
    }

    public function test_admin_downloads_sanitized_errors_and_slow_request_diagnostics(): void
    {
        config(['diagnostics.slow_request_ms' => 0]);
        $admin = User::factory()->create(['role' => 'admin']);
        Route::get('/_diagnostics/slow', static fn () => response('', 429))->name('diagnostics.probe_slow');
        Route::get('/_diagnostics/exception', static function () {
            throw new RuntimeException('private-exception-message');
        })->name('diagnostics.probe_exception');
        Route::get('/_diagnostics/validation', static function () {
            throw ValidationException::withMessages(['field' => 'invalid']);
        })->name('diagnostics.probe_validation');

        app(PortalDiagnostics::class)->record('manual_diagnostic_event', [
            'facility' => 'system.health',
            'duration_ms' => 3250,
            'api_key' => 'private-api-key',
            'message' => 'private-log-message',
        ]);
        $this->get('/_diagnostics/slow?token=private-query-token')->assertTooManyRequests();
        $this->get('/_diagnostics/exception?token=private-query-token')->assertServerError();
        $this->getJson('/_diagnostics/validation')->assertUnprocessable();

        $this->actingAs($admin)->get(route('admin.system.index'))->assertOk()
            ->assertSeeText('Download diagnostics (last 2 days)');

        $report = $this->actingAs($admin)
            ->get(route('admin.system.diagnostics.download'))
            ->assertOk()
            ->assertDownload('investingiq-diagnostics-'.now()->format('Y-m-d').'.log')
            ->streamedContent();

        $this->assertStringContainsString('manual_diagnostic_event', $report);
        $this->assertStringContainsString('http_request_issue', $report);
        $this->assertStringContainsString('diagnostics.probe_slow', $report);
        $this->assertStringContainsString('application_exception', $report);
        $this->assertStringContainsString('RuntimeException', $report);
        $this->assertStringNotContainsString('ValidationException', $report);
        $this->assertStringNotContainsString('private-api-key', $report);
        $this->assertStringNotContainsString('private-log-message', $report);
        $this->assertStringNotContainsString('private-query-token', $report);
        $this->assertStringNotContainsString('private-exception-message', $report);
    }

    public function test_admin_diagnostics_download_excludes_logs_older_than_two_days(): void
    {
        $diagnostics = app(PortalDiagnostics::class);
        $today = now();
        File::put($diagnostics->logPathFor($today), 'recent-diagnostic-entry');
        File::put($diagnostics->logPathFor($today->copy()->subDays(2)), 'expired-diagnostic-entry');

        $report = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.system.diagnostics.download'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('recent-diagnostic-entry', $report);
        $this->assertStringNotContainsString('expired-diagnostic-entry', $report);
    }

    public function test_admin_download_includes_slow_artisan_command_diagnostics(): void
    {
        config(['diagnostics.slow_request_ms' => 0]);

        Artisan::call('list');

        $report = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.system.diagnostics.download'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('artisan_command_issue', $report);
        $this->assertStringContainsString('"facility":"list"', $report);
        $this->assertStringContainsString('"method":"CLI"', $report);
    }

    public function test_admin_download_includes_queue_job_failures_without_exception_messages(): void
    {
        config(['diagnostics.slow_request_ms' => 0]);
        $job = \Mockery::mock(Job::class);
        $job->shouldReceive('payload')->andReturn([]);
        $job->shouldReceive('resolveQueuedJobClass')->andReturn('App\\Jobs\\ExampleJob');

        Event::dispatch(new JobProcessing('sync', $job));
        Event::dispatch(new JobProcessed('sync', $job));
        Event::dispatch(new JobProcessing('sync', $job));
        Event::dispatch(new JobExceptionOccurred('sync', $job, new RuntimeException('private-job-message')));

        $report = $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.system.diagnostics.download'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('queue_job_issue', $report);
        $this->assertStringContainsString('"facility":"ExampleJob"', $report);
        $this->assertStringContainsString('"method":"QUEUE"', $report);
        $this->assertStringContainsString('"result":"slow"', $report);
        $this->assertStringContainsString('"result":"failed"', $report);
        $this->assertStringNotContainsString('private-job-message', $report);
    }
}
