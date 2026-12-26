@extends('layouts.app')

@section('title', 'Receipt '.$payment->invoice_number.' - InvestingIQ')

@section('content')
<div id="payment-receipt" class="mx-auto max-w-2xl space-y-4 text-base wrap-anywhere">
    <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
        <a href="{{ route('profile') }}#payments" class="inline-flex min-h-12 items-center font-bold text-indigo-700 hover:underline dark:text-indigo-300">← My account</a>
        <button type="button" onclick="window.print()" class="min-h-12 rounded-xl bg-indigo-600 px-3 py-2 font-bold text-white hover:bg-indigo-500">Print / save as PDF</button>
    </div>

    <article class="rounded-2xl border border-slate-200 bg-white p-4 text-slate-900 lg:p-7 print:p-0 shadow-sm print:border-0 print:shadow-none">
        <header class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-200 pb-4">
            <div>
                <h1 class="text-2xl font-bold">{{ $seller['gstin'] ? 'Tax invoice' : 'Payment receipt' }}</h1>
                <p class="text-sm text-slate-500">No. <strong class="font-mono text-slate-800">{{ $payment->invoice_number }}</strong> · {{ $payment->paid_at->timezone('Asia/Kolkata')->format('j M Y') }}</p>
            </div>
            <div class="lg:text-right">
                <p class="font-bold">{{ $seller['name'] }}</p>
                @if($seller['address'])<p class="text-slate-600">{{ $seller['address'] }}</p>@endif
                @if($seller['gstin'])<p class="text-slate-600">GSTIN {{ $seller['gstin'] }}</p>@endif
                @if($seller['email'])<p class="text-slate-600">{{ $seller['email'] }}</p>@endif
            </div>
        </header>

        <section class="grid grid-cols-1 gap-4 border-b border-slate-200 py-4 lg:grid-cols-2 print:grid-cols-2">
            <div>
                <p class="text-sm font-bold text-slate-600">Billed to</p>
                <p class="font-semibold">{{ $payment->user->name }}</p>
                <p class="text-slate-600">{{ $payment->user->email }}</p>
            </div>
            <div class="lg:text-right">
                <p class="text-sm font-bold text-slate-600">Payment</p>
                <p class="text-slate-600">{{ $payment->payment_method }} via Razorpay</p>
                <p class="font-mono text-sm text-slate-600">{{ $payment->gateway_payment_id }}</p>
            </div>
        </section>

        <section class="space-y-1 py-4">
            <h2 class="text-lg font-bold">{{ $payment->planName() }}</h2>
            <p>{{ $payment->billing_cycle === 'ANNUAL' ? 'Yearly' : 'Monthly' }} subscription @if($seller['sac_code']) · SAC {{ $seller['sac_code'] }} @endif</p>
            <p>{{ $payment->period_starts_at->timezone('Asia/Kolkata')->format('j M Y') }} to {{ $payment->period_ends_at->timezone('Asia/Kolkata')->format('j M Y') }}</p>
        </section>
        <dl class="space-y-2 tabular-nums">
            <div class="flex flex-wrap justify-between gap-x-2">
                <dt>Plan price</dt><dd>{{ \App\Models\Payment::rupees($payment->base_paise) }}</dd>
            </div>
            <div class="flex flex-wrap justify-between gap-x-2">
                <dt>GST ({{ (int) round(config('plans.gst_rate', 0.18) * 100) }}%)</dt><dd>{{ \App\Models\Payment::rupees($payment->gst_paise) }}</dd>
            </div>
            <div class="flex flex-wrap items-baseline justify-between gap-x-2 border-t border-slate-300 pt-3 text-lg font-bold">
                <dt>Total paid</dt><dd class="text-2xl text-emerald-800">{{ \App\Models\Payment::rupees($payment->total_paise) }}</dd>
            </div>
        </dl>

        <p class="mt-5 text-sm leading-relaxed text-slate-600">
            @unless($seller['gstin'])
                This is a payment receipt. A GST tax invoice will show the supplier's GSTIN.
            @endunless
            This subscription covers data, analytics and education tools. It excludes investment advice.
        </p>
    </article>
</div>
@endsection
