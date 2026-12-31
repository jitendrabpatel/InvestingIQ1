@php
    $line = $row['line'];
    $floor = min($line);
    $height = max($line) - $floor;
    $points = [];
    foreach ($line as $x => $y) {
        $points[] = round(120 * $x / (count($line) - 1), 1).','.round(34 - 32 * ($y - $floor) / $height, 1);
    }
    $gap = static fn (?float $level): string => $level ? $pct(($row['close'] / $level - 1) * 100) : '—';
@endphp
<details class="glass-card group rounded-2xl" data-momentum-stock="{{ $row['symbol'] }}">
    <summary class="cursor-pointer list-none rounded-2xl p-4 focus-visible:ring-2 focus-visible:ring-indigo-500 [&::-webkit-details-marker]:hidden">
        <div class="flex items-center gap-3">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-baseline gap-x-2">
                    <strong class="break-all text-lg font-extrabold text-slate-950 dark:text-white">{{ $row['symbol'] }}</strong>
                    <span class="text-sm tabular-nums">{{ $price($row['close']) }}</span>
                </div>
                <p class="truncate text-sm text-slate-600 group-open:whitespace-normal group-open:break-words dark:text-slate-300">{{ $row['name'] }}</p>
            </div>
            <svg viewBox="-2 0 124 36" class="hidden w-32 sm:block {{ $tone }}" role="img" aria-label="Price trend over {{ $scan['sessions'] }} sessions">
                <polyline points="{{ implode(' ', $points) }}" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" fill="none"/>
            </svg>
            <div class="text-right">
                <div class="text-lg font-extrabold tabular-nums {{ $tone }}">{{ $pct($row['return']) }}</div>
                <div class="text-xs text-slate-500 dark:text-slate-400">Return</div>
            </div>
            <span aria-hidden="true" class="text-xl font-semibold text-indigo-600 group-open:rotate-45 dark:text-indigo-300">+</span>
        </div>
        <dl class="mt-3 grid grid-cols-3 gap-2 text-sm sm:grid-cols-5">
            @foreach([
                $days => $row['matches'].'/'.$scan['sessions'],
                'Day share' => number_format($row['percent'], 1).'%',
                'Streak' => $row['streak'].' '.Str::plural('day', $row['streak']),
                'Vs benchmark' => $pct($row['relative'], ' pp'),
                'Appearances' => $row['appearances'].'/'.$row['observations'],
            ] as $key => $value)
                <div @class(['hidden sm:block' => $loop->iteration > 3])>
                    <dt class="text-slate-600 dark:text-slate-400">{{ $key }}</dt>
                    <dd class="font-bold tabular-nums">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        <div class="mt-3 flex flex-wrap gap-2 text-xs font-semibold">
            @if($row['jump'])
                <span class="rounded-lg bg-amber-100 px-2 py-1 text-amber-900 dark:bg-amber-500/20 dark:text-amber-200">Check {{ number_format($row['largest'], 1) }}% daily move</span>
            @endif
            @foreach(array_slice($row['tags'], 0, 2) as $tag)
                <span class="rounded-lg bg-indigo-50 px-2 py-1 text-indigo-800 dark:bg-indigo-500/20 dark:text-indigo-200">{{ $labels[$tag] }}</span>
            @endforeach
            @if(count($row['tags']) > 2)<span class="py-1">+{{ count($row['tags']) - 2 }} more</span>@endif
        </div>
    </summary>
    <div class="space-y-4 border-t border-slate-200 p-4 text-sm dark:border-slate-700">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-bold">{{ $date($scan['base']) }} · {{ $price($row['start']) }} → {{ $price($row['close']) }}</span>
            <span>{{ $row['sector'] ?? 'Sector unavailable' }}</span>
        </div>
        <p class="text-slate-600 dark:text-slate-300">Angel One supplied {{ $row['angelBars'] }} of {{ $scan['sessions'] + 1 }} closes, including the starting close in the count.</p>
        <svg viewBox="-2 0 124 36" class="h-20 w-full sm:hidden {{ $tone }}" aria-hidden="true">
            <polyline points="{{ implode(' ', $points) }}" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round" fill="none"/>
        </svg>
        @if(count($row['tags']) > 2)
            <div class="flex flex-wrap gap-2">
                @foreach(array_slice($row['tags'], 2) as $tag)<span class="rounded-lg bg-indigo-50 px-2 py-1 text-indigo-800 dark:bg-indigo-500/20 dark:text-indigo-200">{{ $labels[$tag] }}</span>@endforeach
            </div>
        @endif
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
            @foreach([
                'Up / flat / down' => $row['up'].' / '.($scan['sessions'] - $row['up'] - $row['down']).' / '.$row['down'],
                'Longest streak' => $row['longest'].' sessions',
                'Avg positive day' => $pct($row['avg_up']),
                'Avg negative day' => $pct($row['avg_down']),
                'Daily slope' => $pct($row['slope']),
                'Trend stability (R²)' => number_format($row['stability'], 3),
                'Max drawdown' => $pct($row['drawdown']),
                'Acceleration' => $pct($row['acceleration'], ' pp'),
                'Volume on '.strtolower($days) => $row['participation'] === null ? '—' : number_format($row['participation'], 1).'%',
                'Volume vs first half' => $row['volume_ratio'] === null ? '—' : number_format($row['volume_ratio'], 2).'×',
                'Vs benchmark' => $pct($row['relative'], ' pp'),
                'Vs sector ('.$row['peer_count'].' peers)' => $pct($row['sector_relative'], ' pp'),
                'From 52W high' => $gap($row['high']),
                'From 52W low' => $gap($row['low']),
                'Appearances' => $row['appearances'].' of '.$row['observations'],
                'Qualifying periods' => $row['frames'] ? implode(', ', $row['frames']).' sessions' : '—',
            ] as $key => $value)
                <div><dt class="text-slate-600 dark:text-slate-400">{{ $key }}</dt><dd class="font-semibold tabular-nums">{{ $value }}</dd></div>
            @endforeach
            @foreach($row['averages'] as $length => $average)
                <div><dt class="text-slate-600 dark:text-slate-400">{{ $length }}-session SMA</dt><dd class="font-semibold tabular-nums">{{ $price($average) }} @if($average) · {{ $gap($average) }} @endif</dd></div>
            @endforeach
        </dl>
        @if($filters['as_of'] === $defaults['as_of'])
            @feature('portfolio_insights')
                <a class="inline-flex min-h-11 items-center font-semibold text-indigo-700 underline dark:text-indigo-300" href="{{ route('stocks.chart', $row['symbol']) }}">Open price chart →</a>
            @endfeature
        @endif
    </div>
</details>
