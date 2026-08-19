@extends('layouts.app')

@section('title', 'Applications')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Applications</h1>
</div>

<div class="page-title-clear"></div>

{{-- Same .segmented-control filter/sort pattern as influencer/
     offers.blade.php — see BrandApplicationController::index()'s own
     docblock for why "Completed" replaces that page's "Expired" here. --}}
<div class="card card-style">
    <div class="content mb-0">

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Status</p>
        <div class="segmented-control mb-3">
            @foreach(['all' => 'All', 'pending' => 'Pending', 'confirmed' => 'Confirmed', 'completed' => 'Completed', 'rejected' => 'Rejected'] as $value => $label)
                <a href="{{ route('brand.applications.index', ['status' => $value, 'sort' => $sort]) }}"
                   class="{{ $status === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Sort By</p>
        <div class="segmented-control mb-3">
            @foreach(['newest' => 'Newest', 'oldest' => 'Oldest', 'visit' => 'Visit Date'] as $value => $label)
                <a href="{{ route('brand.applications.index', ['status' => $status, 'sort' => $value]) }}"
                   class="{{ $sort === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

    </div>
</div>

@if($applications->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <h4>No applications {{ $status === 'all' ? 'yet' : 'here' }}</h4>
            <p class="color-theme opacity-60 mb-0">
                @if($status === 'all')
                    When influencers apply to your campaigns, they'll show up here.
                @else
                    Try a different status filter.
                @endif
            </p>
        </div>
    </div>

@else

    {{-- theme-source/page-tasks-dash.html's "Assigned to You" card list —
         h6 is the influencer's name (was the project name in the
         template), h5 is the campaign they applied to (was the task
         name). The right-hand "Tasks" label/value slot becomes "Status"
         + a status-coloured icon instead of a fraction, per explicit
         request. No profile-photo upload exists anywhere in this app yet
         (deliberately deferred, same as brand logo — see CLAUDE.md), so
         every row falls back to a themed icon badge rather than a real
         photo; swap this for $application->influencerProfile->user
         ->profilePhotoUrl() or similar the day that upload pipeline
         actually gets built. --}}
    <div class="card card-style">
        @foreach($applications as $application)
            @php
                $statusMeta = match($application->display_status) {
                    'rejected' => ['icon' => 'close-outline', 'color' => 'color-red-dark'],
                    'confirmed' => ['icon' => 'checkmark-circle-outline', 'color' => 'color-yellow-dark'],
                    'completed' => ['icon' => 'checkmark-circle-outline', 'color' => 'color-green-dark'],
                    default => ['icon' => 'flash-outline', 'color' => 'color-yellow-dark'],
                };
            @endphp

            <a href="#" class="content my-3 application-row" data-application-id="{{ $application->id }}">
                <div class="d-flex">
                    <div>
                        <div class="rounded-sm me-2 gradient-highlight d-flex align-items-center justify-content-center" style="width:35px; height:35px;">
                            <ion-icon name="person" class="color-white" style="width:18px; height:18px;"></ion-icon>
                        </div>
                    </div>
                    <div class="ps-1">
                        <h6 class="font-600 font-12 opacity-50 mb-0">{{ $application->influencerProfile->user->name }}</h6>
                        <h5 class="mb-1">{{ $application->campaign->name }}</h5>
                    </div>
                    <div class="ms-auto align-self-center text-center">
                        <h6 class="font-500 font-12 opacity-50 mb-0">Status</h6>
                        <h5 class="mb-1 {{ $statusMeta['color'] }}">
                            <ion-icon name="{{ $statusMeta['icon'] }}" style="width:20px; height:20px;"></ion-icon>
                        </h5>
                    </div>
                </div>
            </a>

            @if(!$loop->last)
                <div class="divider mb-0 mt-n2"></div>
            @endif
        @endforeach
    </div>

@endif

@include('components.application-detail-sheet')

<script>
document.addEventListener('DOMContentLoaded', function () {

    document.addEventListener('click', function (event) {
        const row = event.target.closest('.application-row');

        if (!row) {
            return;
        }

        event.preventDefault();

        window.openApplicationDetail(row.dataset.applicationId);
    });

});
</script>

@endsection
