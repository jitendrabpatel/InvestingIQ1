<?php

namespace App\Http\Controllers;

use App\Models\PatternMatch;
use App\Models\Stock;
use App\Models\TradeSetup;
use App\Services\ArchiveMarketDataService;
use App\Services\Compliance;
use App\Services\HighPullbackScanner;
use App\Services\Insights\MarketBreadth;
use App\Services\Insights\MarketRiskScanner;
use App\Services\Insights\PortfolioRiskReport;
use App\Services\StockSessionCalendar;
use App\Services\TimeframeBreakoutScanner;
use App\Services\TradeCandidateAnalyzer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TradingEngineController extends Controller
{
    /** @var array<string, string> */
    public const CANDIDATE_SORTS = [
        'priority' => 'New highs on heavy volume first',
        'score' => 'Best setup first',
        'risk' => 'Tightest stop first',
        'volume' => 'Heaviest volume first',
        'change' => 'Biggest daily gain first',
        'streak' => 'Longest streak first',
    ];

    /**
     * Trade candidates from a session's 52-week-high and volume-gainer signals, each with a technical
     * trade plan and an explained setup score; past sessions also show how each one turned out.
     */
    public function candidates(Request $request, ArchiveMarketDataService $marketData, TradeCandidateAnalyzer $analyzer, Compliance $compliance): View
    {
        $user = $request->user();
        $signalDates = $marketData->signalDates(20);
        // Without SEBI registration, trade plans are shown to users only as education examples on old data.
        $canShowPlans = $compliance->mayShowRecommendations($user);
        $educationDates = $canShowPlans
            ? []
            : $marketData->signalDatesOnOrBefore(now()->subDays((int) config('compliance.education_data_age_days', 90))->toDateString(), 20);
        $validated = $request->validate([
            'date' => ['nullable', Rule::in([...$signalDates, ...$educationDates])],
            'market_category' => ['nullable', Rule::in(array_keys(Stock::MARKET_CATEGORIES))],
            'setup_type' => ['nullable', Rule::in(['ALL', '52WH', 'VG', 'BOTH'])],
            'grade' => ['nullable', Rule::in(['ALL', 'A', 'AB'])],
            'max_risk' => ['nullable', 'numeric', 'min:1', 'max:25'],
            'min_turnover' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'hide_extended' => ['nullable', 'boolean'],
            'sort' => ['nullable', Rule::in(array_keys(self::CANDIDATE_SORTS))],
            'search' => ['nullable', 'string', 'max:50'],
        ]);
        $archiveDate = $validated['date'] ?? ($signalDates[0] ?? null);
        $isLatest = $archiveDate === ($signalDates[0] ?? null);
        $isEducation = $archiveDate !== null && ! $canShowPlans && $compliance->isEducationDate($archiveDate);
        $showPlans = $canShowPlans || $isEducation;
        $marketCategory = $validated['market_category'] ?? Stock::DEFAULT_MARKET_CATEGORY;

        $allCandidates = $marketData->candidatesFor($archiveDate);
        if ($marketCategory !== 'ALL') {
            $allCandidates = $allCandidates->filter(
                static fn (object $candidate): bool => $candidate->stock->marketCategoryKey() === $marketCategory
            );
        }
        $allCandidates = $archiveDate === null ? $allCandidates : $analyzer->analyse($allCandidates->values(), $archiveDate, $showPlans && ! $isLatest);

        $totalCandidates = $allCandidates->count();
        $highCount = $allCandidates->whereIn('source_type', ['52WH', 'BOTH'])->count();
        $volumeCount = $allCandidates->whereIn('source_type', ['VG', 'BOTH'])->count();
        $confluenceCount = $allCandidates->where('source_type', 'BOTH')->count();
        $gradeCounts = $allCandidates->countBy('grade');
        $withTrend = $allCandidates->whereNotNull('sma50');
        $aboveTrendCount = $withTrend->filter(fn (object $candidate): bool => $candidate->entry_price > $candidate->sma50)->count();
        $outcomes = $isLatest || ! $showPlans ? null : $this->outcomeSummary($allCandidates);
        if ($isLatest && $archiveDate !== null && $compliance->isRegistered()) {
            $this->logTradePlans($compliance, $allCandidates, $archiveDate);
        }

        if ($search = mb_strtolower(trim($validated['search'] ?? ''))) {
            $allCandidates = $allCandidates->filter(fn (object $candidate): bool => str_contains(mb_strtolower($candidate->stock->symbol), $search)
                || str_contains(mb_strtolower((string) $candidate->stock->company_name), $search));
        }
        $setupType = $validated['setup_type'] ?? 'ALL';
        if ($setupType !== 'ALL') {
            $allCandidates = $allCandidates->whereIn('source_type', [$setupType, 'BOTH']);
        }
        $grade = $showPlans ? ($validated['grade'] ?? 'ALL') : 'ALL';
        if ($grade !== 'ALL') {
            $allCandidates = $allCandidates->filter(fn (object $candidate): bool => str_contains($grade, $candidate->grade));
        }
        if ($showPlans && isset($validated['max_risk'])) {
            $allCandidates = $allCandidates->where('risk_pct', '<=', (float) $validated['max_risk']);
        }
        if (isset($validated['min_turnover'])) {
            $allCandidates = $allCandidates->filter(fn (object $candidate): bool => ($candidate->turnover_cr ?? 0) >= (float) $validated['min_turnover']);
        }
        if ($request->boolean('hide_extended')) {
            $allCandidates = $allCandidates->reject(fn (object $candidate): bool => in_array('Extended', $candidate->flags, true));
        }

        $sorts = $showPlans ? self::CANDIDATE_SORTS : array_diff_key(self::CANDIDATE_SORTS, array_flip(['score', 'risk']));
        $sort = array_key_exists($validated['sort'] ?? '', $sorts) ? $validated['sort'] : ($showPlans ? 'score' : 'priority');
        $allCandidates = match ($sort) {
            'risk' => $allCandidates->sortBy('risk_pct'),
            'volume' => $allCandidates->sortByDesc(fn (object $candidate): float => (float) ($candidate->volume_ratio ?? $candidate->week1_change)),
            'change' => $allCandidates->sortByDesc('daily_change_pct'),
            'streak' => $allCandidates->sortByDesc('consecutive_days'),
            'priority' => $allCandidates->sortByDesc('priority'),
            default => $allCandidates->sortByDesc(fn (object $candidate): float => $candidate->score * 1000 + $candidate->priority / 1000),
        };
        $allCandidates = $allCandidates->values();

        $perPage = 30;
        $page = LengthAwarePaginator::resolveCurrentPage();
        $candidates = new LengthAwarePaginator(
            $allCandidates->forPage($page, $perPage)->values(),
            $allCandidates->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('trading_engine.candidates', [
            'candidates' => $candidates,
            'totalCandidates' => $totalCandidates,
            'highCount' => $highCount,
            'volumeCount' => $volumeCount,
            'confluenceCount' => $confluenceCount,
            'gradeCounts' => $gradeCounts,
            'aboveTrendCount' => $aboveTrendCount,
            'withTrendCount' => $withTrend->count(),
            'outcomes' => $outcomes,
            'archiveDate' => $archiveDate,
            'isLatest' => $isLatest,
            'signalDates' => $signalDates,
            'educationDates' => $educationDates,
            'isEducation' => $isEducation,
            'showPlans' => $showPlans,
            'isInternalView' => $compliance->isInternalView($user),
            'isRegistered' => $compliance->isRegistered(),
            'heldSymbols' => $compliance->heldSymbols(),
            'marketCategory' => $marketCategory,
            'marketCategories' => Stock::MARKET_CATEGORIES,
            'filters' => [
                'setup_type' => $setupType,
                'grade' => $grade,
                'max_risk' => $validated['max_risk'] ?? null,
                'min_turnover' => $validated['min_turnover'] ?? null,
                'hide_extended' => $request->boolean('hide_extended'),
                'sort' => $sort,
                'search' => $validated['search'] ?? '',
            ],
            'sorts' => $sorts,
        ]);
    }

    public function breakouts(Request $request, TimeframeBreakoutScanner $scanner): View
    {
        $input = $request->validate([
            'scan' => ['sometimes', 'in:1'],
            'frame' => ['sometimes', Rule::in(array_keys(TimeframeBreakoutScanner::WINDOWS))],
            'market_category' => ['sometimes', Rule::in(array_keys(TimeframeBreakoutScanner::BOARDS))],
            'search' => ['nullable', 'string', 'max:50'],
        ]);
        $board = $input['market_category'] ?? Stock::DEFAULT_MARKET_CATEGORY;
        $frame = $input['frame'] ?? 'day';
        $search = $input['search'] ?? '';
        $scan = isset($input['scan']) ? $scanner->scan($board, $frame, $search) : null;
        $results = null;
        if ($scan !== null) {
            $page = LengthAwarePaginator::resolveCurrentPage();
            $results = new LengthAwarePaginator($scan['rows']->forPage($page, 30)->values(), $scan['rows']->count(), 30, $page,
                ['path' => $request->url(), 'query' => $request->query()]);
        }

        return view('trading_engine.breakouts', [
            'windows' => TimeframeBreakoutScanner::WINDOWS,
            'boards' => TimeframeBreakoutScanner::BOARDS,
            'board' => $board, 'frame' => $frame, 'search' => $search,
            'scan' => $scan, 'results' => $results,
        ]);
    }

    public function pullbacks(Request $request, HighPullbackScanner $scanner, StockSessionCalendar $calendar): View
    {
        $closeDates = $calendar->closeDates();
        $today = now('Asia/Kolkata')->toDateString();
        $asOfDates = array_unique([$today, ...$closeDates]);
        $validated = $request->validate([
            'as_of' => ['nullable', Rule::in($asOfDates)],
            'mode' => ['sometimes', 'in:latest,after,lowest'],
            'period' => ['sometimes', Rule::in(array_keys(HighPullbackScanner::PERIODS))],
            'days' => ['exclude_unless:period,custom', 'required', 'integer', 'between:1,364'],
            'min_drop' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'max_drop' => ['sometimes', 'required', 'numeric', 'decimal:0,2', 'between:0,100'],
            'market_category' => ['sometimes', Rule::in(array_keys(Stock::MARKET_CATEGORIES))],
            'search' => ['nullable', 'string', 'max:50'],
            'sort' => ['sometimes', Rule::in(array_keys(HighPullbackScanner::SORTS))],
        ]);
        $filters = [
            'mode' => $validated['mode'] ?? 'latest',
            'period' => $validated['period'] ?? 'month',
            'days' => (int) ($validated['days'] ?? 7),
            'min_drop' => (float) ($validated['min_drop'] ?? 0),
            'max_drop' => (float) ($validated['max_drop'] ?? 100),
            'market_category' => $validated['market_category'] ?? Stock::DEFAULT_MARKET_CATEGORY,
            'search' => $validated['search'] ?? '',
            'sort' => $validated['sort'] ?? 'drop',
        ];
        if ($filters['min_drop'] > $filters['max_drop']) {
            throw ValidationException::withMessages(['max_drop' => 'Maximum drop must be at least the minimum drop.']);
        }

        $asOf = $validated['as_of'] ?? $today;
        $scanDate = $asOf === $today ? ($closeDates[0] ?? null) : $asOf;
        $scan = $scanDate === null ? ['rows' => collect(), 'missing' => 0, 'from' => null, 'gaps' => []] : $scanner->scan($scanDate, $filters, $closeDates);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $results = new LengthAwarePaginator($scan['rows']->forPage($page, 30)->values(), $scan['rows']->count(), 30, $page,
            ['path' => $request->url(), 'query' => $request->query()]);

        return view('trading_engine.pullbacks', [
            'results' => $results,
            'asOf' => $asOf,
            'today' => $today,
            'asOfDates' => $asOfDates,
            'scanDate' => $scanDate,
            'gaps' => $scan['gaps'],
            'from' => $scan['from'],
            'missing' => $scan['missing'],
            'filters' => $filters,
            'periods' => HighPullbackScanner::PERIODS,
            'sorts' => HighPullbackScanner::SORTS,
            'marketCategories' => Stock::MARKET_CATEGORIES,
        ]);
    }

    /**
     * Registered mode: keep a permanent record of every trade plan published for the latest session.
     *
     * @param  Collection<int, object>  $candidates
     */
    private function logTradePlans(Compliance $compliance, Collection $candidates, string $date): void
    {
        // Once per session and candidate count, not on every page view.
        if (! Cache::add('compliance.logged-plans.'.$date.'.'.$candidates->count(), true, now()->addDay())) {
            return;
        }

        foreach ($candidates as $candidate) {
            $compliance->logRecommendation('trade_plan', (int) $candidate->stock->id, $date, [
                'symbol' => $candidate->stock->symbol,
                'signal' => $candidate->source_label,
                'entry' => $candidate->entry_price,
                'stop' => $candidate->stop_loss,
                'stop_method' => $candidate->stop_method,
                'target_1r' => $candidate->target_1r,
                'target_2r' => $candidate->target_2r,
                'grade' => $candidate->grade,
                'score' => $candidate->score,
            ]);
        }
    }

    /**
     * How a past session's candidates turned out, overall and for the A grades.
     *
     * @param  Collection<int, object>  $candidates
     * @return array<string, array{count: int, target: int, stopped: int, open: int, average_return: float|null}>
     */
    private function outcomeSummary(Collection $candidates): array
    {
        $summarise = function (Collection $group): array {
            $withOutcome = $group->filter(fn (object $candidate): bool => $candidate->outcome !== null);

            return [
                'count' => $withOutcome->count(),
                'target' => $withOutcome->where('outcome.status', 'target')->count(),
                'stopped' => $withOutcome->where('outcome.status', 'stopped')->count(),
                'open' => $withOutcome->whereIn('outcome.status', ['open', 'partial'])->count(),
                'average_return' => $withOutcome->isEmpty() ? null : round($withOutcome->avg('outcome.return_pct'), 1),
            ];
        };

        return ['all' => $summarise($candidates), 'A' => $summarise($candidates->where('grade', 'A'))];
    }

    /**
     * Risk Flags: stocks that fail a screening rule, with the reason (shown as data, not as sell calls).
     */
    public function avoidList(
        Request $request,
        Compliance $compliance,
        MarketRiskScanner $scanner,
        MarketBreadth $breadth,
        PortfolioRiskReport $portfolios,
        ?int $selection = null,
    ): View {
        $validated = $this->riskFilters($request);
        $portfolioRisk = $selection === null ? null : $portfolios->forPortfolio($request->user(), $selection);
        $portfolioChoices = $portfolios->choices($request->user());
        $marketCategory = $validated['market_category'] ?? ($portfolioRisk ? 'ALL' : Stock::DEFAULT_MARKET_CATEGORY);
        $query = TradeSetup::with('stock.marketIndices')
            ->where('status', 'REJECTED');

        if ($portfolioRisk) {
            $query->whereIn('stock_id', $portfolioRisk['ids']);
        }

        if ($marketCategory !== 'ALL') {
            $query->whereHas('stock', fn ($stockQuery) => $stockQuery->marketCategory($marketCategory));
        }

        if ($search = trim($validated['search'] ?? '')) {
            $query->whereHas('stock', function ($q) use ($search) {
                $q->where('symbol', 'LIKE', "%{$search}%")
                    ->orWhere('company_name', 'LIKE', "%{$search}%");
            });
        }

        if ($reason = $validated['reason'] ?? null) {
            if ($reason !== 'ALL') {
                $query->where('rejection_reason', 'LIKE', "%{$reason}%");
            }
        }

        $rejected = $query->orderByDesc('trade_date')->orderByDesc('id')->paginate(40)->withQueryString();
        $totalRejected = $rejected->total();
        $showPlans = $compliance->mayShowRecommendations($request->user());
        $marketCategories = Stock::MARKET_CATEGORIES;

        $marketNews = $scanner->report();
        $marketBreadth = $breadth->latest();

        return view('trading_engine.avoid', compact('portfolioRisk', 'portfolioChoices', 'marketNews', 'marketBreadth', 'rejected', 'totalRejected', 'marketCategory', 'marketCategories', 'showPlans'));
    }

    public function scanMarketNews(Request $request, MarketRiskScanner $scanner): RedirectResponse
    {
        $filters = $this->riskFilters($request);
        $ran = $scanner->refresh();

        return redirect()->route('trading-engine.avoid', $filters)
            ->with('news_reused', ! $ran);
    }

    /** @return array{search?: ?string, reason?: ?string, market_category?: ?string} */
    private function riskFilters(Request $request): array
    {
        return $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'reason' => ['nullable', 'string', 'max:100'],
            'market_category' => ['nullable', Rule::in(array_keys(Stock::MARKET_CATEGORIES))],
        ]);
    }

    /**
     * Display Technical Pattern Matches across all 23 patterns.
     */
    public function patterns(Request $request): View
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'pattern' => ['nullable', 'string', 'max:150'],
            'confidence' => ['nullable', 'numeric', 'between:0,100'],
            'market_category' => ['nullable', Rule::in(array_keys(Stock::MARKET_CATEGORIES))],
        ]);
        $marketCategory = $validated['market_category'] ?? Stock::DEFAULT_MARKET_CATEGORY;
        $availablePatterns = PatternMatch::distinct()
            ->orderBy('pattern_name', 'asc')
            ->pluck('pattern_name')
            ->toArray();

        $query = PatternMatch::with('stock.marketIndices');

        if ($marketCategory !== 'ALL') {
            $query->whereHas('stock', fn ($stockQuery) => $stockQuery->marketCategory($marketCategory));
        }

        if ($search = trim($request->get('search', ''))) {
            $query->whereHas('stock', function ($q) use ($search) {
                $q->where('symbol', 'LIKE', "%{$search}%");
            });
        }

        if ($pattern = $request->get('pattern')) {
            if ($pattern !== 'ALL') {
                $query->where('pattern_name', $pattern);
            }
        }

        if (isset($validated['confidence'])) {
            $query->where('confidence', '>=', $validated['confidence']);
        }

        $patterns = $query->orderBy('trade_date', 'desc')
            ->orderBy('confidence', 'desc')
            ->orderByDesc('id')
            ->paginate(40)
            ->withQueryString();
        $totalPatterns = $patterns->total();

        $marketCategories = Stock::MARKET_CATEGORIES;

        return view('trading_engine.patterns', compact(
            'patterns',
            'availablePatterns',
            'totalPatterns',
            'marketCategory',
            'marketCategories'
        ));
    }
}
