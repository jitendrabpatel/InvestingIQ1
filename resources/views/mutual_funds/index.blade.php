@extends('layouts.app')

@section('title', 'Mutual Fund Trends - InvestingIQ')

@section('content')
<div class="space-y-3">
    <div class="flex flex-wrap items-center gap-2">
    <div data-research-fold="How to read holding changes" class="w-full space-y-3">
    <div class="glass-panel p-6 rounded-3xl bg-gradient-to-r from-emerald-50/80 via-white to-white dark:from-emerald-950/30 dark:via-slate-900 dark:to-slate-900 border border-emerald-200 dark:border-emerald-500/30">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div>
                <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-emerald-500/10 border border-emerald-500/20 text-emerald-700 dark:text-emerald-400 text-xs font-bold uppercase tracking-wider mb-2">
                    <span>📈</span> Mutual Fund Activity
                </div>
                <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">Scheme Buying &amp; Selling Trends</h1>
                <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">
                    Compare month-to-month portfolio weight changes across mutual-fund schemes. Positive values indicate increased holdings; negative values indicate reduced holdings.
                </p>
            </div>
            @if($months->isNotEmpty())
                <div class="flex shrink-0 flex-col gap-2">
                <div class="px-4 py-3 rounded-2xl bg-white/80 dark:bg-slate-900/70 border border-slate-200 dark:border-slate-700">
                    <div class="text-[11px] uppercase font-bold tracking-wider text-slate-500 dark:text-slate-400">Latest holdings</div>
                    <div class="mt-1 text-lg font-extrabold text-slate-900 dark:text-white">{{ $months->first()->month_label }}</div>
                </div>
                <a href="{{ route('mutual-funds.signals') }}" class="rounded-2xl bg-indigo-600 px-4 py-3 text-center text-sm font-bold text-white shadow hover:bg-indigo-500 md:hidden">🧭 Fund Flow Tracker →</a>
                </div>
            @endif
        </div>
    </div>
    <div class="max-md:hidden grid grid-cols-2 lg:grid-cols-3 gap-4">
        <x-ui.kpi-card
            label="Schemes"
            :value="number_format($matrix['scheme_count'])"
            :description="$category === 'ALL' ? 'All imported categories' : $category"
        />
        <x-ui.kpi-card
            label="Stocks in results"
            :value="number_format($monthHoldings !== null ? count($monthHoldings) : $matrix['total_stock_count'])"
            :description="$monthHoldings !== null ? 'Held in '.$months[0]->month_label : (count($matrix['transitions']) === 1 ? $matrix['transitions'][0].' compared with '.$matrix['oldest_compared'] : count($matrix['transitions']).' months compared: '.($matrix['transitions'] === [] ? '—' : collect($matrix['transitions'])->last().' to '.$matrix['transitions'][0]))"
        />
        <div class="glass-card p-4 rounded-2xl col-span-2 lg:col-span-1">
            <div class="text-xs uppercase font-bold tracking-wider text-slate-500 dark:text-slate-400">How to read</div>
            <div class="mt-2 text-sm font-semibold text-slate-700 dark:text-slate-200">Each column is a month: the average change in fund portfolio weight versus the month before</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Click a value to see which fund houses bought or sold.</div>
        </div>
    </div>
    </div>

    @if(auth()->user()?->isAdmin())
    <div data-research-fold="Download & sync holdings" class="w-full">
        <div id="mf-sync-panel" class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white/80 px-4 py-3 dark:border-slate-700 dark:bg-slate-900/70 sm:flex-row sm:items-center sm:justify-between"
             data-start-url="{{ route('admin.mutual-funds.sync') }}" data-status-url="{{ route('admin.mutual-funds.sync.status') }}" data-csrf="{{ csrf_token() }}">
            <div class="min-w-0">
                <div class="text-sm font-bold text-slate-900 dark:text-white">Sync current month holdings</div>
                <p id="mf-sync-message" class="text-xs text-slate-500 dark:text-slate-400" role="status" aria-live="polite">
                    Downloads the newest disclosed portfolio of every tracked scheme, adds equity schemes it has not seen before, then refreshes this page's data. A full run can take an hour or more and continues in the background; the queue worker must be running. For one month only, use Admin &gt; Data Imports.
                </p>
                <div id="mf-sync-bar" class="mt-2 hidden h-1.5 w-full max-w-md overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700">
                    <div id="mf-sync-fill" class="h-full w-0 bg-emerald-500 transition-all"></div>
                </div>
            </div>
            <div class="flex shrink-0 flex-wrap gap-2">
                <a href="{{ route('admin.imports.export', 'mf_holdings') }}" class="rounded-2xl border border-slate-300 px-4 py-2.5 text-center text-sm font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-800">
                    Download holdings CSV (all months)
                </a>
                <button type="button" id="mf-sync-button" class="rounded-2xl bg-emerald-600 px-4 py-2.5 text-sm font-bold text-white shadow hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-60">
                    ⬇️ Download &amp; Sync Holdings
                </button>
            </div>
        </div>
    </div>
    @endif
    @if($months->isNotEmpty())
        <a href="{{ route('mutual-funds.signals') }}" class="ml-auto hidden px-3 py-2 text-xs font-bold text-indigo-700 hover:underline md:inline dark:text-indigo-300">Fund Flow Tracker →</a>
    @endif
    </div>

    @if($schemeCode !== null)
        <div class="flex flex-col gap-3 rounded-2xl border border-emerald-200 bg-emerald-50/80 px-4 py-3 dark:border-emerald-500/30 dark:bg-emerald-950/30 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-emerald-900 dark:text-emerald-200">
                Showing trends for <strong>{{ $matrix['scheme_name'] ?? 'scheme code '.$schemeCode }}</strong>
            </p>
            <a href="{{ route('mutual-funds.index') }}" class="text-sm font-semibold text-emerald-800 underline underline-offset-2 dark:text-emerald-300">Clear scheme filter</a>
        </div>
    @endif

    @if($months->isNotEmpty())
        <div class="phone-rail flex flex-wrap items-center gap-2 text-xs text-slate-600 dark:text-slate-300" aria-label="Months of holdings on file">
            <span class="font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Holdings on file</span>
            @foreach($months->reverse() as $fileMonth)
                <span class="rounded-full border border-slate-200 bg-white px-2.5 py-1 font-mono font-bold dark:border-slate-700 dark:bg-slate-900 {{ in_array($fileMonth->month_label, $matrix['transitions'], true) || $fileMonth->month_label === ($matrix['oldest_compared'] ?? null) || $monthHoldings !== null ? 'text-emerald-700 dark:text-emerald-300' : 'text-slate-400 dark:text-slate-500' }}">{{ $fileMonth->month_label }}</span>
            @endforeach
            <span class="text-[11px] text-slate-500 dark:text-slate-400">Use “Total periods” in the filters to change the comparison window.</span>
        </div>
    @endif

    @if($focusStock)
        <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-indigo-500/30 bg-indigo-500/10 px-4 py-3 text-sm text-indigo-900 dark:text-indigo-200" role="note">
            <span>Showing mutual fund activity for <strong>{{ $focusStock->company_name ?: $focusStock->symbol }}</strong> ({{ $focusStock->symbol }}) only.</span>
            <span class="flex gap-3 text-xs font-bold">
                <a href="{{ route('insights.stock', $focusStock->symbol) }}" class="underline">← Back to its 360° report</a>
                <a href="{{ route('mutual-funds.index', ['market_category' => 'ALL']) }}" class="underline">Show all stocks</a>
            </span>
        </div>
    @elseif($stockRequested)
        <div class="rounded-2xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-900 dark:text-amber-200" role="note">
            We could not find a stock with the symbol <strong>{{ $stockRequested }}</strong>, so all stocks are shown.
        </div>
    @endif

    <x-ui.filter-drawer id="mutual-fund-filters" label="Mutual-fund trend filters" title="Scheme buying & selling" class="glass-panel rounded-2xl"
        :context="($months->first()?->month_label ?? 'No holdings').' · '.$marketCategories[$marketCategory]"
        :searchable="true" :headline="true" :search-context="['stock' => null]" data-mf-filters
        :highlights="['Schemes' => number_format($matrix['scheme_count']), 'Stocks' => number_format($monthHoldings !== null ? count($monthHoldings) : $matrix['total_stock_count'])]"
        :defaults="['category' => 'ALL', 'amc' => null, 'market_category' => 'MAIN_BOARD', 'sector' => null, 'market_cap_min' => null, 'market_cap_max' => null, 'holding_change_min' => null, 'holding_change_max' => null, 'total_periods' => $maxPeriods, 'target_count' => min(2, $totalPeriods), 'smart_filter' => null, 'search' => null, 'stock' => null, 'scheme_code' => null]">
    <form method="GET" action="{{ route('mutual-funds.index') }}" class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 2xl:grid-cols-6 gap-3 items-end">
        @if($focusStock)
            <input type="hidden" name="stock" value="{{ $focusStock->symbol }}">
        @endif
        <h3 class="md:hidden">Funds</h3>
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Category
            <select name="category" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
                <option value="ALL" {{ $category === 'ALL' ? 'selected' : '' }}>All categories</option>
                @foreach($categories as $availableCategory)
                    <option value="{{ $availableCategory }}" {{ $category === $availableCategory ? 'selected' : '' }}>{{ $availableCategory }}</option>
                @endforeach
            </select>
        </label>
        @if($fullAccess)
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            AMC
            <select name="amc" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
                <option value="">All AMCs</option>
                @foreach($amcs as $availableAmc)
                    <option value="{{ $availableAmc }}" {{ $amc === $availableAmc ? 'selected' : '' }}>{{ $availableAmc }}</option>
                @endforeach
            </select>
        </label>
        @endif
        <h3 class="md:hidden">Stocks</h3>
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Stock market category
            <select name="market_category" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
                @foreach($marketCategories as $key => $label)
                    <option value="{{ $key }}" {{ $marketCategory === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Sector
            <select name="sector" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
                <option value="">All sectors</option>
                @foreach($sectors as $availableSector)
                    <option value="{{ $availableSector }}" {{ $sector === $availableSector ? 'selected' : '' }}>{{ $availableSector }}</option>
                @endforeach
            </select>
        </label>
        @if($fullAccess)
        <h3 class="md:hidden">Market capitalisation</h3>
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Min market cap (₹ Cr)
            <input type="number" min="0" step="0.01" name="market_cap_min" value="{{ $marketCapMin }}" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
        </label>
        @endif
        @if($fullAccess)
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Max market cap (₹ Cr)
            <input type="number" min="0" step="0.01" name="market_cap_max" value="{{ $marketCapMax }}" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
        </label>
        @endif
        @if($fullAccess)
        <h3 class="md:hidden">Monthly holding change</h3>
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Min 1M holding change (%)
            <input type="number" min="-100" max="100" step="0.01" name="holding_change_min" value="{{ $holdingChangeMin }}" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
        </label>
        @endif
        @if($fullAccess)
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Max 1M holding change (%)
            <input type="number" min="-100" max="100" step="0.01" name="holding_change_max" value="{{ $holdingChangeMax }}" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
        </label>
        @endif
        <h3 class="md:hidden">Periods & pattern</h3>
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Total periods
            <select id="total-periods" name="total_periods" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
                @for($period = 1; $period <= $maxPeriods; $period++)
                    <option value="{{ $period }}" {{ $totalPeriods === $period ? 'selected' : '' }}>{{ $period }}</option>
                @endfor
            </select>
        </label>
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Target count
            <select id="target-count" name="target_count" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
                @for($count = 1; $count <= $maxPeriods; $count++)
                    <option value="{{ $count }}" {{ $targetCount === $count ? 'selected' : '' }}>{{ $count }}</option>
                @endfor
            </select>
        </label>
        @if($fullAccess)
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Pattern filter
            <select name="smart_filter" class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white">
                <option value="" {{ $smartFilter === '' ? 'selected' : '' }}>All stocks</option>
                <option value="positive" {{ $smartFilter === 'positive' ? 'selected' : '' }}>Buying in target periods</option>
                <option value="negative" {{ $smartFilter === 'negative' ? 'selected' : '' }}>Selling in target periods</option>
            </select>
        </label>
        @endif
        <label class="text-xs font-semibold text-slate-600 dark:text-slate-300">
            Search stock
            <input type="search" name="search" value="{{ $search }}" data-instrument-suggestions="stock" placeholder="Symbol or company name..." class="mt-1 w-full bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-2 text-sm text-slate-900 dark:text-white placeholder-slate-400">
        </label>
        @unless($fullAccess)
            <p class="text-xs text-slate-600 dark:text-slate-300 sm:col-span-2 xl:col-span-4 2xl:col-span-6">
                🔒 Your plan shows the last {{ $maxPeriods }} months. <a href="{{ route('pricing.index', ['required_tier' => 'ELITE']) }}" class="font-bold text-indigo-700 underline dark:text-indigo-300">{{ config('plans.plans.ELITE.name') }}</a> adds 12 months of history and fund-house, scheme, market-cap, holding-change and buying/selling filters.
            </p>
        @endunless
        <div data-desktop-actions class="flex gap-2">
            <button type="submit" class="flex-1 px-4 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-sm font-bold">Apply</button>
            <a href="{{ route('mutual-funds.index') }}" class="px-4 py-2 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300 text-sm font-semibold">Reset</a>
        </div>
        @if($schemeCode !== null)
            <input type="hidden" name="scheme_code" value="{{ $schemeCode }}">
        @endif
        @error('target_count')
            <p role="alert" class="text-xs text-rose-600 sm:col-span-2 xl:col-span-4 2xl:col-span-6">{{ $message }}</p>
        @enderror
        @foreach(['category', 'amc', 'sector', 'market_cap_min', 'market_cap_max', 'holding_change_min', 'holding_change_max'] as $filterError)
            @error($filterError)
                <p role="alert" class="text-xs text-rose-600 sm:col-span-2 xl:col-span-4 2xl:col-span-6">{{ $message }}</p>
            @enderror
        @endforeach
    </form>
    </x-ui.filter-drawer>

    <p id="mf-search-empty" hidden role="status" class="p-4 text-center text-sm text-slate-600 dark:text-slate-300">No stocks match this search. Try another symbol or company name.</p>
    <div class="glass-panel rounded-2xl overflow-hidden shadow-xl">
        @if($months->isEmpty())
            <div class="p-8 text-center">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">No monthly holdings yet</h2>
                <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
                    @if(auth()->user()?->isAdmin())
                        Upload two or more months in <a href="{{ route('admin.imports.index') }}" class="font-bold text-indigo-700 underline dark:text-indigo-300">Data Imports</a>. This page updates by itself when the import completes.
                    @else
                        Holdings will appear here once the first month has been added.
                    @endif
                </p>
            </div>
        @elseif($monthHoldings !== null)
            @php
                $onlyMonth = \Illuminate\Support\Carbon::parse($months[0]->holding_month);
            @endphp
            <div class="space-y-4 p-4">
                <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-sm text-amber-900 dark:text-amber-200" role="note">
                    <strong>Only {{ $months[0]->month_label }} is on file, so this is what funds hold, not what they bought or sold.</strong>
                    @if(auth()->user()?->isAdmin())
                        Trends compare a month with the one before. Upload {{ $onlyMonth->copy()->subMonthNoOverflow()->format('M-y') }} in
                        <a href="{{ route('admin.imports.index') }}" class="font-bold underline">Data Imports</a> and they appear here by themselves.
                    @else
                        Buying and selling trends will appear when another month is added.
                    @endif
                </div>
                @if($monthHoldings === [])
                    <p class="p-4 text-center text-sm text-slate-500 dark:text-slate-400">No holdings matched these filters.</p>
                @else
                    <x-ui.data-table label="Mutual-fund holdings in {{ $months[0]->month_label }}" caption="Stocks held by mutual funds, largest value first" export-name="mutual-fund-holdings-{{ $months[0]->month_label }}" data-mobile-layout="expanded">
                        <thead>
                            <tr class="text-xs font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                                <th class="min-w-56 px-4 py-3">Stock</th>
                                <th class="px-4 py-3 text-right">Value (₹ Cr)</th>
                                <th class="px-4 py-3 text-right">Schemes holding</th>
                                <th class="px-4 py-3 text-right">Average weight</th>
                                <th class="px-4 py-3">Sector</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                            @foreach($monthHoldings as $holding)
                                <tr data-mf-search="{{ $holding['symbol'] }} {{ $holding['company_name'] }} {{ $holding['stock_name'] }}">
                                    <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">
                                        @if($holding['symbol'])
                                            <a href="{{ route('insights.stock', $holding['symbol']) }}" class="underline decoration-dotted underline-offset-4">{{ $holding['stock_name'] }}</a>
                                            <x-ui.stock-chart-link :symbol="$holding['symbol']" />
                                        @else
                                            {{ $holding['stock_name'] }}
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right font-mono">{{ number_format($holding['value_cr'], 2) }}</td>
                                    <td class="px-4 py-3 text-right font-mono">{{ number_format($holding['fund_count']) }}</td>
                                    <td class="px-4 py-3 text-right font-mono">{{ number_format($holding['average_weight'], 2) }}%</td>
                                    <td class="px-4 py-3">{{ $holding['sector'] ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-ui.data-table>
                @endif
            </div>
        @elseif($matrix['stocks'] === [])
            <div class="p-8 text-center text-sm text-slate-500 dark:text-slate-400">No stock trends matched these filters.</div>
        @else
            @php
                $accumulationLabels = $matrix['transitions'];
                $accumulationBuying = [];
                $accumulationSelling = [];
                foreach ($matrix['transitions'] as $transitionLabel) {
                    $netValues = array_map(fn (array $row) => $row['net_values'][$transitionLabel] ?? 0, $matrix['stocks']);
                    $accumulationBuying[] = count(array_filter($netValues, fn ($value) => $value > 0));
                    $accumulationSelling[] = count(array_filter($netValues, fn ($value) => $value < 0));
                }
            @endphp
            @php
                $tabClass = 'mf-view-tab -mb-px rounded-t-xl border border-b-0 px-4 py-2.5 text-xs font-bold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-emerald-500';
            @endphp
            <div class="flex flex-wrap items-end gap-1 border-b border-slate-200 bg-slate-50/70 px-4 pt-3 dark:border-slate-800 dark:bg-slate-900/60" role="tablist" aria-label="Trend views" id="mf-view-tabs">
                <button type="button" role="tab" id="mf-tab-matrix" aria-controls="mf-panel-matrix" aria-selected="true" data-mf-tab="matrix"
                        class="{{ $tabClass }} border-slate-200 bg-white text-emerald-700 dark:border-slate-700 dark:bg-slate-950 dark:text-emerald-300">📋 Stock trends <span data-mf-count class="ml-1 font-mono text-[10px] opacity-70">{{ number_format($matrix['total_stock_count']) }}</span></button>
                <button type="button" role="tab" id="mf-tab-chart" aria-controls="mf-panel-chart" aria-selected="false" tabindex="-1" data-mf-tab="chart"
                        class="{{ $tabClass }} border-transparent text-slate-600 hover:text-emerald-700 dark:text-slate-300 dark:hover:text-emerald-300">📊 Accumulation vs reduction</button>
            </div>
            <div id="mf-panel-chart" role="tabpanel" aria-labelledby="mf-tab-chart" class="hidden p-4">
            
                <x-ui.chart-container
                    height="h-72"
                    title="Accumulation vs reduction"
                    description="Stocks with net buying or net selling by mutual funds in each month, compared with the month before."
                    label="Bar chart of stocks accumulated versus reduced per month"
                    :chart="['type' => 'bar', 'data' => ['labels' => $accumulationLabels, 'datasets' => [['label' => 'Accumulated', 'data' => $accumulationBuying, 'backgroundColor' => '#10b981'], ['label' => 'Reduced', 'data' => $accumulationSelling, 'backgroundColor' => '#e11d48']]]]"
                />
            </div>
            <div id="mf-panel-matrix" role="tabpanel" aria-labelledby="mf-tab-matrix">
            <x-ui.data-table
                label="Mutual-fund holding trends"
                caption="Monthly changes in mutual-fund stock holdings"
                export-name="mutual-fund-holding-trends"
                data-mobile-layout="months"
                class="max-h-[78vh]"
            >
                    <thead>
                        <tr class="bg-slate-50 dark:bg-slate-900/90 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                            <th class="py-3 px-4 min-w-56 md:sticky md:left-0 md:top-0 md:z-30 bg-slate-50 dark:bg-slate-900">Stock</th>
                            @foreach($matrix['transitions'] as $transition)
                                <th class="py-3 px-4 text-center min-w-32 md:sticky md:top-0 md:z-20 bg-slate-50 dark:bg-slate-900" title="{{ $transition }} compared with {{ $matrix['transition_months'][$transition]['older_label'] ?? 'the month before' }}">
                                    <span class="block text-sm">{{ $transition }}</span>
                                    <span class="block text-[10px] font-medium normal-case tracking-normal text-slate-500 dark:text-slate-400">vs {{ $matrix['transition_months'][$transition]['older_label'] ?? '' }}</span>
                                </th>
                            @endforeach
                            <th class="py-3 px-4 text-center min-w-28 md:sticky md:top-0 md:z-20 bg-slate-50 dark:bg-slate-900">Patterns</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800/60">
                        @foreach($matrix['stocks'] as $stockRow)
                            <tr data-mf-search="{{ $stockRow['symbol'] }} {{ $stockRow['company_name'] }} {{ $stockRow['stock_name'] }}"
                                data-net-values="{{ json_encode($stockRow['net_values']) }}" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                <td class="py-3 px-4 md:sticky md:left-0 md:z-10 bg-white dark:bg-slate-950" data-label="Stock">
                                    <button type="button" data-stock-activity data-stock-id="{{ $stockRow['stock_id'] }}" data-stock-name="{{ $stockRow['stock_name'] }}"
                                            aria-haspopup="dialog" aria-controls="mf-stock-activity"
                                            title="See which fund houses are buying or selling {{ $stockRow['stock_name'] }}"
                                            class="text-left font-bold text-slate-900 underline decoration-dotted decoration-slate-400 underline-offset-4 transition hover:text-emerald-700 hover:decoration-emerald-600 dark:text-white dark:hover:text-emerald-300">{{ $stockRow['stock_name'] }}</button>
                                    @if($stockRow['symbol'])
                                        <x-ui.stock-chart-link :symbol="$stockRow['symbol']" />
                                    @endif
                                    <x-ui.stock-badge :label="$stockRow['market_category']" class="mt-1" />
                                    <x-ui.sector-pill :label="$stockRow['sector']" class="mt-1" />
                                    <x-index-membership-hint :indices="$stockRow['index_names'] ?? []" />
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $stockRow['active_periods'] }} active periods</div>
                                </td>
                                @foreach($matrix['transitions'] as $transition)
                                    @php
                                        $change = $stockRow['values'][$transition];
                                        $buyingFunds = $stockRow['buying_funds'][$transition] ?? 0;
                                        $sellingFunds = $stockRow['selling_funds'][$transition] ?? 0;
                                        $fundCount = $stockRow['fund_counts'][$transition] ?? 0;
                                        $netChange = $stockRow['net_values'][$transition] ?? 0;
                                    @endphp
                                    <td class="py-3 px-4 text-center" data-label="{{ $transition }}">
                                        @if($change === null)
                                            <span class="text-slate-400">—</span>
                                        @else
                                            <button type="button" data-stock-activity data-stock-id="{{ $stockRow['stock_id'] }}" data-stock-name="{{ $stockRow['stock_name'] }}" data-transition="{{ $transition }}"
                                                  aria-haspopup="dialog" aria-controls="mf-stock-activity"
                                                  title="Buying funds: {{ $buyingFunds }}; selling funds: {{ $sellingFunds }}; active funds: {{ $fundCount }}; net change: {{ number_format($netChange, 2) }} percentage points. Click to see which fund houses."
                                                  class="inline-flex cursor-pointer flex-col px-2.5 py-1 rounded-lg font-mono font-bold transition hover:ring-2 hover:ring-emerald-500/60 {{ $change > 0.005 ? 'bg-sky-100 text-sky-800 dark:bg-sky-500/15 dark:text-sky-300' : ($change < -0.005 ? 'bg-rose-100 text-rose-800 dark:bg-rose-500/15 dark:text-rose-300' : 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300') }}">
                                                {{ $change > 0 ? '+' : '' }}{{ number_format($change, 2) }}%
                                                <small class="font-sans font-medium text-[10px] opacity-75">{{ $buyingFunds }} buy / {{ $sellingFunds }} sell</small>
                                            </button>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="py-3 px-4 text-center" data-label="Patterns">
                                    <span class="text-xs font-bold text-sky-700 dark:text-sky-300">{{ $stockRow['positive_periods'] }} buying</span>
                                    <span class="block text-xs font-bold text-rose-700 dark:text-rose-300">{{ $stockRow['negative_periods'] }} selling</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
            </x-ui.data-table>
            </div>
        @endif
    </div>
</div>

<x-ui.modal id="mf-stock-activity" title="Fund house activity" size="max-w-4xl">
    <div id="mf-activity-header" class="mb-4"></div>
    <div id="mf-activity-tabs" class="mb-4 flex gap-1.5 overflow-x-auto lg:flex-wrap max-lg:*:shrink-0 max-lg:*:min-h-11" role="tablist" aria-label="Month-to-month period"></div>
    <div id="mf-activity-status" class="space-y-3" aria-live="polite">
        <x-ui.skeleton-loader :lines="4" label="Loading fund house activity" />
    </div>
    <div id="mf-activity-content" class="hidden space-y-5"></div>
    <p class="mt-5 border-t border-slate-200 pt-3 text-[11px] leading-relaxed text-slate-500 dark:border-slate-800 dark:text-slate-400">
        <strong>How to read this:</strong> a scheme counts as <em>buying</em> or <em>selling</em> by the change in the stock's weight in its portfolio between the two months,
        exactly like the table. A weight can fall simply because the stock's price lagged the rest of the portfolio, so <em>Units</em> shows the shares actually added or sold.
        Filters you applied on this page (category, fund house, scheme) are applied here too.
    </p>
</x-ui.modal>
@endsection

@push('scripts')
@if(auth()->user()?->isAdmin())
<script>
(() => {
    const panel = document.getElementById('mf-sync-panel');
    if (!panel) return;
    const button = document.getElementById('mf-sync-button');
    const message = document.getElementById('mf-sync-message');
    const bar = document.getElementById('mf-sync-bar');
    const fill = document.getElementById('mf-sync-fill');
    let timer = null;

    const headers = { 'Accept': 'application/json', 'X-CSRF-TOKEN': panel.dataset.csrf };

    const render = (data) => {
        if (data.state === 'idle') return false;
        const running = data.state === 'running' || data.state === 'finishing';
        button.disabled = running;
        bar.classList.toggle('hidden', !running);
        fill.style.width = (data.progress || 0) + '%';
        if (data.state === 'running') {
            message.textContent = 'Downloading holdings… ' + (data.progress || 0) + '% of schemes done.';
        } else if (data.state === 'finishing') {
            message.textContent = 'Download complete. Rebuilding fund flows and caches…';
        } else {
            const s = data.summary || {};
            message.textContent = 'Sync complete: ' + (s.synced || 0) + ' schemes updated, ' + (s.discovered || 0) + ' new schemes found, ' + (s.rows || 0) + ' holding rows, ' + (s.failed || 0) + ' failed. ' + (s.failed ? 'Retry them on Admin > Data Imports. ' : '') + (s.rebuild_failed ? 'Holdings are saved, but rebuilding the cached views failed; check the log. ' : '') + 'Reload the page to see the new month.';
        }
        return running;
    };

    const poll = async () => {
        try {
            const response = await fetch(panel.dataset.statusUrl, { headers });
            if (render(await response.json())) {
                timer = setTimeout(poll, 4000);
            }
        } catch (error) {
            timer = setTimeout(poll, 8000);
        }
    };

    button.addEventListener('click', async () => {
        button.disabled = true;
        message.textContent = 'Queuing the sync…';
        try {
            const response = await fetch(panel.dataset.startUrl, { method: 'POST', headers });
            const data = await response.json();
            if (!response.ok) {
                message.textContent = data.message || 'Could not start the sync.';
                button.disabled = false;
                return;
            }
            render(data);
            clearTimeout(timer);
            timer = setTimeout(poll, 4000);
        } catch (error) {
            message.textContent = 'Could not reach the server. Try again.';
            button.disabled = false;
        }
    });

    poll();
})();
</script>
@endif
<script>
(() => {
    const search = document.querySelector('[data-mf-filters] [role="search"] input[name="search"]');
    const drawerSearch = document.querySelector('#mutual-fund-filters input[name="search"]');
    const counts = document.querySelectorAll('[data-mf-filters] [data-filter-metric="Stocks"], [data-mf-count]');
    const empty = document.getElementById('mf-search-empty');
    const chart = document.querySelector('#mf-panel-chart canvas[data-chart]');
    const config = chart && JSON.parse(chart.dataset.chart);
    const rows = Array.from(document.querySelectorAll('tr[data-mf-search]'), row => ({
        row,
        text: row.dataset.mfSearch.toLowerCase(),
        net: JSON.parse(row.dataset.netValues || '{}'),
    }));
    const region = rows[0]?.row.closest('.data-table-region');

    // A submitted search or 360 report contains only a subset. Ask the server for the next term.
    const restricted = Boolean(search.defaultValue || @json($stockRequested));
    let timer;
    search.form.addEventListener('submit', () => clearTimeout(timer));
    search.addEventListener('input', event => {
        clearTimeout(timer);
        drawerSearch.value = search.value;
        if (event.isComposing) return;
        const term = search.value.trim().toLowerCase();
        if (restricted) {
            if (term !== search.defaultValue.trim().toLowerCase()) {
                timer = setTimeout(() => search.form.requestSubmit(), term ? 550 : 0);
            }
            return;
        }

        let matches = 0;
        const labels = config?.data.labels ?? [];
        const buying = labels.map(() => 0);
        const selling = labels.map(() => 0);
        for (const { row, text, net } of rows) {
            const hidden = !text.includes(term);
            if (row.hidden !== hidden) row.hidden = hidden;
            if (hidden) continue;
            matches++;
            labels.forEach((label, index) => {
                if (net[label] > 0) buying[index]++;
                if (net[label] < 0) selling[index]++;
            });
        }
        counts.forEach(count => count.textContent = matches.toLocaleString('en-IN'));
        empty.hidden = !term || matches > 0 || !rows.length;
        if (region) region.scrollTop = 0;
        if (chart) {
            config.data.datasets[0].data = buying;
            config.data.datasets[1].data = selling;
            chart.dataset.chart = JSON.stringify(config);
            chart.dispatchEvent(new Event('iq:chart-update'));
        }
    });
})();
</script>
<script>
(() => {
    const tabs = [...document.querySelectorAll('[data-mf-tab]')];
    if (tabs.length === 0) { return; }
    const active = ['border-slate-200', 'bg-white', 'text-emerald-700', 'dark:border-slate-700', 'dark:bg-slate-950', 'dark:text-emerald-300'];
    const idle = ['border-transparent', 'text-slate-600', 'hover:text-emerald-700', 'dark:text-slate-300', 'dark:hover:text-emerald-300'];

    const show = (name, focus = false) => {
        tabs.forEach((tab) => {
            const on = tab.dataset.mfTab === name;
            tab.setAttribute('aria-selected', on ? 'true' : 'false');
            tab.tabIndex = on ? 0 : -1;
            tab.classList.remove(...(on ? idle : active));
            tab.classList.add(...(on ? active : idle));
            document.getElementById(`mf-panel-${tab.dataset.mfTab}`)?.classList.toggle('hidden', !on);
            if (on && focus) { tab.focus(); }
        });
        // A chart drawn while hidden has no size; ask it to measure itself again.
        window.dispatchEvent(new Event('resize'));
        history.replaceState(null, '', name === 'matrix' ? location.pathname + location.search : `${location.pathname}${location.search}#${name}`);
    };

    tabs.forEach((tab, index) => {
        tab.addEventListener('click', () => show(tab.dataset.mfTab));
        tab.addEventListener('keydown', (event) => {
            const step = event.key === 'ArrowRight' ? 1 : (event.key === 'ArrowLeft' ? -1 : 0);
            if (step !== 0) { event.preventDefault(); show(tabs[(index + step + tabs.length) % tabs.length].dataset.mfTab, true); }
        });
    });
    if (location.hash === '#chart') { show('chart'); }
})();
</script>

<script>
    // Arriving from a stock's 360 report: open that stock's fund-house breakdown straight away.
    @if($focusStock)
        window.addEventListener('load', () => document.querySelector('[data-stock-activity]')?.click());
    @endif
    document.getElementById('total-periods')?.addEventListener('change', function () {
        const targetCount = document.getElementById('target-count');
        if (Number(targetCount.value) > Number(this.value)) {
            targetCount.value = this.value;
        }
    });
</script>

<script>
(() => {
    const endpoint = @json(route('mutual-funds.stock-activity'));
    const transitionMonths = @json($matrix['transition_months'] ?? []);
    const pageFilters = { category: @json($category), amc: @json($amc), scheme_code: @json($schemeCode) };
    const header = document.getElementById('mf-activity-header');
    const tabs = document.getElementById('mf-activity-tabs');
    const status = document.getElementById('mf-activity-status');
    const content = document.getElementById('mf-activity-content');
    if (!header || !Object.keys(transitionMonths).length) { return; }

    let current = null;
    let controller = null;

    const el = (tag, className, text) => {
        const node = document.createElement(tag);
        if (className) { node.className = className; }
        if (text !== undefined && text !== null) { node.textContent = text; }
        return node;
    };
    const number = (value, digits = 2) => Number(value).toLocaleString('en-IN', { minimumFractionDigits: digits, maximumFractionDigits: digits });
    const signed = (value, digits = 2, suffix = '') => `${value > 0 ? '+' : ''}${number(value, digits)}${suffix}`;
    const tone = (value) => value > 0.005 ? 'text-emerald-700 dark:text-emerald-300' : (value < -0.005 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400');
    const units = (value) => `${value > 0 ? '+' : ''}${Number(value).toLocaleString('en-IN')}`;

    const stat = (label, value, valueClass = '') => {
        const box = el('div', 'rounded-xl border border-slate-200 bg-slate-50 p-3 dark:border-slate-800 dark:bg-slate-800/50');
        box.append(el('div', 'text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400', label), el('div', `mt-1 font-mono text-xl font-extrabold tabular-nums ${valueClass}`, value));
        return box;
    };

    const badge = (status) => {
        const map = { new: ['NEW ENTRY', 'bg-emerald-500/15 text-emerald-800 dark:text-emerald-300'], exit: ['EXITED', 'bg-rose-500/15 text-rose-800 dark:text-rose-300'] };
        return map[status] ? el('span', `ml-1.5 rounded-full px-1.5 py-0.5 text-[9px] font-extrabold ${map[status][1]}`, map[status][0]) : null;
    };

    const schemeTable = (schemes) => {
        const wrap = el('div', 'overflow-x-auto border-t border-slate-200 dark:border-slate-800');
        const table = el('table', 'w-full min-w-[34rem] text-left text-xs');
        const head = el('tr', 'bg-slate-50 text-[10px] font-bold uppercase tracking-wider text-slate-500 dark:bg-slate-900 dark:text-slate-400');
        ['Scheme', 'Weight', 'Change', 'Units'].forEach((title, index) => head.append(el('th', `px-3 py-2 ${index > 0 ? 'text-right' : ''}`, title)));
        table.append(el('thead').appendChild(head).parentNode);
        const body = el('tbody', 'divide-y divide-slate-100 dark:divide-slate-800');
        schemes.forEach((scheme) => {
            const row = el('tr');
            const name = el('td', 'px-3 py-2');
            name.append(el('span', 'font-semibold text-slate-800 dark:text-slate-200', scheme.scheme_name));
            const tag = badge(scheme.status);
            if (tag) { name.append(tag); }
            name.append(el('div', 'text-[10px] text-slate-500 dark:text-slate-400', scheme.category));
            row.append(
                name,
                el('td', 'px-3 py-2 text-right font-mono tabular-nums', `${number(scheme.old_weight)}% → ${number(scheme.new_weight)}%`),
                el('td', `px-3 py-2 text-right font-mono font-bold tabular-nums ${tone(scheme.delta)}`, signed(scheme.delta, 2, ' pp')),
                el('td', `px-3 py-2 text-right font-mono tabular-nums ${tone(scheme.shares_change)}`, units(scheme.shares_change)),
            );
            body.append(row);
        });
        table.append(body);
        wrap.append(table);
        return wrap;
    };

    const houseCard = (house) => {
        const card = el('details', 'group rounded-xl border border-slate-200 bg-white dark:border-slate-800 dark:bg-slate-900/60');
        const summary = el('summary', 'flex cursor-pointer list-none items-center justify-between gap-3 px-3 py-2.5');
        const left = el('div', 'min-w-0');
        left.append(el('div', 'truncate text-sm font-bold text-slate-900 dark:text-white', house.amc));
        const parts = [];
        if (house.buying) { parts.push(`${house.buying} buying`); }
        if (house.selling) { parts.push(`${house.selling} selling`); }
        if (house.unchanged) { parts.push(`${house.unchanged} unchanged`); }
        left.append(el('div', 'text-[11px] text-slate-500 dark:text-slate-400', `${parts.join(' · ')} · ${house.schemes.length} ${house.schemes.length === 1 ? 'scheme' : 'schemes'}`));
        const right = el('div', 'shrink-0 text-right');
        right.append(el('div', `font-mono text-sm font-extrabold tabular-nums ${tone(house.net_delta)}`, signed(house.net_delta, 2, ' pp')));
        right.append(el('div', `font-mono text-[10px] tabular-nums ${tone(house.shares_change)}`, `Units ${units(house.shares_change)}`));
        summary.append(left, right);
        card.append(summary, schemeTable(house.schemes));

        return card;
    };

    const section = (title, description, houses, toneClass) => {
        const wrap = el('section');
        wrap.append(el('h3', `text-sm font-extrabold ${toneClass}`, `${title} (${houses.length})`), el('p', 'mb-2 text-[11px] text-slate-500 dark:text-slate-400', description));
        const list = el('div', 'space-y-2');
        if (houses.length === 0) {
            list.append(el('p', 'rounded-xl border border-dashed border-slate-300 p-3 text-xs text-slate-500 dark:border-slate-700 dark:text-slate-400', 'No fund houses in this group for the selected period.'));
        }
        houses.forEach((house) => list.append(houseCard(house)));
        wrap.append(list);

        return wrap;
    };

    const render = (data) => {
        header.replaceChildren();
        const title = el('h3', 'text-lg font-extrabold text-slate-900 dark:text-white', data.stock.name);
        const meta = el('div', 'mt-1 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400');
        [data.stock.symbol, data.stock.market_category, data.stock.sector].filter(Boolean).forEach((text) => meta.append(el('span', 'rounded-full border border-slate-200 px-2 py-0.5 dark:border-slate-700', text)));
        header.append(title, meta);

        const totals = data.totals;
        const buyers = data.amcs.filter((house) => house.net_delta > 0.005);
        const sellers = data.amcs.filter((house) => house.net_delta < -0.005);
        const neutral = data.amcs.filter((house) => Math.abs(house.net_delta) <= 0.005);

        content.replaceChildren();
        const grid = el('div', 'grid grid-cols-2 gap-2 sm:grid-cols-4');
        grid.append(
            stat('Schemes buying', String(totals.buying_funds), 'text-emerald-700 dark:text-emerald-300'),
            stat('Schemes selling', String(totals.selling_funds), 'text-rose-700 dark:text-rose-300'),
            stat('Fund houses', String(totals.fund_houses)),
            stat('Net weight change', signed(totals.net_delta, 2, ' pp'), tone(totals.net_delta)),
        );
        content.append(grid);
        if (totals.new_entries || totals.exits) {
            content.append(el('p', 'text-xs text-slate-600 dark:text-slate-300', `${totals.new_entries} new ${totals.new_entries === 1 ? 'entry' : 'entries'} and ${totals.exits} ${totals.exits === 1 ? 'exit' : 'exits'} between ${data.period.older} and ${data.period.newer}.`));
        }
        const columns = el('div', 'grid grid-cols-1 gap-5 lg:grid-cols-2');
        columns.append(
            section('Buying', 'Fund houses that raised their weight (largest first).', buyers, 'text-emerald-700 dark:text-emerald-300'),
            section('Selling', 'Fund houses that cut their weight (largest first).', sellers, 'text-rose-700 dark:text-rose-300'),
        );
        content.append(columns);
        if (neutral.length) {
            content.append(section('No net change', 'Fund houses whose buying and selling cancel out.', neutral, 'text-slate-700 dark:text-slate-300'));
        }
        status.classList.add('hidden');
        content.classList.remove('hidden');
    };

    const showMessage = (text, isError) => {
        content.classList.add('hidden');
        status.classList.remove('hidden');
        status.replaceChildren(el('p', `rounded-xl p-3 text-sm ${isError ? 'bg-rose-500/10 text-rose-800 dark:text-rose-300' : 'text-slate-600 dark:text-slate-300'}`, text));
    };

    const load = async () => {
        controller?.abort();
        controller = new AbortController();
        const months = transitionMonths[current.transition];
        content.classList.add('hidden');
        status.classList.remove('hidden');
        status.replaceChildren(el('p', 'text-sm text-slate-500 dark:text-slate-400', 'Loading fund house activity…'));

        const params = new URLSearchParams({ older: String(months.older).slice(0, 10), newer: String(months.newer).slice(0, 10), category: pageFilters.category ?? 'ALL' });
        params.set('stock_name', current.stockName);
        if (current.stockId) { params.set('stock_id', current.stockId); }
        if (pageFilters.amc) { params.set('amc', pageFilters.amc); }
        if (pageFilters.scheme_code) { params.set('scheme_code', pageFilters.scheme_code); }

        try {
            const response = await fetch(`${endpoint}?${params}`, { headers: { Accept: 'application/json' }, signal: controller.signal });
            const payload = await response.json();
            if (!response.ok || !payload.success) { throw new Error(payload.message ?? 'Request failed'); }
            render(payload.data);
        } catch (error) {
            if (error.name !== 'AbortError') { showMessage('Could not load fund house activity. Please try again.', true); }
        }
    };

    const renderTabs = () => {
        tabs.replaceChildren();
        Object.keys(transitionMonths).forEach((label) => {
            const active = label === current.transition;
            const tab = el('button', `rounded-lg border px-3 py-1.5 text-xs font-bold transition ${active ? 'border-emerald-600 bg-emerald-600 text-white' : 'border-slate-300 bg-white text-slate-700 hover:border-emerald-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200'}`, `${label} vs ${transitionMonths[label].older_label ?? 'previous month'}`);
            tab.type = 'button';
            tab.setAttribute('role', 'tab');
            tab.setAttribute('aria-selected', active ? 'true' : 'false');
            tab.addEventListener('click', () => { current.transition = label; renderTabs(); load(); });
            tabs.append(tab);
        });
        requestAnimationFrame(() => {
            if (tabs.scrollWidth > tabs.clientWidth) {
                tabs.querySelector('[aria-selected="true"]')?.scrollIntoView({ block: 'nearest', inline: 'center' });
            }
        });
    };

    document.addEventListener('click', (event) => {
        const trigger = event.target instanceof Element ? event.target.closest('[data-stock-activity]') : null;
        if (!trigger) { return; }

        current = {
            stockId: trigger.dataset.stockId || null,
            stockName: trigger.dataset.stockName,
            transition: trigger.dataset.transition && transitionMonths[trigger.dataset.transition] ? trigger.dataset.transition : Object.keys(transitionMonths)[0],
        };
        header.replaceChildren(el('h3', 'text-lg font-extrabold text-slate-900 dark:text-white', current.stockName));
        renderTabs();
        window.openUiModal('mf-stock-activity', trigger);
        load();
    });
})();
</script>
@endpush
