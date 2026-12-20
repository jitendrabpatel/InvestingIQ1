@php
    $navigation = app(\App\Support\Navigation::class);
    $user = auth()->user();
    $current = $navigation->current($user);
    $siblings = $current ? $navigation->modules($user)->where('section', $current['section']) : collect();
    $isDetail = $current && ! request()->routeIs($current['route']) && ! request()->routeIs('trading-engine.*');
@endphp

@if($isDetail)
    <nav aria-label="Breadcrumb" class="mb-3 flex min-w-0 items-center gap-2 text-xs text-slate-500 dark:text-slate-400">
        <a href="{{ route($current['route']) }}" data-back-link class="shrink-0 rounded-lg border border-slate-200 bg-white px-3 py-2 font-bold text-slate-700 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">← Back</a>
        <span class="shrink-0">{{ $current['section'] }}</span>
        <span aria-hidden="true">›</span>
        <a href="{{ route($current['route']) }}" class="shrink-0 font-semibold text-indigo-700 hover:underline dark:text-indigo-300">{{ $current['label'] }}</a>
        <span aria-hidden="true">›</span>
        <span class="min-w-0 truncate" aria-current="page">{{ trim(explode(' - ', str_replace(' — ', ' - ', strip_tags($__env->yieldContent('title'))))[0]) }}</span>
    </nav>
@endif

@if($siblings->count() > 1)
    <nav aria-label="{{ $current['section'] }} pages" data-section-tabs class="no-scrollbar -mx-4 mb-4 flex gap-1.5 overflow-x-auto px-4 sm:mx-0 sm:px-0 lg:hidden">
        @foreach($siblings as $module)
            @php($isActive = $module['route'] === $current['route'])
            <a
                href="{{ route($module['route']) }}"
                @if($isActive) data-active @endif
                class="shrink-0 whitespace-nowrap rounded-full border px-3 py-1.5 text-xs font-bold {{ $isActive ? 'border-emerald-300 bg-emerald-50 text-emerald-800 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-300' : 'border-slate-200 bg-white text-slate-600 hover:border-slate-300 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}"
            >{{ $module['label'] }}</a>
        @endforeach
    </nav>
@endif
