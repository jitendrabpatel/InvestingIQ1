@props(['symbol'])
@feature('portfolio_insights')
    <a href="{{ route('stocks.chart', $symbol) }}" data-stock-chart aria-haspopup="dialog" aria-label="Price chart for {{ $symbol }}"
       class="inline-flex min-h-8 items-center gap-1 rounded-lg bg-indigo-50 px-2 align-middle text-xs font-bold text-indigo-700 hover:bg-indigo-100 dark:bg-indigo-500/15 dark:text-indigo-300">
        <x-ui.icon name="trend" class="size-4" /> Chart
    </a>
@endfeature
