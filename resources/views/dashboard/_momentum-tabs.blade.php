<nav aria-label="Momentum dashboard" class="grid grid-cols-3 gap-1 sm:flex sm:flex-wrap sm:gap-2">
    @foreach(['dashboard' => '52-week highs', 'momentum.gainers' => 'Consistent Gainers', 'momentum.losers' => 'Consistent Losers'] as $page => $text)
        @php
            $active = request()->routeIs($page);
            $query = $page === 'dashboard' ? array_filter(['date' => request('as_of'), 'search' => request('search')]) : $scanQuery;
        @endphp
        <a aria-label="{{ $text }}" href="{{ route($page, $query) }}" @if($active) aria-current="page" @endif
           @class(['inline-flex min-h-11 items-center justify-center rounded-xl px-1 py-2 text-sm font-bold sm:px-3',
               'bg-indigo-600 text-white' => $active,
               'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => !$active])>
            <span class="hidden sm:inline">{{ $text }}</span>
            <span class="sm:hidden">{{ match ($page) { 'dashboard' => '52W highs', 'momentum.gainers' => 'Gainers', default => 'Losers' } }}</span>
        </a>
    @endforeach
</nav>
