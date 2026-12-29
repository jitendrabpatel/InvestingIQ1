<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\Request;

/**
 * A recent email code can replace the current password for one password setup.
 * Tie the proof to this session, account, verified email and current credential.
 */
class PasswordSetup
{
    private const KEY = 'email_password_setup';

    public static function offer(Request $request, User $user, bool $remember): void
    {
        if ($user->must_change_password || ! $user->email_verified_at || $user->awaitingReferral()) {
            return;
        }

        $request->session()->put(self::KEY, [
            'user_id' => $user->id,
            'email' => $user->email,
            'credential' => hash('sha256', $user->getAuthPassword()),
            'expires_at' => now()->addMinutes(10)->getTimestamp(),
            'remember' => $remember,
        ]);
        $request->session()->put('offer_quick_sign_in', true);
    }

    public static function available(Request $request): bool
    {
        $proof = $request->session()->get(self::KEY);
        $user = $request->user();

        return $proof && $user && ! $user->must_change_password && $user->email_verified_at
            && $proof['user_id'] === $user->id && $proof['email'] === $user->email
            && $proof['expires_at'] > now()->getTimestamp()
            && hash_equals($proof['credential'], hash('sha256', $user->getAuthPassword()));
    }

    public static function consume(Request $request): bool
    {
        $request->session()->forget('offer_quick_sign_in');

        return (bool) $request->session()->pull(self::KEY)['remember'];
    }
}
