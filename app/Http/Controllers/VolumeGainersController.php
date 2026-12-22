<?php

namespace App\Http\Controllers;

use App\Models\DailyVolumeGainer;
use App\Models\Stock;
use App\Services\TradingCalendarService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VolumeGainersController extends Controller
{
    /**
     * Display the Volume Gainers Hub.
     */
    public function index(Request $request, TradingCalendarService $calendar): View
    {
        $sectors = Stock::query()
            ->whereNotNull('sector')
            ->where('sector', '!=', '')
            ->distinct()
            ->orderBy('sector')
            ->pluck('sector');
        $filters = $request->validate([
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'sort' => ['nullable', 'string', 'max:50'],
            'min_multiplier' => ['nullable', 'numeric', 'min:0'],
            'min_turnover' => ['nullable', 'numeric', 'min:0'],
            'confidence' => ['nullable', 'in:ALL,★,★★,★★★'],
            'category' => ['sometimes', 'string', 'in:'.implode(',', array_keys(Stock::MARKET_CATEGORIES))],
            'sector' => ['sometimes', 'nullable', 'string', Rule::in($sectors->all())],
            'market_cap_min' => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'market_cap_max' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ]);
        $sector = $filters['sector'] ?? null;
        $marketCapMin = isset($filters['market_cap_min']) ? (float) $filters['market_cap_min'] : null;
        $marketCapMax = isset($filters['market_cap_max']) ? (float) $filters['market_cap_max'] : null;
        if ($marketCapMin !== null && $marketCapMax !== null && $marketCapMin > $marketCapMax) {
            throw ValidationException::withMessages([
                'market_cap_max' => 'Maximum market cap must be greater than or equal to the minimum.',
            ]);
        }

        $latestTradingDay = $calendar->getLatestTradingDay();
        $availableDates = DailyVolumeGainer::query()
            ->distinct()
            ->orderByDesc('trade_date')
            ->pluck('trade_date')
            ->map(fn ($date): string => substr((string) $date, 0, 10))
            ->unique()
            ->filter(fn (string $date): bool => $date <= $latestTradingDay && $calendar->isTradingDay($date))
            ->values()
            ->all();

        $requestedDate = $filters['date'] ?? null;
        $fallbackDates = $requestedDate === null
            ? $availableDates
            : array_values(array_filter($availableDates, fn (string $date): bool => $date <= $requestedDate));
        $selectedDate = in_array($requestedDate, $availableDates, true)
            ? $requestedDate
            : ($fallbackDates[0] ?? $availableDates[0] ?? $latestTradingDay);
        $dateUntil = Carbon::parse($selectedDate)->addDay()->toDateString();
        $forTradeDate = static fn (Builder $query): Builder => $query
            ->where('trade_date', '>=', $selectedDate)
            ->where('trade_date', '<', $dateUntil);
        $dateWasAdjusted = $requestedDate !== null && $requestedDate !== $selectedDate;
        $category = $filters['category'] ?? Stock::DEFAULT_MARKET_CATEGORY;
        $applyStockFilters = static function (Builder $query) use (
            $category,
            $sector,
            $marketCapMin,
            $marketCapMax
        ): Builder {
            return $query->whereHas('stock', static function (Builder $stockQuery) use (
                $category,
                $sector,
                $marketCapMin,
                $marketCapMax
            ): void {
                $stockQuery->marketCategory($category);
                if ($sector !== null) {
                    $stockQuery->where('sector', $sector);
                }
                if ($marketCapMin !== null) {
                    $stockQuery->where('market_cap_cr', '>=', $marketCapMin);
                }
                if ($marketCapMax !== null) {
                    $stockQuery->where('market_cap_cr', '<=', $marketCapMax);
                }
            });
        };

        $query = $applyStockFilters(
            $forTradeDate(DailyVolumeGainer::with('stock.marketIndices'))
        );

        $search = $filters['search'] ?? '';
        if ($search !== '') {
            $query->whereHas('stock', function (Builder $query) use ($search): void {
                $query->where('symbol', 'LIKE', "%{$search}%")
                    ->orWhere('company_name', 'LIKE', "%{$search}%");
            });
        }

        if ($conf = $request->get('confidence')) {
            if ($conf !== 'ALL') {
                $query->where('confidence', $conf);
            }
        }

        if ($minMult = (float) $request->get('min_multiplier', 0)) {
            $query->where('week1_change', '>=', $minMult);
        }

        if ($minTurnover = (float) $request->get('min_turnover', 0)) {
            $query->where('turnover_lakhs', '>=', $minTurnover);
        }

        $sort = $request->get('sort', 'spurt_desc');
        match ($sort) {
            'spurt_desc' => $query->orderBy('week1_change', 'desc'),
            'spurt2_desc' => $query->orderBy('week2_change', 'desc'),
            'turnover_desc' => $query->orderBy('turnover_lakhs', 'desc'),
            'pchange_desc' => $query->orderBy('p_change', 'desc'),
            'volume_desc' => $query->orderBy('volume', 'desc'),
            default => $query->orderBy('week1_change', 'desc'),
        };

        $gainers = $query->orderBy('stock_id')->paginate(40)->withQueryString();

        $stats = $applyStockFilters($forTradeDate(DailyVolumeGainer::query()))->toBase()
            ->selectRaw('COUNT(*) AS total, SUM(turnover_lakhs) AS turnover')
            ->selectRaw('COUNT(CASE WHEN confidence = ? THEN 1 END) AS persistent', ['★★★'])
            ->selectRaw('COUNT(CASE WHEN confidence = ? THEN 1 END) AS repeating', ['★★'])->first();
        $totalGainers = (int) $stats->total;
        $persistentCount = (int) $stats->persistent;
        $repeatingCount = (int) $stats->repeating;
        $totalTurnoverLakhs = (float) $stats->turnover;
        $topGainer = $applyStockFilters(
            $forTradeDate(DailyVolumeGainer::with('stock.marketIndices'))
        )->orderByDesc('week1_change')->first();
        $categories = Stock::MARKET_CATEGORIES;

        return view('volume_gainers.index', compact(
            'availableDates',
            'selectedDate',
            'dateWasAdjusted',
            'category',
            'categories',
            'sectors',
            'sector',
            'marketCapMin',
            'marketCapMax',
            'gainers',
            'totalGainers',
            'persistentCount',
            'repeatingCount',
            'topGainer',
            'totalTurnoverLakhs'
        ));
    }
}
