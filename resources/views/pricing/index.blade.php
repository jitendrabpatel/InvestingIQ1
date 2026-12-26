@extends('layouts.app')

@section('title', 'Subscription Plans & Pricing - InvestingIQ')

@section('content')
<div class="space-y-12 max-w-6xl mx-auto py-4">

    <!-- Hero Header -->
    <div class="text-center space-y-3 max-w-3xl mx-auto">
        <span class="px-3 py-1 rounded-full text-xs font-extrabold bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border border-indigo-500/20 inline-flex items-center gap-1.5">
            💎 TRANSPARENT & PREDICTABLE PRICING
        </span>
        <h1 class="text-3xl sm:text-4xl lg:text-5xl font-black text-slate-900 dark:text-white tracking-tight">
            Choose your monthly plan
        </h1>
        <p class="text-xs sm:text-sm text-slate-600 dark:text-slate-400">
            {{ $betaGuest ? 'Compare plans below. You can subscribe after your referral is approved.' : 'Choose a subscription plan for your trading style.' }}
        </p>

        @if($requiredTier)
            <div class="p-3 rounded-2xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-500/30 text-xs text-amber-800 dark:text-amber-300 font-bold inline-block mt-2">
                This feature requires the <strong>{{ $requiredTier }}</strong> plan.
            </div>
        @endif

    </div>

    <div class="mx-auto grid max-w-4xl grid-cols-1 items-stretch gap-6 md:grid-cols-2">
        @foreach($plans as $planKey => $plan)
            @php
                $isPopular = $plan['popular'];
                $price = $plan['monthly_price'];
                $isCurrent = ($user && $user->subscription_tier === $planKey && $user->hasActiveSubscription());
            @endphp

            <div class="glass-panel rounded-3xl p-8 border flex flex-col justify-between transition-all relative {{ $isPopular ? 'border-2 border-indigo-500 ring-4 ring-indigo-500/10 bg-indigo-50/20 dark:bg-indigo-950/20 shadow-2xl scale-105 z-10' : 'border-slate-200 dark:border-slate-800' }}">
                
                @if($isPopular)
                    <div class="absolute -top-3.5 left-1/2 -translate-x-1/2">
                        <span class="px-4 py-1 rounded-full text-xs font-black bg-gradient-to-r from-indigo-600 to-emerald-500 text-white shadow-md uppercase tracking-wider">
                            ⭐ {{ $plan['badge'] }}
                        </span>
                    </div>
                @endif

                <div class="space-y-6">
                    <!-- Plan Title & Badge -->
                    <div>
                        <div class="flex items-center justify-between">
                            <h3 class="text-xl font-extrabold text-slate-900 dark:text-white">{{ $plan['name'] }}</h3>
                            @if(!$isPopular)
                                <span class="px-2.5 py-0.5 rounded-lg text-xs font-bold bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-300">{{ $plan['badge'] }}</span>
                            @endif
                        </div>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">{{ $plan['tagline'] }}</p>
                    </div>

                    <!-- Price Block -->
                    <div class="pt-4 border-t border-slate-100 dark:border-slate-800">
                        <div class="flex items-baseline gap-1">
                            <span class="text-3xl sm:text-4xl font-black text-slate-900 dark:text-white">₹{{ number_format($price) }}</span>
                            <span class="text-xs text-slate-500 font-semibold">/ month</span>
                        </div>
                        <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">₹{{ number_format($price * (1 + config('plans.gst_rate'))) }} including GST</p>
                    </div>

                    <div class="mb-5">
                        <a href="{{ $betaGuest ? route('register') : route('pricing.checkout', ['tier' => $planKey, 'billing' => $billingCycle]) }}"
                           class="block rounded-xl bg-indigo-600 px-3 py-3 text-center text-sm font-semibold text-white hover:bg-indigo-700">
                            {{ $betaGuest ? 'Request beta access' : ($isCurrent ? 'Renew ' : 'Choose ').$plan['name'] }} →
                        </a>
                    </div>

                    <!-- Feature Checklist -->
                    <div class="pt-6 border-t border-slate-100 dark:border-slate-800 space-y-3">
                        <span class="text-xs font-extrabold uppercase tracking-wider text-slate-400">Feature comparison</span>
                        <ul class="space-y-2.5 text-xs font-medium">
                            @foreach($plan['features'] as $feat => $included)
                                <li class="flex items-center gap-2.5 {{ $included ? 'text-slate-800 dark:text-slate-200' : 'text-slate-400 dark:text-slate-600 line-through' }}">
                                    @if($included)
                                        <svg class="w-4 h-4 text-emerald-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                                            <path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd" />
                                        </svg>
                                    @else
                                        <span class="w-4 h-4 flex items-center justify-center text-slate-400 flex-shrink-0">✕</span>
                                    @endif
                                    <span>{{ $feat }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                </div>

                <!-- Footer Note -->
                <div class="mt-8 pt-4 border-t border-slate-100 dark:border-slate-800/60 text-[11px] text-center text-slate-400">
                    One month per payment · No automatic debit
                </div>
            </div>
        @endforeach
    </div>

    @if(!$betaGuest && !$user)
    <!-- Free Trial Banner -->
    <div class="glass-panel p-6 rounded-3xl border border-emerald-500/30 bg-gradient-to-r from-emerald-500/10 via-teal-500/5 to-indigo-500/10 text-center space-y-3">
        <h3 class="text-lg font-black text-slate-900 dark:text-white">
            Not ready to subscribe? Try stock tools free for 7 days.
        </h3>
        <p class="text-xs text-slate-600 dark:text-slate-300 max-w-xl mx-auto">
            Explore the 52-week high and Volume Gainer lists, portfolios, watchlists and {{ config('plans.company_reports.trial') }} company analysis reports for 7 days. No credit card required.
        </p>
        <a href="{{ route('register') }}"
           class="inline-flex items-center gap-2 px-6 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs shadow-lg shadow-emerald-500/25 transition">
            <span>🎁</span> Start 7-Day Free Trial Now
        </a>
    </div>

    @endif
    <!-- Frequently Asked Questions -->
    <div class="space-y-6 pt-6">
        <div class="text-center">
            <h2 class="text-xl font-extrabold text-slate-900 dark:text-white">Frequently Asked Questions</h2>
            <p class="text-xs text-slate-500 mt-1">Everything you need to know about billing and platform access</p>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
            <div class="glass-panel p-5 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-1.5">
                <h4 class="font-bold text-slate-900 dark:text-white">What payment methods are supported?</h4>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">
                    We support all Indian payment methods including UPI (Google Pay, PhonePe, Paytm, BHIM), Credit/Debit Cards (Visa, MasterCard, RuPay), NetBanking across 50+ banks, and Wallets.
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
                <h4 class="font-bold text-slate-900 dark:text-white">Do you offer GST Invoices for business expense?</h4>
                <p class="text-slate-600 dark:text-slate-400 leading-relaxed">
                    Your payment receipt shows the base price, GST and total.
                </p>
            </div>
        </div>
    </div>

</div>
@endsection
