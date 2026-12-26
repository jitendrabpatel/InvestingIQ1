<?php

namespace App\Http\Controllers;

use App\Models\StockEvent;
use App\Services\Insights\DemergerScanner;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DemergerController extends Controller
{
    public function __invoke(Request $request, DemergerScanner $scanner): View
    {
        $today = CarbonImmutable::today('Asia/Kolkata');
        $filters = $request->validate([
            'from' => ['required_with:to', 'date_format:Y-m-d'],
            'to' => ['required_with:from', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = isset($filters['from']) ? CarbonImmutable::parse($filters['from'], 'Asia/Kolkata') : $today;
        $to = isset($filters['to']) ? CarbonImmutable::parse($filters['to'], 'Asia/Kolkata') : $today->addMonthsNoOverflow(3);
        $tooLong = $to->gt($from->addYearNoOverflow());
        $result = $filters && ! $tooLong ? $scanner->scan($from, $to) : null;

        $filings = StockEvent::query()->with('stock:id,symbol')
            ->where('source', StockEvent::SOURCE_ANNOUNCEMENT)->whereNotNull('stock_id')
            ->where('event_date', '>=', $today->subDays(89)->toDateString())
            ->where('event_date', '<', $today->addDay()->toDateString())
            ->where(function ($query): void {
                foreach (['demerg', 'de-merg', 'de merg', 'spin-off', 'spin off'] as $term) {
                    $query->orWhere('headline', 'like', "%{$term}%")->orWhere('detail', 'like', "%{$term}%");
                }
            })->latest('event_date')->latest('id')->limit(30)->get();

        return view('trading_engine.demergers', compact('from', 'to', 'today', 'result', 'filings', 'tooLong'));
    }
}
