@extends('admin.layouts.admin')

@section('title', 'Payments')
@section('page_title', 'Payments')
@section('page_sub', 'Every invoice Stripe has made for a brand. VAT is included.')

@section('content')

    <div class="kpi-grid">
        @foreach (['This month' => ['What brands paid, refunds taken off', 'coins'], 'Last month' => ['The same', 'calendar'], 'Not paid' => ['Stripe tries for about two weeks', 'alert-circle'], 'Gone back' => ['All refunds so far', 'receipt-refund']] as $text => [$small, $icon])
            <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">{{ $text }}</span><span class="kpi-icon"><i class="ti ti-{{ $icon }}" aria-hidden="true"></i></span></div><div class="kpi-value">{{ $sums[$text] }}</div><div class="kpi-compare">{{ $small }}</div></div>
        @endforeach
    </div>
    @if ($hasTests)
        <p class="muted small">Payments made with Stripe’s test key carry the tag “Test” and are not counted.</p>
    @endif

    @include('admin.partials.states', ['states' => \App\Http\Controllers\Admin\PaymentController::STATES])

    <div class="card">
        <form method="GET" class="toolbar">
            @if ($state !== 'all')<input type="hidden" name="state" value="{{ $state }}">@endif
            <div class="input-icon"><span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span><input type="search" name="q" value="{{ $q }}" class="input" placeholder="Brand or number" aria-label="Search"></div>
            <button class="btn">Search</button>
        </form>
        @include('admin.payments.list', ['named' => true])
        {{ $invoices->links('admin.partials.pager') }}
    </div>

@endsection
