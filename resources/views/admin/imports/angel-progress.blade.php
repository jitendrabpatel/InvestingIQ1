<section data-angel-status data-running="{{ $manager['mode'] === 'running' ? 'yes' : 'no' }}" data-pending="{{ $counts->get('pending') ? 'yes' : 'no' }}" class="space-y-3">
    @include('admin.imports.angel-manager')
    @if($filter === 'all' && $issues->isNotEmpty())
        <div class="space-y-1 rounded-xl bg-rose-500/10 p-3 text-sm text-rose-800 dark:text-rose-200">
            <strong>Recent download issues</strong>
            @foreach($issues as $issue)
                <p><strong>{{ $issue->symbol }}</strong> · {{ $issue->error }}</p>
            @endforeach
        </div>
    @endif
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
            @if($item->status === 'pending' && $item->retry_at)
                <p class="text-sm font-semibold">Next retry from {{ \Carbon\CarbonImmutable::parse($item->retry_at)->timezone('Asia/Kolkata')->format('d M H:i:s') }} IST</p>
            @endif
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
        <div class="rounded-xl border border-dashed border-slate-300 p-5 text-sm">{{ $counts->sum() ? 'No stocks on this page. Choose another filter or go to the first page.' : 'No downloads yet. Queue a stock above to start.' }}</div>
    @endforelse
    {{ $items->links() }}
</section>
