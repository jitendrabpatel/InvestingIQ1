<?php

namespace App\Http\Controllers;

use App\Models\Daily52wHigh;
use App\Models\DailyVolumeGainer;
use App\Models\Stock;
use App\Services\FeatureAccess;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReEmergenceController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = auth()->user();
        $tab = $request->get('tab', '5'); // '5', '10', '15'

        // Starter tier only includes 5-Session Re-Emergence. 10 & 15 require Pro or above.
        if (! app(FeatureAccess::class)->allows('re_emergence_extended', $user) && in_array($tab, ['10', '15'])) {
            return redirect()->route('pricing.index', ['required_tier' => 'PRO'])
                ->with('error', '⚡ Pro Feature Locked: 10+ and 15+ Session Re-Emergence filters require the PRO tier or higher.');
        }

        return view('re_emergence.index', $this->results($request));
    }

    /** @return array<string, mixed> */
    private function results(Request $request): array
    {
        $tab = $request->get('tab', '5');
        $minGap = (int) $tab;
        $sourceFilter = $request->get('source', 'ALL');
        $selectedDate = $request->get('date', 'LATEST');
        $validated = $request->validate([
            'date' => ['sometimes', in_array($selectedDate, ['ALL', 'LATEST'], true) ? 'string' : 'date_format:Y-m-d'],
            'search' => ['nullable', 'string', 'max:100'],
            'source' => ['sometimes', 'in:ALL,VG,52WH'],
            'tab' => ['sometimes', 'in:5,10,15'],
            'market_category' => ['nullable', Rule::in(array_keys(Stock::MARKET_CATEGORIES))],
        ]);
        $search = $validated['search'] ?? '';
        $marketCategory = $validated['market_category'] ?? Stock::DEFAULT_MARKET_CATEGORY;

        $allDates = Daily52wHigh::query()->select('trade_date')
            ->union(DailyVolumeGainer::query()->select('trade_date'))
            ->orderBy('trade_date')->toBase()->pluck('trade_date')
            ->map(static fn (string $date): string => substr($date, 0, 10))
            ->unique()->values()->all();
        $dateIndexMap = array_flip($allDates);

        $latestDate = count($allDates) > 0 ? end($allDates) : null;
        $activeDate = $selectedDate === 'LATEST' ? $latestDate : $selectedDate;

        $emergences52w = $sourceFilter === 'VG' ? [] : $this->compute52wReEmergences(5, $dateIndexMap, $activeDate);
        $emergencesVg = $sourceFilter === '52WH' ? [] : $this->computeVgReEmergences(5, $dateIndexMap, $activeDate);
        $emergences52w = $this->filterMarketCategory($emergences52w, $marketCategory);
        $emergencesVg = $this->filterMarketCategory($emergencesVg, $marketCategory);

        $matches = $this->matchingEmergences([...$emergences52w, ...$emergencesVg], $search);
        $tabCounts = [];
        foreach ([5, 10, 15] as $gap) {
            $tabCounts[$gap] = count(array_filter($matches, static fn (array $row): bool => $row['gap_sessions'] >= $gap));
        }
        $allEmergences = array_values(array_filter($matches, static fn (array $row): bool => $row['gap_sessions'] >= $minGap));

        // Sort by gap_sessions desc, then p_change desc
        usort($allEmergences, static function (array $a, array $b): int {
            if ($a['gap_sessions'] !== $b['gap_sessions']) {
                return $b['gap_sessions'] <=> $a['gap_sessions'];
            }

            return $b['p_change'] <=> $a['p_change'];
        });

        // Stats for current tab
        $count52w = count(array_filter($allEmergences, fn ($i) => $i['source'] === '52WH'));
        $countVg = count(array_filter($allEmergences, fn ($i) => $i['source'] === 'VG'));
        $maxGap = count($allEmergences) > 0 ? max(array_column($allEmergences, 'gap_sessions')) : 0;
        $marketCategories = Stock::MARKET_CATEGORIES;

        return compact(
            'tab',
            'minGap',
            'sourceFilter',
            'marketCategory',
            'marketCategories',
            'selectedDate',
            'activeDate',
            'latestDate',
            'allDates',
            'allEmergences',
            'tabCounts',
            'count52w',
            'countVg',
            'maxGap',
            'search'
        );
    }

    /**
     * Export re-emergence list to CSV.
     */
    public function exportCsv(Request $request): StreamedResponse|RedirectResponse
    {
        $user = auth()->user();
        if (! app(FeatureAccess::class)->allows('re_emergence_extended', $user)) {
            return redirect()->route('pricing.index', ['required_tier' => 'PRO'])
                ->with('error', '⚡ Pro Feature Locked: Re-Emergence CSV export requires the PRO tier or higher.');
        }

        ['minGap' => $minGap, 'allEmergences' => $list] = $this->results($request);
        $filename = "InvestingIQ_ReEmergence_GT{$minGap}Sessions_".now()->format('Y-m-d').'.csv';

        return new StreamedResponse(function () use ($list): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Symbol',
                'Company Name',
                'Market Category',
                'Sector',
                'List Source',
                'Re-Entry Date',
                'Previous Appearance Date',
                'Gap (Trading Sessions)',
                'Gap Estimated',
                'Last Traded Price (INR)',
                'Day Change (%)',
                'Metric Details',
            ], escape: '');

            foreach ($list as $row) {
                fputcsv($handle, [
                    $row['symbol'],
                    $row['company_name'],
                    $row['market_category'],
                    $row['sector'],
                    $row['source'],
                    $row['re_entry_date'],
                    $row['prev_date'],
                    $row['gap_sessions'],
                    ($row['estimated'] ?? false) ? 'Yes' : 'No',
                    $row['ltp'],
                    $row['p_change'],
                    $row['metric_detail'],
                ], escape: '');
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Compute 52-Week High re-emergences.
     */
    private function compute52wReEmergences(int $minGap, array $dateIndexMap, ?string $activeDate): array
    {
        $records = $this->sessionRecords(Daily52wHigh::query(), $activeDate)->get()->groupBy('stock_id');

        $results = [];

        foreach ($records as $stockId => $stockRecords) {
            $previous = $stockRecords->first()->previous_session;
            $prevDate = $previous ? substr($previous, 0, 10) : null;
            $prevIdx = $dateIndexMap[$prevDate] ?? null;

            foreach ($stockRecords as $r) {
                if (! $r->stock) {
                    continue;
                }

                $curDate = $r->trade_date->format('Y-m-d');
                $curIdx = $dateIndexMap[$curDate] ?? null;

                if ($prevIdx !== null && $curIdx !== null) {
                    $gap = $curIdx - $prevIdx - 1;

                    if ($gap >= $minGap) {
                        $results[] = [
                            'symbol' => $r->stock->symbol,
                            'company_name' => $r->stock->company_name,
                            'market_category' => $r->stock->marketCategoryLabel(),
                            'market_category_key' => $r->stock->marketCategoryKey(),
                            'index_names' => $r->stock->marketIndices->pluck('name')->all(),
                            'sector' => $r->stock->sector,
                            'source' => '52WH',
                            're_entry_date' => $curDate,
                            'formatted_date' => Carbon::parse($curDate)->format('d-M-Y'),
                            'prev_date' => $prevDate,
                            'formatted_prev_date' => Carbon::parse($prevDate)->format('d-M-Y'),
                            'gap_sessions' => $gap,
                            'ltp' => (float) $r->ltp,
                            'p_change' => (float) $r->p_change,
                            'metric_detail' => ($r->consecutive_days > 1 ? "{$r->consecutive_days}d Streak" : 'Fresh Breakout'),
                            'is_new' => (bool) $r->is_new,
                        ];
                    }
                } elseif ($prevIdx === null && ! empty($r->prev_52w_date)) {
                    // Check historical prev_52w_date before dataset inception
                    $prev52Date = Carbon::parse($r->prev_52w_date);
                    $curDateObj = Carbon::parse($curDate);

                    if ($prev52Date->lt($curDateObj)) {
                        $estSessions = max(0, $prev52Date->diffInWeekdays($curDateObj) - 1);

                        if ($estSessions >= $minGap) {
                            $results[] = [
                                'symbol' => $r->stock->symbol,
                                'company_name' => $r->stock->company_name,
                                'market_category' => $r->stock->marketCategoryLabel(),
                                'market_category_key' => $r->stock->marketCategoryKey(),
                                'index_names' => $r->stock->marketIndices->pluck('name')->all(),
                                'sector' => $r->stock->sector,
                                'source' => '52WH',
                                're_entry_date' => $curDate,
                                'formatted_date' => $curDateObj->format('d-M-Y'),
                                'prev_date' => $prev52Date->format('Y-m-d'),
                                'formatted_prev_date' => $prev52Date->format('d-M-Y'),
                                'gap_sessions' => $estSessions,
                                'ltp' => (float) $r->ltp,
                                'p_change' => (float) $r->p_change,
                                'estimated' => true,
                                'metric_detail' => 'Estimated from weekdays',
                                'is_new' => true,
                            ];
                        }
                    }
                }

                $prevDate = $curDate;
                $prevIdx = $curIdx;
            }
        }

        return $results;
    }

    /**
     * Compute Volume Gainer re-emergences.
     */
    private function computeVgReEmergences(int $minGap, array $dateIndexMap, ?string $activeDate): array
    {
        $records = $this->sessionRecords(DailyVolumeGainer::query(), $activeDate)->get()->groupBy('stock_id');

        $results = [];

        foreach ($records as $stockId => $stockRecords) {
            $previous = $stockRecords->first()->previous_session;
            $prevDate = $previous ? substr($previous, 0, 10) : null;
            $prevIdx = $dateIndexMap[$prevDate] ?? null;

            foreach ($stockRecords as $r) {
                if (! $r->stock) {
                    continue;
                }

                $curDate = $r->trade_date->format('Y-m-d');
                $curIdx = $dateIndexMap[$curDate] ?? null;

                if ($prevIdx !== null && $curIdx !== null) {
                    $gap = $curIdx - $prevIdx - 1;

                    if ($gap >= $minGap) {
                        $mult = $r->peakVolumeMultiple();

                        $results[] = [
                            'symbol' => $r->stock->symbol,
                            'company_name' => $r->stock->company_name,
                            'market_category' => $r->stock->marketCategoryLabel(),
                            'market_category_key' => $r->stock->marketCategoryKey(),
                            'index_names' => $r->stock->marketIndices->pluck('name')->all(),
                            'sector' => $r->stock->sector,
                            'source' => 'VG',
                            're_entry_date' => $curDate,
                            'formatted_date' => Carbon::parse($curDate)->format('d-M-Y'),
                            'prev_date' => $prevDate,
                            'formatted_prev_date' => Carbon::parse($prevDate)->format('d-M-Y'),
                            'gap_sessions' => $gap,
                            'ltp' => (float) $r->ltp,
                            'p_change' => (float) $r->p_change,
                            'metric_detail' => $mult === null ? 'Volume multiple unavailable' : "{$mult}x Volume Surge",
                            'multiplier' => $mult,
                        ];
                    }
                }

                $prevDate = $curDate;
                $prevIdx = $curIdx;
            }
        }

        return $results;
    }

    private function sessionRecords(Builder $query, ?string $date): Builder
    {
        $query->with('stock.marketIndices')->orderBy('trade_date');
        if ($date === 'ALL' || $date === null) {
            return $query;
        }

        $table = $query->getModel()->getTable();

        return $query->where('trade_date', '>=', $date)
            ->where('trade_date', '<', Carbon::parse($date)->addDay()->toDateString())
            ->addSelect(['previous_session' => $query->getModel()->newQuery()
                ->from($table.' as prior')
                ->select('prior.trade_date')
                ->whereColumn('prior.stock_id', $table.'.stock_id')
                ->where('prior.trade_date', '<', $date)
                ->orderByDesc('prior.trade_date')->limit(1)]);
    }

    private function matchingEmergences(array $rows, string $search): array
    {
        if ($search === '') {
            return $rows;
        }

        return array_filter($rows, static fn (array $row): bool => stripos($row['symbol'], $search) !== false
            || stripos((string) $row['company_name'], $search) !== false
            || stripos((string) $row['sector'], $search) !== false);
    }

    /**
     * @param  list<array<string, mixed>>  $emergences
     * @return list<array<string, mixed>>
     */
    private function filterMarketCategory(array $emergences, string $marketCategory): array
    {
        if ($marketCategory === 'ALL') {
            return $emergences;
        }

        return array_values(array_filter(
            $emergences,
            static fn (array $emergence): bool => $emergence['market_category_key'] === $marketCategory
        ));
    }
}
