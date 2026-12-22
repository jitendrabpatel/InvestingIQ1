@props([
    'id', 'label' => 'Filters', 'title' => null, 'context' => null, 'metrics' => [],
    'defaults' => [], 'searchable' => false, 'reset' => null,
])

@php
    $applied = collect(request()->only(array_keys($defaults)))->filter(
        static fn (mixed $value, string $field): bool => filled($value) && $value != $defaults[$field]
    );
@endphp

<section {{ $attributes->merge(['class' => 'relative']) }} data-filter-drawer>
    <div class="phone-toolbar md:hidden">
        <div class="flex items-center justify-between gap-2">
            <div class="min-w-0">
                @if($title)<h1 class="text-base font-bold">{{ $title }}</h1>@endif
                @if($context)<p class="truncate text-xs text-slate-600 dark:text-slate-300">{{ $context }}</p>@endif
            </div>
            <button type="button" class="flex min-h-11 shrink-0 items-center gap-1 rounded-xl px-2 text-xs font-bold text-indigo-700 dark:text-indigo-300"
                aria-controls="{{ $id }}" aria-expanded="false" data-filter-toggle>
                <x-ui.icon name="sliders" /> Filters ({{ $applied->count() }})
            </button>
        </div>
        @if($metrics)
            <dl class="phone-metrics">
                @foreach($metrics as $name => $value)
                    <div><dt>{{ $name }}</dt><dd>{{ $value }}</dd></div>
                @endforeach
            </dl>
        @endif
        @if($searchable)
            <form action="{{ request()->url() }}" method="GET" role="search" class="phone-search">
                @foreach(request()->except(['search', 'page']) as $key => $value)
                    @if(is_scalar($value) && array_key_exists($key, $defaults))
                        <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                    @endif
                @endforeach
                <input type="search" name="search" aria-label="Search stock or company" placeholder="Search stock or company" value="{{ request('search') }}" data-instrument-suggestions="stock">
                <button aria-label="Search" type="submit"><x-ui.icon name="search" /></button>
            </form>
        @endif
    </div>
    <div class="fixed inset-0 z-[65] hidden bg-slate-950/50 md:hidden" data-filter-backdrop></div>
    <div id="{{ $id }}" data-filter-panel class="hidden md:block" role="region" aria-label="{{ $label }}">
        <div class="phone-sheet-head md:hidden">
            <h2 class="text-base font-bold">{{ $label }}</h2>
            <button type="button" class="min-h-11 px-3 text-sm font-semibold" data-filter-close>Close</button>
        </div>
        <div class="phone-sheet-fields">{{ $slot }}</div>
        <div class="phone-sheet-actions md:hidden">
            <a href="{{ $reset ?? request()->url() }}" class="rounded-xl border border-slate-300 px-5">Reset</a>
            <button type="button" data-filter-apply class="flex-1 rounded-xl bg-indigo-600 text-white">Apply filters</button>
        </div>
    </div>
</section>
