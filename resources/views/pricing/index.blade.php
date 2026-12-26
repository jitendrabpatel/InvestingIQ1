@extends('layouts.app')

@section('title', 'Subscription Plans & Pricing - InvestingIQ')

@section('content')
<div class="mx-auto max-w-4xl space-y-5 text-base text-slate-900 dark:text-slate-100">
    <header class="space-y-1">
        <h1 class="text-2xl font-extrabold">Choose your monthly plan</h1>
        <p class="text-slate-600 dark:text-slate-300">One month per payment · No automatic debit</p>
        @if($betaGuest)
            <p>Compare plans below. You can subscribe after your referral is approved.</p>
        @endif
        @if($requiredTier)
            <p class="rounded-xl bg-amber-50 p-3 text-amber-900 dark:bg-amber-950 dark:text-amber-200">
                This feature requires the <strong>{{ $requiredTier }}</strong> plan.
            </p>
        @endif
    </header>

    <div class="grid grid-cols-1 items-start gap-4 md:grid-cols-2">
        @foreach($plans as $planKey => $plan)
            @php
                $price = $plan['monthly_price'];
                $isCurrent = $user && $user->subscription_tier === $planKey && $user->hasActiveSubscription();
            @endphp
            <section class="space-y-3 rounded-2xl border bg-white p-4 pb-1 shadow-sm dark:bg-slate-900 {{ $isCurrent ? 'border-indigo-500' : 'border-slate-200 dark:border-slate-700' }}">
                <div>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-xl font-bold">{{ $plan['name'] }}</h2>
                        @if($isCurrent)
                            <span class="rounded-lg bg-emerald-100 px-2 py-1 text-sm font-semibold text-emerald-900">Current plan</span>
                        @endif
                    </div>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $plan['tagline'] }}</p>
                </div>
                <div class="flex flex-wrap items-baseline justify-between gap-x-2">
                    <p><strong class="text-2xl">₹{{ number_format($price) }}</strong> / month</p>
                    <p class="text-sm text-slate-600 dark:text-slate-300">₹{{ number_format($price * (1 + config('plans.gst_rate'))) }} including GST</p>
                </div>
                <a href="{{ $betaGuest ? route('register') : route('pricing.checkout', ['tier' => $planKey, 'billing' => $billingCycle]) }}"
                   class="flex min-h-12 items-center justify-center rounded-xl bg-indigo-600 px-3 py-3 text-center font-bold text-white hover:bg-indigo-700">
                    {{ $betaGuest ? 'Request beta access' : ($isCurrent ? 'Renew ' : 'Choose ').$plan['name'] }}
                </a>
                <details class="group border-t border-slate-200 dark:border-slate-700">
                    <summary class="flex min-h-12 cursor-pointer list-none items-center justify-between font-semibold text-indigo-700 dark:text-indigo-300">
                        What’s included
                        <span aria-hidden="true" class="text-xl group-open:hidden">+</span>
                        <span aria-hidden="true" class="hidden text-xl group-open:block">−</span>
                    </summary>
                    <ul class="space-y-2 pb-3 text-sm">
                        @foreach($plan['features'] as $feature => $included)
                            @if($included)
                                <li class="flex gap-2"><span aria-hidden="true" class="text-emerald-600 dark:text-emerald-400">✓</span>{{ $feature }}</li>
                            @endif
                        @endforeach
                    </ul>
                </details>
            </section>
        @endforeach
    </div>

    @if(!$betaGuest && !$user)
    <!-- Free Trial Banner -->
    <div class="glass-panel p-6 rounded-3xl border border-emerald-500/30 bg-gradient-to-r from-emerald-500/10 via-teal-500/5 to-indigo-500/10 text-center space-y-3">
        <h3 class="text-lg font-black text-slate-900 dark:text-white">
            Not ready to subscribe? Try stock tools free for 7 days.
        </h3>
        <p class="text-sm text-slate-600 dark:text-slate-300 max-w-xl mx-auto">
            Explore the 52-week high and Volume Gainer lists, portfolios, watchlists and {{ config('plans.company_reports.trial') }} company analysis reports for 7 days. No credit card required.
        </p>
        <a href="{{ route('register') }}"
           class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-base min-h-12 shadow-lg shadow-emerald-500/25 transition">
            <span>🎁</span> Start 7-Day Free Trial Now
        </a>
    </div>

    @endif
    <!-- Frequently Asked Questions -->
    <div class="space-y-6 pt-6">
        <div class="text-center">
            <h2 class="text-xl font-extrabold text-slate-900 dark:text-white">Frequently Asked Questions</h2>
            <p class="text-sm text-slate-500 mt-1">Everything you need to know about billing and platform access</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-sm">
            <div class="glass-panel p-5 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-1.5">
                <h4 class="font-bold text-slate-900 dark:text-white">What payment methods are supported?</h4>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">
                    Razorpay shows the available UPI apps, cards, banks and wallets for your payment.
                </p>
            </div>

            <div class="glass-panel p-5 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-1.5">
                <h4 class="font-bold text-slate-900 dark:text-white">Can I change or cancel my subscription anytime?</h4>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">
                    There is no automatic renewal. A different plan starts immediately. Renewing the same plan adds a month after your current period ends.
                </p>
            </div>

            <div class="glass-panel p-5 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-1.5">
                <h4 class="font-bold text-slate-900 dark:text-white">Which plan includes mutual fund data?</h4>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">
                    Stocks + Mutual Funds includes MF Trends, the Fund Flow Tracker and fund activity on watchlists. It tracks up to 80 portfolio stocks, compared with 60 on Stocks.
                </p>
            </div>

            <div class="glass-panel p-5 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-1.5">
                <h4 class="font-bold text-slate-900 dark:text-white">Where can I find my receipt?</h4>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">
                    Open Payment history in your account to view or print your receipt with the base price, GST and total.
                </p>
            </div>
        </div>
    </div>

</div>
@endsection
