@extends('admin.layouts.admin')

@section('title', 'Bookings')
@section('page_title', 'Bookings')

@section('content')

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.collaborations.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search a code, creator, brand or invitation&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <select name="type" class="form-select" style="max-width: 200px;" aria-label="Type" onchange="this.form.submit()">
                    <option value="all" {{ $type === 'all' ? 'selected' : '' }}>All types</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="status" class="form-select" style="max-width: 200px;" aria-label="Status" onchange="this.form.submit()">
                    <option value="all" {{ $status === 'all' ? 'selected' : '' }}>All statuses</option>
                    <optgroup label="Groups">
                        @foreach (['open' => 'Everything open', 'waiting' => 'Requests waiting', 'delivery' => 'Visited, completing', 'unsuccessful' => 'Ended without a visit'] as $value => $label)
                            <option value="{{ $value }}" {{ $status === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </optgroup>
                    <optgroup label="One status">
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" {{ $status === $value ? 'selected' : '' }}>{{ $label }}</option>
                        @endforeach
                    </optgroup>
                </select>
                <select name="when" class="form-select" style="max-width: 200px;" aria-label="Date" onchange="this.form.submit()">
                    @foreach (['all' => 'Any date', 'today' => 'Today', 'reschedule' => 'New date proposed'] as $value => $label)
                        <option value="{{ $value }}" {{ $when === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Creator</th>
                        <th>Invitation</th>
                        <th>Brand</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th class="w-1"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($collaborations as $c)
                        <tr>
                            <td><code>{{ $c->code }}</code></td>
                            <td>{{ $c->influencer?->user?->displayName() }}</td>
                            <td class="text-secondary">{{ $c->offer?->displayName() }}</td>
                            <td class="text-secondary">{{ $c->brand?->business_name }}</td>
                            <td class="text-secondary">{{ \App\Models\Offer::COLLABORATION_TYPES[$c->offer?->collaboration_type] ?? '—' }}</td>
                            <td class="text-secondary">@include('admin.partials.slot-time', ['slot' => $c->slot])</td>
                            <td>
                                @include('admin.partials.booking-status', ['status' => $c->status])
                            </td>
                            <td>
                                <a href="{{ route('admin.collaborations.show', $c) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-eye"></i> View</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-center text-secondary py-4">No bookings match this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-footer d-flex align-items-center">
            {{ $collaborations->links('pagination::bootstrap-5') }}
        </div>
    </div>

@endsection
