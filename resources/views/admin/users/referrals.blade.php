@extends('layouts.app')
@section('title', 'Referral approvals - InvestingIQ')
@section('content')
<div class="space-y-4">
    <h1 class="text-2xl font-bold">Referral approvals</h1>
    <section class="glass-panel flex flex-wrap items-center justify-between gap-4 rounded-2xl p-4">
        <div class="max-w-2xl space-y-1">
            <h2 class="font-semibold">{{ $beta ? 'Private beta' : 'Public launch' }} · active</h2>
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ $beta ? 'New sign-ups need a referral and your approval. Verify the contact before approving.' : 'New users can sign up without a referral or review. Pending applicants get access on their next visit.' }}</p>
            <p class="text-sm">Existing members keep access. Declined applications remain blocked in both modes.</p>
        </div>
        <form method="POST" action="{{ route('admin.referrals.mode') }}" @if($beta) onsubmit="return confirm('Open registration to everyone? Pending and incomplete applications will also get access on their next visit.')" @endif>
            @csrf @method('PUT')
            <button name="mode" value="{{ $beta ? 'public' : 'beta' }}" class="rounded-xl bg-indigo-600 px-4 py-3 text-sm font-semibold text-white">{{ $beta ? 'Switch to public launch' : 'Switch to private beta' }}</button>
        </form>
    </section>
    <nav aria-label="Application status" class="flex flex-wrap gap-2">
        @foreach($statuses as $key => $label)
            <a href="{{ route('admin.referrals.index', ['status' => $key]) }}" @if($key === $filter) aria-current="page" @endif
               class="rounded-xl px-3 py-2 text-sm font-semibold {{ $key === $filter ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-slate-800' }}">{{ $label }} · {{ $counts[$key] ?? 0 }}</a>
        @endforeach
    </nav>
    @forelse($applicants as $applicant)
        @php($verified = $applicant->email_verified_at || $applicant->phone_verified_at)
        <article class="glass-panel grid items-center gap-4 rounded-2xl p-4 text-sm md:grid-cols-3">
            <div class="min-w-0 wrap-anywhere">
                <h2 class="text-base font-bold">{{ $applicant->name }}</h2>
                <p>{{ $applicant->email }}</p>
                <p>{{ $applicant->phone }}</p>
                <p class="text-slate-600 dark:text-slate-300">{{ $applicant->created_at?->format('j M Y') }} · {{ $applicant->email_verified_at ? 'Email verified' : ($verified ? 'Mobile verified' : 'Awaiting verification') }}</p>
            </div>
            <div class="min-w-0 wrap-anywhere">
                <div class="text-xs font-semibold uppercase tracking-wide text-slate-600 dark:text-slate-300">Referred by</div>
                @if($applicant->referral_phone)
                    <div class="font-semibold">{{ $applicant->referral_name }}</div>
                    <a class="inline-block py-1 font-medium text-indigo-700 underline dark:text-indigo-300" href="tel:{{ $applicant->referral_phone }}">{{ $applicant->referral_phone }}</a>
                @else
                    No referral submitted
                @endif
            </div>
            <div>
                @if($applicant->referral_reviewed_at)
                    <p class="mb-2">Reviewed by {{ $reviewers[$applicant->referral_reviewed_by] ?? 'Admin' }} · {{ $applicant->referral_reviewed_at->timezone('Asia/Kolkata')->format('j M Y, H:i') }} IST</p>
                @endif
                @if(in_array($filter, ['pending', 'rejected'], true))
                    <form action="{{ route('admin.referrals.review', $applicant) }}" method="POST" class="flex flex-wrap gap-2">
                        @csrf
                        @if($filter === 'pending')
                            <button name="decision" value="approved" @disabled(! $verified) class="rounded-xl bg-emerald-700 px-4 py-3 font-semibold text-white disabled:opacity-40">Approve</button>
                            <button name="decision" value="rejected" class="rounded-xl border border-rose-300 px-4 py-3 font-semibold text-rose-700 dark:text-rose-300">Decline</button>
                        @else
                            <button name="decision" value="reopen" class="rounded-xl border border-slate-300 px-4 py-3 font-semibold">Reopen application</button>
                        @endif
                    </form>
                    @if($filter === 'pending' && ! $verified)
                        <p class="mt-2 text-xs text-amber-700 dark:text-amber-300">Waiting for email/mobile verification. Ask them to enter the code or use Sign in → Email code.</p>
                    @endif
                @endif
            </div>
        </article>
    @empty
        <p class="glass-panel rounded-xl p-4 text-sm">No applications in this group.</p>
    @endforelse
    {{ $applicants->links() }}
</div>
@endsection
