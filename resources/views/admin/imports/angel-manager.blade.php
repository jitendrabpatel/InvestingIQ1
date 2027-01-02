@php
    $mode = $manager['mode'];
    $running = $mode === 'running';
    $externalRecent = $manager['external'] && $manager['external'] >= now()->timestamp - 180;
    $minutes = $manager['minutes'];
    $ready = $counts->get('ready', 0);
    $failed = $counts->get('failed', 0);
    $total = $counts->sum();
    $market = $coverage['discover'] && $marketStarted;
    $state = match (true) {
        !$configured => 'Setup required',
        $mode === 'blocked' => 'Check login',
        $mode === 'stopped' => 'Paused',
        !$running && !$cron => 'Ready to start',
        $manager['remaining'] > 0 => 'Downloading',
        $checkingSaved => 'Syncing',
        $failed > 0 => 'Review failures',
        $counts->get('paused') > 0 => 'Stocks paused',
        $market => 'Monitoring',
        default => 'Ready to start',
    };
@endphp
<section class="glass-card space-y-4 rounded-2xl p-4 sm:p-6" aria-label="Download manager">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="space-y-2">
            <div class="flex flex-wrap items-center gap-2">
                <h2 class="text-lg font-bold">NSE price history</h2>
                <span @class(['rounded-full px-2.5 py-1 text-xs font-semibold',
                    'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' => $running && !$failed,
                    'bg-amber-500/10 text-amber-800 dark:text-amber-300' => !$running || $failed])>{{ $state }}</span>
            </div>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ number_format($coverage['eligible']) }} eligible {{ Str::plural('share', $coverage['eligible']) }} · Main Board &amp; SME</p>
        </div>
        @if(!$configured)
            <a class="rounded-xl bg-indigo-600 px-4 py-3 font-bold text-white" href="{{ route('admin.settings.index', ['group' => 'brokers']) }}">Connect Angel One</a>
        @elseif(!$coverage['eligible'])
            <a href="#angel-connection" class="font-semibold text-indigo-700 underline dark:text-indigo-300">Refresh the stock directory</a>
        @elseif(!$market)
            <form method="POST" action="{{ route('admin.angel.start') }}" class="w-full sm:w-auto">
                @csrf
                <input type="hidden" name="source" value="market">
                <button class="min-h-12 w-full rounded-xl bg-indigo-600 px-6 py-3 font-bold text-white shadow-sm hover:bg-indigo-700" data-loading-label="Preparing sync…">Download &amp; sync</button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.angel.manager', $running ? 'stop' : 'start') }}">
                @csrf
                <button @class(['min-h-11 rounded-xl px-5 py-2 font-semibold', 'border border-slate-300 dark:border-slate-600' => $running, 'bg-indigo-600 text-white' => !$running])>{{ $running ? 'Pause' : 'Resume sync' }}</button>
            </form>
        @endif
    </div>

    @if(!$market)
        <p class="text-sm">Get up to two years of prices and daily updates after 6 pm IST. New listings are included automatically.</p>
        @if($total && $coverage['untracked'])
            <p class="text-sm font-semibold text-indigo-700 dark:text-indigo-300">Sync will add {{ number_format($coverage['untracked']) }} more {{ Str::plural('stock', $coverage['untracked']) }} and keep your progress.</p>
        @endif
    @elseif($running)
        <p class="text-sm">Daily updates on · After 6 pm IST on weekdays · New listings included</p>
    @endif

    @if($total)
        <div data-live-progress class="space-y-2" role="status">
            <div class="flex flex-wrap items-center justify-between gap-1 text-sm">
                <span>{{ $market ? 'Downloads' : 'Current queue' }} · <strong class="tabular-nums">{{ number_format($ready) }} / {{ number_format($total) }}</strong> ready</span>
                <span class="font-bold tabular-nums">{{ (int) floor(100 * $ready / $total) }}%</span>
            </div>
            <progress class="block h-2.5 w-full accent-emerald-600" value="{{ $ready }}" max="{{ $total }}" aria-label="Stocks ready"></progress>
            <div class="flex flex-wrap items-center justify-between gap-1 text-sm">
                <span>History windows · <strong class="tabular-nums">{{ number_format($manager['completed_windows']) }} / {{ number_format($manager['total_windows']) }}</strong> complete</span>
                <span class="font-bold tabular-nums">{{ (int) floor(100 * $manager['completed_windows'] / $manager['total_windows']) }}%</span>
            </div>
            <progress class="block h-2.5 w-full accent-indigo-600" value="{{ $manager['completed_windows'] }}" max="{{ $manager['total_windows'] }}" aria-label="History windows completed"></progress>
            @if($manager['active_window'])
                <p class="text-sm text-indigo-700 dark:text-indigo-300">
                    Current history window · {{ $manager['active_window']['symbol'] }} · {{ strtoupper($manager['active_window']['source']) }} ·
                    {{ max(0, now()->timestamp - $manager['active_window']['started_at']) }}s elapsed
                </p>
            @endif
            <div class="flex flex-wrap justify-between gap-2 text-sm text-slate-600 dark:text-slate-300">
                <span>{{ number_format($counts->get('pending', 0)) }} queued · {{ number_format($counts->get('paused', 0)) }} paused · {{ number_format($failed) }} failed</span>
                @if($latestPrice)
                    <span>Newest price · {{ \Carbon\CarbonImmutable::parse($latestPrice)->format('d M Y') }}</span>
                @endif
            </div>
            @if($running && $manager['remaining'])
                <p class="text-sm tabular-nums">
                    @if($minutes)
                        {{ number_format($manager['speed'], 1) }} windows/min · About {{ $minutes >= 60 ? intdiv($minutes, 60).'h ' : '' }}{{ $minutes % 60 }}m remaining
                    @else
                        Estimating speed and time remaining…
                    @endif
                </p>
            @endif
            @if($checkingSaved)
                <p class="text-sm">Checking older downloads · {{ number_format($savedChecked) }} checked{{ $running ? '' : ' · Paused' }}</p>
            @endif
        </div>
    @endif

    @if($mode === 'blocked')
        <p class="text-sm font-semibold text-rose-700 dark:text-rose-300">Angel One login failed or price access was refused. <a class="underline" href="#angel-connection">Check the broker connection</a> before restarting.</p>
    @elseif($mode === 'stopped')
        <p class="text-sm">Progress saved. Resume to continue from the last batch.</p>
    @elseif(!$cron && !$externalRecent)
        <p class="rounded-xl bg-amber-500/10 p-3 text-sm text-amber-900 dark:text-amber-200">Keep this tab visible or <a class="font-semibold underline" href="#angel-scheduler">set up unattended updates</a>.</p>
    @elseif($running)
        <p class="text-sm text-emerald-700 dark:text-emerald-300">Scheduler active. You can close this tab.</p>
    @endif
    @if($failed || $manager['retrying'])
        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            @if($manager['retrying'])<p>{{ $manager['retrying'] }} waiting for automatic retry</p>@endif
            @if($failed)
                <a href="{{ route('admin.angel.index', ['filter' => 'failed']) }}#angel-stocks" class="font-semibold text-rose-700 underline dark:text-rose-300">Review {{ $failed }} failed {{ Str::plural('stock', $failed) }}</a>
                <form method="POST" action="{{ route('admin.angel.manager', 'retry') }}">
                    @csrf
                    <button class="min-h-11 rounded-xl border border-slate-300 px-4 font-semibold dark:border-slate-600">Retry failed</button>
                </form>
            @endif
        </div>
    @endif
    <details id="angel-activity" class="text-sm text-slate-600 dark:text-slate-300">
        <summary class="cursor-pointer font-semibold">Download manager · Activity</summary>
        <div class="mt-2 space-y-2">
            @if(!$market && $total)
                <div class="flex flex-wrap gap-3">
                    @foreach(['start' => 'Start downloads', 'stop' => 'Stop'] as $action => $label)
                        @continue($action === 'start' ? $running : in_array($mode, ['stopped', 'blocked']))
                        <form method="POST" action="{{ route('admin.angel.manager', $action) }}">
                            @csrf
                            <button class="min-h-11 rounded-xl border border-slate-300 px-3 font-semibold dark:border-slate-600">{{ $label }} · Current queue only</button>
                        </form>
                    @endforeach
                </div>
            @endif
            <p>Last Angel One run · {{ $lastRun ?? 'No recent run recorded' }}</p>
            @if($manager['external'])
                <p>Last external scheduler call · {{ \Carbon\CarbonImmutable::createFromTimestamp($manager['external'], 'Asia/Kolkata')->format('d M H:i:s') }} IST</p>
            @endif
            <p>{{ $heartbeat ? 'Laravel scheduler heartbeat · '.$heartbeat.' IST' : 'No recent scheduler heartbeat' }}</p>
            <p>{{ number_format($coverage['untracked']) }} eligible stocks outside the queue · {{ number_format($manager['remaining']) }} download windows remaining</p>
            <a href="{{ route('admin.system.diagnostics.download') }}" class="inline-flex min-h-11 items-center rounded-xl border border-slate-300 px-3 font-semibold text-slate-700 dark:border-slate-600 dark:text-slate-200">
                Download portal diagnostics (last 2 days)
            </a>
            @if($filter === 'all' && $issues->isNotEmpty())
                <strong>Recent download issues</strong>
                @foreach($issues as $issue)
                    <p>{{ $issue->symbol }} · {{ $issue->error }}</p>
                @endforeach
            @endif
        </div>
    </details>
</section>
