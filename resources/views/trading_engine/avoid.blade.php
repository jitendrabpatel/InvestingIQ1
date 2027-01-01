@extends('layouts.app')

@section('title', 'Risk Flags - Breakout Scanner - InvestingIQ')

@section('content')
<div class="space-y-6">

    @include('trading_engine._tabs', ['count' => $totalRejected])

    @php($riskUrl = $portfolioRisk ? route('trading-engine.avoid.portfolio', $portfolioRisk['portfolio']->id) : route('trading-engine.avoid'))
    @if($portfolioChoices->isNotEmpty())
        @include('trading_engine._portfolio-risk')
    @endif

    @include('trading_engine._market-risk')

    <!-- Diagnostic Banner -->
    <div data-phone-fold="About risk flags" class="contents">
    <div class="glass-panel p-5 rounded-2xl border border-rose-200 dark:border-rose-500/30 bg-gradient-to-r from-rose-50/80 via-white to-white dark:from-rose-950/20 dark:to-slate-900 flex items-start space-x-4">
        <div class="p-2.5 rounded-xl bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20 flex-shrink-0">
            <svg class="w-6 h-6" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
        </div>
        <div>
            <h3 class="text-base font-bold text-slate-900 dark:text-white">Risk flags from the screening rules @if($portfolioRisk) · {{ $portfolioRisk['portfolio']->name }} @endif</h3>
            <p class="text-xs text-slate-600 dark:text-slate-400 mt-1">
                Stocks from the signal lists that fail one of the screening rules: price stretched far above its averages, thin trading, a low reward-to-risk on the rule-based levels, or very high volatility. These are data filters describing the stock on the date shown, not sell calls or advice.
            </p>
        </div>
    </div>
    </div>

    <!-- Search & Filter Bar -->
    <div id="stock-flags" class="glass-panel scroll-mt-24 p-4 rounded-2xl flex flex-col sm:flex-row items-center justify-between gap-4">
    <x-ui.filter-drawer id="avoid-filters" label="Risk filters"
        :context="$marketCategories[$marketCategory]" :searchable="true"
        :defaults="['search' => null, 'market_category' => $portfolioRisk ? 'ALL' : 'MAIN_BOARD', 'reason' => 'ALL']">
        <form method="GET" action="{{ $riskUrl }}" class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <input type="text" name="search" aria-label="Search symbol or company" value="{{ request('search') }}" data-instrument-suggestions="stock" placeholder="Search symbol or company..."
                   class="bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3.5 py-1.5 text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-rose-500 focus:outline-none shadow-sm">

            <select name="market_category" aria-label="Market category" class="bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-800 dark:text-white focus:outline-none shadow-sm">
                @foreach($marketCategories as $key => $label)
                    <option value="{{ $key }}" {{ $marketCategory === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            
            <select name="reason" aria-label="Rejection reason" class="bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-800 dark:text-white focus:outline-none shadow-sm">
                <option value="ALL">All Rejection Reasons</option>
                <option value="extended" {{ request('reason') == 'extended' ? 'selected' : '' }}>Extended / Climax</option>
                <option value="volume" {{ request('reason') == 'volume' ? 'selected' : '' }}>Low Liquidity / Volume</option>
                <option value="reward" {{ request('reason') == 'reward' ? 'selected' : '' }}>Poor R:R Ratio (&lt; 2.0)</option>
                <option value="volatility" {{ request('reason') == 'volatility' ? 'selected' : '' }}>Extreme Volatility</option>
            </select>

            <button type="submit" class="px-4 py-1.5 bg-rose-600 hover:bg-rose-500 text-white text-xs font-bold rounded-xl shadow-sm transition">
                Filter
            </button>
            @if(request('search') || request('reason'))
                <a href="{{ $riskUrl }}" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs rounded-xl transition">
                    Clear
                </a>
            @endif
        </form>
    </x-ui.filter-drawer>

        <div class="text-xs text-slate-600 dark:text-slate-400">
            Stock flags <span class="font-bold text-rose-600 dark:text-rose-400">{{ $totalRejected }}</span>
        </div>
    </div>

    <!-- Table -->
    <div class="glass-panel rounded-2xl overflow-hidden shadow-xl">
        <x-ui.data-table label="Stocks to avoid" export-name="trading-engine-stocks-to-avoid" data-mobile-layout="expanded">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-900/90 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                        <th class="py-3.5 px-4">Symbol & Company</th>
                        <th class="py-3.5 px-4 text-center">Session</th>
                        @if($showPlans)
                            <th class="py-3.5 px-4 text-right">Tested entry</th>
                            <th class="py-3.5 px-4 text-right">Stop loss</th>
                        @endif
                        <th class="py-3.5 px-4">Diagnostic Rejection Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800/60">
                    @forelse($rejected as $r)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="py-3 px-4">
                                <span class="font-extrabold text-slate-900 dark:text-white font-mono text-base block">
                                    {{ $r->stock->symbol }}
                                </span>
                                <span class="text-xs text-slate-500 dark:text-slate-400 max-w-sm whitespace-normal break-words block">
                                    {{ $r->stock->company_name ?? 'Equity' }}
                                </span>
                                <x-ui.stock-tags :category="$r->stock->marketCategoryLabel()" :sector="$r->stock->sector" class="mt-1" />
                                <x-index-membership-hint :indices="$r->stock->marketIndices" />
                            </td>

                            <td class="px-4 py-3 text-center text-xs text-slate-700 dark:text-slate-300">{{ $r->trade_date->format('d M Y') }}</td>
                            @if($showPlans)
                                <td class="px-4 py-3 text-right font-mono text-slate-800 dark:text-slate-300">₹{{ number_format($r->entry_price, 2) }}</td>
                                <td class="px-4 py-3 text-right font-mono text-rose-700 dark:text-rose-400">₹{{ number_format($r->stop_loss, 2) }}</td>
                            @endif

                            <td class="py-3 px-4">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-lg text-xs font-semibold bg-rose-500/10 text-rose-700 dark:text-rose-300 border border-rose-500/20">
                                    🚫 {{ $r->rejection_reason ?: 'No reason recorded' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr data-empty-state>
                            <td colspan="{{ $showPlans ? 5 : 3 }}" class="py-12 text-center text-slate-500 dark:text-slate-400">
                                No stock flags match these filters. News is shown separately above.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </x-ui.data-table>

        @if($rejected->hasPages())
            <div class="px-4 py-3 bg-slate-50 dark:bg-slate-900/60 border-t border-slate-200 dark:border-slate-800">
                {{ $rejected->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
