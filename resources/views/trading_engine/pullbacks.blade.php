@extends('layouts.app')

@section('title', '52W Pullbacks - Breakout Scanner - InvestingIQ')

@php
    $field = 'mt-1 block w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white';
    $dateLabel = static fn (string $date): string => \Illuminate\Support\Carbon::parse($date)->format('j M Y');
    $latest = $filters['mode'] === 'latest';
    $lowest = $filters['mode'] === 'lowest';
    $periodLabel = $filters['period'] === 'custom' ? $filters['days'].' '.\Illuminate\Support\Str::plural('day', $filters['days']) : $periods[$filters['period']];
@endphp

@section('content')
<div class="space-y-4 sm:space-y-5">
    @include('trading_engine._tabs', ['count' => $results->total()])

    <header class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-black sm:text-2xl tracking-tight text-slate-900 dark:text-white">Pullbacks from 52-week highs</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">A fall from ₹200 to ₹180 is a 10% drop.</p>
        </div>
        @if($scanDate)
            <span class="rounded-lg bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-200">Daily closes through {{ $dateLabel($scanDate) }}</span>
        @endif
    </header>

    <x-ui.filter-drawer id="pullback-filters" label="Pullback filters"
        :context="$dateLabel($asOf).' · '.$marketCategories[$filters['market_category']]"
        :defaults="['mode' => 'latest', 'period' => 'month', 'days' => null, 'as_of' => $today, 'market_category' => 'MAIN_BOARD', 'search' => null, 'min_drop' => 0, 'max_drop' => 100, 'sort' => 'drop']">
    <form method="GET" action="{{ route('trading-engine.pullbacks') }}" class="glass-panel rounded-2xl p-4">
        @if($errors->any())
            <div role="alert" class="mb-3 text-sm font-bold text-rose-700 dark:text-rose-300">
                @foreach($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif
        <div class="grid grid-cols-2 gap-3 text-xs font-bold text-slate-700 xl:grid-cols-4 dark:text-slate-200">
            <label class="col-span-2 sm:col-span-1">Compare with
                <select name="mode" class="{{ $field }}">
                    <option value="latest" @selected(old('mode', $filters['mode']) === 'latest')>As-of close after a high</option>
                    <option value="after" @selected(old('mode', $filters['mode']) === 'after')>End-of-period close</option>
                    <option value="lowest" @selected(old('mode', $filters['mode']) === 'lowest')>Lowest close in period</option>
                </select>
            </label>
            <label>As of
                <select name="as_of" class="{{ $field }} max-sm:px-1.5 max-sm:text-xs">
                    @foreach($asOfDates as $day)
                        <option value="{{ $day }}" @selected(old('as_of', $asOf) === $day)>{{ $dateLabel($day) }}</option>
                    @endforeach
                </select>
            </label>
            <label>Period
                <select name="period" class="{{ $field }}">
                    @foreach($periods as $key => $label)
                        <option value="{{ $key }}" @selected(old('period', $filters['period']) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label data-custom-period>Days (1–364)
                <input type="number" name="days" min="1" max="364" step="1" class="{{ $field }}" value="{{ is_scalar(old('days')) ? old('days') : $filters['days'] }}">
            </label>
            @foreach(['min_drop' => 'Minimum drop (%)', 'max_drop' => 'Maximum drop (%)'] as $key => $label)
                <label>{{ $label }}
                    <input type="number" required name="{{ $key }}" min="0" max="100" step="0.01" class="{{ $field }}" value="{{ is_scalar(old($key)) ? old($key) : $filters[$key] }}">
                </label>
            @endforeach
            <label>Board
                <select name="market_category" class="{{ $field }} max-sm:px-1.5 max-sm:text-xs">
                    @foreach($marketCategories as $key => $label)
                        <option value="{{ $key }}" @selected(old('market_category', $filters['market_category']) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="col-span-2 sm:col-span-1">Search
                <input name="search" data-instrument-suggestions="stock" placeholder="Symbol or company" maxlength="50" class="{{ $field }}" value="{{ is_scalar(old('search')) ? old('search') : $filters['search'] }}">
            </label>
            <label class="col-span-2 sm:col-span-1">Sort results by
                <select name="sort" class="{{ $field }}">
                    @foreach($sorts as $key => $label)
                        <option value="{{ $key }}" @selected(old('sort', $filters['sort']) === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <div data-desktop-actions class="col-span-2 flex items-end gap-3 sm:col-span-1">
                <button type="submit" class="min-h-10 flex-1 rounded-xl bg-violet-600 px-4 py-2 text-sm font-bold text-white hover:bg-violet-700">Scan</button>
                <a class="px-2 py-3 hover:underline" href="{{ route('trading-engine.pullbacks') }}">Reset</a>
            </div>
        </div>
        <details class="mt-3 text-xs leading-relaxed text-slate-600 dark:text-slate-300">
            <summary class="cursor-pointer font-semibold">How are highs and dates compared?</summary>
            <p class="mt-2">The as-of close uses each stock’s most recent high within the selected period. A new high on the as-of date resets the period, so the stock drops out until a later close.</p>
            <p class="mt-2">The other modes check each recorded high in the preceding 52 weeks once the full period has elapsed. A stock can appear more than once. The lowest close excludes the high day. If the period ends on a day with no session, the end-of-period price uses the next recorded session within six days.</p>
            <p class="mt-2">Weeks are seven calendar days. Months end on the corresponding date or the last day of a shorter month.</p>
        </details>
    </form>
    </x-ui.filter-drawer>
    <script>
        (() => {
            const days = document.querySelector('[data-custom-period]');
            const period = days.closest('form').elements.period;
            const input = days.querySelector('input');
            const updatePeriod = () => {
                days.hidden = input.disabled = period.value !== 'custom';
                input.required = !input.disabled;
            };
            period.addEventListener('change', updatePeriod);
            updatePeriod();
        })();
    </script>

    @if($scanDate)
        <section aria-label="Scan results" class="space-y-3">
            @if($scanDate !== $asOf)
                <p class="text-sm text-amber-800 dark:text-amber-300">Today's close is unavailable. The scan uses the latest recorded session, {{ $dateLabel($scanDate) }}.</p>
            @endif
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ number_format($results->total()) }} {{ \Illuminate\Support\Str::plural($latest ? 'stock' : 'high', $results->total()) }} · {{ $filters['min_drop'] }}–{{ $filters['max_drop'] }}% below high</h2>
                <span class="text-xs text-slate-600 dark:text-slate-300">{{ $dateLabel($from) }} – {{ $dateLabel($scanDate) }} · {{ $latest ? 'As-of close' : ($lowest ? 'Lowest close within ' : 'Close after ').$periodLabel }}</span>
            </div>
            @if($gaps !== [])
                <details class="rounded-xl bg-amber-50 px-4 py-3 text-xs text-amber-900 dark:bg-amber-500/10 dark:text-amber-200">
                    <summary class="cursor-pointer font-semibold">{{ count($gaps) }} price {{ count($gaps) === 1 ? 'session has' : 'sessions have' }} no recorded 52-week highs. Coverage may be incomplete.</summary>
                    <p class="mt-2">{{ collect($gaps)->map($dateLabel)->join(', ') }}</p>
                </details>
            @endif
            @if($missing)
                <p class="text-sm text-amber-800 dark:text-amber-300">{{ number_format($missing) }} excluded because the high or comparison close was missing or invalid.</p>
            @endif
            @if($results->isEmpty())
                <p class="glass-panel rounded-2xl p-6 text-sm text-slate-600 dark:text-slate-300">
                    No matching pullbacks. Try a wider percentage range or another period. Only highs with a later close can qualify.
                </p>
            @else
                <x-ui.data-table label="Pullbacks from 52-week highs" export-name="52w-pullbacks" :sortable="false" data-mobile-layout="expanded">
                    <thead class="bg-slate-100 text-xs text-slate-600 dark:bg-slate-900 dark:text-slate-300">
                        <tr>
                            @foreach(['Stock', 'Below high', 'Close', 'Close date', '52W high', 'High date', 'Days elapsed'] as $label)
                                <th scope="col" class="px-4 py-3 text-right first:text-left">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 text-right text-slate-800 dark:divide-slate-800 dark:text-slate-200">
                        @foreach($results as $row)
                            <tr class="hover:bg-slate-50 dark:hover:bg-slate-800/60">
                                <td class="px-4 py-3 text-left">
                                    <a class="font-bold text-indigo-700 hover:underline dark:text-indigo-300" href="{{ route('dashboard', ['date' => $row->trade_date, 'search' => $row->symbol, 'category' => $filters['market_category']]) }}">{{ $row->symbol }}</a>
                                    <x-ui.stock-chart-link :symbol="$row->symbol" />
                                    <span class="block max-w-60 whitespace-normal text-xs text-slate-600 dark:text-slate-400">{{ $row->company_name }}</span>
                                </td>
                                <td class="px-4 py-3 font-bold text-rose-700 dark:text-rose-300">{{ number_format($row->drop_pct, 2) }}%</td>
                                <td class="px-4 py-3 font-semibold">₹{{ number_format($row->close, 2) }}</td>
                                <td class="px-4 py-3">{{ $dateLabel($row->bar_date) }}</td>
                                <td class="px-4 py-3">₹{{ number_format($row->high_price, 2) }}</td>
                                <td class="px-4 py-3">{{ $dateLabel($row->trade_date) }}</td>
                                <td class="px-4 py-3">{{ (int) \Carbon\CarbonImmutable::parse($row->trade_date)->diffInDays($row->bar_date) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-ui.data-table>
                {{ $results->links() }}
            @endif
            <p class="text-xs text-slate-600 dark:text-slate-400">The reference price is the higher of the archived 52-week high and that day’s recorded high. Splits, bonuses and gaps in the archive can affect comparisons.</p>
        </section>
    @else
        <p class="glass-panel rounded-2xl p-6 text-sm text-slate-700 dark:text-slate-300">No daily closing prices available yet. Pullbacks will appear once daily price data is imported.</p>
    @endif
</div>
@endsection
