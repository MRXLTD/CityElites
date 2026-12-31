@extends('admin.layouts.admin')

@section('title', 'Bookings')
@section('page_title', 'Bookings')

@section('content')

    <div class="card">
        <form method="GET" action="{{ route('admin.collaborations.index') }}" class="toolbar">
                <div class="input-icon">
                    <input type="text" name="q" value="{{ $search }}" class="input" placeholder="Search a code, creator, brand or invitation&hellip;">
                    <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
                </div>
                <select name="type" class="select" aria-label="Type" onchange="this.form.submit()">
                    <option value="all" {{ $type === 'all' ? 'selected' : '' }}>All types</option>
                    @foreach ($types as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <select name="status" class="select" aria-label="Status" onchange="this.form.submit()">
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
                <select name="when" class="select" aria-label="Date" onchange="this.form.submit()">
                    @foreach (['all' => 'Any date', 'today' => 'Today', 'reschedule' => 'New date proposed'] as $value => $label)
                        <option value="{{ $value }}" {{ $when === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn">Search</button>
            </form>

        <div class="table-scroll">
            <table class="table nowrap">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Creator</th>
                        <th>Invitation</th>
                        <th>Brand</th>
                        <th>Type</th>
                        <th>Date</th>
                        <th>Status</th>
                        <th class="fit"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($collaborations as $c)
                        <tr data-href="{{ route('admin.collaborations.show', $c) }}">
                            <td><code>{{ $c->code }}</code></td>
                            <td>{{ $c->influencer?->user?->displayName() }}</td>
                            <td class="muted">{{ $c->offer?->displayName() }}</td>
                            <td class="muted">{{ $c->brand?->business_name }}</td>
                            <td class="muted">{{ \App\Models\Offer::COLLABORATION_TYPES[$c->offer?->collaboration_type] ?? '—' }}</td>
                            <td class="muted">@include('admin.partials.slot-time', ['slot' => $c->slot])</td>
                            <td>
                                @include('admin.partials.booking-status', ['status' => $c->status])
                            </td>
                            <td>
                                <a href="{{ route('admin.collaborations.show', $c) }}" class="btn btn--sm btn--ghost btn--icon" aria-label="View"><i class="ti ti-chevron-right" aria-hidden="true"></i></a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="center muted empty">No bookings match this filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="card-foot flex">
            {{ $collaborations->links('admin.partials.pager') }}
        </div>
    </div>

@endsection
