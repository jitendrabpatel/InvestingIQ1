@extends('layouts.app')

@php
    $title = $gaining ? 'Consistent Gainers' : 'Consistent Losers';
    $days = $gaining ? 'Up days' : 'Down days';
    $tone = $gaining ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300';
    $field = 'mt-1 block w-full min-h-11 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium dark:border-slate-700 dark:bg-slate-900';
    $date = static fn (?string $day): string => $day ? date('j M Y', strtotime($day)) : '—';
    $pct = static fn (?float $value, string $unit = '%'): string => $value === null ? '—' : ($value > 0 ? '+' : '').number_format($value, 2).$unit;
    $price = static fn (?float $value): string => $value === null ? '—' : '₹'.number_format($value, 2);
    $context = $scan['sessions'].' sessions · '.$date($scan['through']);
    $defaults += array_fill_keys(['search', 'sessions', 'from', 'benchmark_symbol', 'tag', 'sector'], null);
    $scanQuery = Arr::except($filters, ['page']);
@endphp

@section('title', $title.' - InvestingIQ')
@section('content')
<div class="space-y-4">
    @include('dashboard._momentum-tabs')
    @if($errors->any())
        <div role="alert" class="rounded-xl bg-rose-500/10 p-3 text-sm text-rose-700 dark:text-rose-300">
            @foreach($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <x-ui.filter-drawer id="momentum-filters" label="Momentum filters" :title="$title" :context="$context"
        class="glass-panel rounded-2xl" :headline="true" :searchable="true" :defaults="$defaults"
        :highlights="isset($scan['notice']) ? [] : ['Complete' => number_format($scan['complete']), 'Qualified' => number_format($scan['qualified']), 'Showing' => number_format($results->total())]">
        <form method="GET" action="{{ request()->url() }}" id="momentum-form" class="grid grid-cols-2 items-end gap-3 text-sm font-semibold md:grid-cols-3 xl:grid-cols-4">
            <label class="max-sm:col-span-2">Period
                <select name="period" class="{{ $field }}">
                    @foreach($periods as $length)
                        <option value="{{ $length }}" @selected($filters['period'] == $length)>{{ $length }} sessions</option>
                    @endforeach
                    <option value="custom" @selected($filters['period'] === 'custom')>Custom sessions</option>
                    <option value="range" @selected($filters['period'] === 'range')>Date range</option>
                </select>
            </label>
            <label data-period="custom">Sessions
                <input type="number" min="2" name="sessions" value="{{ $filters['sessions'] ?? 20 }}" class="{{ $field }}">
            </label>
            <label class="max-sm:col-span-2" data-period="range">From
                <input type="date" name="from" value="{{ $filters['from'] ?? $scan['from'] }}" max="{{ $defaults['as_of'] }}" class="{{ $field }}">
            </label>
            <label class="max-sm:col-span-2">As of
                <input type="date" name="as_of" required max="{{ $defaults['as_of'] }}" value="{{ $filters['as_of'] }}" class="{{ $field }}">
            </label>
            <label class="col-span-2 md:col-span-1">Benchmark
                <select name="benchmark" class="{{ $field }}">
                    @foreach($benchmarks as $key => $text)<option value="{{ $key }}" @selected($filters['benchmark'] === $key)>{{ $text }}</option>@endforeach
                </select>
            </label>
            <label class="max-sm:col-span-2" data-benchmark="symbol">Benchmark symbol
                <input name="benchmark_symbol" maxlength="50" placeholder="e.g. BANKBEES" value="{{ $filters['benchmark_symbol'] ?? '' }}" class="{{ $field }} uppercase">
            </label>
            <label class="max-sm:col-span-2">Min {{ strtolower($days) }} (%)
                <input name="minimum" type="number" required min="60" max="100" value="{{ $filters['minimum'] }}" class="{{ $field }}">
            </label>
            <label class="col-span-2 md:col-span-1">Classification
                <select name="tag" class="{{ $field }}">
                    <option value="">All patterns</option>
                    @foreach($labels as $key => $text)<option value="{{ $key }}" @selected(($filters['tag'] ?? '') === $key)>{{ $text }}</option>@endforeach
                </select>
            </label>
            <label>Board
                <select name="board" class="{{ $field }}">
                    @foreach(['ALL' => 'All listings', 'MAIN_BOARD' => 'Main Board', 'SME' => 'SME'] as $key => $text)
                        <option value="{{ $key }}" @selected($filters['board'] === $key)>{{ $text }}</option>
                    @endforeach
                </select>
            </label>
            <label>Sector
                <select name="sector" class="{{ $field }}">
                    <option value="">All sectors</option>
                    @foreach(array_unique(array_filter([...($scan['sectors'] ?? []), $filters['sector'] ?? null])) as $sector)
                        <option @selected(($filters['sector'] ?? '') === $sector)>{{ $sector }}</option>
                    @endforeach
                </select>
            </label>
            <label class="col-span-2 md:col-span-1">Sort results
                <select name="sort" class="{{ $field }}">
                    @foreach($sorts as $key => $text)<option value="{{ $key }}" @selected($filters['sort'] === $key)>{{ $text }}</option>@endforeach
                </select>
            </label>
            <label class="col-span-2 md:col-span-1">Stock or company
                <input name="search" type="search" maxlength="100" value="{{ $filters['search'] ?? '' }}" class="{{ $field }}">
            </label>
            <label class="col-span-2 flex min-h-11 items-center gap-2 md:col-span-1">
                <input type="checkbox" name="exclude_jumps" value="1" @checked($filters['exclude_jumps']) class="size-5 accent-indigo-600"> Exclude daily moves of 30% or more
            </label>
            <button type="submit" class="min-h-11 rounded-xl bg-indigo-600 px-4 font-bold text-white">Apply filters</button>
        </form>
    </x-ui.filter-drawer>

    <nav class="phone-rail flex flex-wrap items-center gap-2" aria-label="Trading sessions">
        @foreach($periods as $length)
            <a aria-label="{{ $length }} sessions" href="{{ route(request()->route()->getName(), ['period' => $length] + Arr::except($scanQuery, ['from', 'sessions'])) }}"
               @if($filters['period'] == $length) aria-current="page" @endif
               @class(['inline-flex min-h-10 items-center justify-center rounded-xl px-3 text-sm font-semibold',
                   'bg-indigo-100 text-indigo-800 dark:bg-indigo-500/25 dark:text-indigo-200' => $filters['period'] == $length,
                   'border border-slate-200 dark:border-slate-700' => $filters['period'] != $length])>
                {{ $length }}
            </a>
        @endforeach
        <span class="text-sm text-slate-500 dark:text-slate-400">sessions</span>
    </nav>

    <details class="rounded-xl bg-slate-100 px-4 text-sm leading-relaxed dark:bg-slate-800 text-slate-600 dark:text-slate-300">
        <summary class="cursor-pointer py-3 font-bold text-slate-900 dark:text-white">How stocks qualify · {{ $filters['minimum'] }}% {{ strtolower($days) }} or more</summary>
        <div class="space-y-2 pb-4">
            <p><strong>Qualification.</strong> At least 60% of all sessions must move in the selected direction. The compounded return and fitted slope must agree. Flat days break a streak. The minimum filter narrows these results. Appearances count qualifying windows ending on the last 10 available sessions, including this one.</p>
            <p><strong>Coverage.</strong> Each stock needs a valid close on every recorded exchange session in the range plus the preceding close ({{ $date($scan['base']) }}). Incomplete counts refer to listings with a final close. The 52-week high and volume lists help detect missing days. Stocks qualify even if they never appear on either list. Official NSE closes take priority over Angel One prices. A session absent from every import cannot be identified. Backfilled or corrected prices are dated by session. Allow two minutes for imports to appear.</p>
            <p><strong>Comparisons.</strong> The market uses the mean or median of complete returns before filters. A symbol uses its own return. Sector comparisons exclude the stock itself. Excess returns are in percentage points (pp). The market and sector comparisons represent the available listings, independent of official indices. If a stock record changed after the cutoff, only the ticker identifies it. Its board and sector are unavailable and it remains in All listings.</p>
            <p><strong>Patterns.</strong> Emerging means at most two appearances with a current streak of two or more. Persistent means at least 80% appearances. Both need five observations. Multi-timeframe requires agreement over two or more of 5, 20 and 60 sessions. Outperformance and sector leadership mean beating the respective return. Losers use the reverse comparison.</p>
            <p><strong>Trend.</strong> Slope is the daily rate from a log-price regression. Stability is its R², with 0.80 or more labelled stable. Maximum drawdown is the largest fall from an earlier closing peak within the window, including the prior close. Acceleration compares mean daily moves in the trend direction between equal halves, skipping the middle day when odd. A change of at least 0.10 pp is accelerating, and a fall of at least 0.10 pp is weakening.</p>
            <p><strong>Participation.</strong> Confirmation requires at least 60% of volume on matching days and at least 1.25× volume in the second half. Overextended means at least 10% beyond the 20-session simple moving average in the trend direction. Yearly extremes require 252 sessions. A dash indicates insufficient data.</p>
        </div>
    </details>
    <section class="space-y-2 text-sm text-slate-600 dark:text-slate-300" aria-label="Price coverage">
        <div class="flex flex-wrap items-center justify-between gap-2">
            @isset($scan['withAngel'])
                <p><strong>{{ number_format($scan['withAngel']) }}</strong> of {{ number_format($scan['complete']) }} complete stock histories use Angel One prices this period.</p>
            @endisset
            @if(auth()->user()->isAdmin())
                <a class="font-semibold text-indigo-700 underline dark:text-indigo-300" href="{{ route('admin.angel.index') }}#momentum-coverage">Manage Angel One history →</a>
            @endif
        </div>
        @isset($scan['withAngel'])
            @if($scan['missingLatest'])
                <p class="rounded-xl bg-amber-500/10 p-3 text-amber-900 dark:text-amber-200">
                    {{ number_format($scan['missingLatest']) }} {{ Str::plural('stock', $scan['missingLatest']) }} with a close on {{ $date($scan['previous']) }} {{ $scan['missingLatest'] === 1 ? 'has' : 'have' }} no close on {{ $date($scan['through']) }}. The scan excludes them.
                    <a class="font-semibold underline" href="{{ route(request()->route()->getName(), ['as_of' => $scan['previous']] + $scanQuery) }}">View previous session</a>
                </p>
            @endif
        @endisset
    </section>
    @if(isset($scan['notice']))
        <p class="glass-card rounded-2xl p-5" role="status">{{ $scan['notice'] }} Try a shorter period or check the price imports.</p>
    @else
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm text-slate-600 dark:text-slate-300">
            <div>
                <strong class="text-slate-900 dark:text-white">{{ $date($scan['from']) }} – {{ $date($scan['through']) }}</strong>
                <span class="ml-1 whitespace-nowrap">· {{ $scan['incomplete'] }} incomplete</span>
            </div>
            <p>{{ $filters['benchmark'] === 'symbol' ? strtoupper($filters['benchmark_symbol']) : $benchmarks[$filters['benchmark']] }}
                <strong class="ml-1 tabular-nums">{{ $scan['benchmarkReturn'] === null ? 'No matching history' : $pct($scan['benchmarkReturn']) }}</strong>
            </p>
        </div>
        <div id="momentum-results" class="scroll-mt-28 space-y-3">
            @forelse($results as $row)
                @include('dashboard._momentum-stock')
            @empty
                <p class="glass-card rounded-2xl p-5">No matching stocks for this period and filter combination. <a class="font-bold text-indigo-600 dark:text-indigo-300" href="{{ request()->url() }}">Reset filters</a></p>
            @endforelse
            {{ $results->links() }}
        </div>
    @endif
    <p class="text-sm text-slate-500 dark:text-slate-400">Research only. Prices may include unadjusted splits or bonuses. Check corporate actions before interpreting unusually large moves.</p>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('momentum-form');
    function updateFields() {
        for (const key of ['period', 'benchmark']) {
            form.querySelectorAll('[data-' + key + ']').forEach(label => {
                const show = form.elements[key].value === label.dataset[key];
                label.hidden = !show;
                const input = label.querySelector('input');
                input.disabled = !show;
                input.required = show;
            });
        }
    }
    form.elements.period.addEventListener('change', updateFields);
    form.elements.benchmark.addEventListener('change', updateFields);
    updateFields();
})();
</script>
@endpush
