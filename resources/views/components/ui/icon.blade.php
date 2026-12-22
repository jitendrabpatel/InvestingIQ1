@props(['name'])

@php
    // Line icons on a 24 x 24 grid, used by the menus.
    $paths = [
        'trend' => 'M3 17l6-6 4 4 8-8M15 7h6v6',
        'bars' => 'M5 20v-7M12 20V4M19 20v-11',
        'grid' => 'M4 4h16v16H4zM4 10h16M10 4v16',
        'refresh' => 'M20 11a8 8 0 0 0-14.5-3M4 4v4h4M4 13a8 8 0 0 0 14.5 3M20 20v-4h-4',
        'target' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM12 16a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM12 12h.01',
        'pie' => 'M11 3.05A9 9 0 1 0 20.95 13H11zM14 3.5V10h6.5A8 8 0 0 0 14 3.5z',
        'flow' => 'M4 7h13M14 4l3 3-3 3M20 17H7M10 14l-3 3 3 3',
        'star' => 'M12 3.5l2.6 5.3 5.9.9-4.3 4.1 1 5.8-5.2-2.7-5.2 2.7 1-5.8-4.3-4.1 5.9-.9z',
        'briefcase' => 'M4 8h16v12H4zM9 8V5h6v3M4 13h16',
        'book' => 'M5 4h11a3 3 0 0 1 3 3v13H8a3 3 0 0 1-3-3zM5 17a3 3 0 0 1 3-3h11',
        'calculator' => 'M6 3h12v18H6zM9 7h6M9 12h.01M12 12h.01M15 12h.01M9 16h.01M12 16h.01M15 16h.01',
        'flask' => 'M10 3v6l-5.5 9.5A1.7 1.7 0 0 0 6 21h12a1.7 1.7 0 0 0 1.500-2.500L14 9V3M9 3h6M7.500 15h9',
        'user' => 'M12 12a4 4 0 1 0 0-8 4 4 0 0 0 0 8zM4.500 20a7.500 7.500 0 0 1 15 0',
        'tag' => 'M3.500 11.500V4h7.500l9.500 9.500-7.500 7.500zM8 8.500h.01',
        'mail' => 'M3 6h18v12H3zM3 7l9 6 9-6',
        'gauge' => 'M4 18a9 9 0 1 1 16 0M12 14l4-4M12 15h.01',
        'users' => 'M9 11a3.500 3.500 0 1 0 0-7 3.500 3.500 0 0 0 0 7zM3 20a6 6 0 0 1 12 0M16 4.500a3.500 3.500 0 0 1 0 6.500M17.500 14.500A6 6 0 0 1 21 20',
        'lock' => 'M6 11h12v9H6zM8.500 11V8a3.500 3.500 0 0 1 7 0v3',
        'upload' => 'M12 16V4M7 9l5-5 5 5M4 16v4h16v-4',
        'archive' => 'M3 4h18v5H3zM5 9v11h14V9M10 13h4',
        'card' => 'M3 6h18v12H3zM3 10h18M7 15h4',
        'shield' => 'M12 3l8 3v6c0 4.500-3.200 7.800-8 9-4.800-1.200-8-4.500-8-9V6zM9 12l2 2 4-4',
        'support' => 'M4 13v-1a8 8 0 0 1 16 0v1M4 13h3v5H4zM17 13h3v5h-3zM18.500 18c0 2-2.500 3-5.500 3',
        'cog' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6zM12 3v3M12 18v3M3 12h3M18 12h3M5.600 5.600l2.100 2.100M16.300 16.300l2.100 2.100M18.400 5.600l-2.100 2.100M7.700 16.300l-2.100 2.100',
        'pulse' => 'M3 12h4l3-7 4 14 3-7h4',
        'menu' => 'M4 6h16M4 12h16M4 18h16',
        'sliders' => 'M3 6h7m4 0h7M3 12h11m4 0h3M3 18h3m4 0h11M10 4v4m6 2v4M8 16v4',
        'search' => 'M11 18a7 7 0 1 0 0-14 7 7 0 0 0 0 14zM20 20l-4-4',
        'help' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18zM9.6 9.3a2.5 2.5 0 0 1 4.9.7c0 1.7-2.5 2-2.5 3.5M12 17h.01',
    ];
@endphp

<svg {{ $attributes->merge(['class' => 'h-5 w-5']) }} fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" viewBox="0 0 24 24" aria-hidden="true"><path d="{{ $paths[$name] ?? $paths['grid'] }}" /></svg>
