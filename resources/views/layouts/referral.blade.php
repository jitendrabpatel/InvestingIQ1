<!doctype html>
<html lang="en" data-font="instrument" data-weight="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title')</title>
    @fonts
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-slate-50 px-4 py-8 text-slate-900">
    <main class="mx-auto max-w-lg space-y-5">
        <header class="flex items-center justify-between">
            <div class="flex items-center gap-2 text-lg font-bold"><img src="{{ asset('investingiq.svg') }}" width="32" height="32" alt="">InvestingIQ</div>
            <form action="{{ route('logout') }}" method="POST">@csrf<button class="px-2 py-3 text-sm font-semibold text-indigo-700">Sign out</button></form>
        </header>
        @php($flashStyles = ['success' => 'bg-emerald-50 text-emerald-900 border border-emerald-200', 'warning' => 'bg-amber-50 text-amber-950 border border-amber-200', 'error' => 'bg-rose-50 text-rose-900 border border-rose-200'])
        @foreach($flashStyles as $key => $style)
            @if(session($key))<p role="{{ $key === 'error' ? 'alert' : 'status' }}" class="rounded-xl p-3 text-sm {{ $style }}">{{ session($key) }}</p>@endif
        @endforeach
        @yield('content')
    </main>
</body>
</html>
