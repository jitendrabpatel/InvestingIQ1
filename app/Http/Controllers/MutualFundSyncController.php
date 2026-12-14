<?php

namespace App\Http\Controllers;

use App\Services\MutualFundHoldingsSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

/**
 * Admin button on MF Trends: download and sync the newest monthly holdings of every tracked scheme.
 */
class MutualFundSyncController extends Controller
{
    public function start(MutualFundHoldingsSyncService $sync): JsonResponse
    {
        $batch = $sync->start();
        if ($batch === null) {
            return response()->json(['message' => 'No schemes are tracked yet. Import holdings first.'], 422);
        }

        return response()->json($this->payload($sync), 202);
    }

    public function status(MutualFundHoldingsSyncService $sync): JsonResponse
    {
        return response()->json($this->payload($sync));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(MutualFundHoldingsSyncService $sync): array
    {
        $batch = $sync->currentBatch();
        if ($batch === null) {
            return ['state' => 'idle'];
        }

        $finished = $batch->finished() || $batch->cancelled();
        $summary = Cache::get(MutualFundHoldingsSyncService::SUMMARY_CACHE_KEY, []);

        return [
            'state' => $finished ? (isset($summary['finished_at']) ? 'done' : 'finishing') : 'running',
            'progress' => $batch->progress(),
            'summary' => $summary,
        ];
    }
}
