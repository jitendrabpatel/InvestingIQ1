@props(['category' => null, 'sector' => null, 'compact' => false])

{{-- The same two labels next to every stock in the app: its board/market-cap group and its sector. --}}
@if($compact)
    @php
        $labels = collect([$category, filled($sector) ? $sector : 'Unclassified'])->filter();
        $phoneLabels = $labels->diff(['Main Board', 'Unclassified']);
    @endphp
    <div {{ $attributes->class(['max-lg:hidden' => $phoneLabels->isEmpty()])->merge(['class' => 'truncate text-[9px] font-sans font-semibold text-slate-500 dark:text-slate-400']) }}>
        <span class="hidden lg:inline">{{ $labels->join(' · ') }}</span>
        <span class="lg:hidden">{{ $phoneLabels->join(' · ') }}</span>
    </div>
@else
    <div data-stock-tags {{ $attributes->merge(['class' => 'flex flex-wrap items-center gap-1']) }}>
        @if(filled($category))
            <x-ui.stock-badge :label="$category" />
        @endif
        <x-ui.sector-pill :label="$sector" />
    </div>
@endif
