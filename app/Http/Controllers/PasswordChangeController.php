<?php

namespace App\Http\Controllers;

use App\Services\Auth\PasswordSetup;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * Lets a signed-in user replace their password. Accounts an admin created are sent here first, because
 * the admin knows the temporary password.
 */
class PasswordChangeController extends Controller
{
    public function edit(Request $request): View
    {
        return view('auth.change-password', [
            'forced' => (bool) $request->user()->must_change_password,
            'settingUp' => PasswordSetup::available($request),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $settingUp = PasswordSetup::available($request);
        $validated = $request->validate([
            'current_password' => $settingUp ? ['exclude'] : ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:current_password'],
        ], [
            'current_password.required' => 'Enter your current password or sign in again with an email code to set a new one.',
            'password.different' => 'Choose a password different from the current one.',
        ]);

        $user = $request->user();
        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ]);
        if ($settingUp) {
            $user->setRememberToken(Str::random(60));
        }
        $user->save();

        if ($settingUp) {
            Auth::login($user, PasswordSetup::consume($request));

            return redirect()->route('profile')->with('success', 'Password saved. Next time, sign in with your email address and password.');
        }

        return redirect()->route('dashboard')->with('success', 'Your password has been changed.');
    }
}
