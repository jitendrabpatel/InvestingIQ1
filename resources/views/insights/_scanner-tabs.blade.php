@php
    $inScanner = request()->routeIs($module.'.scanner');
    $inactive = 'border border-slate-300 text-slate-700 dark:border-slate-700 dark:text-slate-200';
    $active = 'bg-indigo-600 text-white';
@endphp
<nav class="flex gap-2 text-sm font-bold" aria-label="Investment views">
    <a href="{{ route($module.'.index', $module === 'portfolio' ? ['portfolio' => $selection ?? null] : []) }}"
        class="rounded-xl px-4 py-2.5 {{ $inScanner ? $inactive : $active }}" @unless($inScanner) aria-current="page" @endunless>{{ $module === 'portfolio' ? 'Portfolio' : 'Watchlists' }}</a>
    <a href="{{ route($module.'.scanner', ['selection' => $selection ?? null]) }}"
        class="rounded-xl px-4 py-2.5 {{ $inScanner ? $active : $inactive }}" @if($inScanner) aria-current="page" @endif>Scanner</a>
</nav>
