<?php

namespace App\Http\Controllers;

use App\Services\Brokers\AngelDownloadManager;
use App\Services\Brokers\AngelHistory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AngelDownloadController extends Controller
{
    public function __construct(private readonly AngelHistory $history, private readonly AngelDownloadManager $manager) {}

    public function control(Request $request, string $action): RedirectResponse
    {
        abort_unless($this->history->enabled(), 403);
        if ($action === 'stop') {
            $this->manager->stop();
            $message = 'Stopped. Any request already in flight can finish. Saved progress is kept.';
        } elseif ($action === 'retry') {
            $message = $this->manager->retryFailures().' failed stocks returned to the queue.';
        } else {
            if (! $this->history->provider()->supportsDirectLogin()) {
                return back()->with('error', 'Configure the Angel One administrator login first.');
            }
            $this->manager->start();
            $message = 'Downloads enabled. Keep this tab open or use a scheduler.';
        }

        return to_route('admin.angel.index', $request->only(['filter', 'page']))->withFragment('angel-progress')->with('success', $message);
    }

    public function tick(): JsonResponse
    {
        abort_unless($this->history->enabled(), 403);

        return $this->batch('browser');
    }

    public function external(Request $request): JsonResponse
    {
        abort_unless($this->history->enabled() && $this->manager->acceptToken($request->bearerToken()), 403);

        return $this->batch('external');
    }

    public function token(string $action): JsonResponse
    {
        abort_unless($this->history->enabled(), 403);
        $token = null;
        if ($action === 'issue') {
            $token = $this->manager->issueToken();
        } else {
            $this->manager->revokeToken();
        }

        return response()->json(['token' => $token])->header('Cache-Control', 'private, no-store');
    }

    private function batch(string $source): JsonResponse
    {
        $processed = $this->history->process(5, $source);

        return response()->json(['processed' => $processed, 'mode' => $this->manager->mode()])->header('Cache-Control', 'no-store');
    }
}
