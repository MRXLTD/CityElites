@extends('admin.layouts.admin')

@section('title', 'Support')
@section('page_title', 'Support')

@section('content')

    <p class="text-secondary">Members' Support requests from the app, each a conversation. Answer in it (the member gets a notification and an email) or close it. A closed request stays readable; nobody can write in it again.</p>

    <ul class="nav nav-tabs mb-3">
        @foreach (['open' => 'Open', 'waiting' => 'Waiting for us', 'closed' => 'Closed', 'all' => 'All'] as $value => $label)
            <li class="nav-item">
                <a class="nav-link {{ $filter === $value ? 'active' : '' }}" href="{{ route('admin.support.index', ['filter' => $value, 'q' => $search ?: null]) }}">
                    {{ $label }} <span class="badge bg-secondary-lt ms-1">{{ $counts[$value] }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.support.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search T-code, member or subject&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <button type="submit" class="btn btn-primary">Search</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter">
                <thead>
                    <tr><th>Request</th><th>Member</th><th>State</th><th>Last message</th><th class="w-1"></th></tr>
                </thead>
                <tbody>
                    @forelse ($tickets as $t)
                        @php $waiting = $t->closed_at === null && $t->unreadForStaff() > 0; @endphp
                        <tr class="{{ $waiting ? 'fw-bold' : '' }}">
                            <td><span class="text-secondary fw-normal">{{ $t->code }}</span> {{ \Illuminate\Support\Str::limit($t->subject, 70) }}</td>
                            <td class="text-nowrap">{{ $t->user?->displayName() ?? 'Deleted' }}@if ($t->user?->isSuspended()) <span class="badge bg-red-lt ms-1">Suspended</span>@endif<div class="text-secondary small fw-normal">{{ $t->user?->email }}</div></td>
                            <td>
                                @if ($t->closed_at)
                                    <span class="badge bg-secondary-lt">Closed by {{ $t->closed_by_staff ? 'us' : 'member' }}</span>
                                @elseif ($waiting)
                                    <span class="badge bg-green-lt">Waiting for us</span>
                                @else
                                    <span class="badge bg-blue-lt">Answered</span>
                                @endif
                            </td>
                            <td class="text-secondary text-nowrap fw-normal">@if ($t->last_message_at)<time data-local datetime="{{ $t->last_message_at->toIso8601String() }}">{{ $t->last_message_at->diffForHumans() }}</time>@endif</td>
                            <td><a href="{{ route('admin.support.show', $t) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-eye"></i> Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $tickets->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
