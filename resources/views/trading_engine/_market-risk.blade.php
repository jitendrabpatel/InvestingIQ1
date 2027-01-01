@php
    $ist = static fn (int $time): string => \Carbon\CarbonImmutable::createFromTimestamp($time, 'Asia/Kolkata')->format('j M, H:i');
    $tones = [
        'negative' => ['Negative', 'text-rose-700 dark:text-rose-300', 'bg-rose-500'],
        'mixed' => ['Mixed', 'text-amber-800 dark:text-amber-300', 'bg-amber-400'],
        'unclear' => ['Unclear', 'text-slate-600 dark:text-slate-300', 'bg-slate-300 dark:bg-slate-600'],
        'positive' => ['Positive', 'text-emerald-700 dark:text-emerald-300', 'bg-emerald-500'],
    ];
@endphp

<section aria-labelledby="market-risk-title" class="space-y-3 text-slate-900 dark:text-white">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 id="market-risk-title" class="text-xl font-black tracking-tight">Market news & sentiment</h1>
            <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">
                Last 24 hours
                @if($marketNews['checked'])
                    · Last check {{ $ist($marketNews['checked']) }} IST
                @endif
            </p>
        </div>
        @if($portfolioRisk)
            <a href="#stock-flags" class="py-2 text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">Stock flags ↓</a>
        @else
            <form method="POST" action="{{ route('trading-engine.avoid.news') }}" id="market-news-form" class="flex w-full items-center gap-3 sm:w-auto">
                @csrf
                @foreach(request()->only(['search', 'reason', 'market_category']) as $field => $value)
                    <input type="hidden" name="{{ $field }}" value="{{ $value }}">
                @endforeach
                <a href="#stock-flags" class="shrink-0 py-3 text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300">Stock flags ↓</a>
                <button type="submit" class="inline-flex min-h-11 flex-1 whitespace-nowrap items-center justify-center gap-2 rounded-xl bg-indigo-600 px-3 text-sm sm:px-5 sm:text-base font-bold text-white hover:bg-indigo-500 disabled:opacity-70">
                    <x-ui.icon name="refresh" class="size-5" />
                    <span aria-live="polite">Scan market news</span>
                </button>
            </form>
        @endif
    </div>

    @if(session('news_reused'))
        <p class="text-sm text-indigo-700 dark:text-indigo-300" role="status">A scan started in the last five minutes. This page shows the latest saved results.</p>
    @endif
    @if(! $marketNews['checked'])
        <p class="glass-panel rounded-2xl p-4 text-sm">Scan Indian and global headlines for market moves, interest rates, currency changes, energy prices and trade tensions.</p>
    @else
        @if($marketNews['failed'] || now()->timestamp - $marketNews['checked'] > 3600)
            <div class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-500/10 dark:text-amber-200" role="status">
                @if(now()->timestamp - $marketNews['checked'] > 3600)
                    Last check was over an hour ago. Run a new scan.
                @endif
                @if($marketNews['failed'])
                    {{ $marketNews['unavailable'] ? 'All feeds unavailable.' : 'Partial coverage.' }}
                    Could not refresh {{ implode(', ', $marketNews['failed']) }}. Earlier headlines are marked as saved.
                @endif
            </div>
        @endif
        <div class="grid items-start gap-3 lg:grid-cols-2">
            @foreach($marketNews['groups'] as $scope => $group)
                @php
                    $total = count($group['items']);
                    $counts = $group['counts'];
                @endphp
                <article class="glass-panel min-w-0 space-y-3 rounded-2xl p-4">
                    <header class="flex flex-wrap items-baseline justify-between gap-1">
                        <h2 class="text-lg font-bold">{{ $scope }}</h2>
                        @if($total)
                            <span class="text-sm text-slate-600 dark:text-slate-300">{{ $total }} {{ \Illuminate\Support\Str::plural('headline', $total) }}</span>
                        @endif
                    </header>
                    @if(! $total)
                        <p class="text-sm text-slate-600 dark:text-slate-300">No recent headlines available for this region.</p>
                    @else
                        <div aria-hidden="true" class="flex h-2 overflow-hidden rounded-full">
                            @foreach($tones as $key => [$label, $color, $bar])
                                <span class="{{ $bar }}" style="width: {{ 100 * ($counts[$key] ?? 0) / $total }}%"></span>
                            @endforeach
                        </div>
                        <div class="grid grid-cols-2 gap-x-2 gap-y-1 text-sm font-semibold sm:flex sm:flex-wrap sm:justify-between">
                            @foreach($tones as $key => [$label, $color])
                                <span class="{{ $color }}">{{ $counts[$key] ?? 0 }} {{ $label }}</span>
                            @endforeach
                        </div>
                        @include('trading_engine._risk-headline', ['item' => $group['items'][0]])
                        @if($total > 1)
                            <details class="border-t border-slate-200 dark:border-slate-700">
                                <summary class="cursor-pointer py-2 text-sm font-bold text-indigo-700 dark:text-indigo-300">Review {{ $total - 1 }} more {{ \Illuminate\Support\Str::plural('headline', $total - 1) }}</summary>
                                <div class="max-h-96 space-y-4 overflow-y-auto overscroll-contain pr-1">
                                    @foreach(array_slice($group['items'], 1) as $item)
                                        @include('trading_engine._risk-headline')
                                    @endforeach
                                </div>
                            </details>
                        @endif
                    @endif
                </article>
            @endforeach
        </div>
        <p class="text-xs leading-relaxed text-slate-600 dark:text-slate-300">Google News RSS · Up to 15 recent headlines per topic. Negative headlines appear first. Labels reflect headline keywords. Mixed means conflicting signals. Unclear includes questions and forecasts. Stock filters apply only to the screening rules below.</p>
    @endif
    <div class="glass-panel flex flex-wrap items-center justify-between gap-3 rounded-2xl px-4 py-3 text-sm">
        <div>
            <h2 class="font-bold">Main Board breadth</h2>
            @if($marketBreadth && $marketBreadth['compared'])
                <p class="text-slate-600 dark:text-slate-300">
                    {{ \Carbon\CarbonImmutable::parse($marketBreadth['current'])->format('j M Y') }} vs {{ \Carbon\CarbonImmutable::parse($marketBreadth['previous'])->format('j M Y') }}
                    · {{ number_format($marketBreadth['compared']) }} of {{ number_format($marketBreadth['total']) }} stocks with both closes
                </p>
            @else
                <p class="text-slate-600 dark:text-slate-300">Waiting for two consecutive sessions with comparable closes.</p>
            @endif
        </div>
        @if($marketBreadth && $marketBreadth['compared'])
            <div class="flex flex-wrap gap-x-4 gap-y-1 font-bold tabular-nums">
                <span class="text-emerald-700 dark:text-emerald-300">{{ number_format($marketBreadth['up']) }} advanced</span>
                <span class="text-rose-700 dark:text-rose-300">{{ number_format($marketBreadth['down']) }} declined</span>
                <span>{{ number_format($marketBreadth['flat']) }} unchanged</span>
            </div>
        @endif
    </div>
</section>
@if(! $portfolioRisk)
<script>
    const marketNewsForm = document.getElementById('market-news-form');
    marketNewsForm.addEventListener('submit', () => {
        marketNewsForm.querySelector('button').disabled = true;
        marketNewsForm.querySelector('button span').textContent = 'Scanning headlines…';
    });
    window.addEventListener('pageshow', () => {
        marketNewsForm.querySelector('button').disabled = false;
        marketNewsForm.querySelector('button span').textContent = 'Scan market news';
    });
</script>
@endif
