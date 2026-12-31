@php
    $mode = $manager['mode'];
    $running = $mode === 'running';
    $externalRecent = $manager['external'] && $manager['external'] >= now()->timestamp - 180;
    $minutes = $manager['minutes'];
    $state = match ($mode) {
        'running' => match (true) {
            $manager['remaining'] > 0 => 'Running',
            $counts->get('failed', 0) > 0 => 'Review failed stocks',
            $counts->get('paused', 0) > 0 => 'Waiting for resume',
            $counts->get('ready', 0) > 0 => 'Up to date',
            default => 'Waiting for stocks',
        },
        'blocked' => 'Check broker login',
        'stopped' => 'Stopped',
        default => 'Laravel scheduler only',
    };
@endphp
<div class="glass-card space-y-4 rounded-2xl p-4 sm:p-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-xl font-bold">Download manager</h2>
            <span @class(['rounded-full px-3 py-1 text-sm font-semibold', 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' => $running, 'bg-amber-500/10 text-amber-800 dark:text-amber-300' => !$running])>{{ $state }}</span>
        </div>
        <div class="flex flex-wrap gap-2 text-sm font-bold">
            @foreach(['start' => 'Start downloads', 'stop' => 'Stop', 'retry' => 'Retry failed'] as $action => $label)
                @continue($action === 'retry' && !$counts->get('failed'))
                <form method="POST" action="{{ route('admin.angel.manager', ['action' => $action, 'filter' => $filter]) }}">
                    @csrf
                    <button @disabled(match ($action) { 'start' => $running, 'stop' => in_array($mode, ['blocked', 'stopped']), default => false })
                        @class(['min-h-11 rounded-xl px-4 py-2 disabled:cursor-not-allowed disabled:opacity-50',
                            'bg-emerald-700 text-white' => $action === 'start',
                            'bg-rose-700 text-white' => $action === 'stop',
                            'border border-slate-300 dark:border-slate-600' => $action === 'retry'])>{{ $label }}</button>
                </form>
            @endforeach
        </div>
    </div>
    <div class="grid grid-cols-2 gap-3 sm:grid-cols-4" role="status">
        @foreach([
            'Stocks saved' => number_format($counts->get('ready', 0)).' / '.number_format($counts->sum()),
            'Windows left' => number_format($manager['remaining']),
            'Speed' => $manager['speed'] ? number_format($manager['speed'], 1).' / min' : '—',
            'Time left' => $minutes ? ($minutes >= 60 ? intdiv($minutes, 60).'h ' : '').($minutes % 60).'m' : '—',
        ] as $label => $value)
            <div class="rounded-xl bg-slate-100 p-3 dark:bg-slate-800">
                <div class="text-sm font-medium text-slate-600 dark:text-slate-300">{{ $label }}</div>
                <div class="mt-1 text-lg font-bold tabular-nums">{{ $value }}</div>
            </div>
        @endforeach
    </div>
    <progress class="block h-2 w-full accent-emerald-600" value="{{ $counts->get('ready', 0) }}" max="{{ max(1, $counts->sum()) }}" aria-label="Successful stock downloads"></progress>
    <div class="space-y-1 text-sm text-slate-600 dark:text-slate-300">
        @if($mode === 'blocked')
            <p class="font-bold text-rose-700 dark:text-rose-300">Angel One login failed or market data access was refused. Downloads are paused. Test the saved Angel One settings, then press Start downloads.</p>
        @elseif($mode === 'stopped')
            <p>Start downloads resumes from the last saved window. Individually paused stocks stay paused.</p>
        @elseif(!$running)
            <p>Press Start downloads to run batches in this browser or from an external scheduler. Previously failed stocks with retries left will be queued again.</p>
        @elseif(!$externalRecent && !$cron)
            <p class="font-semibold text-amber-800 dark:text-amber-300">Keep this tab visible or <a class="underline" href="#angel-scheduler">set up an external scheduler</a> for unattended downloads.</p>
        @else
            <p>Downloads continue while a scheduler is active. Stop pauses all sources after the current request.</p>
        @endif
        <p>Speed and time left use saved date windows per minute after two successful batches.</p>
        @if($manager['retrying'])
            <p>{{ $manager['retrying'] }} waiting to retry · Automatic retries after 1, 3 and 10 minutes</p>
        @endif
        @if(!$cron && !$externalRecent && $mode === 'scheduled')
            <p class="font-semibold text-amber-800 dark:text-amber-300">No recent scheduler heartbeat. You can start here without cron.</p>
        @endif
        @if($manager['external'])
            <p>Last external scheduler call · {{ \Carbon\CarbonImmutable::createFromTimestamp($manager['external'], 'Asia/Kolkata')->format('d M H:i:s') }} IST{{ $externalRecent ? '' : ' · Over 3 minutes ago' }}</p>
        @endif
        @if($heartbeat)
            <p>Laravel scheduler heartbeat · {{ $heartbeat }} IST{{ $cron ? '' : ' · Over 3 minutes ago' }}</p>
        @endif
        <p>Last Angel One run · {{ $lastRun ?? 'No recent run recorded' }}</p>
    </div>
</div>
<nav class="flex flex-wrap gap-2" aria-label="Filter downloads">
    @foreach(['all' => 'All', 'ready' => 'Successful', 'pending' => 'Queued', 'failed' => 'Failed', 'paused' => 'Paused'] as $key => $label)
        <a href="{{ route('admin.angel.index', ['filter' => $key]) }}#angel-progress"
            @if($key === $filter) aria-current="page" @endif
            @class(['inline-flex min-h-11 items-center gap-2 rounded-xl px-3 py-2 text-sm font-semibold', 'bg-indigo-600 text-white' => $key === $filter, 'border border-slate-300 dark:border-slate-600' => $key !== $filter])>
            {{ $label }} <span class="tabular-nums">{{ number_format($key === 'all' ? $counts->sum() : $counts->get($key, 0)) }}</span>
        </a>
    @endforeach
</nav>
