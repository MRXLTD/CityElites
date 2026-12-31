@extends('admin.layouts.admin')

@section('title', 'Health')
@section('page_title', 'Health')

@section('content')

    <div class="kpi-grid">
        @foreach ($checks as $check)
            <div class="kpi-card">
                <div class="kpi-top"><span class="kpi-label">{{ $check['label'] }}</span><i class="ti {{ $check['fine'] ? 'ti-circle-check good' : 'ti-alert-triangle warn' }}" style="font-size: 20px" aria-hidden="true"></i></div>
                <div class="small {{ $check['fine'] ? 'muted' : '' }}">@if (isset($check['url']))<a class="link" href="{{ $check['url'] }}">{{ $check['text'] }}</a>@else{{ $check['text'] }}@endif</div>
            </div>
        @endforeach
    </div>

    <div class="row">
        <div class="l8">
            <div class="card">
                <div class="card-head"><h2 class="card-title">What the server does by itself</h2></div>
                <div class="table-scroll">
                    <table class="table">
                        <thead><tr><th>Job</th><th>Last run</th><th>Took</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($jobs as $job)
                                <tr>
                                    <td>{{ $job['label'] }}@if ($job['problem'])<div class="bad small">{{ $job['problem'] }}</div>@endif</td>
                                    <td class="muted nowrap">@include('admin.partials.when', ['at' => $job['ran']])</td>
                                    <td class="muted nowrap">{{ $job['seconds'] === null ? '' : ($job['seconds'] < 1 ? 'under 1 s' : $job['seconds'].' s') }}</td>
                                    <td class="right">
                                        @if ($job['problem'])<span class="badge danger">Failed</span>
                                        @elseif ($job['late'])<span class="badge warning">Not seen since it was due</span>
                                        @elseif ($job['ran'])<span class="badge success">Fine</span>
                                        @else<span class="badge">Not due yet</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="l4">
            <div class="card">
                <div class="card-head"><h2 class="card-title">Emails</h2></div>
                <div class="card-body">
                    <dl class="facts">
                        <dt>Today</dt><dd>{{ $emails['today']['sent'] }} sent @if ($emails['today']['failed']) <span class="bad">{{ $emails['today']['failed'] }} refused</span> @endif</dd>
                        <dt>Last seven days</dt><dd>{{ $emails['week']['sent'] }} sent @if ($emails['week']['failed']) <span class="bad">{{ $emails['week']['failed'] }} refused</span> @endif</dd>
                    </dl>
                    <form method="POST" action="{{ route('admin.health.email') }}" class="mt-3">
                        @csrf
                        <button class="btn btn--ghost full" type="submit">Send me a test email</button>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-head"><h2 class="card-title">Backup</h2></div>
                <div class="card-body muted">
                    @if ($backup)
                        @include('admin.partials.when', ['at' => $backup['at']])<br>{{ number_format($backup['bytes'] / 1048576, 1) }} MB · {{ $backup['kept'] }} kept
                    @else
                        None yet
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-head"><h2 class="card-title">Follower counts</h2></div>
                <table class="table">
                    @foreach ($crawler as $row)
                        <tr>
                            <td>{{ $row['platform'] }}</td>
                            <td>{{ $row['crawled'] ? $row['counted'].' of '.$row['handles'] : 'Off' }} @if ($row['failing']) <span class="bad small">{{ $row['failing'] }} failing</span> @endif</td>
                            <td class="muted small nowrap">{{ $row['last']?->diffForHumans(short: true) ?? '—' }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
            <div class="card">
                <div class="card-head"><h2 class="card-title">This server</h2></div>
                <div class="card-body">
                    <dl class="facts">
                        @foreach ($facts as $label => $value)<dt>{{ $label }}</dt><dd>{{ $value }}</dd>@endforeach
                    </dl>
                </div>
            </div>
        </div>
    </div>

@endsection
