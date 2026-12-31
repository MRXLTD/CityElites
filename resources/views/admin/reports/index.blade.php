@extends('admin.layouts.admin')

@section('title', 'Reports')
@section('page_title', 'Reports')

@section('content')

    <nav class="tabs pills mb-3" aria-label="Show">
        <a class="tab {{ $open ? 'is-active' : '' }}" href="{{ route('admin.reports.index') }}">Open <span class="muted">{{ $openCount }}</span></a><a class="tab {{ $open ? '' : 'is-active' }}" href="{{ route('admin.reports.index', ['state' => 'decided']) }}">Decided</a></nav>

    <div class="card">
        <form method="GET" action="{{ route('admin.reports.index') }}" class="toolbar">
                <input type="hidden" name="state" value="{{ $open ? 'open' : 'decided' }}">
                <div class="input-icon">
                    <input type="text" name="q" value="{{ $search }}" class="input" placeholder="Search a member, invitation or words&hellip;">
                    <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
                </div>
                <button type="submit" class="btn">Search</button>
            </form>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>About</th><th>Reason</th><th>From</th><th>{{ $open ? 'Waiting' : 'Decided' }}</th><th class="fit"></th></tr></thead>
                <tbody>
                    @forelse ($reports as $r)
                        <tr>
                            <td><span class="badge {{ ['profile' => 'info', 'invitation' => 'purple', 'conversation' => 'primary'][$r->subject] }}">{{ \App\Domain\Trust\Report::SUBJECTS[$r->subject] }}</span>
                                {{ $r->about }}@if ($r->reported && $r->reported->displayName() !== $r->about) <span class="muted">({{ $r->reported->displayName() }})</span>@endif</td>
                            <td class="muted">{{ \App\Domain\Trust\Report::REASONS[$r->reason] ?? $r->reason }}</td>
                            <td class="muted">{{ $r->reporterName() }}</td>
                            <td class="muted nowrap">@if ($open){{ $r->created_at->diffForHumans(syntax: true) }}@else{{ \App\Domain\Trust\Report::STATUSES[$r->status] ?? $r->status }}, {{ $r->decided_at?->diffForHumans() }}@endif</td>
                            <td><a href="{{ route('admin.reports.show', $r) }}" class="btn btn--sm btn--ghost btn--icon" aria-label="Look"><i class="ti ti-chevron-right" aria-hidden="true"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="center muted empty">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $reports->links('admin.partials.pager') }}
    </div>

@endsection
