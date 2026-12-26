@extends(auth()->user()->awaitingReferral() ? 'layouts.referral' : 'layouts.app')

@section('title', 'Confirm your email - InvestingIQ')

@php
    $codeClass = 'w-full rounded-xl border border-slate-300 bg-white px-3.5 py-3 text-center font-mono text-xl tracking-[0.4em] text-slate-900 shadow-sm focus:outline-none focus:ring-2 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-900 dark:text-white';
@endphp

@section('content')
<x-auth.card title="Confirm your email"
             :badge="$trialPending ? '🎁 Confirming starts your 7-day free trial' : (auth()->user()->awaitingReferral() ? 'Application saved · verify email' : null)"
             :subtitle="'We sent a 6-digit code to '.$email.'. It works for 10 minutes.'">
    @if(auth()->user()->awaitingReferral())
        <p class="rounded-xl bg-indigo-50 px-3.5 py-2.5 text-sm leading-relaxed text-indigo-950">
            Your referral request is saved for admin review. Enter the 6-digit code below to verify your email so an admin can approve you. If you close this page, come back anytime with <strong>Sign in → Email code</strong>.
        </p>
    @endif
    <form method="POST" action="{{ route('email.confirm') }}" class="space-y-4">
        @csrf
        <div>
            <label for="email-confirm-code" class="mb-1.5 block text-xs font-bold text-slate-700 dark:text-slate-300">6-digit code</label>
            <input type="text" id="email-confirm-code" name="code" required autofocus inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" placeholder="••••••" class="{{ $codeClass }}">
            @error('code')<span class="mt-1 block text-xs font-semibold text-rose-500">{{ $message }}</span>@enderror
        </div>
        <button type="submit" data-loading-label="Checking…" class="w-full rounded-xl bg-gradient-to-r from-indigo-600 to-emerald-600 px-4 py-3 text-sm font-bold text-white shadow-lg shadow-indigo-500/25 transition hover:opacity-95">
            Confirm my email
        </button>
    </form>

    <div class="flex items-center justify-between border-t border-slate-100 pt-4 text-sm dark:border-slate-800">
        <form method="POST" action="{{ route('email.send') }}">
            @csrf
            <button type="submit" class="font-bold text-indigo-600 hover:underline dark:text-indigo-400">Send a new code</button>
        </form>
        @unless(auth()->user()->awaitingReferral())
            <a href="{{ $next }}" class="font-semibold text-slate-500 hover:underline dark:text-slate-400">Skip for now</a>
        @endunless
    </div>
    <p class="text-center text-sm text-slate-500 dark:text-slate-400">Nothing in your inbox? Check Spam or Promotions.</p>
</x-auth.card>
@endsection
