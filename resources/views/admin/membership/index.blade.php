@extends('admin.layouts.admin')

@section('title', 'Requests to join')
@section('page_title', 'Requests to join')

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
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search name, business, email or handle&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <select name="type" class="form-select" style="max-width: 190px;" aria-label="Type" onchange="this.form.submit()">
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
                    <tr><th>Applicant</th><th>Type</th><th>Email</th><th>City</th><th>Platforms</th><th>{{ in_array($status, ['pending', 'waitlisted'], true) ? 'Waiting' : 'Decided' }}</th><th class="w-1"></th></tr>
                </thead>
                <tbody>
                    @forelse ($requests as $r)
                        <tr>
                            <td>{{ $r->displayName() }} @if ($r->handle)<span class="text-secondary">({{ $r->handle }})</span>@endif</td>
                            <td><span class="badge bg-{{ $r->type === 'creator' ? 'blue' : 'purple' }}-lt">{{ ucfirst($r->type) }}</span></td>
                            <td class="text-secondary">{{ $r->email }}</td>
                            <td class="text-secondary">{{ $r->details['city'] ?? '—' }}</td>
                            <td class="text-secondary">{{ collect($r->details['socials'] ?? [])->pluck('platform')->map(fn ($p) => \App\Models\InfluencerSocial::PLATFORM_LABELS[$p] ?? $p)->implode(', ') ?: '—' }}</td>
                            <td class="text-secondary">
                                {{ in_array($status, ['pending', 'waitlisted'], true) ? $r->created_at->diffForHumans(syntax: true) : $r->reviewed_at?->diffForHumans() }}
                                @if ($r->status === 'approved') <span class="badge bg-{{ $r->accepted_at ? 'green' : ($r->invite_expires_at?->isPast() ? 'red' : 'yellow') }}-lt">{{ $r->accepted_at ? 'Joined' : ($r->invite_expires_at?->isPast() ? 'Link expired' : 'Not used yet') }}</span>@endif
                            </td>
                            <td><a href="{{ route('admin.membership.show', $r) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-eye"></i> Review</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $requests->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
