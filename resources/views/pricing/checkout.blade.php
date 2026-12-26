@extends('layouts.app')

@section('title', 'Checkout - InvestingIQ')

@section('content')
<div class="mx-auto max-w-xl space-y-3 text-base text-slate-900 dark:text-slate-100">
    <header class="flex flex-wrap items-center justify-between gap-x-3">
        <h1 class="text-2xl font-extrabold">Review &amp; pay</h1>
        <a href="{{ route('pricing.index') }}" class="inline-flex min-h-12 items-center font-semibold text-indigo-700 hover:underline dark:text-indigo-300">Change plan</a>
    </header>

    <section aria-label="Order summary" class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm dark:border-slate-700 dark:bg-slate-900">
        <div class="space-y-1 border-b border-slate-200 bg-indigo-50 p-4 dark:border-slate-700 dark:bg-indigo-950/50">
            <h2 class="text-xl font-bold text-indigo-950 dark:text-indigo-100">{{ $planData['name'] }}</h2>
            <p class="text-slate-700 dark:text-slate-300">Monthly · Valid until <strong>{{ $periodEnd->timezone('Asia/Kolkata')->format('j M Y') }}</strong></p>
            @if($renewing)
                <p class="pt-1 text-sm text-emerald-800 dark:text-emerald-300">Your extra month starts when your current plan ends.</p>
            @elseif($switching)
                <p class="pt-1 text-sm text-amber-900 dark:text-amber-200">This replaces {{ $user->planName() }} as soon as payment is confirmed.</p>
            @endif
        </div>
        <div class="space-y-4 p-4">
            <dl class="space-y-2 tabular-nums">
                <div class="flex flex-wrap justify-between gap-x-3"><dt>Plan price</dt><dd>₹{{ number_format($amount, 2) }}</dd></div>
                <div class="flex flex-wrap justify-between gap-x-3"><dt>GST ({{ (int) round(config('plans.gst_rate') * 100) }}%)</dt><dd>₹{{ number_format($gstAmount, 2) }}</dd></div>
                <div class="flex flex-wrap items-baseline justify-between gap-x-3 border-t border-slate-200 pt-3 font-bold dark:border-slate-700">
                    <dt>Total due</dt><dd class="text-2xl">₹{{ number_format($totalAmount, 2) }}</dd>
                </div>
            </dl>
            @if($paymentsEnabled)
                <p class="text-slate-600 dark:text-slate-300">Choose UPI, card, net banking or wallet in Razorpay. No automatic debit.</p>
                @unless($liveMode)
                    <p class="rounded-xl bg-amber-50 p-3 font-semibold text-amber-900 dark:bg-amber-950 dark:text-amber-200">Test mode. No real money will be taken.</p>
                @endunless
                <label id="payment-size" hidden class="min-h-12 cursor-pointer items-center gap-3 font-medium">
                    <input id="payment-enlarge" type="checkbox" checked class="size-5 shrink-0 accent-indigo-600">
                    Enlarge payment options
                </label>
                <div id="pay-message" role="status" aria-live="polite" hidden class="rounded-xl bg-slate-100 p-3 wrap-anywhere dark:bg-slate-800">
                    <p id="pay-feedback"></p>
                    <a id="pay-history" hidden href="{{ route('profile') }}#payments" class="mt-2 font-bold text-indigo-700 underline dark:text-indigo-300">Check payment history</a>
                </div>
                <button type="button" id="pay-button" data-tier="{{ $tier }}" data-cycle="{{ $billingCycle }}"
                        class="flex min-h-14 w-full items-center justify-center gap-2 rounded-xl bg-indigo-600 px-3 py-3 text-lg font-bold text-white shadow-sm hover:bg-indigo-700 disabled:cursor-wait disabled:opacity-75">
                    <x-ui.icon name="lock" class="size-5 shrink-0" />
                    <span id="pay-label">Pay ₹{{ number_format($totalAmount, 2) }}</span>
                </button>
                <p class="text-center text-sm text-slate-600 dark:text-slate-300">Secure payment by Razorpay · Receipt by email</p>
            @else
                <p class="rounded-xl bg-amber-50 p-4 text-amber-950 dark:bg-amber-950 dark:text-amber-200">
                    Online payment is not available right now. Please <a href="{{ route('contact.create') }}" class="font-semibold underline">contact us</a> to activate a plan.
                </p>
            @endif
        </div>
    </section>
</div>

@if($paymentsEnabled)
    <script src="https://checkout.razorpay.com/v1/checkout.js" defer></script>
    <script>
        (() => {
            const button = document.getElementById('pay-button');
            const label = document.getElementById('pay-label');
            const message = document.getElementById('pay-message');
            const csrf = document.querySelector('meta[name="csrf-token"]').content;
            const originalLabel = label.textContent;

            const size = document.getElementById('payment-size');
            const enlarge = document.getElementById('payment-enlarge');
            const phone = matchMedia('(any-pointer: coarse) and (max-aspect-ratio: 3/5) and (max-width: 1023px)');
            let confirmation = null;

            // Give the hosted checkout a phone-sized viewport even on wide device layouts.
            const fitPaymentWindow = () => {
                const scale = phone.matches ? Math.min(innerWidth / 344, innerHeight / 560, 2.75) : 1;
                size.hidden = scale <= 1.04;
                size.classList.toggle('flex', !size.hidden);
                const root = document.documentElement;
                root.toggleAttribute('data-payment-fit', !size.hidden && enlarge.checked);
                root.style.setProperty('--payment-scale', Math.max(1, scale));
            };
            fitPaymentWindow();
            window.addEventListener('resize', fitPaymentWindow);
            enlarge.addEventListener('change', fitPaymentWindow);

            const show = (text, checkHistory = false) => {
                document.getElementById('pay-feedback').textContent = text;
                document.getElementById('pay-history').hidden = !checkHistory;
                message.hidden = false;
                message.scrollIntoView({ block: 'nearest' });
            };
            const busy = (on, text = originalLabel) => {
                button.disabled = on;
                button.setAttribute('aria-busy', String(on));
                enlarge.disabled = on;
                label.textContent = text;
            };
            const post = async (url, body) => {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
                    body: JSON.stringify(body),
                    signal: window.AbortSignal?.timeout?.(30000),
                });
                const data = await response.json().catch(() => ({}));
                if (!response.ok) {
                    throw new Error(data.message || 'Something went wrong. Please try again.');
                }
                return data;
            };

            const verify = async () => {
                busy(true, 'Confirming payment…');
                show('Checking your payment with Razorpay. Please keep this page open.');
                try {
                    const verified = await post(@json(route('payment.verify')), confirmation);
                    if (!verified.success || !verified.redirect) throw new Error();
                    window.location.assign(verified.redirect);
                } catch {
                    busy(false, 'Retry confirmation');
                    show('We couldn’t confirm your payment yet. Please don’t pay again. Retry confirmation or check your payment history.', true);
                }
            };

            button.addEventListener('click', async () => {
                if (button.disabled) return;
                if (confirmation) return verify();
                if (!window.Razorpay) {
                    show('Razorpay hasn’t loaded. Check your connection and reload this page.');
                    return;
                }

                busy(true, 'Opening Razorpay…');
                message.hidden = true;
                let failure;
                try {
                    const order = await post(@json(route('payment.order')), { tier: button.dataset.tier, billing_cycle: button.dataset.cycle });
                    if (!order.order_id || !order.key_id) throw new Error('Payment could not start. Please reload this page.');
                    const checkout = new Razorpay({
                        key: order.key_id,
                        amount: order.amount,
                        currency: order.currency,
                        order_id: order.order_id,
                        name: order.name,
                        description: order.description,
                        prefill: order.prefill,
                        theme: { color: '#4f46e5' },
                        handler: (result) => {
                            if (confirmation) return;
                            confirmation = {
                                razorpay_order_id: result.razorpay_order_id,
                                razorpay_payment_id: result.razorpay_payment_id,
                                razorpay_signature: result.razorpay_signature,
                            };
                            verify();
                        },
                        modal: {
                            ondismiss: () => {
                                if (confirmation) return;
                                busy(false);
                                show(failure || 'Payment window closed. If you approved a payment, check its status before trying again.', true);
                                button.focus({ preventScroll: true });
                            },
                        },
                    });
                    checkout.on('payment.failed', (response) => {
                        failure = response.error?.description || 'Payment failed. Check the status before trying again.';
                    });
                    checkout.open();
                } catch (error) {
                    busy(false);
                    show(error.name === 'Error' && error.message ? error.message : 'Couldn’t open payment. Check your connection and try again.');
                }
            });
        })();
    </script>
@endif
@endsection
