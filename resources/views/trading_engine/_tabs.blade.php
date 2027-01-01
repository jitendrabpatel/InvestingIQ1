@php
    $tabs = [
        'candidates' => ($showPlans ?? false) && ! ($isEducation ?? false) ? 'Trade Candidates' : 'Breakout Screener',
        'breakouts' => 'Timeframe Breakouts',
        'pullbacks' => '52W Pullbacks',
        'avoid' => 'Risk Flags',
        'patterns' => 'Chart Patterns',
    ];
@endphp
<nav aria-label="Breakout Scanner" class="phone-rail flex flex-wrap gap-2 border-b border-slate-200 pb-3 dark:border-slate-800">
    @foreach($tabs as $key => $label)
        @php($active = request()->routeIs('trading-engine.'.$key) || ($key === 'avoid' && request()->routeIs('trading-engine.avoid.portfolio')))
        <a href="{{ $key === 'avoid' && !empty($portfolioRisk) ? route('trading-engine.avoid.portfolio', $portfolioRisk['portfolio']->id) : route('trading-engine.'.$key) }}" @if($active) aria-current="page" @endif
           @class([
               'inline-flex min-h-10 items-center gap-2 rounded-xl px-3 py-2 text-sm font-bold',
               'bg-violet-100 text-violet-800 dark:bg-violet-500/20 dark:text-violet-200' => $active,
               'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => ! $active,
           ])>
            {{ $label }}
            @if($active && isset($count))
                <span class="rounded-full bg-white/70 px-2 text-xs tabular-nums dark:bg-slate-900">{{ number_format($count) }}</span>
            @endif
        </a>
    @endforeach
</nav>
