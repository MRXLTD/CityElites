@extends('admin.layouts.admin')

@section('title', 'Requests')
@section('page_title', 'Requests')

@section('content')

    <nav class="tabs pills mb-3" aria-label="Show">
        @foreach (['pending' => 'Pending', 'waitlisted' => 'Waitlisted', 'approved' => 'Approved', 'declined' => 'Declined'] as $value => $label)
            <a class="tab {{ $status === $value ? 'is-active' : '' }}" href="{{ route('admin.membership.index', ['status' => $value, 'type' => $type]) }}">
                    {{ $label }} <span class="muted">{{ $counts[$value] ?? 0 }}</span>
                </a>
            @endforeach
    </nav>

    <div class="card">
        <form method="GET" action="{{ route('admin.membership.index') }}" class="toolbar">
                <input type="hidden" name="status" value="{{ $status }}">
                <div class="input-icon">
                    <input type="text" name="q" value="{{ $search }}" class="input" placeholder="Search name, business, email or handle&hellip;">
                    <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
                </div>
                <select name="type" class="select" aria-label="Type" onchange="this.form.submit()">
                    @foreach (['all' => 'Creators and brands', 'creator' => 'Creators', 'brand' => 'Brands'] as $value => $label)
                        <option value="{{ $value }}" {{ $type === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn">Search</button>
            </form>

        <div class="table-scroll">
            <table class="table nowrap">
                <thead>
                    <tr><th>Applicant</th><th>Type</th><th>Email</th><th>City</th><th>Platforms</th><th>{{ in_array($status, ['pending', 'waitlisted'], true) ? 'Waiting' : 'Decided' }}</th><th class="fit"></th></tr>
                </thead>
                <tbody>
                    @forelse ($requests as $r)
                        <tr>
                            <td>{{ $r->displayName() }} @if ($r->handle)<span class="muted">({{ $r->handle }})</span>@endif</td>
                            <td><span class="badge {{ $r->type === 'creator' ? 'info' : 'purple' }}">{{ ucfirst($r->type) }}</span></td>
                            <td class="muted">{{ $r->email }}</td>
                            <td class="muted">{{ $r->details['city'] ?? '—' }}</td>
                            <td class="muted">{{ collect($r->details['socials'] ?? [])->pluck('platform')->map(fn ($p) => \App\Models\InfluencerSocial::PLATFORM_LABELS[$p] ?? $p)->implode(', ') ?: '—' }}</td>
                            <td class="muted">
                                {{ in_array($status, ['pending', 'waitlisted'], true) ? $r->created_at->diffForHumans(syntax: true) : $r->reviewed_at?->diffForHumans() }}
                                @if ($r->status === 'approved') <span class="badge {{ $r->accepted_at ? 'success' : 'warning' }}">{{ $r->accepted_at ? 'Joined' : 'No account yet' }}</span>@endif
                            </td>
                            <td><a href="{{ route('admin.membership.show', $r) }}" class="btn btn--sm btn--ghost btn--icon" aria-label="Review"><i class="ti ti-chevron-right" aria-hidden="true"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="center muted empty">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $requests->links('admin.partials.pager') }}
    </div>

@endsection
