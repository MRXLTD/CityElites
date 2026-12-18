@extends('admin.layouts.admin')

@section('title', 'Messages')
@section('page_title', 'Messages')

@section('content')

    <p class="text-secondary">Sent from the public Contact page (Support requests from the app are under Support). Answer from a message: the reply is emailed, branded, from {{ config('app.support_email') }}.</p>

    <ul class="nav nav-tabs mb-3">
        @foreach (['unread' => ['Unread', $unread], 'all' => ['All', $total]] as $value => [$label, $n])
            <li class="nav-item">
                <a class="nav-link {{ $filter === $value ? 'active' : '' }}" href="{{ route('admin.contact.index', ['filter' => $value, 'topic' => $topic]) }}">
                    {{ $label }} <span class="badge bg-secondary-lt ms-1">{{ $n }}</span>
                </a>
            </li>
        @endforeach
    </ul>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.contact.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <input type="hidden" name="filter" value="{{ $filter }}">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search name, email or message&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <select name="topic" class="form-select" style="max-width: 180px;" onchange="this.form.submit()">
                    <option value="all">Every topic</option>
                    @foreach (\App\Models\ContactMessage::TOPICS as $value => $label)
                        <option value="{{ $value }}" {{ $topic === $value ? 'selected' : '' }}>{{ $label }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table card-table table-vcenter">
                <thead>
                    <tr><th>From</th><th>Topic</th><th>Message</th><th>Sent</th><th class="w-1"></th></tr>
                </thead>
                <tbody>
                    @forelse ($messages as $m)
                        <tr class="{{ $m->read_at ? '' : 'fw-bold' }}">
                            <td class="text-nowrap">{{ $m->name }}<div class="text-secondary small fw-normal">{{ $m->email }}</div></td>
                            <td><span class="badge bg-{{ match($m->topic) { 'creator' => 'blue', 'brand' => 'purple', 'press' => 'orange', 'support' => 'green', default => 'secondary' } }}-lt">{{ $m->topicLabel() }}</span></td>
                            <td class="text-secondary fw-normal">{{ \Illuminate\Support\Str::limit($m->message, 90) }}</td>
                            <td class="text-secondary text-nowrap fw-normal"><time data-local datetime="{{ $m->created_at->toIso8601String() }}">{{ $m->created_at->diffForHumans() }}</time></td>
                            <td><a href="{{ route('admin.contact.show', $m) }}" class="btn btn-sm btn-outline-secondary"><i class="ti ti-eye"></i> Open</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Nothing here.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $messages->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
