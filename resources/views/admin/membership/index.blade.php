@extends('admin.layouts.admin')

@section('title', 'Membership requests')
@section('page_title', 'Membership requests')

@section('content')

    <ul class="nav nav-tabs mb-3">
        @foreach (['pending' => 'Pending', 'waitlisted' => 'Waitlisted', 'approved' => 'Approved', 'declined' => 'Declined'] as $value => $label)
            <li class="nav-item">
                <a class="nav-link {{ $status === $value ? 'active' : '' }}" href="{{ route('admin.membership.index', ['status' => $value, 'type' => $type]) }}">
                    {{ $label }} <span class="badge bg-secondary-lt ms-1">{{ $counts[$value] ?? 0 }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.membership.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search name, email or handle&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <select name="type" class="form-select" style="max-width: 160px;" onchange="this.form.submit()">
                    @foreach (['all' => 'Creators and brands', 'creator' => 'Creators', 'brand' => 'Brands'] as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter text-nowrap">
                <thead>
                    <tr><th>Applicant</th><th>Type</th><th>Email</th><th>Platforms / City</th><th>Waiting</th><th class="w-1"></th></tr>
                </thead>
                <tbody>
                    @forelse ($requests as $r)
                        <tr>
                            <td>{{ $r->displayName() }} @if ($r->handle)<span class="text-secondary">({{ $r->handle }})</span>@endif</td>
                            <td><span class="badge bg-{{ $r->type === 'creator' ? 'blue' : 'purple' }}-lt">{{ ucfirst($r->type) }}</span></td>
                            <td class="text-secondary">{{ $r->email }}</td>
                            <td class="text-secondary">
                                @if ($r->isCreator()) {{ collect($r->details['socials'] ?? [])->pluck('platform')->map(fn ($p) => ucfirst($p))->implode(', ') }} @else {{ $r->details['city'] ?? '' }} @endif
                            </td>
                            <td class="text-secondary">{{ $r->created_at->diffForHumans() }}</td>
                            <td><a href="{{ route('admin.membership.show', $r) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-eye"></i> Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $requests->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
