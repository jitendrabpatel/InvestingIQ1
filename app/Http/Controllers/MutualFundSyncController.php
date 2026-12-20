<?php

namespace App\Http\Controllers;

use App\Models\MfSyncRun;
use App\Services\MutualFundSyncRunner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin: download the newest monthly holdings of every tracked scheme, watch it, and retry failures.
 */
class MutualFundSyncController extends Controller
{
    public function __construct(private readonly MutualFundSyncRunner $runner) {}

    public function start(Request $request): JsonResponse
    {
        $run = $this->runner->start('manual', $request->user()->id);
        if ($run === null) {
            return response()->json(['message' => 'No schemes are tracked yet. Import holdings first.'], 422);
        }

        return response()->json($this->runner->summary($run), 202);
    }

    public function status(): JsonResponse
    {
        $run = MfSyncRun::query()->latest('id')->first();

        return response()->json($run === null ? ['state' => 'idle'] : $this->runner->summary($run))
            ->header('Cache-Control', 'private, no-store');
    }

    public function retryFailed(MfSyncRun $run): JsonResponse
    {
        return $this->runner->retryFailed($run)
            ? response()->json($this->runner->summary($run->refresh()), 202)
            : response()->json(['message' => 'There is nothing to retry, or another sync is running.'], 409);
    }

    public function cancel(MfSyncRun $run): JsonResponse
    {
        $this->runner->cancel($run);

        return response()->json($this->runner->summary($run->refresh()));
    }
}
