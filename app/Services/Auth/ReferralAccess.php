<?php

namespace App\Services\Auth;

use App\Models\AppSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReferralAccess
{
    public const MODE = 'registration.mode';

    public function beta(): bool
    {
        return AppSetting::get(self::MODE) !== 'public';
    }

    /** @return array{referral_name: string, referral_phone: string} */
    public function details(Request $request, ?string $ownPhone): array
    {
        $data = $request->validate([
            'referral_name' => ['required', 'string', 'min:2', 'max:100', 'regex:/\pL/u'],
            'referral_phone' => ['required', 'string', 'max:25', 'regex:/^\+?[0-9 ()-]+$/'],
        ], [
            'referral_name.required' => 'Enter the name of the person who referred you.',
            'referral_phone.required' => 'Enter your referrer’s contact number.',
            'referral_phone.regex' => 'Enter a valid contact number.',
        ]);
        $phone = Phone::normalize($data['referral_phone']);
        if (! $phone || (str_starts_with($phone, '+91') && ! preg_match('/^\+91[6-9]\d{9}$/', $phone))) {
            throw ValidationException::withMessages(['referral_phone' => 'Enter a valid mobile number with country code.']);
        }
        if ($phone === $ownPhone) {
            throw ValidationException::withMessages(['referral_phone' => 'Use the contact number of the person who referred you.']);
        }

        return ['referral_name' => trim($data['referral_name']), 'referral_phone' => $phone];
    }

    /**
     * Release once on first access. Time spent waiting must never consume the trial.
     * Only self-registrations created in beta have a referral status.
     */
    public function restricted(User $user): bool
    {
        if (! $user->awaitingReferral()) {
            return false;
        }
        if ($user->referral_status === 'rejected' || ($user->referral_status !== 'approved' && $this->beta())) {
            return true;
        }

        return DB::transaction(function () use ($user): bool {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            if ($current->referral_status === 'rejected') {
                return true;
            }
            if (! $current->referral_released_at) {
                $current->forceFill([
                    'referral_status' => $current->referral_status === 'approved' ? 'approved' : 'launched',
                    'referral_released_at' => now(),
                ])->save();
                app(AccountService::class)->startTrialIfEligible($current);
            }
            $user->refresh();

            return false;
        });
    }
}
