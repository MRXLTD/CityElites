@extends('admin.layouts.admin')

@section('title', 'Inbox')
@section('page_title', 'Inbox')

@section('content')

    <p class="text-secondary">Everything somebody wrote to us. <strong>Member</strong>: a Support request from the app; they get your answer there and by email. <strong>Website</strong>: the contact form; your answer goes out by email.</p>

    <ul class="nav nav-tabs mb-3">
        @foreach (\App\Domain\SupportDesk\AdminInbox::FILTERS as $value => $label)
            <li class="nav-item">
                <a class="nav-link {{ $filter === $value ? 'active' : '' }}" href="{{ route('admin.inbox.index', array_filter(['filter' => $value, 'from' => $from, 'topic' => $topic, 'q' => $search])) }}">
                    {{ $label }} <span class="badge bg-secondary-lt ms-1">{{ $counts[$value] }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.inbox.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" aria-label="Search" placeholder="Search name, email, T-code or words&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <select name="from" class="form-select" style="max-width: 200px;" aria-label="From" onchange="this.form.submit()">
                    <option value="">Members and website</option>
                    @foreach (\App\Domain\SupportDesk\AdminInbox::FROM as $value => $label)
                        <option value="{{ $value }}" @selected($from === $value)>{{ $label }} only</option>
                    @endforeach
                </select>
                <select name="topic" class="form-select" style="max-width: 200px;" aria-label="About" onchange="this.form.submit()">
                    <option value="">About anything</option>
                    @foreach (\App\Domain\SupportDesk\SupportDesk::TOPICS as $value => [$label])
                        <option value="{{ $value }}" @selected($topic === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary">Search</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter">
                <thead>
                    <tr><th>From</th><th></th><th>About</th><th>State</th><th>Last message</th><th class="w-1"></th></tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php
                            $i = $row->item;
                            $member = $row->kind === 'member';
                            $url = $member ? route('admin.support.show', $i) : route('admin.contact.show', $i);
                            $at = $member ? ($i->last_message_at ?? $i->created_at) : $i->created_at;
                        @endphp
                        <tr class="{{ $row->waiting ? 'fw-bold' : '' }}">
                            <td class="text-nowrap">
                                {{ $member ? ($i->user ? $i->from() : 'Deleted') : $i->name }}
                                @if ($member && $i->user?->isSuspended()) <span class="badge bg-red-lt ms-1">Suspended</span> @endif
                                <div class="text-secondary small fw-normal">{{ $member ? $i->user?->email : $i->email }}</div>
                            </td>
                            <td><span class="badge {{ $member ? 'bg-blue-lt' : 'bg-orange-lt' }}">{{ \App\Domain\SupportDesk\AdminInbox::FROM[$row->kind] }}</span></td>
                            <td>
                                @if ($member)
                                    <span class="text-secondary fw-normal">{{ \App\Domain\SupportDesk\SupportDesk::topicLabel($i->topic) ?? $i->code }}</span> {{ \Illuminate\Support\Str::limit($i->subject, 70) }}
                                @else
                                    <span class="text-secondary fw-normal">{{ $i->topicLabel() }}</span> {{ \Illuminate\Support\Str::limit($i->message, 70) }}
                                @endif
                            </td>
                            <td>
                                @if ($row->waiting)
                                    <span class="badge bg-green-lt">Waiting for us</span>
                                @elseif (! $row->closed)
                                    <span class="badge bg-blue-lt">Answered</span>
                                @elseif ($member)
                                    <span class="badge bg-secondary-lt">Closed by {{ $i->closed_by_staff ? 'us' : 'member' }}</span>
                                @else
                                    <span class="badge bg-secondary-lt">{{ $i->replied_at ? 'Answered by email' : 'Put away' }}</span>
                                @endif
                            </td>
                            <td class="text-secondary text-nowrap fw-normal"><time data-local datetime="{{ $at->toIso8601String() }}">{{ $at->diffForHumans() }}</time></td>
                            <td><a href="{{ $url }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-eye"></i> Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">{{ $filter === 'waiting' && $search === '' ? 'Nobody is waiting for an answer.' : 'Nothing here.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $rows->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
