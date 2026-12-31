@extends('admin.layouts.admin')

@section('title', 'Log')
@section('page_title', 'Log')
@section('page_sub')Every change made in this panel. Booking overrides also appear in the booking's own history.@endsection

@section('content')


    <div class="card">
        <form method="GET" action="{{ route('admin.log.index') }}" class="toolbar">
                <div class="input-icon">
                    <input type="text" name="q" value="{{ $search }}" class="input" placeholder="Search code, name or action&hellip;">
                    <span class="ico"><i class="ti ti-search" aria-hidden="true"></i></span>
                </div>
                <select name="admin" class="select" aria-label="Admin" onchange="this.form.submit()">
                    <option value="">Every admin</option>
                    @foreach ($admins as $id => $name)<option value="{{ $id }}" {{ $admin === (int) $id ? 'selected' : '' }}>{{ $name }}</option>@endforeach
                </select>
                <button type="submit" class="btn">Search</button>
            </form>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>About</th><th>What happened</th></tr></thead>
                <tbody>
                    @forelse ($actions as $a)
                        <tr>
                            <td class="muted nowrap">@include('admin.partials.when', ['at' => $a->created_at])</td>
                            <td class="nowrap">{{ $a->admin_name }}</td>
                            <td class="nowrap">{{ $a->label() }}</td>
                            <td>@if ($a->subject_code)<code>{{ $a->subject_code }}</code> @endif{{ $a->subject_label }}</td>
                            <td class="muted">
                                {{ $a->details['result'] ?? '' }}
                                @if (! empty($a->details['settings']))<div class="small">{{ implode(', ', $a->details['settings']) }}</div>@endif
                                @if (! empty($a->details['values']))
                                    <details class="small"><summary>Values</summary>
                                        @foreach ($a->details['values'] as $k => $v)<div style="overflow-wrap: anywhere;"><strong>{{ $k }}</strong>: {{ $v }}</div>@endforeach
                                    </details>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="center muted empty">Nothing yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $actions->links('admin.partials.pager') }}
    </div>

@endsection
