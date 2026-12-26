@extends('layouts.app')

@section('title', 'Investment scanner - InvestingIQ')
@section('content')
@php
    $scope = $module === 'watchlists' ? 'Watchlist' : 'Portfolio';
    $field = 'mt-1 block w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm font-medium dark:border-slate-700 dark:bg-slate-900';
    $running = $state['state'] === 'running';
@endphp
<div class="space-y-4">
    @include('insights._scanner-tabs')
    <section class="glass-panel space-y-3 rounded-2xl p-4">
        <h1 class="text-xl font-black">{{ $scope }} scanner</h1>
        @if($selection)
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                <form method="GET" action="{{ route($module.'.scanner') }}" class="min-w-0 grow">
                    <label class="text-sm font-bold">{{ $scope }}
                        <select name="selection" class="{{ $field }}" onchange="this.form.submit()">
                            @foreach($choices as $choice)
                                <option value="{{ $choice->id }}" @selected($selection === $choice->id)>{{ $choice->name }}</option>
                            @endforeach
                        </select>
                    </label>
                </form>
                <button type="button" id="run-scan" data-run="{{ route($module.'.scanner.run', $selection) }}" data-status="{{ route($module.'.scanner.status', $selection) }}"
                    @disabled($stocks->isEmpty() || $running) class="rounded-xl bg-indigo-600 px-5 py-3 text-sm font-bold text-white disabled:opacity-60">
                    Scan {{ $stocks->count() }} {{ \Illuminate\Support\Str::plural('stock', $stocks->count()) }}
                </button>
            </div>
            <p id="scan-status" class="text-sm font-semibold" role="status">
                @if($stocks->isEmpty())No stocks to scan. {{ $scope === 'Portfolio' ? 'Only current equity holdings are included.' : 'Add stocks to this watchlist.' }}
                @elseif($running){{ $state['stage'] }}…
                @elseif($state['state'] === 'failed')Scan interrupted. Try again to refresh saved events.
                @elseif($state['state'] === 'done')Last scan · {{ $state['finished'] }} IST
                @else Run a scan to refresh saved filings, news, sentiment and deals. @endif
            </p>
            @if(!empty($state['warnings']))
                <details class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                    <summary class="cursor-pointer font-bold">Partial update · view warnings</summary>
                    @foreach($state['warnings'] as $warning)<p>{{ $warning }}</p>@endforeach
                </details>
            @endif
            @if(!empty($state['sources']))
                <details class="text-sm">
                    <summary class="cursor-pointer font-semibold">Source status</summary>
                    @foreach($state['sources'] as $source)
                        <p class="mt-1">{{ $source['label'] }} · {{ $source['ok'] ? 'Checked' : 'Unavailable' }} {{ $source['note'] }}</p>
                    @endforeach
                </details>
            @endif
        @else
            <p>Create a {{ strtolower($scope) }} and add stocks to start scanning.</p>
        @endif
    </section>
    @if($stocks->isNotEmpty())
        <form class="grid grid-cols-2 items-end gap-3 text-sm font-bold lg:grid-cols-5" method="GET" action="{{ route($module.'.scanner') }}">
            <input type="hidden" name="selection" value="{{ $selection }}">
            <label class="min-w-0">Stock
                <select name="stock" class="{{ $field }}"><option value="">All stocks</option>
                    @foreach($stocks as $stock)<option value="{{ $stock->id }}" @selected((int) $stockId === $stock->id)>{{ $stock->symbol }}</option>@endforeach
                </select>
            </label>
            <label class="min-w-0">Event
                <select name="type" class="{{ $field }}">
                    @foreach($types as $key => $label)<option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>@endforeach
                </select>
            </label>
            <label class="min-w-0">Sentiment
                <select name="sentiment" class="{{ $field }}">
                    @foreach(['all', 'positive', 'negative', 'neutral', 'unscored'] as $value)<option value="{{ $value }}" @selected($sentiment === $value)>{{ ucfirst($value) }}</option>@endforeach
                </select>
            </label>
            <label class="min-w-0">Period
                <select name="days" class="{{ $field }}">
                    @foreach([1, 7, 14, 30, 90] as $value)<option value="{{ $value }}" @selected($days === $value)>{{ $value === 1 ? 'Today' : "Last $value days" }}</option>@endforeach
                </select>
            </label>
            <button class="col-span-2 rounded-xl bg-emerald-700 px-4 py-3 text-white lg:col-span-1">Filter events</button>
        </form>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <strong>{{ number_format($events->total()) }} {{ \Illuminate\Support\Str::plural('event', $events->total()) }}</strong>
            <a class="text-sm font-semibold underline" href="{{ route($module.'.scanner', ['selection' => $selection]) }}">Reset filters</a>
        </div>
        <p class="text-sm text-slate-600 dark:text-slate-300">Scans check the latest feeds for all stocks above. Older events depend on saved history. Major filings score at least 4 out of 5. Topics and sentiment are automated estimates.</p>
        <div class="glass-panel divide-y divide-slate-200 rounded-2xl dark:divide-slate-700">
            @forelse($events as $event)
                @php
                    $score = $event->sentiment;
                    $tone = $score > 0 ? 'text-emerald-700 dark:text-emerald-400' : ($score < 0 ? 'text-rose-700 dark:text-rose-400' : 'text-slate-500 dark:text-slate-300');
                @endphp
                <article class="grid min-w-0 gap-2 p-4 lg:grid-cols-[12rem_minmax(0,1fr)_10rem] lg:gap-4">
                    <div>
                        <a href="{{ route('insights.stock', $event->stock->symbol) }}" class="text-base font-extrabold underline decoration-dotted underline-offset-4">{{ $event->stock->symbol }}</a>
                        <div class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $event->event_date->format('j M Y') }} · {{ $event->publisher }}</div>
                    </div>
                    <div class="min-w-0 space-y-1 break-words">
                        <div class="text-xs font-bold text-indigo-700 dark:text-indigo-300">{{ $types[$event->source] ?? 'News' }} · {{ ucfirst(str_replace('_', ' ', $event->category ?? 'general')) }}</div>
                        <h2 class="font-semibold">{{ $event->headline }}</h2>
                        @if($event->detail && !str_contains($event->headline, $event->detail))
                            <details class="text-sm"><summary class="cursor-pointer">Details</summary>{{ $event->detail }}</details>
                        @endif
                        @if(preg_match('~^https?://~i', $event->url ?? ''))<a class="inline-block py-1 text-sm font-bold underline" href="{{ $event->url }}" target="_blank" rel="noopener noreferrer">Open source ↗</a>@endif
                    </div>
                    <div class="text-sm">
                        <strong class="{{ $tone }}">{{ $score === null ? 'Unscored' : ($score > 0 ? 'Positive' : ($score < 0 ? 'Negative' : 'Neutral')) }}</strong>
                        @if($event->importance) · {{ $event->importance }}/5 importance @endif
                        <p>{{ $event->sentiment_reason }}</p>
                    </div>
                </article>
            @empty
                <p class="p-4 text-sm">No saved events match these filters.</p>
            @endforelse
        </div>
        {{ $events->links() }}
    @endif
</div>
@endsection

@push('scripts')
<script>
(() => {
    const scan = document.getElementById('run-scan');
    if (!scan) return;
    const status = document.getElementById('scan-status');
    const check = async (start = false) => {
        try {
            const response = await fetch(start ? scan.dataset.run : scan.dataset.status, {
                method: start ? 'POST' : 'GET',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            });
            if (!response.ok) throw new Error();
            const progress = await response.json();
            if (progress.state === 'running') {
                status.textContent = progress.stage + '…';
                setTimeout(check, 3000);
                return;
            }
            if (progress.state !== 'done') throw new Error();
            const next = new URL(location.href);
            next.searchParams.delete('page');
            next.searchParams.set('selection', @json($selection));
            location.replace(next);
        } catch {
            status.textContent = 'Could not confirm the scan. Reload to check progress or try again later.';
            scan.disabled = false;
        }
    };
    scan.addEventListener('click', () => {
        scan.disabled = true;
        status.textContent = 'Checking the latest feeds…';
        check(true);
    });
    if (@json($running)) check();
})();
</script>
@endpush
