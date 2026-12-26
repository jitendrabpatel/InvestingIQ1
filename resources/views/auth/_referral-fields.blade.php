<fieldset class="space-y-3 rounded-xl border border-slate-200 bg-slate-50 p-4 dark:border-slate-700 dark:bg-slate-900">
    <legend class="px-1 text-sm font-semibold">Who referred you?</legend>
    <p class="text-sm text-slate-600 dark:text-slate-300">Please get their permission to share these details. An administrator may call them to verify your referral.</p>
    <label class="block text-sm font-medium">Referrer’s full name
        <input name="referral_name" type="text" required autocomplete="off" minlength="2" maxlength="100" value="{{ old('referral_name') }}" class="mt-1 {{ $inputClass }}">
        @error('referral_name')<span class="block text-sm text-rose-600">{{ $message }}</span>@enderror
    </label>
    <label class="block text-sm font-medium">Referrer’s contact number
        <input name="referral_phone" type="tel" required autocomplete="off" maxlength="25" placeholder="+91 98765 43210" value="{{ old('referral_phone') }}" class="mt-1 {{ $inputClass }}">
        @error('referral_phone')<span class="block text-sm text-rose-600">{{ $message }}</span>@enderror
    </label>
</fieldset>
