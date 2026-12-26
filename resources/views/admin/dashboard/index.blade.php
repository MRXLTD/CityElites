@extends('admin.layouts.admin')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')

@section('content')

    <div class="card mb-3">
        <div class="card-header"><h3 class="card-title">Needs you</h3></div>
        <div class="list-group list-group-flush">
            @forelse ($attention as $row)
                <a href="{{ $row['url'] }}" class="list-group-item list-group-item-action d-flex align-items-center gap-3">
                    <i class="ti ti-{{ $row['icon'] }} text-secondary"></i>
                    <span class="flex-fill">{{ $row['n'] }} {{ $row['n'] === 1 ? $row['one'] : $row['many'] }}</span>
                    <i class="ti ti-chevron-right text-secondary"></i>
                </a>
            @empty
                <div class="list-group-item text-secondary">Nothing is waiting.</div>
            @endforelse
        </div>
    </div>

    <div class="row row-deck row-cards mb-3">
        @foreach ([['Creators', $influencerCount, route('admin.users.index', ['type' => 'influencer'])], ['Brands', $brandCount, route('admin.users.index', ['type' => 'brand'])], ['Suspended', $suspendedCount, route('admin.users.index', ['state' => 'suspended'])], ['Admins', $adminCount, route('admin.users.index', ['type' => 'admin'])]] as [$text, $value, $url])
            <div class="col-6 col-lg-3">
                <a href="{{ $url }}" class="card card-link text-reset">
                    <div class="card-body">
                        <div class="text-secondary mb-1">{{ $text }}</div>
                        <div class="h1 mb-0">{{ $value }}</div>
                    </div>
                </a>
            </div>
        @endforeach
    </div>

    @if ($income && array_sum($income) > 0)
        <a href="{{ route('admin.plans.index') }}" class="card card-link text-reset mb-3">
            <div class="card-body d-flex align-items-center gap-3">
                <i class="ti ti-credit-card text-secondary"></i>
                <span class="flex-fill">{{ $income['paying'] }} {{ $income['paying'] === 1 ? 'brand pays' : 'brands pay' }} for a plan @if ($income['later'])<span class="text-secondary">· {{ $income['later'] }} more once their free time is over</span>@endif @if ($income['failing'])<span class="text-red">· {{ $income['failing'] }} with a payment that failed</span>@endif</span>
                <strong>{{ \App\Domain\Billing\Plan::money($income['cents']) }} a month</strong>
            </div>
        </a>
    @endif

    <div class="row row-deck row-cards mb-3">
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Invitations</h3>
                    <a href="{{ route('admin.invitations.index') }}" class="card-actions btn btn-sm btn-outline-primary">Manage</a>
                </div>
                <div class="card-body">
                    @foreach ($invitationCounts as $state => $count)
                        <div class="d-flex justify-content-between {{ $loop->last ? '' : 'mb-2' }}">
                            <a href="{{ route('admin.invitations.index', ['state' => $state]) }}" class="text-reset">@include('admin.partials.invitation-state', ['state' => $state])</a>
                            <strong>{{ $count }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Bookings</h3>
                    <a href="{{ route('admin.collaborations.index') }}" class="card-actions btn btn-sm btn-outline-primary">Manage</a>
                </div>
                <div class="card-body">
                    @foreach ([['requests', 'Requests waiting', 'yellow', ['status' => 'waiting']], ['today', 'Visiting today', 'blue', ['status' => 'confirmed', 'when' => 'today']], ['upcoming', 'Confirmed', 'teal', ['status' => 'confirmed']], ['delivery', 'Visited, completing', 'purple', ['status' => 'delivery']], ['completed', 'Completed', 'green', ['status' => 'completed']], ['ended', 'Ended without a visit', 'red', ['status' => 'unsuccessful']]] as [$key, $text, $tone, $query])
                        <div class="d-flex justify-content-between {{ $loop->last ? '' : 'mb-2' }}">
                            <a href="{{ route('admin.collaborations.index', $query) }}" class="text-reset"><span class="badge bg-{{ $tone }}-lt">{{ $text }}</span></a>
                            <strong>{{ $bookingCounts[$key] }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Follower counts</h3></div>
                <div class="table-responsive">
                    <table class="table card-table table-vcenter">
                        <thead><tr><th>Platform</th><th>Counted</th><th>Last</th></tr></thead>
                        <tbody>
                            @foreach ($crawler as $row)
                                <tr>
                                    <td>{{ $row['platform'] }} @unless ($row['crawled'])<span class="badge bg-secondary-lt">Off</span>@endunless @if ($row['crawled'] && $row['source'] === 'Bright Data')<span class="badge bg-azure-lt">Bright Data</span>@endif</td>
                                    <td>{{ $row['counted'] }} of {{ $row['handles'] }} @if ($row['failing'])<span class="text-red small">{{ $row['failing'] }} failing</span>@endif</td>
                                    <td class="text-secondary small">{{ $row['last']?->diffForHumans(short: true) ?? '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Newest members</h3>
            <a href="{{ route('admin.users.index') }}" class="card-actions btn btn-sm btn-outline-primary">All members</a>
        </div>
        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead><tr><th>Code</th><th>Name</th><th>Email</th><th>Type</th><th>Joined</th><th class="w-1"></th></tr></thead>
                <tbody>
                    @foreach ($recentUsers as $user)
                        <tr>
                            <td><code>{{ $user->code }}</code></td>
                            <td>{{ $user->displayName() }}</td>
                            <td class="text-secondary">{{ $user->email }}</td>
                            <td>
                                <span class="badge bg-{{ match($user->account_type) { 'admin' => 'purple', 'brand' => 'blue', default => 'teal' } }}-lt">{{ $user->typeLabel() }}</span>
                            </td>
                            <td class="text-secondary">@include('admin.partials.when', ['at' => $user->created_at, 'day' => true])</td>
                            <td>
                                <a href="{{ route('admin.users.edit', $user) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="ti ti-edit"></i> Edit
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="card mt-3" id="backup">
        <div class="card-body d-flex align-items-center gap-3">
            <i class="ti ti-database text-secondary"></i>
            <span class="flex-fill">Database backup</span>
            <span class="text-secondary">
                @if ($backup)
                    @include('admin.partials.when', ['at' => $backup['at']]) · {{ number_format($backup['bytes'] / 1048576, 1) }} MB · {{ $backup['kept'] }} kept
                @else
                    None yet
                @endif
            </span>
        </div>
    </div>

@endsection
