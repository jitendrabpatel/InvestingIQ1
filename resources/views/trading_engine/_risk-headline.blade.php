@php([$label, $color] = $tones[$item['tone']])
<div class="space-y-1 text-sm">
    <p class="font-semibold {{ $color }}">{{ $label }} · {{ $item['reason'] }}</p>
    <a class="block break-words text-base font-bold hover:underline" href="{{ $item['url'] }}" target="_blank" rel="noopener noreferrer">{{ $item['headline'] }} ↗</a>
    <p class="text-slate-600 dark:text-slate-300">{{ $item['publisher'] }} · {{ $ist($item['time']) }} IST · {{ $item['topic'] }}</p>
    @if($item['cached'])
        <p class="text-amber-800 dark:text-amber-300">Saved {{ $ist($item['updated']) }} IST</p>
    @endif
</div>
