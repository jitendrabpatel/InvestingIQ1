@extends('layouts.referral')
@section('title', 'Beta access - InvestingIQ')
@section('content')
<section class="space-y-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
    <p class="text-sm font-semibold text-indigo-700">Private beta</p>
    @if($user->referral_status === 'incomplete')
        <h1 class="text-xl font-bold">Complete your application</h1>
        <form method="POST" action="{{ route('referral.submit') }}" class="space-y-4">
            @csrf
            @include('auth._referral-fields', ['inputClass' => 'w-full rounded-xl border border-slate-300 bg-white px-3 py-3 text-base'])
            <button class="w-full rounded-xl bg-indigo-600 py-3 font-semibold text-white">Submit for approval</button>
        </form>
    @elseif($user->referral_status === 'rejected')
        <h1 class="text-xl font-bold">Application declined</h1>
        <p>Your application was declined. Please contact the person who referred you if you believe this was a mistake.</p>
    @elseif(! $user->email_verified_at && ! $user->phone_verified_at)
        <h1 class="text-xl font-bold">Confirm your email first</h1>
        <p class="wrap-anywhere">Enter the code sent to {{ $user->email }} so your application can be reviewed.</p>
        <a class="block rounded-xl bg-indigo-600 py-3 text-center font-semibold text-white" href="{{ route('email.verify') }}">Confirm email</a>
    @else
        <h1 class="text-xl font-bold">Waiting for admin approval</h1>
        <p class="wrap-anywhere">Your application for {{ $user->email }} is in review. You can sign out and check back later.</p>
        <p class="text-sm text-slate-600">After approval you can choose a plan and pay. Your trial time stays unused while you wait.</p>
        <a class="block rounded-xl bg-indigo-600 py-3 text-center font-semibold text-white" href="{{ route('referral.status') }}">Check approval status</a>
    @endif
</section>
@endsection
