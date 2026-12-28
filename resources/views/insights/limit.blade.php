@extends('layouts.app')

@section('title', 'Daily 360° reports - InvestingIQ')

@section('content')
<section class="glass-panel mx-auto max-w-2xl space-y-4 rounded-2xl p-5 text-slate-900 dark:text-white">
    <h1 class="text-xl font-bold">Today’s 360° reports</h1>
    <p>{{ $message }}</p>
    <h2 class="font-semibold">Reopen any of these stocks today</h2>
    <div class="flex flex-wrap gap-2">
        @foreach($symbols as $symbol)
            <a href="{{ route('insights.stock', $symbol) }}" class="inline-flex min-h-12 items-center rounded-xl bg-indigo-600 px-4 font-bold text-white hover:bg-indigo-700">{{ $symbol }}</a>
        @endforeach
    </div>
</section>
@endsection
