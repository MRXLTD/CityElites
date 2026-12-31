@extends('admin.layouts.admin')

@section('title', 'Errors')
@section('page_title', 'Errors')
@section('page_sub')What broke on the server, on the website and in the iPhone app, one row for each kind. A new kind is emailed once to the owners who want it. Kept for {{ config('notices.errors_kept_days') }} days.@endsection

@section('content')


    <div class="card">
        <div class="card-head">
            <form method="GET" action="{{ route('admin.errors.index') }}" class="flex wrap">
                <select name="show" class="select" aria-label="Open or settled" onchange="this.form.submit()">
                    <option value="open">Open ({{ $open }})</option>
                    <option value="settled" @selected($settled)>Settled</option>
                </select>
                <select name="source" class="select" aria-label="Where" onchange="this.form.submit()">
                    <option value="">Everywhere</option>
                    @foreach (\App\Domain\Ops\ErrorReport::SOURCES as $key => $label)<option value="{{ $key }}" @selected($source === $key)>{{ $label }}</option>@endforeach
                </select>
            </form>
        </div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Error</th><th>Where</th><th>Times</th><th>First</th><th>Last</th><th></th></tr></thead>
                <tbody>
                    @forelse ($reports as $report)
                        <tr>
                            <td style="min-width: 280px; overflow-wrap: anywhere;"><a href="{{ route('admin.errors.show', $report) }}">{{ \Illuminate\Support\Str::limit($report->title, 160) }}</a><div class="small muted">{{ $report->place }}</div></td>
                            <td class="nowrap">{{ \App\Domain\Ops\ErrorReport::SOURCES[$report->source] }}@if ($report->version)<div class="small muted">{{ $report->version }}</div>@endif</td>
                            <td>{{ number_format($report->count) }}</td>
                            <td class="muted nowrap">@include('admin.partials.when', ['at' => $report->first_seen_at])</td>
                            <td class="muted nowrap">@include('admin.partials.when', ['at' => $report->last_seen_at])</td>
                            <td>
                                @if (! $report->resolved_at)
                                    <form method="POST" action="{{ route('admin.errors.resolve', $report) }}">@csrf<button type="submit" class="btn btn--sm">Settled</button></form>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="center muted empty">{{ $settled ? 'Nothing settled in the last month.' : 'No open errors.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $reports->links('admin.partials.pager') }}
    </div>

@endsection
