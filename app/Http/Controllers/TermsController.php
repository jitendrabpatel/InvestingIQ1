<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class TermsController extends Controller
{
    public function show(): View
    {
        return view('terms', ['terms' => config('terms')]);
    }

    public function accept(Request $request): RedirectResponse
    {
        $request->validate(['agree' => ['accepted']], ['agree.accepted' => 'Please confirm you have read and agree to the terms.']);
        DB::transaction(function () use ($request): void {
            $user = $request->user()->newQuery()->lockForUpdate()->findOrFail($request->user()->id);
            if (blank($user->terms_accepted_version)) {
                $this->log($request, 'accepted');
                $user->forceFill(['terms_accepted_version' => (string) config('terms.version')])->save();
            }
            $request->user()->setAttribute('terms_accepted_version', $user->terms_accepted_version);
        });

        return redirect()->to($this->safeReturnUrl($request));
    }

    public function decline(Request $request): RedirectResponse
    {
        $this->log($request, 'declined');
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public static function needsConsent(Request $request): bool
    {
        $user = $request->user();

        return $user !== null && ! $user->isAdmin() && ! $user->awaitingReferral()
            && ! $user->must_change_password && blank($user->terms_accepted_version);
    }

    private function log(Request $request, string $decision): void
    {
        DB::table('consent_logs')->insert([
            'user_id' => $request->user()->id,
            'terms_version' => (string) config('terms.version'),
            'decision' => $decision,
            'ip_address' => $request->ip(),
            'user_agent' => mb_substr((string) $request->userAgent(), 0, 500),
            'session_hash' => hash('sha256', $request->session()->getId()),
            'created_at' => now(),
        ]);
    }

    /**
     * Back to the page the visitor was on, but only within this site.
     */
    private function safeReturnUrl(Request $request): string
    {
        $return = (string) $request->input('return', '');
        $isLocalPath = str_starts_with($return, '/') && ! str_starts_with($return, '//') && ! str_contains($return, '\\');
        $isSameSite = in_array(parse_url($return, PHP_URL_SCHEME), ['http', 'https'], true) && parse_url($return, PHP_URL_HOST) === $request->getHost();

        return $isLocalPath || $isSameSite ? $return : route('home');
    }
}
