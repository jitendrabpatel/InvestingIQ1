<section class="iq-prices" aria-label="Stock price chart">
    <header class="iq-prices-top">
        <div class="min-w-0">
            <h2 id="chart-symbol" class="truncate text-xl font-bold" data-symbol>Stock chart</h2>
            <p class="truncate text-sm text-slate-600 dark:text-slate-300" data-company></p>
        </div>
        <div class="flex shrink-0 items-center gap-1">
            <button type="button" data-prev hidden aria-label="Previous stock">‹</button>
            <button type="button" data-next hidden aria-label="Next stock">›</button>
            <button type="button" data-maximize aria-label="Expand chart" title="Expand chart" aria-pressed="false">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M3 9V3h6m6 0h6v6m0 6v6h-6m-6 0H3v-6"/></svg>
            </button>
            @unless(request()->routeIs('stocks.chart'))
                <button type="button" data-close aria-label="Close price chart" autofocus>×</button>
            @endunless
        </div>
    </header>

    <div class="iq-prices-controls">
        <div role="group" aria-label="Candle interval" class="flex gap-1">
            @foreach(['day' => 'Daily', 'week' => 'Weekly', 'month' => 'Monthly'] as $interval => $label)
                <button type="button" data-interval="{{ $interval }}" aria-pressed="{{ $interval === 'day' ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <button type="button" data-fit title="Fit all available history">Fit all</button>
    </div>

    <div class="iq-prices-readout" data-readout hidden>
        <div class="flex flex-wrap items-baseline gap-x-3">
            <strong class="text-xl" data-price></strong>
            <span data-change class="font-semibold"></span>
            <span data-date class="text-slate-600 dark:text-slate-300"></span>
        </div>
        <div class="flex flex-wrap gap-x-3">
            @foreach(['open' => 'O', 'high' => 'H', 'low' => 'L', 'close' => 'C', 'volume' => 'Vol'] as $key => $short)
                <span><span class="text-slate-500 dark:text-slate-400">{{ $short }}</span> <span data-value="{{ $key }}"></span></span>
            @endforeach
        </div>
        <div class="flex flex-wrap gap-x-4 font-semibold">
            <span class="text-blue-700 dark:text-blue-300">EMA 20 <span data-value="ema20"></span></span>
            <span class="text-orange-700 dark:text-orange-300">EMA 200 <span data-value="ema200"></span></span>
        </div>
    </div>
    <div class="iq-prices-plot">
        <div data-plot role="img" aria-label="Candlesticks, volume and 20 and 200 period exponential moving averages"></div>
        <div data-state role="status" class="absolute inset-0 grid place-content-center gap-3 px-5 text-center">
            <p data-message>Loading price history…</p>
            <button type="button" hidden data-retry>Try again</button>
        </div>
    </div>
    <footer class="iq-prices-foot text-slate-600 dark:text-slate-300">
        <p>
            <span data-coverage></span>
            @if(auth()->user()?->isAdmin())
                <a class="underline font-semibold" href="{{ route('admin.angel.index') }}">Angel One history</a>
                @unless($private ?? false)
                    · <a class="underline font-semibold" href="{{ route('admin.imports.index', ['dataset' => 'ohlcv']) }}#import-panel">Import price history</a>
                @endunless
            @endif
        </p>
        <p>TradingView Lightweight Charts™ Copyright (с) 2025 <a href="https://www.tradingview.com/" target="_blank" rel="noopener" class="underline">TradingView, Inc.</a> · <a data-license href="https://github.com/tradingview/lightweight-charts/blob/v5.4.0/LICENSE" class="underline" target="_blank" rel="noopener">License</a></p>
    </footer>
</section>
