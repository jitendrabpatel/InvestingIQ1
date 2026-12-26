<?php

namespace App\Http\Middleware;

use App\Services\Auth\ReferralAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireReferralApproval
{
    public function __construct(private readonly ReferralAccess $access) {}

    /** @param  Closure(Request): Response  $next */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || $request->routeIs('logout', 'payment.webhook') || ! $this->access->restricted($user)) {
            return $next($request);
        }
        if ($request->routeIs('referral.*', 'terms.show') || ($user->referral_status !== 'rejected' && $request->routeIs('email.*'))) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => 'This account has not been approved for access.', 'redirect' => route('referral.status')], 403);
        }

        return redirect()->route('referral.status');
    }
}
