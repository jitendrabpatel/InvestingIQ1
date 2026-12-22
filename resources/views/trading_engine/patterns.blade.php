@extends('layouts.app')

@section('title', 'Chart Patterns - Breakout Scanner - InvestingIQ')

@section('content')
<div class="space-y-6">

    @include('trading_engine._tabs', ['count' => $totalPatterns])

    <!-- Filter Bar -->
    <div class="glass-panel p-4 rounded-2xl flex flex-col sm:flex-row items-center justify-between gap-4">
    <x-ui.filter-drawer id="patterns-filters" label="Pattern filters"
        :context="$marketCategories[$marketCategory]" :searchable="true"
        :defaults="['search' => null, 'market_category' => 'MAIN_BOARD', 'pattern' => 'ALL', 'confidence' => null]">
        <form method="GET" action="{{ route('trading-engine.patterns') }}" class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
            <input type="text" name="search" aria-label="Search symbol" value="{{ request('search') }}" data-instrument-suggestions="stock" placeholder="Search symbol..."
                   class="bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3.5 py-1.5 text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-indigo-500 focus:outline-none shadow-sm">

            <select name="market_category" aria-label="Market category" class="bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-800 dark:text-white focus:outline-none shadow-sm">
                @foreach($marketCategories as $key => $label)
                    <option value="{{ $key }}" {{ $marketCategory === $key ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
            
            <select name="pattern" aria-label="Chart pattern" class="bg-white dark:bg-slate-900 border border-slate-300 dark:border-slate-700 rounded-xl px-3 py-1.5 text-xs text-slate-800 dark:text-white focus:outline-none max-w-xs shadow-sm">
                <option value="ALL">All technical patterns</option>
                @foreach($availablePatterns as $pat)
                    <option value="{{ $pat }}" {{ request('pattern') == $pat ? 'selected' : '' }}>
                        {{ ucwords(str_replace('_', ' ', strtolower($pat))) }}
                    </option>
                @endforeach
            </select>

            <label class="text-xs font-semibold text-slate-700 dark:text-slate-200">
                Minimum confidence
                <input type="number" name="confidence" value="{{ request('confidence') }}" min="0" max="100" step="0.01" placeholder="Any"
                       class="w-24 rounded-xl border border-slate-300 bg-white px-3 py-2 dark:border-slate-700 dark:bg-slate-900">
            </label>

            <button type="submit" class="px-4 py-1.5 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-bold rounded-xl shadow-sm transition">
                Filter
            </button>
            @if(request('search') || request('pattern') || request('confidence'))
                <a href="{{ route('trading-engine.patterns') }}" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-300 text-xs rounded-xl transition">
                    Clear
                </a>
            @endif
        </form>
    </x-ui.filter-drawer>

        <div class="text-xs text-slate-600 dark:text-slate-400">
            Total Matches: <span class="font-bold text-slate-900 dark:text-white">{{ $patterns->total() }}</span>
        </div>
    </div>

    <!-- Table -->
    <div class="glass-panel rounded-2xl overflow-hidden shadow-xl">
        <x-ui.data-table label="Detected patterns" export-name="trading-engine-detected-patterns" data-mobile-layout="expanded">
                <thead>
                    <tr class="bg-slate-50 dark:bg-slate-900/90 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 border-b border-slate-200 dark:border-slate-800">
                        <th class="py-3.5 px-4">Symbol</th>
                        <th class="py-3.5 px-4">Pattern Name</th>
                        <th class="py-3.5 px-4 text-center">Confidence</th>
                        <th class="py-3.5 px-4 text-center">Detected Date</th>
                        <th class="py-3.5 px-4">Technical Details</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800/60">
                    @forelse($patterns as $p)
                        <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="py-3 px-4 font-mono font-extrabold text-slate-900 dark:text-white text-base">
                                {{ $p->stock->symbol }}
                                <x-ui.stock-tags :category="$p->stock->marketCategoryLabel()" :sector="$p->stock->sector" class="mt-1 font-sans" />
                                <x-index-membership-hint :indices="$p->stock->marketIndices" />
                            </td>

                            <td class="py-3 px-4">
                                <span class="font-bold text-indigo-700 dark:text-indigo-300 block">
                                    {{ ucwords(str_replace('_', ' ', strtolower($p->pattern_name))) }}
                                </span>
                            </td>

                            <td class="py-3 px-4 text-center">
                                {{ number_format($p->confidence, 2) }}
                            </td>

                            <td class="py-3 px-4 text-center font-mono text-xs text-slate-600 dark:text-slate-400">
                                {{ $p->trade_date->format('d M Y') }}
                            </td>

                            <td class="max-w-md whitespace-normal break-words px-4 py-3 text-xs text-slate-700 dark:text-slate-300">
                                {{ $p->evidence ?: ($p->details ? json_encode($p->details) : 'No details recorded') }}
                            </td>
                        </tr>
                    @empty
                        <tr data-empty-state>
                            <td colspan="5" class="py-12 text-center text-slate-500 dark:text-slate-400">
                                No technical pattern matches found.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </x-ui.data-table>

        @if($patterns->hasPages())
            <div class="px-4 py-3 bg-slate-50 dark:bg-slate-900/60 border-t border-slate-200 dark:border-slate-800">
                {{ $patterns->links() }}
            </div>
        @endif
    </div>

</div>
@endsection
