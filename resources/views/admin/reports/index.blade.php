@extends('admin.layouts.admin')

@section('title', 'Reports')
@section('page_title', 'Reports')

@section('content')

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item"><a class="nav-link {{ $open ? 'active' : '' }}" href="{{ route('admin.reports.index') }}">Open <span class="badge bg-secondary-lt ms-1">{{ $openCount }}</span></a></li>
        <li class="nav-item"><a class="nav-link {{ $open ? '' : 'active' }}" href="{{ route('admin.reports.index', ['state' => 'decided']) }}">Decided</a></li>
    </ul>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.reports.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <input type="hidden" name="state" value="{{ $open ? 'open' : 'decided' }}">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search a member, invitation or words&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <button type="submit" class="btn btn-primary">Search</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table card-table table-vcenter">
                <thead><tr><th>About</th><th>Reason</th><th>From</th><th>{{ $open ? 'Waiting' : 'Decided' }}</th><th class="w-1"></th></tr></thead>
                <tbody>
                    @forelse ($reports as $r)
                        <tr>
                            <td><span class="badge bg-{{ ['profile' => 'blue', 'invitation' => 'purple', 'conversation' => 'teal'][$r->subject] }}-lt">{{ \App\Domain\Trust\Report::SUBJECTS[$r->subject] }}</span>
                                {{ $r->about }}@if ($r->reported && $r->reported->displayName() !== $r->about) <span class="text-secondary">({{ $r->reported->displayName() }})</span>@endif</td>
                            <td class="text-secondary">{{ \App\Domain\Trust\Report::REASONS[$r->reason] ?? $r->reason }}</td>
                            <td class="text-secondary">{{ $r->reporterName() }}</td>
                            <td class="text-secondary text-nowrap">@if ($open){{ $r->created_at->diffForHumans(syntax: true) }}@else{{ \App\Domain\Trust\Report::STATUSES[$r->status] ?? $r->status }}, {{ $r->decided_at?->diffForHumans() }}@endif</td>
                            <td><a href="{{ route('admin.reports.show', $r) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-eye"></i> Look</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $reports->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
