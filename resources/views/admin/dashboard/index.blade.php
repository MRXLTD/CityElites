@extends('admin.layouts.admin')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')
@section('page_sub', now()->format('d.m.Y'))

@section('content')

    <div class="kpi-grid">
        @foreach (array_filter([
            ['Creators', number_format($influencerCount), $newCreators.' new in 30 days', 'user-star', route('admin.users.index', ['type' => 'influencer'])],
            ['Brands', number_format($brandCount), $newBrands.' new in 30 days', 'building-store', route('admin.users.index', ['type' => 'brand'])],
            ['Live invitations', number_format($invitationCounts['live'] ?? 0), array_sum($invitationCounts).' in all', 'mail-opened', route('admin.invitations.index', ['state' => 'live'])],
            ['Visits ahead', number_format($bookingCounts['upcoming']), $bookingCounts['today'].' today', 'calendar-event', route('admin.collaborations.index', ['status' => 'confirmed'])],
            $income ? ['Income', $income['money'], 'a month, '.$income['paying'].' '.($income['paying'] === 1 ? 'brand pays' : 'brands pay').($income['later'] ? ', '.$income['later'].' later' : '').($income['failing'] ? ', '.$income['failing'].' failed' : '').($income['tests'] ? ', without '.$income['tests'].' in test mode' : ''), 'credit-card', route('admin.subscriptions.index')] : null,
        ]) as [$text, $value, $small, $icon, $url])
            <a href="{{ $url }}" class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">{{ $text }}</span><span class="kpi-icon"><i class="ti ti-{{ $icon }}" aria-hidden="true"></i></span></div>
                <div class="kpi-value">{{ $value }}</div>
                <div class="kpi-compare">{{ $small }}</div>
            </a>
        @endforeach
    </div>

    <div class="row">
        <div class="l7">
            <div class="card">
                <div class="card-head"><h2 class="card-title">Needs you</h2></div>
                <div class="list">
                    @forelse ($attention as $row)
                        <a href="{{ $row['url'] }}" class="list-item flex">
                            <i class="ti ti-{{ $row['icon'] }}" aria-hidden="true"></i>
                            <span class="grow">{{ $row['n'] }} {{ $row['n'] === 1 ? $row['one'] : $row['many'] }}</span>
                            <i class="ti ti-chevron-right muted" aria-hidden="true"></i>
                        </a>
                    @empty
                        <div class="list-item muted">Nothing is waiting.</div>
                    @endforelse
                </div>
            </div>

            <div class="card">
                <div class="card-head"><h2 class="card-title">Newest members</h2><a href="{{ route('admin.users.index') }}" class="ms-auto btn btn--sm btn--ghost">All members</a></div>
                <div class="list">
                    @foreach ($recentUsers as $user)
                        <a class="list-item flex" href="{{ route('admin.users.edit', $user) }}">
                            <span class="face">@if ($user->profileImageUrl())<img src="{{ $user->profileImageUrl() }}" alt="" loading="lazy">@else{{ mb_strtoupper(mb_substr($user->displayName(), 0, 1)) }}@endif</span>
                            <span class="grow"><span class="cut" style="display: block">{{ $user->displayName() }}</span><span class="muted small cut" style="display: block">{{ $user->email }}</span></span>
                            <span class="badge {{ match ($user->account_type) { 'admin' => 'purple', 'brand', 'team' => 'info', default => 'primary' } }}">{{ $user->typeLabel() }}</span>
                            <span class="muted small nowrap">@include('admin.partials.when', ['at' => $user->created_at, 'day' => true])</span>
                        </a>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="l5">
            <div class="card">
                <div class="card-head"><h2 class="card-title">Bookings</h2><a href="{{ route('admin.collaborations.index') }}" class="ms-auto btn btn--sm btn--ghost">All bookings</a></div>
                <div class="list">
                    @foreach ([['requests', 'Requests waiting', ['status' => 'waiting']], ['today', 'Visiting today', ['status' => 'confirmed', 'when' => 'today']], ['upcoming', 'Confirmed', ['status' => 'confirmed']], ['delivery', 'Visited, content to come', ['status' => 'delivery']], ['completed', 'Completed', ['status' => 'completed']], ['ended', 'Ended without a visit', ['status' => 'unsuccessful']]] as [$key, $text, $query])
                        <a class="list-item flex between" href="{{ route('admin.collaborations.index', $query) }}"><span>{{ $text }}</span><strong class="num">{{ $bookingCounts[$key] }}</strong></a>
                    @endforeach
                </div>
            </div>
            <div class="card">
                <div class="card-head"><h2 class="card-title">Invitations</h2><a href="{{ route('admin.invitations.index') }}" class="ms-auto btn btn--sm btn--ghost">All invitations</a></div>
                <div class="list">
                    @foreach ($invitationCounts as $state => $count)
                        <a class="list-item flex between" href="{{ route('admin.invitations.index', ['state' => $state]) }}">@include('admin.partials.invitation-state', ['state' => $state])<strong class="num">{{ $count }}</strong></a>
                    @endforeach
                </div>
            </div>
            <div class="card">
                <div class="card-head"><h2 class="card-title">Follower counts</h2></div>
                <div class="list">
                    @foreach ($crawler as $row)
                        <div class="list-item flex between"><span>{{ $row['platform'] }} @unless ($row['crawled'])<span class="badge">Off</span>@endunless</span><span class="muted small">@if ($row['failing'])<span class="bad">{{ $row['failing'] }} failing</span>, @endif{{ $row['counted'] }} of {{ $row['handles'] }}{{ $row['last'] ? ', '.$row['last']->diffForHumans(short: true) : '' }}</span></div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

@endsection
