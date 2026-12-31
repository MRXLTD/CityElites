@extends('admin.layouts.admin')

@php
    $mayChange = \App\Support\AdminRoles::allows(auth()->user(), 'admin.subscriptions.change', false);
    $runs = (bool) $has?->isRunning();
@endphp

@section('title', $brand->business_name)
@section('page_title', $brand->business_name)
@section('page_sub')<a class="link" href="{{ route('admin.users.edit', $editedUser) }}">Their profile</a>@endsection
@section('page_actions')
    @if ($has?->stripe_customer_id)
        @if ($mayChange)<form method="POST" action="{{ route('admin.subscriptions.read', $editedUser) }}">@csrf<button class="btn btn--ghost"><i class="ti ti-refresh" aria-hidden="true"></i>Read again</button></form>@endif
        <a class="btn" href="https://dashboard.stripe.com/{{ $has->live ? '' : 'test/' }}customers/{{ $has->stripe_customer_id }}" target="_blank" rel="noreferrer"><i class="ti ti-external-link" aria-hidden="true"></i>See it at Stripe</a>
    @endif
@endsection

@section('content')

    <div class="row">
        <div class="l5">
            <div class="card">
                <div class="card-head"><h2 class="card-title">What they have</h2></div>
                @include('admin.subscriptions.facts')
                @if ($runs && $mayChange)
                    <div class="card-foot">
                        @if ($has->isEnding())
                            <form method="POST" action="{{ route('admin.subscriptions.resume', $editedUser) }}">@csrf<button class="btn">Let it go on</button></form>
                        @else
                            <form method="POST" action="{{ route('admin.subscriptions.cancel', $editedUser) }}" data-confirm="Nothing more is charged, and {{ $brand->business_name }} keeps the plan until the paid time is over. Go on?">@csrf<button class="btn">End after the paid time</button></form>
                        @endif
                        <form method="POST" action="{{ route('admin.users.subscription.end', $editedUser) }}" data-confirm="End the subscription of {{ $brand->business_name }} now? Nothing more is charged. Money back is given below, invoice by invoice.">@csrf @method('DELETE')<button class="btn btn--outline-danger">End the subscription now</button></form>
                    </div>
                @endif
            </div>
            @include('admin.subscriptions.change')
            @if ($runs && $mayChange)
                @if ($has->by()->value === 'month' && ($discounts->isNotEmpty() || $has->hasSale()))
                    <form method="POST" action="{{ route('admin.subscriptions.discount', $editedUser) }}" class="card">
                        @csrf
                        <div class="card-head"><h2 class="card-title">Discount</h2></div>
                        <label class="field-label" for="s-discount">From the next payment on</label>
                        <div class="flex"><select id="s-discount" name="discount_id" class="select"><option value="">None, the whole price</option>@foreach ($discounts as $d)<option value="{{ $d->id }}" @selected($has->discount_id === $d->id && $has->hasSale())>{{ $d->name }}, {{ $d->off($has->in()) }} off</option>@endforeach</select><button class="btn">Save</button></div>
                    </form>
                @endif
            @endif
        </div>
        <div class="l7">
            <div class="card">
                <div class="card-head"><h2 class="card-title">Payments</h2></div>
                @include('admin.payments.list', ['named' => false])
            </div>
            @include('admin.subscriptions.free-months')
        </div>
    </div>

@endsection
