<h3 class="text-lg font-bold">{{ $stock->symbol }} · {{ $stock->company_name }}</h3>
@if($schemes->isNotEmpty())
    <p class="mt-1 text-slate-600 dark:text-slate-300">
        {{ date('M Y', strtotime($schemes->first()->previous_month)) }} → {{ date('M Y', strtotime($month)) }}
        · Active schemes, split-adjusted shares
    </p>
    <p class="my-4 rounded-xl bg-slate-100 p-3 font-semibold tabular-nums dark:bg-slate-800">
        Total shares &nbsp; {{ number_format($schemes->sum('previous_shares')) }} → {{ number_format($schemes->sum('shares')) }}
    </p>
    <ul class="divide-y divide-slate-200 dark:divide-slate-700">
        @foreach($schemes as $scheme)
            <li class="py-3">
                <p class="text-xs text-slate-500 dark:text-slate-400">{{ $scheme->amc }}</p>
                <p class="font-semibold wrap-anywhere">{{ $scheme->scheme_name }}</p>
                <div class="mt-1 flex flex-wrap justify-between gap-2 tabular-nums">
                    <span>{{ number_format($scheme->previous_shares) }} → {{ number_format($scheme->shares) }}</span>
                    @if($scheme->share_change < 0)
                        <strong class="text-rose-700 dark:text-rose-300">{{ $scheme->shares == 0 ? 'Exited' : 'Sold' }} −{{ number_format(abs($scheme->share_change)) }}</strong>
                    @elseif($scheme->share_change > 0)
                        <strong class="text-emerald-700 dark:text-emerald-300">{{ $scheme->previous_shares == 0 ? 'New' : 'Bought' }} +{{ number_format($scheme->share_change) }}</strong>
                    @else
                        <strong>Unchanged</strong>
                    @endif
                </div>
            </li>
        @endforeach
    </ul>
@else
    <p>No active schemes reported for this period.</p>
@endif
