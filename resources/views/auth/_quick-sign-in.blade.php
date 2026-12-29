@php(session()->forget('offer_quick_sign_in'))
<section class="mb-4 rounded-2xl border border-indigo-200 bg-indigo-50 p-4 text-slate-900 dark:border-indigo-800 dark:bg-slate-900 dark:text-white" aria-labelledby="quick-sign-in-heading">
    <h2 id="quick-sign-in-heading" class="text-lg font-bold">Skip the email code next time</h2>
    <p class="mt-1 text-sm">Choose a password or save a passkey on your own device. Both are optional.</p>
    <div class="mt-3 flex flex-wrap items-start gap-2">
        <a href="{{ route('password.change') }}" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-indigo-600 px-4 py-2 text-sm font-bold text-white hover:bg-indigo-700">Set a password</a>
        <form data-passkey-register data-quick-setup hidden>
            <button type="submit" class="min-h-12 rounded-xl border border-indigo-300 bg-white px-4 py-2 text-sm font-bold text-indigo-800 hover:bg-indigo-100 disabled:opacity-60">Use fingerprint, face or screen lock</button>
            <p data-passkey-message class="hidden" role="status"></p>
        </form>
    </div>
</section>
@push('scripts')
    @vite('resources/js/passkeys.js')
@endpush
