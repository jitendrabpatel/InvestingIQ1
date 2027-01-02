@extends('layouts.app')

@section('title', 'Angel One history - InvestingIQ')

@section('content')
@php
    $selectedSource = old('source', ($stats['unique_symbols'] ?? 0) > 0 ? '52wh' : 'manual');
@endphp
<div class="mx-auto max-w-4xl space-y-4" id="momentum-coverage">
    <header class="space-y-1">
        <a href="{{ route('admin.imports.index') }}" class="text-sm font-semibold text-indigo-700 dark:text-indigo-300">← Data imports</a>
        <h1 class="text-2xl font-bold">Angel One history</h1>
        <p class="text-sm text-slate-600 dark:text-slate-300">Update charts, scans, portfolios and stock reports together. Official NSE prices take priority.</p>
    </header>
    @if(!$enabled)
        <p class="rounded-xl bg-amber-500/10 p-4">{{ config('app.env') === 'production' ? 'Run the database migrations on this server to enable history.' : 'Downloads are disabled outside production. Open Data imports on the live portal.' }}</p>
    @else
        <p id="angel-poll-error" class="empty:hidden text-sm text-amber-700 dark:text-amber-300" role="status"></p>
        <div id="angel-progress" class="scroll-mt-24" data-tick="{{ route('admin.angel.tick') }}" data-url="{{ route('admin.angel.progress', ['page' => $items->currentPage(), 'filter' => $filter]) }}">
            @include('admin.imports.angel-progress')
        </div>
        <details id="angel-advanced" class="glass-card scroll-mt-24 rounded-2xl p-4 sm:p-5" @if($errors->any()) open @endif>
            <summary class="cursor-pointer font-semibold">Advanced options</summary>
            <div class="mt-4 space-y-4">
                @include('admin.imports.angel-scheduler')
                <details id="angel-connection" class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                    <summary class="cursor-pointer font-semibold">Broker connection &amp; stock directory</summary>
                    <p class="text-sm">{{ $source }} · {{ $configured ? 'Credentials configured' : 'Setup required' }}</p>
                    <form method="POST" action="{{ route('admin.angel.check') }}" class="flex flex-wrap items-center gap-3 text-sm font-semibold">
                        @csrf
                        <button class="min-h-11 rounded-xl border border-slate-300 px-4" data-loading-label="Checking…">Test saved Angel One settings</button>
                        <a class="text-indigo-700 underline dark:text-indigo-300" href="{{ route('admin.settings.index', ['group' => 'brokers']) }}">Broker settings</a>
                    </form>
                    <form method="POST" action="{{ route('admin.fund-flows.refresh-ipos') }}">
                        @csrf
                        <input type="hidden" name="from" value="angel-history">
                        <button class="min-h-11 text-sm font-semibold text-indigo-700 underline dark:text-indigo-300" data-loading-label="Queueing refresh…">Refresh NSE directory</button>
                    </form>
                </details>
                <details class="space-y-4 rounded-xl border border-slate-200 p-4 dark:border-slate-700" @if($errors->any()) open @endif>
                    <summary class="cursor-pointer font-semibold">Custom stocks or history length</summary>
                    <form method="POST" action="{{ route('admin.angel.start') }}" class="space-y-4" id="angel-queue-form">
                        @csrf
                        <fieldset class="space-y-2">
                            <legend class="text-sm font-semibold">Download a specific list</legend>
                            <div class="flex flex-wrap gap-3">
                                <label data-source-option="52wh" class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">
                                    <input type="radio" name="source" value="52wh" @checked($selectedSource === '52wh') class="size-4 accent-indigo-600">
                                    From 52-week high list
                                </label>
                                <label data-source-option="manual" class="flex cursor-pointer items-center gap-2 rounded-xl border border-slate-300 px-3 py-2 text-sm font-semibold dark:border-slate-700">
                                    <input type="radio" name="source" value="manual" @checked($selectedSource === 'manual') class="size-4 accent-indigo-600">
                                    Custom symbols (no limit)
                                </label>
                            </div>
                        </fieldset>

                        <div id="angel-source-52wh" class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900 @if($selectedSource !== '52wh') hidden @endif">
                            <div class="flex flex-wrap items-end gap-4">
                                <label class="text-sm font-semibold">52W high list from
                                    <input type="date" name="from_date" value="{{ old('from_date', $defaultFrom) }}" required @disabled($selectedSource !== '52wh') class="mt-1 block rounded-xl border border-slate-300 bg-white px-3 py-2 text-base dark:border-slate-700 dark:bg-slate-900">
                                </label>
                                <label class="text-sm font-semibold">To
                                    <input type="date" name="to_date" value="{{ old('to_date', $defaultTo) }}" required @disabled($selectedSource !== '52wh') class="mt-1 block rounded-xl border border-slate-300 bg-white px-3 py-2 text-base dark:border-slate-700 dark:bg-slate-900">
                                </label>
                            </div>
                            <p class="text-sm text-slate-600 dark:text-slate-300">
                                Queues all unique NSE equity stocks that appeared on the 52-week high list in this date range (no 50-stock limit).
                                @if($stats['earliest_date'])
                                    Default last 1 year has <strong>{{ number_format($stats['unique_symbols']) }}</strong> unique {{ Str::plural('stock', $stats['unique_symbols']) }} (stored data: {{ $stats['earliest_date'] }} – {{ $stats['latest_date'] }}).
                                @else
                                    No 52-week high records stored yet. Import 52-week highs first or switch to Custom symbols.
                                @endif
                            </p>
                            @error('from_date')<p role="alert" class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                            @error('to_date')<p role="alert" class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror
                        </div>

                        <div id="angel-source-manual" class="space-y-1 @if($selectedSource !== 'manual') hidden @endif">
                            <label class="block text-sm font-semibold">Stock symbols <span class="font-normal text-slate-500">(separated by commas, spaces or newlines — no 50-stock limit)</span>
                                <textarea name="symbols" required @disabled($selectedSource !== 'manual') rows="3" maxlength="50000" class="mt-1 block w-full rounded-xl border border-slate-300 bg-white p-3 text-base uppercase dark:border-slate-700 dark:bg-slate-900" placeholder="SBIN, RELIANCE, TCS">{{ old('symbols') }}</textarea>
                            </label>
                        </div>
                        @error('symbols')<p role="alert" class="text-sm text-rose-600 dark:text-rose-400">{{ $message }}</p>@enderror

                        <div class="flex flex-wrap items-end gap-4">
                            <label class="text-sm font-semibold">History
                                <select class="mt-1 block rounded-xl border border-slate-300 bg-white px-3 py-2 text-base dark:border-slate-700 dark:bg-slate-900" name="years">
                                    @foreach([1,2,3,5,10,15,20] as $years)
                                        <option value="{{ $years }}" @selected((int) old('years', 2) === $years)>{{ $years }} {{ Str::plural('year', $years) }}</option>
                                    @endforeach
                                </select>
                            </label>
                            <label class="flex min-h-11 items-center gap-2 text-sm"><input type="checkbox" name="daily" value="1" @checked(old('daily', $marketStarted && $coverage['discover'])) class="size-5 accent-indigo-600"> Update after 6 pm IST on weekdays</label>
                            <button @disabled(!$configured) class="min-h-11 rounded-xl bg-indigo-600 px-5 py-2 font-bold text-white hover:bg-indigo-700 disabled:opacity-50">Queue download</button>
                        </div>
                    </form>
                    <p class="text-sm">Custom requests replace the selected stocks’ download ranges. Saved prices are retained.</p>
                </details>
                <details class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                    <summary class="cursor-pointer font-semibold">Export calculated 52-week highs</summary>
                    <p class="text-sm">Uses the CSV format for Data imports. Official NSE reports are maintained separately.</p>
                    <div class="flex flex-wrap items-end justify-between gap-4">
                        <form method="GET" action="{{ route('admin.angel.export-52wh') }}" class="flex flex-wrap items-end gap-3">
                            <label class="text-sm font-semibold">From
                                <input type="date" name="from" value="{{ $defaultFrom }}" class="mt-1 block rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                            </label>
                            <label class="text-sm font-semibold">To
                                <input type="date" name="to" value="{{ $defaultTo }}" class="mt-1 block rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-900">
                            </label>
                            <button type="submit" data-no-loading class="min-h-10 rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white">Download 52W Highs CSV</button>
                        </form>
                    </div>
                </details>
            </div>
        </details>
    @endif

    @if($selected)
        <section class="glass-card scroll-mt-24 space-y-3 rounded-2xl p-4" id="highs">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-bold">{{ $selected->symbol }} · Calculated 52-week highs ({{ count($highs) }})</h2>
                <a data-no-loading href="{{ route('admin.angel.export-52wh', ['stock' => $selected->id]) }}" class="rounded-xl bg-emerald-600 px-3 py-2 text-sm font-bold text-white">Download CSV</a>
            </div>
            <p class="text-sm text-slate-600 dark:text-slate-300">A new high exceeds every reported high in the previous 364 days. A full lookback and at least 200 prior sessions are required. Missing data and corporate actions can affect these results. Reload after the download finishes.</p>
            @if($highs)
                <div class="max-h-96 overflow-auto">
                    <table class="w-full text-right text-sm tabular-nums">
                        <thead class="sticky top-0 bg-slate-100 dark:bg-slate-800">
                            <tr>
                                <th class="p-2 text-left">Date</th>
                                <th class="p-2">High ₹</th>
                                <th class="p-2">Close / LTP ₹</th>
                                <th class="p-2">Prev Close ₹</th>
                                <th class="p-2">Change</th>
                                <th class="p-2">% Chg</th>
                                <th class="p-2">Prev 52W High ₹</th>
                                <th class="p-2">Prev Date</th>
                                <th class="p-2">Streak</th>
                                <th class="p-2">30d</th>
                                <th class="p-2">New</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($highs as $high)
                                <tr class="border-t border-slate-200 dark:border-slate-800">
                                    <td class="whitespace-nowrap p-2 text-left">{{ $high['date'] }}</td>
                                    <td class="p-2 font-bold text-emerald-600 dark:text-emerald-400">{{ number_format($high['high_price'], 2) }}</td>
                                    <td class="p-2">{{ number_format($high['ltp'], 2) }}</td>
                                    <td class="p-2">{{ $high['prev_close'] !== null ? number_format($high['prev_close'], 2) : '—' }}</td>
                                    <td class="p-2">{{ $high['change_val'] !== null ? number_format($high['change_val'], 2) : '—' }}</td>
                                    <td class="p-2">{{ $high['p_change'] !== null ? number_format($high['p_change'], 2).'%' : '—' }}</td>
                                    <td class="p-2">{{ number_format($high['prev_52w_high'], 2) }}</td>
                                    <td class="whitespace-nowrap p-2">{{ $high['prev_52w_date'] }}</td>
                                    <td class="p-2">{{ $high['consecutive_days'] }}</td>
                                    <td class="p-2">{{ $high['total_appearances_30d'] }}</td>
                                    <td class="p-2">{{ $high['is_new'] ? 'Yes' : 'No' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p>No qualifying highs in the available history. Download at least 2 years of candles to compare the last 1 year.</p>
            @endif
        </section>
    @endif
</div>
@endsection

@push('scripts')
<script>
(() => {
    const form = document.getElementById('angel-queue-form');
    if (form) {
        const listBox = document.getElementById('angel-source-52wh');
        const manualBox = document.getElementById('angel-source-manual');
        const syncMode = () => {
            const mode = form.querySelector('input[name="source"]:checked')?.value || '52wh';
            const isList = mode === '52wh';
            listBox.classList.toggle('hidden', !isList);
            manualBox.classList.toggle('hidden', isList);
            listBox.querySelectorAll('input').forEach((el) => { el.disabled = !isList; });
            manualBox.querySelectorAll('textarea').forEach((el) => { el.disabled = isList; });
            form.querySelectorAll('[data-source-option]').forEach((label) => {
                const active = label.dataset.sourceOption === mode;
                label.classList.toggle('border-indigo-600', active);
                label.classList.toggle('bg-indigo-50', active);
                label.classList.toggle('dark:bg-slate-800', active);
                label.classList.toggle('border-slate-300', !active);
                label.classList.toggle('dark:border-slate-700', !active);
            });
        };
        form.querySelectorAll('input[name="source"]').forEach((radio) => radio.addEventListener('change', syncMode));
        syncMode();
    }

    const panel = document.getElementById('angel-progress');
    if (!panel) return;
    const csrf = document.querySelector('meta[name="csrf-token"]').content;
    async function post(url) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), 30000);
        try {
            const response = await fetch(url, {
                method: 'POST', headers: {'Accept': 'application/json', 'X-CSRF-TOKEN': csrf},
                signal: controller.signal, redirect: 'error', cache: 'no-store',
            });
            if (!response.ok) throw new Error();
            return await response.json();
        } finally {
            clearTimeout(timer);
        }
    }

    function revealSection() {
        const target = document.getElementById(location.hash.slice(1));
        if (!target || !target.id.startsWith('angel-')) return;
        let section = target.closest('details');
        if (!section) return;
        while (section) {
            section.open = true;
            section = section.parentElement.closest('details');
        }
        target.scrollIntoView({block: 'start'});
    }
    window.addEventListener('hashchange', revealSection);
    revealSection();

    const scheduler = document.getElementById('angel-scheduler');
    const [issue, revoke] = scheduler.querySelectorAll('[data-token-action]');
    const result = scheduler.querySelector('[data-token-result]');
    const feedback = scheduler.querySelector('[data-token-message]');
    let hasToken = !revoke.disabled;
    for (const button of [issue, revoke]) {
        button.addEventListener('click', async () => {
            if (hasToken && !confirm('Invalidate the current scheduler token?')) return;
            issue.disabled = revoke.disabled = true;
            result.hidden = true;
            result.querySelector('input').value = '';
            feedback.textContent = '';
            try {
                const {token} = await post(button.dataset.tokenAction);
                hasToken = Boolean(token);
                scheduler.querySelector('[data-token-state]').textContent = hasToken ? 'Token active' : 'Set up';
                issue.textContent = hasToken ? 'Replace token' : 'Generate token';
                if (hasToken) {
                    result.hidden = false;
                    result.querySelector('input').value = 'Bearer ' + token;
                    result.querySelector('input').select();
                } else {
                    feedback.textContent = 'Token revoked.';
                }
            } catch {
                feedback.textContent = 'Could not confirm the change. Reload before trying again.';
            } finally {
                issue.disabled = false;
                revoke.disabled = !hasToken;
            }
        });
    }

    const message = document.getElementById('angel-poll-error');
    let nextBatch = 0;
    let processing = false;
    async function runBatch() {
        if (document.hidden || processing || Date.now() < nextBatch || !panel.querySelector('[data-running="yes"]')) return;
        processing = true;
        nextBatch = Date.now() + (panel.querySelector('[data-pending="yes"]') ? 15000 : 60000);
        try {
            const data = await post(panel.dataset.tick);
            if (data.processed) nextBatch = Date.now() + 50000;
            message.textContent = '';
        } catch {
            nextBatch = Date.now() + 30000;
            message.textContent = 'Could not confirm this batch. Retrying automatically. Reload if your session expired.';
        } finally {
            processing = false;
        }
    }

    function canRefresh() {
        return !panel.contains(document.activeElement) || document.activeElement.matches('summary');
    }

    async function refresh() {
        if (!document.hidden) {
            const timeout = new AbortController();
            const timer = setTimeout(() => timeout.abort(), 10000);
            try {
                const response = await fetch(panel.dataset.url, {signal: timeout.signal, cache: 'no-store'});
                if (!response.ok || response.redirected) throw new Error();
                const html = await response.text();
                const template = document.createElement('template');
                template.innerHTML = html;
                const refreshedPanel = template.content.querySelector('[data-angel-status]');
                if (!refreshedPanel) throw new Error();
                if (canRefresh()) {
                    const focused = panel.contains(document.activeElement) ? document.activeElement.closest('details')?.id : null;
                    const expanded = new Set(Array.from(panel.querySelectorAll('details[open]'), item => item.id));
                    panel.innerHTML = html;
                    panel.querySelectorAll('details').forEach(item => { item.open = expanded.has(item.id); });
                    if (focused) document.getElementById(focused)?.querySelector('summary')?.focus({preventScroll: true});
                } else {
                    const currentStatus = panel.querySelector('[data-angel-status]');
                    const currentProgress = panel.querySelector('[data-live-progress]');
                    const refreshedProgress = refreshedPanel.querySelector('[data-live-progress]');
                    if (currentStatus) {
                        currentStatus.dataset.running = refreshedPanel.dataset.running;
                        currentStatus.dataset.pending = refreshedPanel.dataset.pending;
                    }
                    if (currentProgress && refreshedProgress) currentProgress.replaceWith(refreshedProgress);
                }
                if (!panel.querySelector('[data-running="yes"]')) message.textContent = '';
            } catch {
                message.textContent = 'Progress unavailable. Retrying automatically. Reload if your session expired.';
                nextBatch = Math.max(nextBatch, Date.now() + 30000);
                setTimeout(refresh, 30000);
                return;
            } finally {
                clearTimeout(timer);
            }
        }
        runBatch();
        setTimeout(refresh, panel.querySelector('[data-pending="yes"]') ? 10000 : 30000);
    }
    document.addEventListener('visibilitychange', runBatch);
    runBatch();
    setTimeout(refresh, 5000);
})();
</script>
@endpush
