@extends('admin.layouts.admin')

@section('title', 'Dashboard')
@section('page_title', 'Dashboard')

@section('content')

    <div class="row row-deck row-cards mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="text-secondary mb-1">Brands</div>
                    <div class="h1 mb-0">{{ $brandCount }}</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="text-secondary mb-1">Influencers</div>
                    <div class="h1 mb-0">{{ $influencerCount }}</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="text-secondary mb-1">Admins</div>
                    <div class="h1 mb-0">{{ $adminCount }}</div>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card">
                <div class="card-body">
                    <div class="text-secondary mb-1">Offers</div>
                    <div class="h1 mb-0">{{ $offerCount }}</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row row-deck row-cards mb-4">
        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Campaigns ({{ $campaignTotal }})</h3>
                    <a href="{{ route('admin.campaigns.index') }}" class="card-actions btn btn-sm btn-outline-primary">Manage</a>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-2">
                        <span><span class="badge bg-green-lt me-2">Active</span></span>
                        <strong>{{ $campaignCounts['active'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between mb-2">
                        <span><span class="badge bg-secondary-lt me-2">Inactive</span></span>
                        <strong>{{ $campaignCounts['inactive'] }}</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span><span class="badge bg-red-lt me-2">Ended</span></span>
                        <strong>{{ $campaignCounts['ended'] }}</strong>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-6">
            <div class="card">
                <div class="card-header">
                    <h3 class="card-title">Bookings</h3>
                    <a href="{{ route('admin.collaborations.index') }}" class="card-actions btn btn-sm btn-outline-primary">Manage</a>
                </div>
                <div class="card-body">
                    @foreach ([['requests', 'Requests waiting', 'yellow', 'requested'], ['today', 'Visiting today', 'blue', 'confirmed'], ['upcoming', 'Confirmed', 'blue', 'confirmed'], ['delivery', 'Visited, completing', 'purple', 'checked_in'], ['completed', 'Completed', 'green', 'completed'], ['ended', 'Cancelled, declined, expired, no-show', 'red', 'all']] as [$key, $text, $tone, $status])
                        <div class="d-flex justify-content-between {{ $loop->last ? '' : 'mb-2' }}">
                            <a href="{{ route('admin.collaborations.index', ['status' => $status]) }}" class="text-reset"><span class="badge bg-{{ $tone }}-lt me-2">{{ $text }}</span></a>
                            <strong>{{ $bookingCounts[$key] }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title">Recent Signups</h3>
            <a href="{{ route('admin.users.index') }}" class="card-actions btn btn-sm btn-outline-primary">All users</a>
        </div>
        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Type</th>
                        <th>Joined</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentUsers as $user)
                        <tr>
                            <td>{{ $user->name }}</td>
                            <td class="text-secondary">{{ $user->email }}</td>
                            <td>
                                <span class="badge bg-{{ match($user->account_type) { 'admin' => 'purple', 'brand' => 'blue', default => 'teal' } }}-lt">
                                    {{ ucfirst($user->account_type) }}
                                </span>
                            </td>
                            <td class="text-secondary">{{ $user->created_at->format('M j, Y') }}</td>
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

@endsection
