@extends('layouts.app')

@section('title', 'Angel One history - InvestingIQ')

@section('content')
<div class="mx-auto max-w-5xl space-y-5">
    <header class="space-y-2">
        <a href="{{ route('admin.imports.index') }}" class="text-sm font-bold text-indigo-600 dark:text-indigo-300">← Data imports</a>
        <h1 class="text-2xl font-black">Angel One history</h1>
        <p class="text-sm text-slate-600 dark:text-slate-300">Private admin charts and calculated 52-week highs. Downloads stay on this server, separate from subscriber data and official NSE records.</p>
    </header>
    <section class="glass-card space-y-4 rounded-2xl p-4 sm:p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="font-bold">NSE daily prices</h2>
                <p class="text-sm text-slate-600 dark:text-slate-300">{{ $source }} · {{ $configured ? 'Credentials configured' : 'Setup required' }}</p>
            </div>
            <a class="text-sm font-bold text-indigo-600 underline dark:text-indigo-300" href="{{ route('admin.settings.index', ['group' => 'brokers']) }}">Broker settings</a>
        </div>
        @if(!$enabled)
            <p class="rounded-xl bg-amber-500/10 p-3 text-sm">{{ config('app.env') === 'production' ? 'Run the database migrations on this server to enable history.' : 'Downloads are disabled outside production. Open Data imports on the live portal.' }}</p>
        @else
            <form method="POST" action="{{ route('admin.angel.start') }}" class="space-y-4">
                @csrf
                <label class="block text-sm font-semibold">Stock symbols <span class="font-normal text-slate-500">(up to 50, separated by commas or spaces)</span>
                    <textarea name="symbols" required rows="2" maxlength="1600" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white p-3 text-base uppercase dark:border-slate-700 dark:bg-slate-900" placeholder="SBIN, RELIANCE, TCS">{{ old('symbols') }}</textarea>
                </label>
                @error('symbols')<p role="alert" class="text-sm text-rose-600">{{ $message }}</p>@enderror
                <div class="flex flex-wrap items-end gap-4">
                    <label class="text-sm font-semibold">History
                        <select class="mt-1 block rounded-xl border border-slate-300 bg-white px-3 py-2 text-base dark:border-slate-700 dark:bg-slate-900" name="years">
                            @foreach([1,3,5,10,15,20] as $years)
                                <option value="{{ $years }}" @selected((int) old('years', 5) === $years)>{{ $years }} {{ Str::plural('year', $years) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="daily" value="1" @checked(old('daily')) class="size-5"> Update after 6 pm IST on weekdays</label>
                    <button @disabled(!$configured) class="min-h-11 rounded-xl bg-indigo-600 px-5 py-2 font-bold text-white disabled:opacity-50">Queue download</button>
                </div>
                <p class="text-sm text-slate-600 dark:text-slate-300">Prices arrive newest first, subject to listing date and broker coverage. Requeuing a symbol restarts the selected range and keeps previous candles. Choose at least 3 years for a useful 52-week comparison.</p>
            </form>
        @endif
    </section>
    @if($enabled)
        <div id="angel-progress" class="scroll-mt-24" data-url="{{ route('admin.angel.progress', ['page' => $items->currentPage()]) }}">
            @include('admin.imports.angel-progress')
        </div>
        <p id="angel-poll-error" class="text-sm text-amber-700 dark:text-amber-300" role="status"></p>
    @endif
    @if($selected)
        <section class="glass-card space-y-3 rounded-2xl p-4 scroll-mt-24" id="highs">
            <h2 class="text-lg font-bold">{{ $selected->symbol }} · Calculated 52-week highs ({{ count($highs) }})</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300">A new high exceeds every reported high in the previous 364 days. A full lookback and at least 200 prior sessions are required. Missing data and corporate actions can affect these results. Reload after the download finishes.</p>
            @if($highs)
                <div class="max-h-96 overflow-auto">
                    <table class="w-full text-right text-sm tabular-nums">
                        <thead class="sticky top-0 bg-slate-100 dark:bg-slate-800">
                            <tr><th class="p-2 text-left">Date</th><th class="p-2">High ₹</th><th class="p-2">Close ₹</th><th class="p-2">Previous high ₹</th><th class="p-2">Previous date</th></tr>
                        </thead>
                        <tbody>
                            @foreach($highs as $high)
                                <tr class="border-t border-slate-200 dark:border-slate-800">
                                    <td class="whitespace-nowrap p-2 text-left">{{ $high['date'] }}</td>
                                    <td class="p-2 font-bold text-emerald-600">{{ number_format($high['high'], 2) }}</td>
                                    <td class="p-2">{{ number_format($high['close'], 2) }}</td>
                                    <td class="p-2">{{ number_format($high['previous'], 2) }}</td>
                                    <td class="whitespace-nowrap p-2">{{ $high['previous_date'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p>No qualifying highs in the available history.</p>
            @endif
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
(() => {
    const panel = document.getElementById('angel-progress');
    if (!panel) return;
    const message = document.getElementById('angel-poll-error');
    async function refresh() {
        if (!document.hidden && !panel.contains(document.activeElement)) {
            const timeout = new AbortController();
            const timer = setTimeout(() => timeout.abort(), 10000);
            try {
                const response = await fetch(panel.dataset.url, {signal: timeout.signal, cache: 'no-store'});
                if (!response.ok || response.redirected) throw new Error();
                const html = await response.text();
                if (!html.includes('data-angel-status')) throw new Error();
                if (!panel.contains(document.activeElement)) panel.innerHTML = html;
                message.textContent = '';
            } catch {
                message.textContent = 'Progress unavailable. Retrying automatically. Reload if your session expired.';
            } finally {
                clearTimeout(timer);
            }
        }
        setTimeout(refresh, panel.querySelector('[data-pending="yes"]') ? 5000 : 60000);
    }
    setTimeout(refresh, 5000);
})();
</script>
@endpush
