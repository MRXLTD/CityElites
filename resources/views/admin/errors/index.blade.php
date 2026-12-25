@extends('admin.layouts.admin')

@section('title', 'Errors')
@section('page_title', 'Errors')

@section('content')

    <p class="text-secondary">What broke on the server, on the website and in the iPhone app, one row for each kind. A new kind is emailed once to the owners who want it. Kept for {{ config('notices.errors_kept_days') }} days.</p>

    <div class="card">
        <div class="card-header">
            <form method="GET" action="{{ route('admin.errors.index') }}" class="d-flex flex-wrap gap-2">
                <select name="show" class="form-select" style="max-width: 200px;" aria-label="Open or settled" onchange="this.form.submit()">
                    <option value="open">Open ({{ $open }})</option>
                    <option value="settled" @selected($settled)>Settled</option>
                </select>
                <select name="source" class="form-select" style="max-width: 200px;" aria-label="Where" onchange="this.form.submit()">
                    <option value="">Everywhere</option>
                    @foreach (\App\Domain\Ops\ErrorReport::SOURCES as $key => $label)<option value="{{ $key }}" @selected($source === $key)>{{ $label }}</option>@endforeach
                </select>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table card-table table-vcenter">
                <thead><tr><th>Error</th><th>Where</th><th>Times</th><th>First</th><th>Last</th><th></th></tr></thead>
                <tbody>
                    @forelse ($reports as $report)
                        <tr>
                            <td style="min-width: 280px; overflow-wrap: anywhere;"><a href="{{ route('admin.errors.show', $report) }}">{{ \Illuminate\Support\Str::limit($report->title, 160) }}</a><div class="small text-secondary">{{ $report->place }}</div></td>
                            <td class="text-nowrap">{{ \App\Domain\Ops\ErrorReport::SOURCES[$report->source] }}@if ($report->version)<div class="small text-secondary">{{ $report->version }}</div>@endif</td>
                            <td>{{ number_format($report->count) }}</td>
                            <td class="text-secondary text-nowrap">@include('admin.partials.when', ['at' => $report->first_seen_at])</td>
                            <td class="text-secondary text-nowrap">@include('admin.partials.when', ['at' => $report->last_seen_at])</td>
                            <td>
                                @if (! $report->resolved_at)
                                    <form method="POST" action="{{ route('admin.errors.resolve', $report) }}">@csrf<button type="submit" class="btn btn-sm">Settled</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">{{ $settled ? 'Nothing settled in the last month.' : 'No open errors.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex align-items-center">{{ $reports->links('pagination::bootstrap-5') }}</div>
    </div>

@endsection
