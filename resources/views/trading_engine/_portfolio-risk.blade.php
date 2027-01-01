<section aria-label="Portfolio risk" class="space-y-3 text-slate-900 dark:text-white">
    <div class="flex flex-wrap items-end gap-3">
        <label class="grid min-w-0 flex-1 gap-1 text-sm font-bold">
            Risk coverage
            <select class="min-h-11 w-full min-w-0 rounded-xl border border-slate-300 bg-white px-3 text-base dark:border-slate-700 dark:bg-slate-900"
                    onchange="window.location.assign(this.value)">
                <option value="{{ route('trading-engine.avoid') }}">All stocks</option>
                @foreach($portfolioChoices as $choice)
                    <option value="{{ route('trading-engine.avoid.portfolio', $choice->id) }}" @selected($portfolioRisk && $choice->id === $portfolioRisk['portfolio']->id)>{{ $choice->name }}</option>
                @endforeach
            </select>
        </label>
        @if($portfolioRisk)
            @php
                $portfolioId = $portfolioRisk['portfolio']->id;
                $state = $portfolioRisk['state'];
                $running = $state['state'] === 'running';
                $holdingCount = $portfolioRisk['rows']->count();
            @endphp
            <a class="py-3 text-sm font-bold text-indigo-700 hover:underline dark:text-indigo-300" href="{{ route('portfolio.index', ['portfolio' => $portfolioId]) }}">Portfolio ↗</a>
            @if($holdingCount)
                <button type="button" id="run-scan" data-run="{{ route('trading-engine.avoid.portfolio.run', $portfolioId) }}"
                        data-status="{{ route('portfolio.scanner.status', $portfolioId) }}" @disabled($running)
                        class="inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 px-4 text-sm font-bold text-white hover:bg-indigo-500 disabled:opacity-60 sm:w-auto">
                    <x-ui.icon name="refresh" class="size-5" /> Scan portfolio &amp; market
                </button>
            @endif
        @endif
    </div>
    @if($portfolioRisk && ! $holdingCount)
        <p class="text-sm">This portfolio has no open equity positions. Add a stock to scan its news, or select All stocks for a market-only scan.</p>
    @elseif($portfolioRisk)
        <p id="scan-status" class="text-sm font-semibold text-slate-600 dark:text-slate-300" role="status">
            @if($running){{ $state['stage'] }}…
            @elseif($state['state'] === 'failed')The last scan was interrupted. Saved headlines are shown below.
            @elseif($state['state'] === 'done')Last portfolio scan · {{ $state['finished'] }} IST
            @else Scan to update company news for your current holdings and check the wider market.
            @endif
        </p>
        @if(!empty($state['warnings']))
            <details class="rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                <summary class="cursor-pointer font-bold">Partial update · view warnings</summary>
                @foreach($state['warnings'] as $warning)<p>{{ $warning }}</p>@endforeach
            </details>
        @endif
        <div class="glass-panel overflow-hidden rounded-2xl">
            <header class="space-y-1 p-4">
                <h2 class="text-lg font-bold">Company news · Last {{ $portfolioRisk['days'] }} days</h2>
                <p class="text-sm">{{ $portfolioRisk['covered'] }} of {{ $holdingCount }} {{ \Illuminate\Support\Str::plural('holding', $holdingCount) }} with news · <strong class="text-rose-700 dark:text-rose-300">{{ $portfolioRisk['negative'] }} with negative headlines</strong></p>
                <p class="text-sm text-slate-600 dark:text-slate-300">Each stock shows its latest negative headline if available, otherwise its latest story. Tap a symbol for all its news.</p>
            </header>
            <div class="max-h-96 divide-y divide-slate-200 overflow-y-auto border-t border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                @foreach($portfolioRisk['rows'] as $row)
                    @php
                        $stock = $row['stock'];
                        $headline = $row['headline'];
                    @endphp
                    <article class="grid min-w-0 gap-2 px-4 py-3 text-sm sm:grid-cols-[10rem_minmax(0,1fr)]">
                        <div class="flex flex-wrap items-baseline gap-x-3 sm:block">
                            <a class="break-words text-base font-bold text-indigo-700 hover:underline dark:text-indigo-300"
                               href="{{ route('portfolio.scanner', ['selection' => $portfolioId, 'stock' => $stock->id, 'type' => 'news', 'days' => $portfolioRisk['days']]) }}">{{ $stock->symbol }} ↗</a>
                            @if($headline)
                                <p class="text-slate-600 dark:text-slate-300">{{ $row['count'] }} {{ \Illuminate\Support\Str::plural('story', $row['count']) }} · {{ $row['negative'] }} negative</p>
                            @endif
                        </div>
                        @if($headline)
                            <div class="min-w-0 space-y-1 break-words">
                                <p class="text-slate-600 dark:text-slate-300">
                                    @if($headline->sentiment < 0)<strong class="text-rose-700 dark:text-rose-300">Negative</strong>
                                    @elseif($headline->sentiment > 0)<strong class="text-emerald-700 dark:text-emerald-300">Positive</strong>
                                    @else{{ $headline->sentiment === null ? 'Unscored' : 'Neutral' }}@endif
                                    · {{ $headline->event_date->format('j M') }} @if($headline->publisher) · {{ $headline->publisher }} @endif
                                </p>
                                @if(preg_match('~^https?://~i', $headline->url ?? ''))
                                    <a href="{{ $headline->url }}" target="_blank" rel="noopener noreferrer" class="block font-semibold hover:underline">{{ $headline->headline }} ↗</a>
                                @else
                                    <p class="font-semibold">{{ $headline->headline }}</p>
                                @endif
                                @if($headline->sentiment_reason)
                                    <p class="text-slate-600 dark:text-slate-300">{{ $headline->sentiment_reason }}</p>
                                @endif
                            </div>
                        @else
                            <p class="text-slate-600 dark:text-slate-300">No recent company news saved.</p>
                        @endif
                    </article>
                @endforeach
            </div>
        </div>
        @include('insights._scan-progress')
    @endif
</section>
