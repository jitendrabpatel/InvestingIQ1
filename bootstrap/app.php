<?php

use App\Http\Middleware\CheckSubscriptionTier;
use App\Http\Middleware\EnforceSingleDevice;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsureResearchClientOnboarded;
use App\Http\Middleware\ForcePasswordChange;
use App\Http\Middleware\RequireReferralApproval;
use App\Http\Middleware\RunBackgroundTasksWithoutCron;
use Illuminate\Database\LostConnectionDetector;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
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
        $exceptions->render(function (PDOException $error, Request $request): ?Response {
            $cause = $error->getPrevious() ?? $error;
            $code = (int) ($error->errorInfo[1] ?? $cause->getCode());
            if (! in_array($code, [1040, 1203, 2002, 2003, 2006, 2013], true)
                && ! (new LostConnectionDetector)->causedByLostConnection($cause)) {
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
