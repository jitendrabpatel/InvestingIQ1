<?php

use App\Http\Middleware\CheckSubscriptionTier;
use App\Http\Middleware\EnforceSingleDevice;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureResearchClientOnboarded;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\RecordPortalDiagnostics;
use App\Http\Middleware\RequireReferralApproval;
use App\Http\Middleware\RunBackgroundTasksWithoutCron;
use App\Services\PortalDiagnostics;
use App\Support\DatabaseFailure;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(RecordPortalDiagnostics::class);
        $middleware->web(append: [EnforceSingleDevice::class, RequireReferralApproval::class, ForcePasswordChange::class, RunBackgroundTasksWithoutCron::class]);
        // Razorpay cannot send a CSRF token; its webhook is authenticated by signature instead.
        $middleware->validateCsrfTokens(except: ['payment/webhook']);
        $middleware->alias([
            'check.tier' => CheckSubscriptionTier::class,
            'feature' => EnsureFeatureEnabled::class,
            'research.client' => EnsureResearchClientOnboarded::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (PDOException $error): ?bool {
            if (! DatabaseFailure::unavailable($error)) {
                return null;
            }

            $console = app()->runningInConsole();
            $request = $console ? null : request();
            app(PortalDiagnostics::class)->record('application_exception', [
                'facility' => $console ? 'console' : ($request?->route()?->getName() ?? 'unmatched'),
                'method' => $console ? 'CLI' : ($request?->method() ?? 'UNKNOWN'),
                'exception_type' => class_basename($error),
                'exception_code' => is_numeric($error->getCode()) ? (int) $error->getCode() : null,
            ]);

            Log::error('Database unavailable', [
                'driver_code' => DatabaseFailure::driverCode($error),
                'operation_not_permitted' => str_contains(($error->getPrevious() ?? $error)->getMessage(), 'Operation not permitted'),
                'route' => request()->route()?->getName(),
                'method' => request()->method(),
                'console' => app()->runningInConsole(),
            ]);

            return false;
        });

        $exceptions->report(function (Throwable $exception): void {
            $console = app()->runningInConsole();
            $request = $console ? null : request();
            app(PortalDiagnostics::class)->record('application_exception', [
                'facility' => $console ? 'console' : ($request?->route()?->getName() ?? 'unmatched'),
                'method' => $console ? 'CLI' : ($request?->method() ?? 'UNKNOWN'),
                'exception_type' => class_basename($exception),
                'exception_code' => is_numeric($exception->getCode()) ? (int) $exception->getCode() : null,
            ]);
        });

        $exceptions->render(function (PDOException $error, Request $request): ?Response {
            if (! DatabaseFailure::unavailable($error)) {
                return null;
            }

            $headers = ['Retry-After' => '30', 'Cache-Control' => 'no-store'];
            $message = $request->isMethodSafe()
                ? 'Please wait a moment and try again.'
                : 'We couldn’t confirm your request. Check whether the change was saved before trying again.';

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $message], 503, $headers);
            }

            return response()->view('errors.database', [
                'message' => $message,
                'portfolio' => $request->is('portfolio', 'portfolio/*'),
            ], 503, $headers);
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
