<?php

namespace App\Http\Controllers;

use App\Models\Stock;
use App\Services\Brokers\AngelHistory;
use App\Services\StockChart;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StockChartController extends Controller
{
    public function __invoke(Request $request, Stock $stock, StockChart $chart, AngelHistory $history): View|JsonResponse
    {
        $private = $request->query('source') === 'angel';
        if ($private) {
            abort_unless($request->user()->isAdmin() && $history->enabled(), 403);
        }
        if (! $request->expectsJson()) {
            return view('stocks.chart', ['stock' => $stock, 'private' => $private]);
        }

        $interval = $request->validate(['interval' => ['sometimes', 'in:day,week,month']])['interval'] ?? 'day';

        $candles = $private
            ? $chart->aggregate(collect($history->bars($stock))->map(fn (array $bar, string $date): object => (object) ['bar_date' => $date, ...$bar]), $interval)
            : $chart->candles($stock, $interval);

        return response()->json([
            'symbol' => $stock->symbol,
            'company' => $stock->company_name,
            'interval' => $interval,
            'candles' => $candles,
        ])->header('Cache-Control', 'private, no-store');
    }
}
