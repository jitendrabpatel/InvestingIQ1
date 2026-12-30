<section data-angel-status data-pending="{{ $counts->get('pending') ? 'yes' : 'no' }}" class="space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-lg font-bold">Download progress</h2>
        <p class="text-sm" role="status">{{ $counts->get('ready', 0) }} ready · {{ $counts->get('pending', 0) }} queued or running · {{ $counts->get('paused', 0) }} paused · {{ $counts->get('failed', 0) }} failed</p>
    </div>
    <div class="space-y-1 text-sm text-slate-600 dark:text-slate-300">
        <p>Scheduler heartbeat · {{ $heartbeat ? $heartbeat.' IST' : 'None recorded' }}</p>
        <p>Last Angel One run · {{ $lastRun ?? 'No recent run recorded' }}</p>
    </div>
    @if($issues->isNotEmpty())
        <div class="space-y-1 rounded-xl bg-rose-500/10 p-3 text-sm text-rose-800 dark:text-rose-200">
            <strong>Recent download issues</strong>
            @foreach($issues as $issue)
                <p><strong>{{ $issue->symbol }}</strong> · {{ $issue->error }}</p>
            @endforeach
        </div>
    @endif
    @unless($cron)
        <div class="rounded-xl bg-amber-500/10 p-3 text-sm text-amber-800 dark:text-amber-300">
            No recent scheduler heartbeat. Check the existing cron job or set up this command every minute on the live server.
            <code class="mt-2 block break-all">cd {{ base_path() }} &amp;&amp; php artisan schedule:run</code>
            <p class="mt-2">A successful connection test does not start the scheduler.</p>
        </div>
    @else
        <p class="text-sm text-slate-600 dark:text-slate-300">You can close this page. The server saves each batch. Percentages show the date range processed, including non-trading days.</p>
    @endunless
    @forelse($items as $item)
        <article id="angel-stock-{{ $item->stock_id }}" class="glass-card scroll-mt-24 space-y-3 rounded-2xl p-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h3 class="text-lg font-bold">{{ $item->symbol }}</h3>
                <span class="text-sm font-semibold">{{ ucfirst($item->status) }} · {{ $item->percent }}% · {{ number_format($item->sessions) }} {{ Str::plural('candle', $item->sessions) }}</span>
            </div>
            <progress class="block h-2 w-full accent-indigo-600" value="{{ $item->percent }}" max="100" aria-label="{{ $item->symbol }} download progress">{{ $item->percent }}%</progress>
            <div class="flex flex-wrap justify-between gap-2 text-sm text-slate-600 dark:text-slate-300">
                <span>Requested {{ $item->from_date }} – {{ $item->to_date }}</span>
                @if($item->sessions)<span>Saved {{ $item->first_date }} – {{ $item->last_date }}</span>@endif
            </div>
            @if($item->error)<p class="text-sm text-rose-700 dark:text-rose-300">{{ $item->error }}</p>@endif
            <div class="flex flex-wrap items-center gap-3 text-sm font-semibold">
                @if($item->sessions)
                    <a class="rounded-xl bg-indigo-600 px-4 py-3 text-white" href="{{ route('stocks.chart', ['stock' => $item->symbol, 'source' => 'angel']) }}">Angel chart</a>
                    <a class="py-3 text-indigo-600 underline dark:text-indigo-300" href="{{ route('stocks.chart', ['stock' => $item->symbol]) }}">Live chart</a>
                    <a class="py-3 text-indigo-600 underline dark:text-indigo-300" href="{{ route('admin.angel.index', ['stock' => $item->stock_id, 'page' => $items->currentPage()]) }}#highs">52-week highs</a>
                @endif
                @if($item->status !== 'ready')
                    <form method="POST" action="{{ route('admin.angel.control', [$item->stock_id, $item->status === 'pending' ? 'pause' : 'resume']) }}">
                        @csrf
                        <button class="rounded-xl border border-slate-300 px-3 py-2 dark:border-slate-700">{{ match ($item->status) { 'pending' => 'Pause', 'failed' => 'Retry', default => 'Resume' } }}</button>
                    </form>
                @endif
                <form method="POST" action="{{ route('admin.angel.control', [$item->stock_id, $item->auto_update ? 'manual' : 'daily']) }}">
                    @csrf
                    <button class="py-3 text-slate-600 underline dark:text-slate-300">{{ $item->auto_update ? 'Stop daily updates' : 'Enable daily updates' }}</button>
                </form>
            </div>
        </article>
    @empty
        <div class="rounded-xl border border-dashed border-slate-300 p-5 text-sm">No downloads yet. Queue a stock above to start.</div>
    @endforelse
    {{ $items->links() }}
</section>
