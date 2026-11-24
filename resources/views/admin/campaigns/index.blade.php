@extends('admin.layouts.admin')

@section('title', 'Collections')
@section('page_title', 'Collections')

@section('content')

    <p class="text-secondary">What one or more invitations share: the description, the niches and whether they are live. Each invitation itself is under <a href="{{ route('admin.invitations.index') }}">Invitations</a>.</p>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.campaigns.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search name or brand&hellip;">
                    <span class="input-icon-addon">
                        <i class="ti ti-search"></i>
                    </span>
                </div>

                <select name="status" class="form-select" style="max-width: 180px;" aria-label="Status" onchange="this.form.submit()">
                    @foreach (['all' => 'Live and paused', 'active' => 'Live', 'inactive' => 'Paused'] as $value => $label)
                        <option value="{{ $value }}" {{ $status === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>

                <button type="submit" class="btn btn-primary">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr>
                        <th>Collection</th>
                        <th>Brand</th>
                        <th>Status</th>
                        <th>Invitations</th>
                        <th>Bookings</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($campaigns as $campaign)
                        <tr>
                            <td>{{ $campaign->name }}</td>
                            <td>@if ($campaign->brandProfile?->user)<a href="{{ route('admin.users.edit', $campaign->brandProfile->user) }}">{{ $campaign->brandProfile->business_name }}</a>@endif</td>
                            <td><span class="badge bg-{{ $campaign->status === 'active' ? 'green' : 'yellow' }}-lt">{{ $campaign->status === 'active' ? 'Live' : 'Paused' }}</span></td>
                            <td class="text-secondary">{{ $campaign->offers_count }}</td>
                            <td class="text-secondary">{{ $campaign->collaborations_count }}</td>
                            <td>
                                <a href="{{ route('admin.campaigns.edit', $campaign) }}" class="btn btn-sm btn-outline-secondary">
                                    <i class="ti ti-edit"></i> Edit
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-secondary py-4">No collections match this filter.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-footer d-flex align-items-center">
            {{ $campaigns->links('pagination::bootstrap-5') }}
        </div>
    </div>

@endsection
