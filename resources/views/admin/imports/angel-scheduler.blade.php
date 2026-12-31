<details id="angel-scheduler" class="glass-card scroll-mt-24 rounded-2xl p-4 sm:px-6">
    <summary class="cursor-pointer font-bold">External scheduler <span class="ml-2 text-sm font-medium" data-token-state>{{ $hasToken ? 'Token active' : 'Set up' }}</span></summary>
    <div class="mt-3 space-y-3 text-sm">
        <p>For unattended downloads, schedule an HTTPS POST every minute with an empty body and a 30-second timeout. Use the URL below and set the Authorization header to <code>Bearer YOUR_TOKEN</code>. Press Start downloads in the manager.</p>
        <label class="block font-semibold">Scheduler URL
            <input class="mt-1 block w-full rounded-xl border border-slate-300 bg-transparent p-3 font-mono text-sm dark:border-slate-600" readonly value="{{ secure_url(route('angel.external', [], false)) }}" onclick="this.select()">
        </label>
        <p>This token can only request a batch. Keep it in a private header, never in the URL. Do not share your broker credentials. Replacing or revoking the token invalidates the old one immediately.</p>
        <div class="flex flex-wrap gap-2">
            <button type="button" data-token-action="{{ route('admin.angel.token', 'issue') }}" class="min-h-11 rounded-xl bg-indigo-600 px-4 py-2 font-bold text-white">{{ $hasToken ? 'Replace token' : 'Generate token' }}</button>
            <button type="button" data-token-action="{{ route('admin.angel.token', 'revoke') }}" @disabled(!$hasToken) class="min-h-11 rounded-xl border border-rose-400 px-4 py-2 font-semibold text-rose-700 disabled:opacity-50 dark:text-rose-300">Revoke token</button>
        </div>
        <label hidden data-token-result class="font-semibold">Copy this Authorization header value now. It is shown only once.
            <input autocomplete="off" readonly class="mt-1 block w-full rounded-xl border border-slate-300 bg-transparent p-3 font-mono text-sm dark:border-slate-600" onclick="this.select()">
        </label>
        <p role="status" data-token-message></p>
    </div>
</details>
