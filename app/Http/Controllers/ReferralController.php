<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use App\Models\User;
use App\Services\Auth\ReferralAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ReferralController extends Controller
{
    public function status(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if (! $user->awaitingReferral()) {
            return redirect()->route('pricing.index');
        }

        return view('auth.referral', ['user' => $user]);
    }

    public function submit(Request $request, ReferralAccess $access): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user->referral_status === 'incomplete', 403);
        $details = $access->details($request, $user->phone);
        DB::transaction(function () use ($user, $details): void {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            abort_unless($current->referral_status === 'incomplete', 409);
            $current->forceFill($details + ['referral_status' => 'pending'])->save();
            $user->refresh();
        });

        return redirect()->route('referral.status');
    }

    public function index(Request $request, ReferralAccess $access): View|RedirectResponse
    {
        if ($access->missingColumns() !== []) {
            return redirect()->route('admin.dashboard')->with('error', 'Referral approvals require a database update.');
        }
        $statuses = ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected', 'incomplete' => 'Missing referral', 'launched' => 'Public launch'];
        $filter = $request->validate(['status' => ['nullable', Rule::in(array_keys($statuses))]])['status'] ?? 'pending';
        $applicants = User::query()->where('referral_status', $filter)->latest('id')->paginate(25)->withQueryString();
        $reviewers = User::query()->whereIn('id', $applicants->pluck('referral_reviewed_by')->filter())->pluck('name', 'id');

        return view('admin.users.referrals', compact('statuses', 'filter', 'applicants', 'reviewers') + [
            'beta' => $access->beta(),
            'counts' => User::query()->whereNotNull('referral_status')->groupBy('referral_status')
                ->selectRaw('referral_status, COUNT(*) AS total')->pluck('total', 'referral_status'),
        ]);
    }

    public function mode(Request $request, ReferralAccess $access): RedirectResponse
    {
        $access->ensureReady();
        $mode = $request->validate(['mode' => ['required', Rule::in(['beta', 'public'])]])['mode'];
        AppSetting::set(ReferralAccess::MODE, $mode, 'Public registration mode');

        return back()->with('success', $mode === 'beta' ? 'Beta referrals are required for new registrations.' : 'Public launch is active. New sign-ups no longer require referral or approval.');
    }

    public function review(Request $request, User $user, ReferralAccess $access): RedirectResponse
    {
        $access->ensureReady();
        $decision = $request->validate(['decision' => ['required', Rule::in(['approved', 'rejected', 'reopen'])]])['decision'];

        return DB::transaction(function () use ($request, $user, $decision): RedirectResponse {
            $current = User::query()->lockForUpdate()->findOrFail($user->id);
            $expected = $decision === 'reopen' ? 'rejected' : 'pending';
            if ($current->isAdmin() || $current->referral_status !== $expected) {
                return back()->with('error', 'This account is no longer awaiting that decision.');
            }
            if ($decision === 'approved' && (! $current->referral_phone || ! $current->referral_name || (! $current->email_verified_at && ! $current->phone_verified_at))) {
                return back()->with('error', 'A complete referral and a verified email or mobile number are required.');
            }
            $current->forceFill([
                'referral_status' => $decision === 'reopen' ? 'pending' : $decision,
                'referral_reviewed_by' => $request->user()->id,
                'referral_reviewed_at' => now(),
            ])->save();

            return back()->with('success', $decision === 'reopen' ? 'Application returned to pending review.' : "Application {$decision} for {$current->name}.");
        });
    }
}
