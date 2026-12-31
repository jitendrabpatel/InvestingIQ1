<?php

namespace App\Http\Controllers;

use App\Http\Requests\MomentumRequest;
use App\Services\MomentumMetrics;
use App\Services\MomentumScanner;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class MomentumController extends Controller
{
    public function __invoke(MomentumRequest $request, MomentumScanner $scanner): View
    {
        $gaining = $request->routeIs('momentum.gainers');
        $filters = $request->validated();
        $scan = $scanner->scan($filters, $gaining);
        $rows = $scan['rows'] ?? collect();
        unset($scan['rows']);
        $page = (int) ($filters['page'] ?? 1);
        $size = 30;
        $results = new LengthAwarePaginator($rows->forPage($page, $size)->values(), $rows->count(), $size, $page, [
            'path' => $request->url(),
        ]);

        return view('dashboard.momentum', [
            'gaining' => $gaining,
            'scan' => $scan, 'filters' => $filters,
            'defaults' => MomentumRequest::defaults(),
            'periods' => MomentumMetrics::PERIODS,
            'labels' => MomentumMetrics::labels($gaining),
            'sorts' => MomentumRequest::SORTS, 'benchmarks' => MomentumRequest::BENCHMARKS,
            'results' => $results->withQueryString()->fragment('momentum-results'),
        ]);
    }
}
