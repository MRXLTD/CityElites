@extends('admin.layouts.admin')

@section('title', 'Inbox')
@section('page_title', 'Inbox')
@section('page_sub', 'Everything somebody wrote to us. Members get your answer in the app and by email, visitors of the website by email.')

@section('content')

    <nav class="tabs pills mb-3" aria-label="Show">
        @foreach (\App\Domain\SupportDesk\AdminInbox::FILTERS as $value => $label)
            <a class="tab {{ $filter === $value ? 'is-active' : '' }}" href="{{ route('admin.inbox.index', array_filter(['filter' => $value, 'from' => $from, 'topic' => $topic, 'q' => $search])) }}">{{ $label }} <span class="muted">{{ $counts[$value] }}</span></a>
        @endforeach
    </nav>

    <div class="card">
        <form method="GET" action="{{ route('admin.inbox.index') }}" class="toolbar">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <div class="input-icon">
                    <input type="text" name="q" value="{{ $search }}" class="input" aria-label="Search" placeholder="Search name, email, T-code or words&hellip;">
                    <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
                </div>
                <select name="from" class="select" aria-label="From" onchange="this.form.submit()">
                    <option value="">Members and website</option>
                    @foreach (\App\Domain\SupportDesk\AdminInbox::FROM as $value => $label)
                        <option value="{{ $value }}" @selected($from === $value)>{{ $label }} only</option>
                    @endforeach
                </select>
                <select name="topic" class="select" aria-label="About" onchange="this.form.submit()">
                    <option value="">About anything</option>
                    @foreach (\App\Domain\SupportDesk\SupportDesk::TOPICS as $value => [$label])
                        <option value="{{ $value }}" @selected($topic === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn">Search</button>
            </form>

        <div class="table-scroll">
            <table class="table">
                <thead>
                    <tr><th>From</th><th></th><th>About</th><th>State</th><th>Last message</th><th class="fit"></th></tr>
                </thead>
                <tbody>
                    @forelse ($rows as $row)
                        @php
                            $i = $row->item;
                            $member = $row->kind === 'member';
                            $url = $member ? route('admin.support.show', $i) : route('admin.contact.show', $i);
                            $at = $member ? ($i->last_message_at ?? $i->created_at) : $i->created_at;
                        @endphp
                        <tr data-href="{{ $url }}">
                            <td class="nowrap">
                                {{ $member ? ($i->user ? $i->from() : 'Deleted') : $i->name }}
                                @if ($member && $i->user?->isSuspended()) <span class="badge danger ms-1">Suspended</span> @endif
                                <div class="muted small">{{ $member ? $i->user?->email : $i->email }}</div>
                            </td>
                            <td><span class="badge {{ $member ? 'info' : 'warning' }}">{{ \App\Domain\SupportDesk\AdminInbox::FROM[$row->kind] }}</span></td>
                            <td>
                                @if ($member)
                                    <span class="muted">{{ \App\Domain\SupportDesk\SupportDesk::topicLabel($i->topic) ?? $i->code }}</span> {{ \Illuminate\Support\Str::limit($i->subject, 70) }}
                                @else
                                    <span class="muted">{{ $i->topicLabel() }}</span> {{ \Illuminate\Support\Str::limit($i->message, 70) }}
                                @endif
                            </td>
                            <td>
                                @if ($row->waiting)
                                    <span class="badge success">Waiting for us</span>
                                @elseif (! $row->closed)
                                    <span class="badge info">Answered</span>
                                @elseif ($member)
                                    <span class="badge">Closed by {{ $i->closed_by_staff ? 'us' : 'member' }}</span>
                                @else
                                    <span class="badge">{{ $i->replied_at ? 'Answered by email' : 'Put away' }}</span>
                                @endif
                            </td>
                            <td class="muted nowrap"><time data-local datetime="{{ $at->toIso8601String() }}">{{ $at->diffForHumans() }}</time></td>
                            <td><a href="{{ $url }}" class="btn btn--sm btn--ghost btn--icon" aria-label="Open"><i class="ti ti-chevron-right" aria-hidden="true"></i></a></td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="center muted empty">{{ $filter === 'waiting' && $search === '' ? 'Nobody is waiting for an answer.' : 'Nothing here.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $rows->links('admin.partials.pager') }}
    </div>

@endsection
