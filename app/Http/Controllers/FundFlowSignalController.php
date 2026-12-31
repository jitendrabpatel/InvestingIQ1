<?php

namespace App\Http\Controllers;

use App\Http\Concerns\RespondsWithJson;
use App\Models\Stock;
use App\Services\FeatureAccess;
use App\Services\FundFlows\FundFlowSignals;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Fund Flow Tracker: what fund managers actually bought and sold, mined from monthly holdings.
 */
class FundFlowSignalController extends Controller
{
    use RespondsWithJson;

    public const VIEWS = [
        'basket' => 'Fund-house basket',
        'unusual' => 'Unusual activity',
        'reversals' => 'Trend changes',
        'entries' => 'New entries & exits',
        'ipos' => 'Recent IPOs',
        'streaks' => 'Accumulation streaks',
        'breadth' => 'Ownership breadth',
        'sectors' => 'Sector shifts',
        'house-streaks' => 'Fund-house buying streaks',
        'matrix' => 'Stock × fund-house matrix',
    ];

    /**
     * Views in the advanced tier (fund_flow_signals_advanced); the others come with fund_flow_signals.
     */
    public const ADVANCED_VIEWS = ['basket', 'streaks', 'breadth', 'house-streaks', 'matrix', 'ipos'];

    /**
     * How far back a stock may have listed to count as a recent IPO, in months.
     */
    public const IPO_WINDOWS = [3, 4, 5, 6];

    /**
     * Each view's two directions, first one is the default.
     */
    private const SIDES = [
        'basket' => ['buying' => 'Buying', 'selling' => 'Selling'],
        'unusual' => ['buying' => 'Unusual buying', 'selling' => 'Unusual selling'],
        'reversals' => ['buying' => 'Selling → buying', 'selling' => 'Buying → selling'],
        'entries' => ['new' => 'New entries', 'exit' => 'Complete exits'],
        'ipos' => ['buying' => 'Funds buying', 'selling' => 'Funds selling'],
        'streaks' => ['up' => 'Accumulating', 'down' => 'Distributing'],
        'breadth' => ['rising' => 'More holders', 'falling' => 'Fewer holders'],
        'sectors' => ['in' => 'Money flowing in', 'out' => 'Money flowing out'],
        'house-streaks' => ['buying' => 'Continuous buying'],
        'matrix' => ['buying' => 'Most fund-house favorites'],
    ];

    public function index(Request $request, FundFlowSignals $signals): View|RedirectResponse
    {
        $months = $signals->months();
        $amcs = $signals->amcs();
        $categories = $signals->categories();
        $matrixYears = $months->map(fn (array $item): string => substr($item['date'], 0, 4))->unique()->values();
        $maxPeriods = max(1, $months->count());

        $validated = $request->validate([
            'view' => ['nullable', Rule::in(array_keys(self::VIEWS))],
            'amcs' => ['nullable', 'array', 'max:'.FundFlowSignals::MAX_BASKET_HOUSES],
            'amcs.*' => ['string', Rule::in($amcs->all())],
            'category' => ['nullable', 'string', Rule::in(['ALL', ...$categories->all()])],
            'month' => ['nullable', Rule::in($months->pluck('date')->all())],
            'periods' => ['nullable', 'integer', 'min:1', 'max:'.$maxPeriods],
            'side' => ['nullable', 'string'],
            'passive' => ['nullable', 'boolean'],
            'listings' => ['nullable', 'boolean'],
            'ipo_window' => ['nullable', Rule::in(self::IPO_WINDOWS)],
            'min_months' => ['nullable', 'integer', 'min:2', 'max:'.$maxPeriods],
            'matrix_month' => ['nullable', Rule::in($months->pluck('date')->all())],
            'matrix_year' => ['nullable', Rule::in($matrixYears->all())],
            'stock_search' => ['nullable', 'string', 'max:100'],
            'min_lead' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ], [
            'amcs.max' => 'Choose up to '.FundFlowSignals::MAX_BASKET_HOUSES.' fund houses.',
        ]);

        // Advanced views, fund-house baskets, index funds and IPO allotments come with the advanced tier.
        $advanced = app(FeatureAccess::class)->allows('fund_flow_signals_advanced', $request->user());
        $view = $validated['view'] ?? 'unusual';
        if (! $advanced && in_array($view, self::ADVANCED_VIEWS, true)) {
            return redirect()->route('pricing.index', ['required_tier' => app(FeatureAccess::class)->requiredTier('fund_flow_signals_advanced')])
                ->with('error', 'That fund-flow view comes with the '.config('plans.plans.ELITE.name').' plan.');
        }
        if (! $advanced) {
            $validated = array_diff_key($validated, array_flip(['amcs', 'passive', 'listings']));
        }
        $side = array_key_exists($validated['side'] ?? '', self::SIDES[$view]) ? $validated['side'] : array_key_first(self::SIDES[$view]);
        $category = ($validated['category'] ?? 'ALL') === 'ALL' ? null : $validated['category'];
        $selectedAmcs = $view === 'matrix' ? [] : array_values(array_unique($validated['amcs'] ?? []));
        $periods = (int) ($validated['periods'] ?? min(3, $maxPeriods));
        $includePassive = (bool) ($validated['passive'] ?? false);
        $includeListings = (bool) ($validated['listings'] ?? false);
        $ipoWindow = (int) ($validated['ipo_window'] ?? 6);
        $month = $months->firstWhere('date', $validated['month'] ?? null) ?? $months->first();
        $matrixMonth = $months->firstWhere('date', $validated['matrix_month'] ?? null) ?? $months->first();
        if (isset($validated['matrix_year']) && substr($matrixMonth['date'] ?? '', 0, 4) !== $validated['matrix_year']) {
            $matrixMonth = $months->first(fn (array $item): bool => str_starts_with($item['date'], $validated['matrix_year'])) ?? $matrixMonth;
        }
        $stockSearch = trim((string) ($validated['stock_search'] ?? ''));
        $minLead = (int) ($validated['min_lead'] ?? 1);

        $result = match (true) {
            $month === null => ['rows' => []],
            $view === 'reversals' => $signals->reversals($month['value'], $category, $includePassive, $side, $minLead, $stockSearch),
            $view === 'basket' => $signals->basket($selectedAmcs, $category, $periods, $includePassive, $side),
            $view === 'unusual' => $signals->unusual($month['value'], $category, $includePassive, $side, $includeListings),
            $view === 'entries' => $signals->entriesAndExits($month['value'], $category, $includePassive, $side, $includeListings),
            $view === 'ipos' => $signals->recentIpos($ipoWindow, $category, $includePassive, $side),
            $view === 'streaks' => $signals->streaks($category, $includePassive, $side),
            $view === 'sectors' => $signals->sectorShifts($periods, $category, $includePassive, $selectedAmcs, $side),
            $view === 'house-streaks' => $signals->houseBuyingStreaks($category, $includePassive, (int) ($validated['min_months'] ?? 2), $periods),
            $view === 'matrix' => $signals->stockHouseMatrix($includePassive, $matrixMonth['value'] ?? null, $stockSearch),
            default => $signals->breadth($periods, $category, $includePassive, $side, $includeListings),
        };

        return view('mutual_funds.signals', [
            'views' => self::VIEWS,
            'advancedViews' => self::ADVANCED_VIEWS,
            'advanced' => $advanced,
            'view' => $view,
            'sides' => self::SIDES[$view],
            'side' => $side,
            'result' => $result,
            'months' => $months,
            'month' => $month,
            'matrixMonth' => $matrixMonth,
            'matrixYears' => $matrixYears,
            'stockSearch' => $stockSearch,
            'minLead' => $minLead,
            'amcs' => $amcs,
            'categories' => $categories,
            'category' => $category ?? 'ALL',
            'selectedAmcs' => $selectedAmcs,
            'periods' => $periods,
            'maxPeriods' => $maxPeriods,
            'minMonths' => (int) ($validated['min_months'] ?? 2),
            'includePassive' => $includePassive,
            'includeListings' => $includeListings,
            'ipoWindow' => $ipoWindow,
            'ipoWindows' => self::IPO_WINDOWS,
            'suggestedBasket' => $amcs->intersect(['HDFC Mutual Fund', 'PPFAS Mutual Fund', 'ICICI Prudential Mutual Fund', 'Helios Mutual Fund', 'Nippon India Mutual Fund'])->values()->all(),
        ]);
    }

    /**
     * Admin: download the exchange's listing dates again and rebuild the IPO view's data in the background.
     */
    public function refreshIpos(Request $request): RedirectResponse
    {
        $fromHistory = $request->input('from') === 'angel-history';
        if ($fromHistory) {
            abort_unless(config('app.env') === 'production', 403);
        }
        Artisan::queue('ipos:sync');

        if ($fromHistory) {
            return to_route('admin.angel.index')->withFragment('momentum-coverage')
                ->with('success', 'NSE directory refresh queued. Reload in a minute or two to check the eligible count before queuing prices.');
        }

        return redirect()->route('mutual-funds.signals', ['view' => 'ipos'])
            ->with('success', 'The IPO list is being refreshed. Reload this page in a minute or two.');
    }

    /**
     * The schemes behind a count on the page: which funds bought, sold, opened, exited or hold a stock.
     */
    public function schemes(Request $request, FundFlowSignals $signals): JsonResponse
    {
        $months = $signals->months()->pluck('date')->all();
        $validated = $request->validate([
            'stock_key' => ['required', 'string', 'max:255'],
            'from' => ['required', Rule::in($months)],
            'to' => ['required', Rule::in($months)],
            'category' => ['nullable', 'string', 'max:100'],
            'passive' => ['nullable', 'boolean'],
            'amcs' => ['nullable', 'array', 'max:'.FundFlowSignals::MAX_BASKET_HOUSES],
            'amcs.*' => ['string', 'max:150'],
            'exclude_amcs' => ['nullable', 'boolean'],
        ]);
        if ($validated['from'] > $validated['to']) {
            return $this->jsonError('The first month must not be after the last month.');
        }

        $category = ($validated['category'] ?? 'ALL') === 'ALL' ? null : $validated['category'];
        $detail = $signals->schemesFor($validated['stock_key'], $validated['from'], $validated['to'], $category, (bool) ($validated['passive'] ?? false), $validated['amcs'] ?? [], (bool) ($validated['exclude_amcs'] ?? false));
        $stock = $detail['stock_id'] ? Stock::query()->find($detail['stock_id'], ['id', 'symbol', 'sector']) : null;
        $labels = $signals->months()->pluck('label', 'date');

        return $this->jsonSuccess([
            'stock' => ['name' => $detail['stock_name'], 'symbol' => $stock?->symbol, 'sector' => $stock?->sector],
            'period' => [
                // Changes in month X are measured against the month before X.
                'from' => Carbon::parse($validated['from'])->subMonthNoOverflow()->format('M-y'),
                'to' => $labels[$validated['to']] ?? $validated['to'],
            ],
            'schemes' => $detail['schemes'],
        ]);
    }

    /**
     * One stock's holding pattern across the latest months, scheme by scheme (the Recent IPOs dialog).
     */
    public function schemeHistory(Request $request, FundFlowSignals $signals): JsonResponse
    {
        $months = $signals->months()->pluck('date')->all();
        $validated = $request->validate([
            'stock_key' => ['required', 'string', 'max:255'],
            'months' => ['nullable', 'integer', 'min:1', 'max:12'],
            'from' => ['nullable', 'date'],
            'category' => ['nullable', 'string', 'max:100'],
            'passive' => ['nullable', 'boolean'],
        ]);
        $category = ($validated['category'] ?? 'ALL') === 'ALL' ? null : $validated['category'];
        $from = isset($validated['from']) ? Carbon::parse($validated['from'])->startOfMonth()->toDateString() : null;
        $history = $signals->schemeHistory($validated['stock_key'], (int) ($validated['months'] ?? 6), $from, $category, (bool) ($validated['passive'] ?? false));
        $stock = $history['stock_id'] ? Stock::query()->find($history['stock_id'], ['id', 'symbol', 'sector', 'listing_date']) : null;

        return $this->jsonSuccess([
            'stock' => [
                'name' => $history['stock_name'],
                'symbol' => $stock?->symbol,
                'sector' => $stock?->sector,
                'listed' => $stock?->listing_date?->format('d M Y'),
            ],
            'months' => $history['months'],
            'schemes' => $history['schemes'],
        ]);
    }

    /**
     * The stocks behind one sector's flows (opened by clicking a sector on the Sector shifts view).
     */
    public function sectorStocks(Request $request, FundFlowSignals $signals): JsonResponse
    {
        $validated = $request->validate([
            'sector' => ['required', 'string', 'max:100'],
            'periods' => ['nullable', 'integer', 'min:1', 'max:'.max(1, $signals->months()->count())],
            'category' => ['nullable', 'string', 'max:100'],
            'passive' => ['nullable', 'boolean'],
            'amcs' => ['nullable', 'array', 'max:'.FundFlowSignals::MAX_BASKET_HOUSES],
            'amcs.*' => ['string', 'max:150'],
        ]);
        $periods = (int) ($validated['periods'] ?? 3);
        $category = ($validated['category'] ?? 'ALL') === 'ALL' ? null : $validated['category'];
        $window = $signals->months()->take(max(1, $periods));

        return $this->jsonSuccess([
            'sector' => $validated['sector'],
            'period' => [
                'from' => $window->isEmpty() ? '' : Carbon::parse($window->last()['date'])->subMonthNoOverflow()->format('M-y'),
                'to' => $window->first()['label'] ?? '',
            ],
            'stocks' => $signals->sectorStocks($validated['sector'], $periods, $category, (bool) ($validated['passive'] ?? false), $validated['amcs'] ?? []),
        ]);
    }
}
