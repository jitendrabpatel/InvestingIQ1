<?php

namespace Tests\Feature;

use App\Models\SystemSyncLog;
use App\Services\DailyAnalysisService;
use App\Services\SystemSyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use RuntimeException;
use Tests\TestCase;

class SyncFailureLoggingTest extends TestCase
{
    use RefreshDatabase;

    public function test_sync_reports_failure_when_the_failure_log_cannot_be_written(): void
    {
        $this->mock(DailyAnalysisService::class, function (MockInterface $mock) {
            $mock->shouldReceive('runDailyAnalysis')->andThrow(new RuntimeException('insert failed'));
        });
        SystemSyncLog::creating(fn () => throw new RuntimeException('log table broken'));

        $result = app(SystemSyncService::class)->executeGlobalSync(forceDate: '2026-12-18');

        $this->assertFalse($result['success']);
        $this->assertSame('FAILED', $result['status']);
        $this->assertDatabaseCount('system_sync_logs', 0);
    }
}
