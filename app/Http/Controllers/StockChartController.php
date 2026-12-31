<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Services\StockChart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockChartController extends Controller
{
    public function __invoke(Request $request, Stock $stock, StockChart $chart): View|JsonResponse|RedirectResponse
    {
        if (! $request->expectsJson()) {
            if ($request->query('source') === 'angel') {
                return to_route('stocks.chart', $stock->symbol);
            }

            return view('stocks.chart', ['stock' => $stock]);
        }

        $interval = $request->validate(['interval' => ['sometimes', 'in:day,week,month']])['interval'] ?? 'day';

        return response()->json([
            'symbol' => $stock->symbol,
            'company' => $stock->company_name,
            'interval' => $interval,
            'candles' => $chart->candles($stock, $interval),
        ])->header('Cache-Control', 'private, no-store');
    }
}
