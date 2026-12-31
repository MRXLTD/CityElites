@extends('admin.layouts.admin')

@section('title', 'Error')
@section('page_title', 'Error')

@section('content')

    <p><a href="{{ route('admin.errors.index') }}">All errors</a></p>
    <div class="card">
        <div class="card-body">
            <h3 class="card-title" style="overflow-wrap: anywhere;">{{ $report->title }}</h3>
            <dl class="facts">
                <dt class="c3">Where</dt><dd class="c9">{{ \App\Domain\Ops\ErrorReport::SOURCES[$report->source] }}@if ($report->version), version {{ $report->version }}@endif</dd>
                @if ($report->place)<dt class="c3">Place</dt><dd class="c9"><code>{{ $report->place }}</code></dd>@endif
                <dt class="c3">Times</dt><dd class="c9">{{ number_format($report->count) }}</dd>
                <dt class="c3">First</dt><dd class="c9">@include('admin.partials.when', ['at' => $report->first_seen_at])</dd>
                <dt class="c3">Last</dt><dd class="c9">@include('admin.partials.when', ['at' => $report->last_seen_at])</dd>
                @if ($report->sample['request'] ?? null)<dt class="c3">Last on</dt><dd class="c9"><code>{{ $report->sample['request'] }}</code></dd>@endif
                @if ($report->sample['device'] ?? null)<dt class="c3">Device</dt><dd class="c9">{{ $report->sample['device'] }}</dd>@endif
                @if ($report->sample['member'] ?? null)<dt class="c3">Member</dt><dd class="c9"><code>{{ $report->sample['member'] }}</code></dd>@endif
            </dl>
        </div>
        @if ($report->sample['trace'] ?? null)
            <div class="card-body"><h4>The way there</h4><pre style="max-height: 420px; white-space: pre-wrap;">{{ implode("\n", $report->sample['trace']) }}</pre></div>
        @endif
        <div class="card-foot flex">
            @if (! $report->resolved_at)
                <form method="POST" action="{{ route('admin.errors.resolve', $report) }}">@csrf<button type="submit" class="btn btn--primary">Settled</button></form>
            @endif
            <form method="POST" action="{{ route('admin.errors.destroy', $report) }}" onsubmit="return confirm('Delete this error?')">@csrf @method('DELETE')<button type="submit" class="btn btn--outline-danger">Delete</button></form>
        </div>
    </div>

@endsection
