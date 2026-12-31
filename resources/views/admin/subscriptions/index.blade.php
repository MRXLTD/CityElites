@extends('admin.layouts.admin')

@section('title', 'Subscriptions')
@section('page_title', 'Subscriptions')
@section('page_sub', 'Which brand has which plan. Stripe charges them by itself; what you change here is changed there.')

@section('content')

    <div class="kpi-grid">
        @foreach ([['Brands paying', $income['paying'], $income['failing'] ? $income['failing'].' with a payment that failed' : 'Every payment went through', 'credit-card'], ['A month', $income['money'], 'VAT included, a year counted as twelve', 'coins'], ['Pay later', $income['later'], 'Subscribed, in their free time', 'clock'], ['Free time', $counts['free'], 'New, brought in or a present', 'gift']] as [$text, $value, $small, $icon])
            <div class="kpi-card"><div class="kpi-top"><span class="kpi-label">{{ $text }}</span><span class="kpi-icon"><i class="ti ti-{{ $icon }}" aria-hidden="true"></i></span></div><div class="kpi-value">{{ $value }}</div><div class="kpi-compare">{{ $small }}</div></div>
        @endforeach
    </div>
    @if ($income['tests'])
        <p class="muted small">Subscriptions made with Stripe’s test key carry the tag “Test” and are not counted.</p>
    @endif

    @include('admin.partials.states', ['states' => \App\Http\Controllers\Admin\SubscriptionController::STATES])

    <div class="card">
        <form method="GET" class="toolbar">
            @if ($state !== 'all')<input type="hidden" name="state" value="{{ $state }}">@endif
            <div class="input-icon"><span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span><input type="search" name="q" value="{{ $q }}" class="input" placeholder="Brand, username or code" aria-label="Search"></div>
            <button class="btn">Search</button>
        </form>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Brand</th><th>Plan</th><th>Subscription</th><th class="num">Pays</th><th>Next payment</th></tr></thead>
                <tbody>
                    @forelse ($brands as $b)
                        @php
                            $has = $subscriptions[$b->id] ?? null;
                            $has = $has?->isRunning() ? $has : null;
                            $plan = $now[$b->id];
                        @endphp
                        <tr data-href="{{ route('admin.subscriptions.show', $b->user) }}">
                            <td><a href="{{ route('admin.subscriptions.show', $b->user) }}">{{ $b->business_name }}</a><div class="muted small">{{ $b->user->code }}</div></td>
                            <td>{{ $plan->plan->name }}@if ($plan->isFreeTime())<div class="muted small">Free until {{ $plan->until?->format('d.m.Y') }}</div>@endif</td>
                            <td>@if ($has)<span class="badge {{ \App\Http\Controllers\Admin\SubscriptionController::WORDS[$has->status][1] ?? '' }}">{{ \App\Http\Controllers\Admin\SubscriptionController::WORDS[$has->status][0] ?? $has->status }}</span>@if ($has->isEnding()) <span class="badge warning">Ending</span>@endif @unless ($has->live) <span class="badge">Test</span>@endunless @else<span class="muted">None</span>@endif</td>
                            <td class="num nowrap">@if ($has){{ $has->in()->money($has->pays()) }} <span class="muted small">{{ $has->by()->words() }}</span>@else<span class="muted">0</span>@endif</td>
                            <td class="nowrap">@if ($has)@include('admin.partials.when', ['at' => $has->isEnding() ? null : $has->renews_at, 'day' => true])@else<span class="muted">&mdash;</span>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="empty">No brand here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $brands->links('admin.partials.pager') }}
    </div>

@endsection
