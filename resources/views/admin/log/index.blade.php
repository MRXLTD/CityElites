@extends('admin.layouts.admin')

@section('title', 'Log')
@section('page_title', 'Log')

@section('content')

    <p class="text-secondary">Every change made in this panel. Booking overrides also appear in the booking's own history.</p>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.log.index') }}" class="d-flex flex-wrap gap-2 w-100">
                <div class="input-icon flex-grow-1" style="max-width: 320px;">
                    <input type="text" name="q" value="{{ $search }}" class="form-control" placeholder="Search code, name or action&hellip;">
                    <span class="input-icon-addon"><i class="ti ti-search"></i></span>
                </div>
                <select name="admin" class="form-select" style="max-width: 200px;" aria-label="Admin" onchange="this.form.submit()">
                    <option value="">Every admin</option>
                    @foreach ($admins as $id => $name)<option value="{{ $id }}" {{ $admin === (int) $id ? 'selected' : '' }}>{{ $name }}</option>@endforeach
                </select>
                <button type="submit" class="btn btn-primary">Filter</button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table card-table table-vcenter">
                <thead><tr><th>When</th><th>Admin</th><th>Action</th><th>About</th><th>What happened</th></tr></thead>
                <tbody>
                    @forelse ($actions as $a)
                        <tr>
                            <td class="text-secondary text-nowrap">@include('admin.partials.when', ['at' => $a->created_at])</td>
                            <td class="text-nowrap">{{ $a->admin_name }}</td>
                            <td class="text-nowrap">{{ $a->label() }}</td>
                            <td>@if ($a->subject_code)<code>{{ $a->subject_code }}</code> @endif{{ $a->subject_label }}</td>
                            <td class="text-secondary">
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
                        <tr><td colspan="5" class="text-center text-secondary py-4">Nothing yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $actions->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
