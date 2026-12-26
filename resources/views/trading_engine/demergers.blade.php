@extends('layouts.app')
@section('title', 'Demerger Scanner - InvestingIQ')

@section('content')
@php
    $field = 'mt-1 block min-w-0 w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-base dark:border-slate-700 dark:bg-slate-900';
    $dateLabel = static fn (?string $date): string => $date ? \Carbon\Carbon::parse($date)->format('j M Y') : '—';
@endphp
<div class="space-y-4">
    <section class="glass-panel rounded-2xl p-4 sm:p-5">
        <h1 class="text-xl font-black">Demerger Scanner</h1>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">Search NSE corporate actions by ex-date, or by record date when the ex-date is missing. Future dates appear once published.</p>
        <form method="GET" action="{{ route('demergers.index') }}" class="mt-4 grid grid-cols-1 items-end gap-3 sm:grid-cols-3">
            <label class="min-w-0 text-sm font-semibold">From<input type="date" required name="from" value="{{ old('from', $from->toDateString()) }}" class="{{ $field }}"></label>
            <label class="min-w-0 text-sm font-semibold">Through<input type="date" required name="to" value="{{ old('to', $to->toDateString()) }}" class="{{ $field }}"></label>
            <button class="rounded-xl bg-indigo-600 px-4 py-3 text-sm font-bold text-white">Scan demergers</button>
        </form>
        @if($errors->any() || $tooLong)
            <p role="alert" class="mt-2 text-sm text-rose-700 dark:text-rose-300">{{ $tooLong ? 'Choose a range of one year or less.' : $errors->first() }}</p>
        @endif
        <div class="mt-3 flex flex-wrap gap-2 text-sm">
            @foreach([1, 3, 6, 12] as $months)
                <a class="rounded-xl bg-indigo-50 px-3 py-2 font-semibold text-indigo-800 dark:bg-indigo-950 dark:text-indigo-200" href="{{ route('demergers.index', ['from' => $today->toDateString(), 'to' => $today->addMonthsNoOverflow($months)->toDateString()]) }}">Next {{ $months }} {{ $months === 1 ? 'month' : 'months' }}</a>
            @endforeach
        </div>
    </section>
    @if($result)
        @if($result['failed'])
            <p role="alert" class="rounded-xl bg-amber-100 p-3 text-sm text-amber-900">NSE could not be reached or returned an unexpected response. {{ $result['checked'] ? 'Showing saved results.' : 'Try again later or check the exchange calendar.' }}</p>
        @endif
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <a target="_blank" rel="noopener noreferrer" class="font-bold underline" href="{{ \App\Services\Insights\DemergerScanner::CALENDAR }}">NSE corporate actions ↗</a>
            @if($result['checked'])<span>Checked {{ $result['checked'] }} IST · cached for 10 minutes</span>@endif
        </div>
        @if($result['rows'])
            @php($confirmed = collect($result['rows'])->where('kind', 'Demerger')->count())
            <p class="text-sm"><strong>{{ $confirmed }} {{ \Illuminate\Support\Str::plural('demerger', $confirmed) }}</strong>
                @if(count($result['rows']) > $confirmed)
                    · {{ count($result['rows']) - $confirmed }} to verify. “Check scheme” marks an arrangement that may involve a demerger.
                @endif
            </p>
            <x-ui.data-table label="Demerger dates" caption="Demerger dates" export-name="demergers" data-mobile-layout="expanded">
                <thead><tr class="text-left text-xs uppercase">
                    @foreach(['Stock', 'Ex-date', 'Record date', 'NSE purpose'] as $title)<th class="px-4 py-3">{{ $title }}</th>@endforeach
                </tr></thead>
                <tbody>
                    @foreach($result['rows'] as $row)
                        <tr class="border-t border-slate-200 text-sm dark:border-slate-800">
                            <td class="px-4 py-3" data-label="Stock"><strong class="text-base">{{ $row['symbol'] }}</strong><div>{{ $row['name'] }}</div></td>
                            <td class="px-4 py-3 font-semibold" data-label="Ex-date">{{ $dateLabel($row['ex']) }}</td>
                            <td class="px-4 py-3" data-label="Record date">{{ $dateLabel($row['record']) }}</td>
                            <td class="px-4 py-3" data-label="NSE purpose"><strong class="block text-indigo-700 dark:text-indigo-300">{{ $row['kind'] }}</strong>{{ $row['purpose'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </x-ui.data-table>
        @elseif($result['checked'])
            <p class="glass-panel rounded-xl p-4">No published demerger dates or schemes found for this range.</p>
        @endif
    @endif
    <section class="glass-panel rounded-2xl p-4">
        <h2 class="font-bold">Recent demerger filings</h2>
        <p class="text-sm text-slate-600 dark:text-slate-300">Latest saved NSE and BSE mentions from the past 90 days, independent of the date filter. A filing date does not confirm a demerger date.</p>
        @forelse($filings as $filing)
            <article class="mt-3 border-t border-slate-200 pt-3 text-sm dark:border-slate-700">
                <strong>{{ $filing->stock?->symbol }}</strong> · {{ $filing->event_date->format('j M Y') }}
                <p>{{ $filing->headline }}</p>
                @if(preg_match('~^https?://~i', $filing->url ?? ''))<a class="font-semibold underline" href="{{ $filing->url }}" target="_blank" rel="noopener noreferrer">Read filing ↗</a>@endif
            </article>
        @empty
            <p class="mt-3 text-sm">No recent demerger filings on file.</p>
        @endforelse
    </section>
</div>
@endsection
