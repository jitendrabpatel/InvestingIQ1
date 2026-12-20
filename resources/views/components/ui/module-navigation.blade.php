@props(['variant' => 'sidebar'])

@php
    $navigation = app(\App\Support\Navigation::class);
    $modules = $navigation->modules(auth()->user());
    $current = $navigation->current(auth()->user());
@endphp

@if($variant === 'mobile')
    <div class="grid auto-cols-fr grid-flow-col gap-1 px-1.5 py-1">
        @foreach($modules->filter(fn ($module) => isset($module['mobile'])) as $module)
            @php($isActive = ($current['route'] ?? null) === $module['route'])
            <a
                href="{{ route($module['route']) }}"
                @if($isActive) aria-current="page" @endif
                class="flex min-h-12 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl text-[10px] font-semibold {{ $isActive ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400' }}"
            >
                <x-ui.icon :name="$module['icon']" />
                <span class="max-w-full truncate">{{ $module['mobile'] }}</span>
            </a>
        @endforeach
        <button type="button" data-drawer-open aria-controls="mobile-nav-drawer" aria-expanded="false" class="flex min-h-12 min-w-0 flex-col items-center justify-center gap-0.5 rounded-xl text-[10px] font-semibold {{ $current !== null && ! isset($current['mobile']) ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-500/15 dark:text-emerald-300' : 'text-slate-500 dark:text-slate-400' }}">
            <x-ui.icon name="menu" />
            <span>More</span>
        </button>
    </div>
@else
    <div data-menu class="space-y-3">
        <label class="app-sidebar-label block">
            <span class="sr-only">Find a page in the menu</span>
            <input type="search" data-menu-filter placeholder="Find a page…" autocomplete="off" class="w-full rounded-lg border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-900 outline-none focus:border-indigo-400 dark:border-slate-700 dark:bg-slate-900 dark:text-white">
        </label>
        <nav aria-label="Primary navigation" class="space-y-2">
            @foreach($modules->groupBy('section') as $section => $entries)
                @php($holdsCurrent = $entries->contains('route', $current['route'] ?? null))
                {{-- Admin groups start closed so the menu stays short; the group holding the page is always open. --}}
                <div data-menu-group="{{ $section }}" data-default-open="{{ $holdsCurrent || ! str_starts_with($section, 'Admin') ? '1' : '0' }}" @if($holdsCurrent) data-current @endif>
                    <button type="button" data-menu-heading aria-expanded="true" class="app-sidebar-section flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                        <span>{{ $section }}</span>
                        <span data-menu-chevron aria-hidden="true">▾</span>
                    </button>
                    <div data-menu-items class="space-y-0.5">
                        @foreach($entries as $module)
                            @php($isActive = ($current['route'] ?? null) === $module['route'])
                            <a
                                href="{{ route($module['route']) }}"
                                title="{{ $module['label'] }}"
                                data-menu-text="{{ mb_strtolower($module['label'].' '.$section.' '.($module['keywords'] ?? '')) }}"
                                @if($isActive) aria-current="page" @endif
                                class="app-sidebar-link flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition-colors {{ $isActive ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/25' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-950 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}"
                            >
                                <x-ui.icon :name="$module['icon']" class="h-5 w-5 shrink-0" />
                                <span class="app-sidebar-label min-w-0 truncate">{{ $module['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>
        <p data-menu-empty class="hidden px-3 text-xs text-slate-500 dark:text-slate-400">No page matches.</p>
    </div>
@endif
