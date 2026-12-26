@props(['variant' => 'sidebar'])

@php
    $navigation = app(\App\Support\Navigation::class);
    $modules = $navigation->modules(auth()->user());
    $current = $navigation->current(auth()->user());
@endphp

@if($variant === 'mobile')
    @php
        $section = $current['section'] ?? '';
        $group = str_starts_with($section, 'Admin') ? 'Admin' : (in_array($section, ['Market', 'Mutual Funds'], true) ? $section : 'Menu');
        $tabs = ['Admin' => ['Admin', 'shield'], 'Mutual Funds' => ['MF', 'pie'], 'Market' => ['Stocks', 'trend'], 'Menu' => ['Menu', 'menu']];
    @endphp
    <div class="phone-tabs" data-user="{{ auth()->id() ?? 'guest' }}">
        @foreach($tabs as $key => [$title, $icon])
            @continue($key === 'Admin' && ! auth()->user()?->isAdmin())
            @continue($key === 'Mutual Funds' && ! $modules->contains('section', $key))
            @continue($key === 'Market' && ! $modules->contains('section', $key))
            <button type="button" data-drawer-open="{{ $key }}" aria-controls="mobile-nav-drawer" aria-expanded="false"
                aria-label="{{ $key === 'Menu' ? 'Main Menu' : ($key === 'Mutual Funds' ? $key : $title) }}"
                @if($group === $key) aria-current="true" @endif>
                <x-ui.icon :name="$icon" />
                <span>{{ $title }}</span>
            </button>
        @endforeach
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
                {{-- Keep Admin System open alongside non-admin groups so System Settings and System Health stay visible. --}}
                <div data-menu-group="{{ $section }}" data-default-open="{{ $holdsCurrent || $section === 'Admin System' || ! str_starts_with($section, 'Admin') ? '1' : '0' }}" @if($holdsCurrent) data-current @endif>
                    <button type="button" data-menu-heading aria-expanded="true" class="app-sidebar-section flex w-full items-center justify-between rounded-lg px-3 py-1.5 text-[10px] font-bold uppercase tracking-[0.14em] text-slate-500 hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800">
                        <span>{{ $section }}</span>
                        <span data-menu-chevron aria-hidden="true">▾</span>
                    </button>
                    <div data-menu-items class="space-y-0.5">
                        @foreach($entries as $module)
                            @php($isActive = ($current['route'] ?? null) === $module['route'])
                            <a
                                href="{{ route($module['route']) }}" data-module="{{ $module['route'] }}"
                                title="{{ $module['label'] }}"
                                data-menu-text="{{ mb_strtolower($module['label'].' '.$section.' '.($module['keywords'] ?? '')) }}"
                                @if($isActive) aria-current="page" @endif
                                class="app-sidebar-link flex min-h-10 items-center gap-3 rounded-lg px-3 py-2 text-sm font-semibold transition-colors {{ $isActive ? 'bg-emerald-50 text-emerald-800 ring-1 ring-emerald-200 dark:bg-emerald-500/15 dark:text-emerald-300 dark:ring-emerald-500/25' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-950 dark:text-slate-300 dark:hover:bg-slate-800 dark:hover:text-white' }}"
                            >
                                <x-ui.icon :name="$module['icon']" class="h-5 w-5 shrink-0" />
                                <span class="app-sidebar-label min-w-0 truncate">{{ $module['label'] }}</span>
                            </a>
                        @endforeach
                        @if($variant === 'drawer' && $entries->contains('route', 'date-matrix.index'))
                            <a class="app-sidebar-link flex items-center gap-3 px-3 text-sm font-semibold" data-menu-text="combined 52wh vg confluence" data-confluence href="{{ route('date-matrix.index', ['tab' => 'combined']) }}"><x-ui.icon name="grid" />52WH + VG Confluence</a>
                        @endif
                        @if($variant === 'drawer' && $entries->contains('route', 'trading-engine.candidates'))
                            <a class="app-sidebar-link flex items-center gap-3 px-3 text-sm font-semibold" data-menu-text="52w pullbacks" title="52W Pullbacks" data-module="trading-engine.pullbacks" href="{{ route('trading-engine.pullbacks') }}"><x-ui.icon name="trend" />52W Pullbacks</a>
                        @endif
                    </div>
                </div>
            @endforeach
        </nav>
        <p data-menu-empty class="hidden px-3 text-xs text-slate-500 dark:text-slate-400">No page matches.</p>
    </div>
@endif
