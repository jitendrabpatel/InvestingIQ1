@extends('layouts.app')

@section('title', 'Display settings - InvestingIQ')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div>
        <a href="{{ route('profile') }}" class="text-xs font-bold text-indigo-700 hover:underline dark:text-indigo-300">← Profile</a>
        <h1 class="mt-1 text-2xl font-black tracking-tight text-slate-900 dark:text-white">Display settings</h1>
        <p class="mt-1 text-sm text-slate-600 dark:text-slate-400">
            Preview a look, then press <strong>Save</strong> to use it on every device.
        </p>
    </div>

    @if(session('status'))
        <div class="rounded-2xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-semibold text-emerald-800 dark:text-emerald-300" role="status">{{ session('status') }}</div>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-[1fr_20rem]">
        <form method="POST" action="{{ route('settings.display.update') }}" id="display-settings-form" class="space-y-5">
            @csrf
            @method('PUT')

            <section class="glass-panel space-y-3 rounded-2xl p-4" aria-label="Quick themes">
                <h2 class="text-base font-semibold">Quick themes</h2>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach(config('display.presets') as $key => $preset)
                        <button type="button" data-look="{{ $key }}" class="rounded-xl border border-slate-300 p-3 text-left text-sm aria-pressed:ring-2 aria-pressed:ring-indigo-500 {{ $key === 'night' ? 'bg-slate-950 text-white' : 'bg-white text-slate-900' }}">
                            <span class="block font-semibold">{{ $preset['label'] }}</span>
                            <span class="mt-1 block tabular-nums {{ $key === 'night' ? 'text-emerald-300' : 'text-emerald-700' }}">₹1,245.50</span>
                        </button>
                    @endforeach
                </div>
                <p class="text-sm text-slate-600 dark:text-slate-300">Market light uses lighter labels and clear stock prices. Your text size and phone table layout stay the same.</p>
                <button type="submit" class="rounded-xl bg-indigo-600 px-5 py-3 text-sm font-semibold text-white">Save display settings</button>
            </section>

            @foreach($settings as $key => $setting)
                <fieldset class="glass-card rounded-2xl p-5">
                    <legend class="sr-only">{{ $setting['label'] }}</legend>
                    <div class="mb-3">
                        <h2 class="text-sm font-extrabold text-slate-900 dark:text-white" aria-hidden="true">{{ $setting['label'] }}</h2>
                        @if(! empty($setting['help']))
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $setting['help'] }}</p>
                        @endif
                    </div>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 {{ count($setting['options']) > 3 ? 'xl:grid-cols-3' : '' }}">
                        @foreach($setting['options'] as $value => [$label, $description])
                            <label class="flex cursor-pointer gap-3 rounded-xl border border-slate-200 p-3 transition hover:border-indigo-400 has-[:checked]:border-indigo-600 has-[:checked]:bg-indigo-50 has-[:focus-visible]:ring-2 has-[:focus-visible]:ring-indigo-500 dark:border-slate-700 dark:has-[:checked]:bg-indigo-500/10">
                                <input type="radio" name="{{ $key }}" value="{{ $value }}" @checked($current[$key] === $value) data-display-setting="{{ $key }}" class="mt-0.5 accent-indigo-600">
                                <span>
                                    <span class="block text-sm font-bold text-slate-900 dark:text-white">{{ $label }}</span>
                                    <span class="block text-xs text-slate-500 dark:text-slate-400">{{ $description }}</span>
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @error($key)<p class="mt-2 text-xs font-semibold text-rose-600">{{ $message }}</p>@enderror
                </fieldset>
            @endforeach

            <div class="flex flex-wrap gap-3">
                <button type="submit" class="rounded-xl bg-indigo-600 px-6 py-3 text-sm font-bold text-white shadow hover:bg-indigo-500">Save</button>
                <button type="submit" form="display-settings-reset" class="rounded-xl border border-slate-300 px-6 py-3 text-sm font-bold text-slate-700 hover:border-slate-500 dark:border-slate-700 dark:text-slate-200">Reset to defaults</button>
            </div>
        </form>

        <aside class="lg:sticky lg:top-24 lg:self-start" aria-label="Preview">
            <div class="glass-panel space-y-3 rounded-2xl p-5">
                <div class="text-[11px] font-bold uppercase tracking-wider text-slate-500 dark:text-slate-400">Preview</div>
                <h3 class="text-lg font-black text-slate-900 dark:text-white">Bharat Heavy Electricals</h3>
                <p class="text-sm text-slate-600 dark:text-slate-300">5 schemes bought it this month, against about 1 a month before.</p>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Small print: holdings are published monthly with a delay.</div>
                <table class="financial-data-table w-full text-left text-sm tabular-nums">
                    <thead>
                        <tr class="border-b border-slate-200 text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:border-slate-800 dark:text-slate-400">
                            <th class="px-2 py-3">Stock</th>
                            <th class="px-2 py-3 text-right">Change</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        <tr><td class="px-2 py-3 font-bold text-slate-900 dark:text-white" data-label="Stock">BHEL</td><td class="px-2 py-3 text-right font-mono font-bold text-emerald-700 dark:text-emerald-400" data-label="Change">+53.2%</td></tr>
                        <tr><td class="px-2 py-3 font-bold text-slate-900 dark:text-white" data-label="Stock">GSPL</td><td class="px-2 py-3 text-right font-mono font-bold text-rose-700 dark:text-rose-400" data-label="Change">−17.0%</td></tr>
                    </tbody>
                </table>
            </div>
        </aside>
    </div>

    <form method="POST" action="{{ route('settings.display.update') }}" id="display-settings-reset" onsubmit="localStorage.removeItem('display'); localStorage.removeItem('theme');">
        @csrf
        @method('PUT')
        <input type="hidden" name="reset" value="1">
    </form>
</div>
@endsection

@push('scripts')
<script>
(() => {
    // Live preview: apply a choice the moment it is picked. Saving makes it permanent.
    const root = document.documentElement;
    const systemDark = window.matchMedia('(prefers-color-scheme: dark)');
    const presets = @json(config('display.presets'));
    const form = document.getElementById('display-settings-form');
    const buttons = form.querySelectorAll('[data-look]');
    const markSelected = () => buttons.forEach(button => {
        const matches = Object.entries(presets[button.dataset.look]).every(([key, value]) =>
            key === 'label' || form.elements.namedItem(key).value === value);
        button.setAttribute('aria-pressed', String(matches));
    });
    buttons.forEach(button => button.addEventListener('click', () => {
        Object.entries(presets[button.dataset.look]).forEach(([key, value]) => {
            if (key === 'label') return;
            const radio = form.querySelector(`input[name="${key}"][value="${value}"]`);
            radio.checked = true;
            radio.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }));
    markSelected();
    document.querySelectorAll('[data-display-setting]').forEach((input) => {
        input.addEventListener('change', () => {
            markSelected();
            const key = input.dataset.displaySetting;
            const value = input.value;
            root.setAttribute(`data-${key.replace('_', '-')}`, value);
            if (window.displayPrefs) { window.displayPrefs[key] = value; }
            if (key === 'theme') {
                root.classList.toggle('dark', value === 'dark' || (value === 'system' && systemDark.matches));
                localStorage.setItem('theme', root.classList.contains('dark') ? 'dark' : 'light');
            }
            if (key === 'font' && value === 'readable' && !document.querySelector('link[href*="Atkinson"]')) {
                const font = document.createElement('link');
                font.rel = 'stylesheet';
                font.href = 'https://fonts.googleapis.com/css2?family=Atkinson+Hyperlegible:wght@400;700&display=swap';
                document.head.append(font);
            }
        });
    });
})();
</script>
@endpush
