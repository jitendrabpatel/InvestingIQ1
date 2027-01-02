<?php

namespace App\Http\Middleware;

use App\Services\PortalDiagnostics;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RecordPortalDiagnostics
{
    public function __construct(private readonly PortalDiagnostics $diagnostics) {}

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = hrtime(true);
        $response = $next($request);

        $facility = $request->route()?->getName() ?? 'unmatched';
        if ($facility === 'admin.system.diagnostics.download') {
            return $response;
        }

        $duration = $this->elapsedMilliseconds($startedAt);
        $status = $response->getStatusCode();
        $slow = $duration >= (int) config('diagnostics.slow_request_ms', 3000);

        if ($status >= 500 || $status === 429 || $slow) {
            $this->diagnostics->record('http_request_issue', [
                'facility' => $facility,
                'method' => $request->method(),
                'http_status' => $status,
                'duration_ms' => $duration,
                'result' => $status >= 500 ? 'server_error' : ($status === 429 ? 'rate_limited' : 'slow'),
            ]);
        }

        return $response;
    }

    private function elapsedMilliseconds(int $startedAt): int
    {
        return (int) round((hrtime(true) - $startedAt) / 1_000_000);
    }
}
