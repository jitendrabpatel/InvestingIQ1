@extends('layouts.app')

@section('title', 'Timeframe Breakouts - InvestingIQ')

@php
    $field = 'block min-h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-2 text-base font-medium sm:px-3 text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white';
    $dateLabel = static fn (string $date): string => \Illuminate\Support\Carbon::parse($date)->format('j M Y');
    $dates = $scan['dates'] ?? [];
    $days = $windows[$frame];
@endphp

@section('content')
<div class="space-y-4 text-slate-900 dark:text-white">
    @include('trading_engine._tabs', ['count' => $results?->total()])

    <header class="flex flex-wrap items-center justify-between gap-2">
        <div>
            <h1 class="text-xl font-black tracking-tight sm:text-2xl">Timeframe Breakouts</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300 {{ $scan ? 'hidden sm:block' : '' }}">Find stocks that closed above the highest price of the previous 1, 5, 21 or 252 trading sessions.</p>
        </div>
        @if($dates)
            <span class="rounded-lg bg-slate-100 px-3 py-2 text-sm font-semibold dark:bg-slate-800">Latest close · {{ $dateLabel($dates[0]) }}</span>
        @endif
    </header>

    <form method="GET" action="{{ route('trading-engine.breakouts') }}" class="glass-panel grid grid-cols-2 items-end gap-2 rounded-2xl p-3 sm:grid-cols-[1fr_2fr_auto] sm:gap-3 sm:p-4">
        <input type="hidden" name="scan" value="1">
        <input type="hidden" name="frame" value="{{ $frame }}">
        <label class="flex min-w-0 flex-col gap-1 text-sm font-semibold">
            Board
            <select name="market_category" class="{{ $field }}">
                @foreach($boards as $key => $label)
                    <option value="{{ $key }}" @selected($key === $board)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label class="flex min-w-0 flex-col gap-1 text-sm font-semibold">
            Stock or company
            <input type="search" name="search" maxlength="50" value="{{ $search }}" placeholder="All stocks" class="{{ $field }}">
        </label>
        <button type="submit" class="col-span-2 inline-flex min-h-11 items-center sm:col-span-1 justify-center gap-2 rounded-xl bg-indigo-600 px-5 font-bold text-white hover:bg-indigo-500">
            <x-ui.icon name="target" class="size-5" /> Run scan
        </button>
    </form>

    <nav id="periods" aria-label="Breakout timeframes" class="grid scroll-mt-20 grid-cols-2 gap-2 sm:grid-cols-4">
        @foreach($windows as $key => $length)
            <a href="{{ route('trading-engine.breakouts', ['scan' => 1, 'market_category' => $board, 'search' => $search, 'frame' => $key]) }}#periods"
                @if($scan && $key === $frame) aria-current="page" @endif
                @class([
                    'flex items-center justify-between gap-1 rounded-xl border p-3 transition-colors',
                    'border-indigo-600 bg-indigo-600 text-white' => $scan && $key === $frame,
                    'border-slate-200 bg-white hover:border-indigo-400 dark:border-slate-700 dark:bg-slate-900' => ! $scan || $key !== $frame,
                ])>
                <span class="text-base font-bold">{{ ucfirst($key) }}
                    <span class="block text-xs font-medium opacity-85">{{ $length }} {{ \Illuminate\Support\Str::plural('session', $length) }}</span>
                </span>
                @if($scan)
                    <span class="text-xl font-bold tabular-nums">{{ $scan['eligible'][$key] ? number_format($scan['counts'][$key]) : '—' }}</span>
                @else
                    <x-ui.icon name="trend" class="size-5 text-indigo-500 dark:text-indigo-300" />
                @endif
            </a>
        @endforeach
    </nav>

    @if(! $scan)
        <p class="text-sm text-slate-600 dark:text-slate-300">Run once to check all four periods, or choose a period to open its list. A stock can appear in several lists.</p>
    @elseif(! $dates)
        <p class="glass-panel rounded-2xl p-5">No daily closing prices are available yet.</p>
    @elseif(! isset($dates[$days]))
        <p class="rounded-xl bg-amber-50 p-4 text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">{{ ucfirst($frame) }} needs {{ $days + 1 }} sessions including the latest close. Only {{ count($dates) }} recorded so far.</p>
    @elseif(! $scan['eligible'][$frame])
        <p class="rounded-xl bg-amber-50 p-4 text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">No {{ $boards[$board] }} stocks have a latest close and a complete set of highs for this period.</p>
    @else
        <section aria-label="Breakout results" class="space-y-2">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-lg font-bold">{{ ucfirst($frame) }} · {{ number_format($results->total()) }} {{ \Illuminate\Support\Str::plural('match', $results->total()) }}</h2>
                <p class="text-sm text-slate-600 dark:text-slate-300">Prior high · {{ $dateLabel($dates[$days]) }}@if($days > 1) – {{ $dateLabel($dates[1]) }}@endif</p>
            </div>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ number_format($scan['eligible'][$frame]) }} {{ $boards[$board] }} {{ \Illuminate\Support\Str::plural('stock', $scan['eligible'][$frame]) }} checked. Largest breakouts first.</p>
            @if($results->isEmpty())
                <p class="glass-panel rounded-2xl p-5">No breakouts match this selection. Try another period or change the search.</p>
            @else
                <x-ui.data-table label="Timeframe breakouts" :sortable="false" data-mobile-layout="expanded" data-swipe-columns="3,4,5">
                    <thead class="bg-slate-100 text-right text-xs text-slate-600 dark:bg-slate-900 dark:text-slate-300">
                        <tr>
                            @foreach(['Stock', 'Above high', 'Close', 'Prior high', 'Volume', 'Breakouts'] as $label)
                                <th scope="col" class="px-4 py-3 first:text-left">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 text-right dark:divide-slate-800">
                        @foreach($results as $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/60">
                                <td class="px-4 py-3 text-left">
                                    <div class="flex flex-wrap items-center gap-1">
                                        <strong class="text-base">{{ $row['symbol'] }}</strong>
                                        <x-ui.stock-chart-link :symbol="$row['symbol']" />
                                    </div>
                                    <span class="block max-w-64 whitespace-normal text-sm text-slate-600 dark:text-slate-300">{{ $row['company_name'] }}</span>
                                </td>
                                <td class="px-4 py-3 font-bold text-emerald-700 dark:text-emerald-300">{{ $row['above'] < 0.005 ? '<0.01' : '+'.number_format($row['above'], 2) }}%</td>
                                <td class="px-4 py-3 font-semibold">₹{{ number_format($row['close'], 2) }}</td>
                                <td class="px-4 py-3">₹{{ number_format($row['high'], 2) }}</td>
                                <td class="px-4 py-3">{{ $row['volume'] === null ? '—' : number_format($row['volume']) }}</td>
                                <td class="px-4 py-3 text-sm font-semibold">{{ collect(array_keys($row['highs']))->map(fn ($key) => ucfirst($key))->join(' · ') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.data-table>
                {{ $results->links() }}
            @endif
        </section>
    @endif
    @if($scan)
        <p class="text-xs text-slate-600 dark:text-slate-400">Based on saved daily prices. A dash means insufficient history. Splits and bonuses can affect comparisons. Scans may reuse results for up to 90 seconds.</p>
    @endif
</div>
@endsection
