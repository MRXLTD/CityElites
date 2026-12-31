@extends('admin.layouts.admin')

@section('title', 'Stripe')
@section('page_title', 'Stripe')
@section('page_sub', 'The account brands pay in.')

@section('content')

    <form method="POST" action="{{ route('admin.plans.connect') }}" class="card" style="max-width: 720px" onsubmit="return !/_live_/.test(this.secret.value) || confirm('Switch to real payments? Brands are charged from now on. Subscriptions and invoices made with the test account are removed here.');">
        @csrf
        <div class="card-head">
            <h2 class="card-title">Payments with Stripe</h2>
            <div class="ms-auto">@if ($connected)<span class="badge {{ $connected['live'] ? 'success' : 'warning' }}">{{ $connected['live'] ? 'Connected' : 'Connected to a test account' }}</span>@else<span class="badge">Not connected</span>@endif</div>
        </div>
        <div class="card-body">
            @if ($connected)
                <p>{{ $connected['live'] ? 'Brands can pay.' : 'Everything works as it will later, but no money moves: pay with the card number 4242 4242 4242 4242. A payment that is declined: 4000 0000 0000 0341. When you are ready for real payments, paste the live key (sk_live_…) here: plans, prices and discounts are set up in the live account by themselves, and what was tried out goes.' }}</p>
            @else
                <p>Until Stripe is connected, plans are shown and nobody can pay for one. Paste the secret key of your account (Stripe → Developers → API keys). Products, prices, the invoice pages and the messages back to us are then set up by themselves.</p>
            @endif
            <label class="field-label" for="stripe-secret">{{ $connected ? 'Another secret key' : 'Secret key' }}</label>
            <input id="stripe-secret" type="password" name="secret" class="input" placeholder="sk_test_…" autocomplete="off" @required(! $connected)>
            <div class="field-help mt-2">Leave it out of messages and emails: whoever has it can move your money. VAT is included in every price; invoices show how much it is once you have set up Stripe Tax there and switched it on under <a href="{{ route('admin.settings.index') }}#services">Settings, Services</a>.</div>
        </div>
        <div class="card-foot"><button type="submit" class="btn btn--primary">{{ $connected ? 'Set up again' : 'Connect Stripe' }}</button></div>
    </form>

    @if ($connected)
        <p class="muted small mt-3">Connected since {{ \Illuminate\Support\Carbon::parse($connected['at'])->format('d.m.Y') }}. <a class="link" href="https://dashboard.stripe.com/{{ $connected['live'] ? '' : 'test/' }}" target="_blank" rel="noreferrer">Open Stripe</a></p>
    @endif

@endsection
