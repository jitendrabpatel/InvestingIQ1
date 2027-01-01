@extends('layouts.app')

@section('title', 'Data imports - InvestingIQ')

@section('content')
<div class="phone-activity space-y-6">
    <header>
        <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">Data imports</h1>
    <div data-phone-fold="How resumable uploads work" class="contents">
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">Download data here as CSV and upload it on another copy of the portal. Large files go up in small pieces, then the server writes them in the background.</p>
    </div>
    </header>

    <a class="glass-card flex flex-wrap items-center justify-between gap-3 rounded-2xl p-4" href="{{ route('admin.angel.index') }}">
        <span><strong class="block">Angel One history</strong><span class="text-sm text-slate-600 dark:text-slate-300">Download and update daily prices for charts, scans and portfolios</span></span>
        <span class="font-semibold text-indigo-600 dark:text-indigo-300">Manage history →</span>
    </a>

    {{-- Upload --}}
    <section id="import-panel" class="glass-card space-y-4 rounded-2xl p-5" aria-labelledby="import-upload"
             data-begin-url="{{ route('admin.imports.begin') }}" data-list-url="{{ route('admin.imports.list') }}" data-csrf="{{ csrf_token() }}">
        <h2 id="import-upload" class="font-extrabold text-slate-900 dark:text-white">Upload a CSV</h2>
        <div class="flex flex-wrap items-end gap-3">
            <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">Data
                <select id="import-dataset" class="mt-1 block rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm dark:border-slate-600 dark:bg-slate-900">
                    @foreach($datasets as $key => $dataset)
                        <option value="{{ $key }}" @selected(request('dataset') === $key)>{{ $dataset['label'] }}</option>
                    @endforeach
                </select>
            </label>
            <label class="min-w-0 max-w-full text-sm font-semibold text-slate-700 dark:text-slate-300">File
                <input id="import-file" type="file" accept=".csv,text/csv" class="mt-1 block w-full max-w-full text-sm">
            </label>
            <button type="button" id="import-start" class="rounded-xl bg-indigo-600 px-4 py-2.5 text-sm font-bold text-white hover:bg-indigo-500 disabled:opacity-60">Upload</button>
            <button type="button" id="import-stop" class="hidden rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold dark:border-slate-600">Pause upload</button>
        </div>
        @if(request('dataset') === 'ohlcv')
            <p class="text-sm text-slate-600 dark:text-slate-300">
                For stock charts, include symbol, bar_date, open, high, low, close and volume for each trading day.
                The 200 EMA needs daily prices covering at least 200 trading days, 200 weeks or 200 months for the selected interval.
            </p>
        @endif
        <p id="import-message" class="text-sm text-slate-600 dark:text-slate-300" role="status" aria-live="polite">
            If an upload stops (lost connection, closed tab), choose the same file and press Upload: it carries on where it was. Do not open and save the file in Excel before uploading; Excel rewrites months and large numbers.
        </p>
        <p id="import-stalled" class="hidden rounded-xl bg-amber-500/10 p-3 text-sm font-semibold text-amber-800 dark:text-amber-300" role="alert">
            Nothing is processing the queue, so imports and holdings downloads are waiting. Add the server cron job (see System Health), or on your own PC run: php artisan queue:work
        </p>
        <div id="import-list" class="space-y-3"></div>
    </section>

    {{-- Mutual-fund scraper --}}
    <section id="sync-panel" class="glass-card space-y-3 rounded-2xl p-5" aria-labelledby="import-sync"
             data-start-url="{{ route('admin.mutual-funds.sync') }}" data-status-url="{{ route('admin.mutual-funds.sync.status') }}"
             data-retry-url="{{ route('admin.mutual-funds.sync.retry', '__RUN__') }}" data-cancel-url="{{ route('admin.mutual-funds.sync.cancel', '__RUN__') }}">
        <h2 id="import-sync" class="font-extrabold text-slate-900 dark:text-white">Monthly mutual-fund holdings download</h2>
        <p id="sync-message" class="text-sm text-slate-600 dark:text-slate-300" role="status" aria-live="polite">Loading…</p>
        <div id="sync-bar" class="hidden h-2 max-w-2xl overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700" role="progressbar" aria-label="Holdings download progress" aria-valuemin="0" aria-valuemax="100">
            <div id="sync-fill" class="h-full w-0 bg-emerald-500 transition-all"></div>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" id="sync-start" class="rounded-xl bg-emerald-600 px-4 py-2 text-sm font-bold text-white hover:bg-emerald-500 disabled:opacity-60">Run now</button>
            <button type="button" id="sync-retry" class="hidden rounded-xl bg-amber-600 px-4 py-2 text-sm font-bold text-white">Retry failed schemes</button>
            <button type="button" id="sync-cancel" class="hidden rounded-xl border border-slate-300 px-4 py-2 text-sm font-bold dark:border-slate-600">Cancel</button>
        </div>
        <ul id="sync-failures" class="max-h-64 space-y-1 overflow-y-auto text-xs text-rose-700 dark:text-rose-300"></ul>
    </section>

    {{-- Download --}}
    <section class="glass-card space-y-4 rounded-2xl p-5" aria-labelledby="import-download">
        <h2 id="import-download" class="font-extrabold text-slate-900 dark:text-white">Download CSV</h2>
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach($datasets as $key => $dataset)
                <div class="space-y-3 rounded-xl border border-slate-200 p-4 dark:border-slate-700">
                    <h3 class="font-bold text-slate-900 dark:text-white">{{ $dataset['label'] }}</h3>
                    @if($key === 'mf_holdings' && count($dataset['months']) === 1)
                        <p class="rounded-lg bg-amber-500/10 p-2 text-xs font-semibold text-amber-800 dark:text-amber-300">Only one month is stored. MF Trends and Fund Flow Tracker need at least two months in a row: upload the month before this one as well.</p>
                    @endif
                    @if($key !== 'mf_holdings')
                        <form method="GET" action="{{ route('admin.imports.export', $key) }}" class="flex flex-wrap items-end gap-2 text-sm">
                            <label>From <input type="date" name="from" class="block rounded-lg border border-slate-300 bg-white px-2 py-1 dark:border-slate-600 dark:bg-slate-900"></label>
                            <label>To <input type="date" name="to" class="block rounded-lg border border-slate-300 bg-white px-2 py-1 dark:border-slate-600 dark:bg-slate-900"></label>
                            <button type="submit" data-no-loading class="rounded-lg bg-indigo-600 px-3 py-1.5 text-xs font-bold text-white">Download dates</button>
                        </form>
                    @endif
                    <ul class="max-h-48 divide-y divide-slate-200 overflow-y-auto text-sm dark:divide-slate-700">
                        @forelse($dataset['months'] as $month)
                            <li class="flex items-center justify-between gap-2 py-1">
                                <span>{{ \Illuminate\Support\Carbon::createFromFormat('!Y-m', $month['month'])->format('M Y') }} · {{ number_format($month['rows']) }} rows</span>
                                <a class="font-semibold text-indigo-600 underline dark:text-indigo-300" href="{{ route('admin.imports.export', ['dataset' => $key, 'month' => $month['month']]) }}">Download</a>
                            </li>
                        @empty
                            <li class="py-1 text-slate-500">Nothing stored yet.</li>
                        @endforelse
                    </ul>
                    @if($dataset['months'] !== [])
                        <a class="inline-block text-sm font-semibold text-indigo-600 underline dark:text-indigo-300" href="{{ route('admin.imports.export', $key) }}">Download everything</a>
                    @endif
                </div>
            @endforeach
        </div>
    </section>
</div>
@endsection

@push('scripts')
<script>
(() => {
    const panel = document.getElementById('import-panel');
    const $ = (id) => document.getElementById(id);
    const csrf = panel.dataset.csrf;
    const post = (url, body) => fetch(url, {
        method: 'POST',
        headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf, ...(body instanceof FormData ? {} : { 'Content-Type': 'application/json' }) },
        body: body instanceof FormData ? body : JSON.stringify(body || {}),
    });
    const sleep = (ms) => new Promise((resolve) => setTimeout(resolve, ms));
    const mb = (bytes) => bytes < 1048576 ? Math.ceil(bytes / 1024) + ' KB' : (bytes / 1048576).toFixed(1) + ' MB';
    const number = (value) => Number(value || 0).toLocaleString();
    const duration = (seconds) => `${Math.floor(seconds / 60)}m ${seconds % 60}s`;

    let sending = false;
    let stopRequested = false;
    const say = (text) => { $('import-message').textContent = text; };

    const digest = async (blob) => {
        if (!window.crypto?.subtle) { return null; } // Only offered on HTTPS and localhost.
        const hash = await crypto.subtle.digest('SHA-256', await blob.arrayBuffer());
        return Array.from(new Uint8Array(hash), (byte) => byte.toString(16).padStart(2, '0')).join('');
    };

    // Network errors, server errors, throttling and damaged pieces are retried; other refusals are not.
    const sendPiece = async (url, blob) => {
        const hash = await digest(blob);
        for (let attempt = 1; ; attempt++) {
            const body = new FormData();
            body.append('chunk', blob, 'upload.part');
            if (hash) { body.append('sha256', hash); }
            let response = null;
            let data = {};
            try {
                response = await post(url, body);
                data = await response.json().catch(() => ({}));
            } catch (error) { /* offline */ }
            if (response?.ok) { return data; }
            const retry = !response || response.status >= 500 || response.status === 429 || data.retry;
            if (!retry || attempt >= 6) {
                throw new Error(data.errors?.chunk?.[0] || data.message || (response?.status === 419 ? 'Your sign-in expired. Reload the page and upload the same file again.' : 'The connection was lost. Upload the same file again to carry on.'));
            }
            say(`A piece did not get through; trying again (${attempt}/5)…`);
            await sleep(Math.min(30000, 1000 * 2 ** attempt));
        }
    };

    const upload = async (file) => {
        const response = await post(panel.dataset.beginUrl, {
            dataset: $('import-dataset').value,
            filename: file.name,
            file_size: file.size,
            file_last_modified: file.lastModified,
        });
        const current = await response.json();
        if (!response.ok) { throw new Error(current.message || 'The upload could not be started.'); }
        refresh();
        const began = Date.now();
        let sent = 0;
        for (let index = current.uploaded_chunks; index < current.total_chunks; index++) {
            if (stopRequested) { say('Upload paused. Press Upload with the same file to carry on.'); return; }
            const blob = file.slice(index * current.chunk_size, Math.min((index + 1) * current.chunk_size, file.size));
            await sendPiece(current.chunk_url.replace('__INDEX__', index), blob);
            sent += blob.size;
            const done = Math.min(file.size, (index + 1) * current.chunk_size);
            const speed = sent / Math.max(1, (Date.now() - began) / 1000);
            say(`Uploading ${file.name}: ${Math.floor(done / file.size * 100)}% (${mb(done)} of ${mb(file.size)}, ${mb(speed)}/s)`);
        }
        say(`${file.name} is on the server. The import carries on even if you close this page.`);
    };

    $('import-start').addEventListener('click', async () => {
        const file = $('import-file').files?.[0];
        if (!file) { say('Choose a CSV file first.'); return; }
        sending = true;
        stopRequested = false;
        $('import-start').disabled = true;
        $('import-stop').classList.remove('hidden');
        try { await upload(file); } catch (error) { say(error.message); }
        sending = false;
        $('import-start').disabled = false;
        $('import-stop').classList.add('hidden');
        refresh();
    });
    $('import-stop').addEventListener('click', () => { stopRequested = true; });
    window.addEventListener('beforeunload', (event) => { if (sending) { event.preventDefault(); } });

    const element = (tag, className, text) => {
        const node = document.createElement(tag);
        node.className = className;
        if (text !== undefined) { node.textContent = text; }
        return node;
    };
    const bar = (label, percent) => {
        const wrap = element('div', 'text-xs');
        wrap.append(element('div', 'mb-1', `${label} ${percent}%`));
        const track = element('div', 'h-2 overflow-hidden rounded-full bg-slate-200 dark:bg-slate-700');
        const fill = element('div', 'h-full bg-indigo-500');
        track.setAttribute('role', 'progressbar');
        track.setAttribute('aria-label', label);
        track.setAttribute('aria-valuenow', percent);
        fill.style.width = percent + '%';
        track.append(fill);
        wrap.append(track);
        return wrap;
    };
    const openLogs = new Map();
    const expanded = new Set();

    const card = (item) => {
        const box = element('article', 'space-y-2 rounded-xl border border-slate-200 p-3 text-sm dark:border-slate-700');
        const status = item.status.replaceAll('_', ' ');
        box.append(element('div', 'font-bold text-slate-900 dark:text-white', `#${item.id} ${item.dataset_label} · ${item.filename} · ${status.toUpperCase()}`));
        const operation = {
            uploading: 'Receiving the file', uploaded: 'Waiting to assemble the file', validating: 'Checking every row',
            processing: 'Writing to the database', finalizing: 'Rebuilding derived data',
        }[item.phase];
        box.append(element('div', 'text-xs text-slate-500 dark:text-slate-400', [
            item.period, mb(item.file_size), operation, `elapsed ${duration(item.elapsed_seconds)}`,
            item.last_activity ? `last checkpoint ${item.last_activity}` : null,
        ].filter(Boolean).join(' · ')));
        box.append(bar('Upload', item.upload_progress));
        if (item.upload_progress === 100) {
            box.append(bar(item.phase === 'validating' ? 'Rows checked' : 'Rows written', item.row_progress));
            box.append(element('div', 'text-xs', `Total ${item.total_rows === null ? 'counting…' : number(item.total_rows)} · processed ${number(item.processed_rows)} · saved ${number(item.imported_rows)} (${number(item.updated_rows)} already existed) · repeated in file ${number(item.duplicate_rows)} · failed ${number(item.failed_rows)}`));
        }
        if (item.error) { box.append(element('div', 'text-xs text-rose-700 dark:text-rose-300', item.error)); }

        const actions = element('div', 'flex flex-wrap gap-3 text-xs font-bold');
        const act = (label, action, question) => {
            const button = element('button', 'underline', label);
            button.type = 'button';
            button.addEventListener('click', async () => {
                if (question && !window.confirm(question)) { return; }
                if (action === 'cancel') { stopRequested = true; }
                const response = await post(item.control_url.replace('__ACTION__', action));
                if (!response.ok) { say((await response.json().catch(() => ({}))).message || 'That did not work.'); }
                refresh();
            });
            actions.append(button);
        };
        if (['validating', 'processing'].includes(item.status)) { act('Pause', 'pause'); }
        if (item.resumable) { act(item.status === 'failed' ? 'Retry from last checkpoint' : 'Resume', 'resume'); }
        if (['uploading', 'uploaded', 'validating', 'processing', 'finalizing', 'paused'].includes(item.status) || item.resumable) {
            act('Cancel', 'cancel', 'Cancel this import? Rows already written stay in the database.');
        }
        if (item.errors_url) {
            const link = element('a', 'underline', 'Download error report');
            link.href = item.errors_url;
            actions.append(link);
        }
        const logs = element('button', 'underline', openLogs.has(item.id) ? 'Hide log' : 'View log');
        logs.type = 'button';
        logs.addEventListener('click', async () => {
            if (openLogs.delete(item.id)) { refresh(); return; }
            const response = await fetch(item.status_url, { headers: { Accept: 'application/json' } });
            if (response.ok) { openLogs.set(item.id, (await response.json()).events); refresh(); }
        });
        actions.append(logs);
        box.append(actions);
        if (openLogs.has(item.id)) {
            box.append(element('pre', 'overflow-x-auto whitespace-pre-wrap rounded-lg bg-slate-100 p-2 text-[11px] dark:bg-slate-800',
                openLogs.get(item.id).map((event) => `${new Date(event.at).toLocaleString()}  ${event.message}`).join('\n')));
        }
        if (item.status === 'completed' && matchMedia('(max-width: 767px)').matches) {
            const details = element('details', 'rounded-xl border border-slate-300 px-3');
            const summary = element('summary', 'cursor-pointer py-3 text-sm font-semibold', box.firstChild.textContent);
            details.open = expanded.has(item.id);
            details.addEventListener('toggle', () => {
                if (!details.isConnected) return;
                if (details.open) expanded.add(item.id);
                else expanded.delete(item.id);
            });
            box.firstChild.remove();
            details.append(summary, box);
            return details;
        }
        return box;
    };

    let listTimer = null;
    let listing = false;
    const refresh = async () => {
        clearTimeout(listTimer);
        if (document.hidden || listing) return;
        listing = true;
        let delay = 30000;
        try {
            const response = await fetch(panel.dataset.listUrl, { headers: { Accept: 'application/json' } });
            if (response.ok) {
                const { imports, queue_stalled: stalled } = await response.json();
                $('import-stalled').classList.toggle('hidden', !stalled);
                const shown = matchMedia('(max-width: 767px)').matches
                    ? imports.slice().sort((a, b) => Number(a.status === 'completed') - Number(b.status === 'completed'))
                    : imports;
                const list = $('import-list');
                const focused = list.contains(document.activeElement) ? document.activeElement : null;
                const id = focused?.closest('[data-job]')?.dataset.job;
                const cards = shown.map((item) => {
                    const node = card(item);
                    node.dataset.job = item.id;
                    return node;
                });
                list.replaceChildren(...cards);
                if (id) {
                    const job = cards.find((node) => node.dataset.job === id);
                    const control = Array.from(job?.querySelectorAll('summary, button, a') ?? [])
                        .find((node) => node.textContent === focused.textContent);
                    control?.focus({ preventScroll: true });
                }
                const busy = imports.some((item) => ['uploading', 'uploaded', 'validating', 'processing', 'finalizing'].includes(item.status));
                delay = busy ? 3000 : 20000;
            }
        } catch (error) { /* try again */ }
        listing = false;
        listTimer = setTimeout(refresh, delay);
    };
    refresh();

    const sync = $('sync-panel');
    let runId = null;
    let syncTimer = null;
    const renderSync = (data) => {
        runId = data.run_id ?? null;
        const running = data.state === 'running' || data.state === 'finishing';
        const s = data.summary || {};
        $('sync-message').textContent = data.state === 'idle'
            ? 'Downloads the newest disclosed portfolio of every tracked scheme. It has not run yet. It also runs by itself on the 12th and 18th of each month.'
            : `Run #${data.run_id}: ${data.status.replaceAll('_', ' ')}. ${data.total - data.pending} of ${data.total} schemes checked · ${s.synced} updated · ${s.discovered} new · ${s.skipped} without equity data · ${s.failed} failed · ${number(s.rows)} holding rows.${data.error ? ' ' + data.error : ''}`;
        $('sync-bar').classList.toggle('hidden', !running);
        $('sync-bar').setAttribute('aria-valuenow', data.progress || 0);
        $('sync-fill').style.width = (data.progress || 0) + '%';
        $('sync-start').disabled = running;
        $('sync-cancel').classList.toggle('hidden', !running);
        $('sync-retry').classList.toggle('hidden', running || !s.failed);
        $('sync-failures').replaceChildren(...(data.failures || []).map((failure) =>
            element('li', '', `${failure.scheme_name} (${failure.scheme_code}), ${failure.attempts} attempts: ${failure.error}`)));
        return running;
    };
    let checkingSync = false;
    const pollSync = async () => {
        clearTimeout(syncTimer);
        if (document.hidden || checkingSync) return;
        checkingSync = true;
        let delay = 30000;
        try {
            const response = await fetch(sync.dataset.statusUrl, { headers: { Accept: 'application/json' } });
            if (response.ok) { delay = renderSync(await response.json()) ? 5000 : 60000; }
        } catch (error) { /* try again */ }
        checkingSync = false;
        syncTimer = setTimeout(pollSync, delay);
    };
    const syncAction = async (url) => {
        const response = await post(url);
        if (!response.ok) { $('sync-message').textContent = (await response.json().catch(() => ({}))).message || 'That did not work.'; return; }
        pollSync();
    };
    $('sync-start').addEventListener('click', () => syncAction(sync.dataset.startUrl));
    $('sync-retry').addEventListener('click', () => syncAction(sync.dataset.retryUrl.replace('__RUN__', runId)));
    $('sync-cancel').addEventListener('click', () => syncAction(sync.dataset.cancelUrl.replace('__RUN__', runId)));
    pollSync();
    document.addEventListener('visibilitychange', () => {
        if (!document.hidden) {
            refresh();
            pollSync();
        }
    });
})();
</script>
@endpush
