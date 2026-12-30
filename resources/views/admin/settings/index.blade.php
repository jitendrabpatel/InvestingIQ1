@extends('layouts.app')

@section('title', 'System settings - InvestingIQ')

@php
    $inputClass = 'w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 dark:border-slate-700 dark:bg-slate-900 dark:text-white';
    $sourceBadges = [
        'database' => ['Saved here', 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'],
        'env' => ['From .env', 'bg-slate-500/15 text-slate-600 dark:text-slate-300'],
        'none' => ['Not set', 'bg-amber-500/15 text-amber-700 dark:text-amber-300'],
    ];
@endphp

@section('content')
<div class="space-y-6">
    <header class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-black tracking-tight text-slate-900 dark:text-white">System settings</h1>
            <p class="mt-1 max-w-3xl text-sm text-slate-600 dark:text-slate-400">Values saved here replace the matching .env setting, so they can be changed without editing files on the server. Leave a field empty to go back to the .env value. Secrets are stored encrypted and never shown again.</p>
        </div>
        <form method="POST" action="{{ route('admin.settings.import-env') }}" onsubmit="return confirm('Copy every .env value not yet saved here into the database?');">
            @csrf
            <button type="submit" class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-bold text-slate-700 shadow-sm hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">Copy current .env values into the database</button>
        </form>
    </header>

    <nav class="flex flex-wrap gap-2" aria-label="Settings groups">
        @foreach($groups as $key => $item)
            <a href="{{ route('admin.settings.index', ['group' => $key]) }}"
               class="rounded-full px-3.5 py-1.5 text-xs font-bold {{ $key === $active ? 'bg-indigo-600 text-white shadow' : 'border border-slate-200 bg-white text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300' }}">{{ $item['name'] }}</a>
        @endforeach
        <a href="{{ route('admin.payments.index') }}" class="rounded-full border border-slate-200 bg-white px-3.5 py-1.5 text-xs font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-300">Razorpay ↗</a>
    </nav>

    @if($active === 'brokers')
        <div class="glass-card space-y-2 rounded-xl p-4 text-sm">
            <p class="font-bold">Angel One admin login and price history · {{ $angelSource }}</p>
            <p>To use credentials entered here, select <strong>Custom admin credentials below</strong> and save Broker apps. Auto prefers the complete ANGEL_* set in the live server’s .env file. The publisher key is separate.</p>
            @if($canCheckAngel)
                <form method="POST" action="{{ route('admin.angel.check') }}" class="flex flex-wrap items-center gap-3">
                    @csrf
                    <button class="rounded-xl bg-indigo-600 px-4 py-3 font-bold text-white" data-loading-label="Checking…">Test saved Angel One settings</button>
                    <span>Checks SBIN history without saving prices. Save changes before testing.</span>
                </form>
            @endif
            <a class="inline-block py-2 font-semibold text-indigo-600 underline dark:text-indigo-300" href="{{ route('admin.angel.index') }}">Manage price downloads →</a>
        </div>
    @endif

    <form method="POST" action="{{ route('admin.settings.update', $active) }}" class="glass-card space-y-5 rounded-2xl p-5">
        @csrf
        @method('PUT')
        <div>
            <h2 class="text-lg font-extrabold text-slate-900 dark:text-white">{{ $group['name'] }}</h2>
            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $group['description'] }}</p>
            @if($uploadPieceBytes !== null)
                <p class="mt-1 text-xs font-semibold text-slate-600 dark:text-slate-300">Piece size in use on this server: {{ round($uploadPieceBytes / 1048576, 2) }} MB (PHP upload_max_filesize {{ ini_get('upload_max_filesize') }}, post_max_size {{ ini_get('post_max_size') }}).</p>
            @endif
        </div>

        <div class="grid gap-4 md:grid-cols-2">
            @foreach($group['fields'] as $key => $field)
                @php
                    $fieldState = $state[$key];
                    [$badgeLabel, $badgeClass] = $sourceBadges[$fieldState['source']];
                    // Only values saved here fill the fields; the .env value shows as a grey hint, so an
                    // untouched field keeps following .env.
                    $saved = $fieldState['source'] === 'database' ? (string) $fieldState['value'] : '';
                    $oldValue = old($key, $saved);
                    $envHint = $fieldState['source'] === 'env' ? '.env: '.$fieldState['value'] : '';
                @endphp
                <div class="space-y-1 text-xs {{ $field['type'] === 'textarea' ? 'md:col-span-2' : '' }}">
                    <div class="flex items-center justify-between gap-2">
                        <label for="setting-{{ $key }}" class="font-bold text-slate-700 dark:text-slate-300">{{ $field['label'] }}</label>
                        <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $badgeClass }}" title="{{ $fieldState['updated'] ? 'Saved '.$fieldState['updated'] : '' }}">{{ $badgeLabel }}</span>
                    </div>

                    @switch($field['type'])
                        @case('secret')
                            <input type="password" id="setting-{{ $key }}" name="{{ $key }}" autocomplete="new-password"
                                   placeholder="{{ $fieldState['secret_hint'] ? 'Set ('.$fieldState['secret_hint'].'). Type to replace' : 'Not set' }}" class="{{ $inputClass }} font-mono">
                            @if($fieldState['source'] === 'database')
                                <label class="flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400">
                                    <input type="checkbox" name="clear[]" value="{{ $key }}" class="rounded border-slate-300"> Remove the saved value (use .env)
                                </label>
                            @endif
                            @break
                        @case('select')
                            <select id="setting-{{ $key }}" name="{{ $key }}" class="{{ $inputClass }}">
                                <option value="">— use .env —</option>
                                @foreach($field['options'] as $optionValue => $optionLabel)
                                    <option value="{{ $optionValue }}" @selected((string) $oldValue === (string) $optionValue)>{{ $optionLabel }}{{ $fieldState['source'] === 'env' && (string) $fieldState['value'] === (string) $optionValue ? ' (current, from .env)' : '' }}</option>
                                @endforeach
                            </select>
                            @break
                        @case('textarea')
                            <textarea id="setting-{{ $key }}" name="{{ $key }}" rows="3" placeholder="{{ $envHint }}" class="{{ $inputClass }}">{{ $oldValue }}</textarea>
                            @break
                        @default
                            <input type="{{ ['number' => 'number', 'email' => 'email', 'url' => 'url', 'date' => 'date'][$field['type']] ?? 'text' }}"
                                   id="setting-{{ $key }}" name="{{ $key }}" value="{{ $oldValue }}" placeholder="{{ $envHint }}" class="{{ $inputClass }}">
                    @endswitch

                    <span class="block text-[11px] text-slate-400">{{ $field['env'] }}@if(! empty($field['help'])) · {{ $field['help'] }}@endif</span>
                    @error($key)<span class="block font-semibold text-rose-600">{{ $message }}</span>@enderror
                </div>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-3 border-t border-slate-100 pt-4 dark:border-slate-800">
            <button type="submit" data-loading-label="Saving…" class="rounded-xl bg-indigo-600 px-5 py-2.5 text-sm font-bold text-white shadow hover:bg-indigo-500">Save {{ $group['name'] }}</button>
            @if($active === 'mail')
                <button type="submit" form="test-mail-form" class="rounded-xl border border-slate-300 px-4 py-2.5 text-sm font-bold text-slate-700 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200">Send me a test email</button>
            @endif
            @if($active === 'billing')
                <a href="{{ route('admin.payments.index') }}" class="text-xs font-bold text-indigo-600 underline dark:text-indigo-400">Razorpay keys: Admin › Payments</a>
            @endif
        </div>
    </form>

    @if($active === 'mail')
        <form id="test-mail-form" method="POST" action="{{ route('admin.settings.test-mail') }}" class="hidden">@csrf</form>
    @endif

    <p class="text-[11px] text-slate-500 dark:text-slate-400">Kept in .env only, because the site needs them before it can read the database: APP_KEY, APP_URL, APP_ENV, APP_DEBUG, the database connection, and session, cache and queue settings. Secrets saved here are encrypted with APP_KEY, so keep the same APP_KEY when moving the database to another server.</p>
</div>
@endsection
