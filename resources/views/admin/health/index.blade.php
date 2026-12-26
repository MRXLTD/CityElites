@extends('admin.layouts.admin')

@section('title', 'Health')
@section('page_title', 'Health')

@section('content')

    <div class="row row-cards mb-3">
        @foreach ($checks as $check)
            <div class="col-sm-6 col-lg">
                <div class="card h-100">
                    <div class="card-body d-flex gap-3">
                        <i class="ti {{ $check['fine'] ? 'ti-circle-check text-green' : 'ti-alert-triangle text-orange' }}" style="font-size: 1.75rem;" aria-hidden="true"></i>
                        <div>
                            <div class="fw-bold">{{ $check['label'] }}</div>
                            <div class="text-secondary small">@if (isset($check['url']))<a href="{{ $check['url'] }}">{{ $check['text'] }}</a>@else{{ $check['text'] }}@endif</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row row-cards">
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h3 class="card-title">What the server does by itself</h3></div>
                <div class="table-responsive">
                    <table class="table card-table table-vcenter">
                        <thead><tr><th>Job</th><th>Last run</th><th>Took</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($jobs as $job)
                                <tr>
                                    <td>{{ $job['label'] }}@if ($job['problem'])<div class="text-red small">{{ $job['problem'] }}</div>@endif</td>
                                    <td class="text-secondary text-nowrap">@include('admin.partials.when', ['at' => $job['ran']])</td>
                                    <td class="text-secondary text-nowrap">{{ $job['seconds'] === null ? '' : ($job['seconds'] < 1 ? 'under 1 s' : $job['seconds'].' s') }}</td>
                                    <td class="text-end">
                                        @if ($job['problem'])<span class="badge bg-red-lt">Failed</span>
                                        @elseif ($job['late'])<span class="badge bg-orange-lt">Not seen since it was due</span>
                                        @elseif ($job['ran'])<span class="badge bg-green-lt">Fine</span>
                                        @else<span class="badge bg-secondary-lt">Not due yet</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <div class="col-lg-4 d-flex flex-column gap-3">
            <div class="card">
                <div class="card-header"><h3 class="card-title">Emails</h3></div>
                <div class="card-body">
                    <dl class="row mb-0">
                        <dt class="col-6">Today</dt><dd class="col-6">{{ $emails['today']['sent'] }} sent @if ($emails['today']['failed']) <span class="text-red">{{ $emails['today']['failed'] }} refused</span> @endif</dd>
                        <dt class="col-6">Last seven days</dt><dd class="col-6 mb-0">{{ $emails['week']['sent'] }} sent @if ($emails['week']['failed']) <span class="text-red">{{ $emails['week']['failed'] }} refused</span> @endif</dd>
                    </dl>
                    <form method="POST" action="{{ route('admin.health.email') }}" class="mt-3">
                        @csrf
                        <button class="btn btn-outline-secondary w-100" type="submit">Send me a test email</button>
                    </form>
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h3 class="card-title">Backup</h3></div>
                <div class="card-body text-secondary">
                    @if ($backup)
                        @include('admin.partials.when', ['at' => $backup['at']])<br>{{ number_format($backup['bytes'] / 1048576, 1) }} MB · {{ $backup['kept'] }} kept
                    @else
                        None yet
                    @endif
                </div>
            </div>
            <div class="card">
                <div class="card-header"><h3 class="card-title">Follower counts</h3></div>
                <table class="table card-table">
                    @foreach ($crawler as $row)
                        <tr>
                            <td>{{ $row['platform'] }}</td>
                            <td>{{ $row['crawled'] ? $row['counted'].' of '.$row['handles'] : 'Off' }} @if ($row['failing']) <span class="text-red small">{{ $row['failing'] }} failing</span> @endif</td>
                            <td class="text-secondary small text-nowrap">{{ $row['last']?->diffForHumans(short: true) ?? '—' }}</td>
                        </tr>
                    @endforeach
                </table>
            </div>
            <div class="card">
                <div class="card-body">
                    <dl class="row mb-0">
                        @foreach ($facts as $label => $value)<dt class="col-5">{{ $label }}</dt><dd class="col-7">{{ $value }}</dd>@endforeach
                    </dl>
                </div>
            </div>
        </div>
    </div>

@endsection
