@extends('layouts.app')

@section('title', $influencerProfile->user->name)

@section('content')

@php
    $scoreColor = match(true) {
        $scorePercent === null => 'color-theme opacity-60',
        $scorePercent >= 70 => 'color-green-dark',
        $scorePercent >= 40 => 'color-yellow-dark',
        default => 'color-red-dark',
    };
@endphp

<div class="page-title page-title-fixed">
    <h1>Profile</h1>
</div>

<div class="page-title-clear"></div>

{{-- theme-source/page-profile-1.html's hero card — no profile-photo
     upload exists anywhere in this app yet (same deferred-upload gap
     documented throughout this feature), so the hero falls back to a
     themed gradient rather than the template's own photo background. --}}
<div class="card card-style gradient-highlight" data-card-height="380">
    <div class="card-top"></div>
    <div class="card-bottom ms-3 me-3">
        <h1 class="font-40 line-height-xl color-white">{{ $influencerProfile->user->name }}</h1>

        @if($cities->isNotEmpty())
            <p class="color-white opacity-60">
                <ion-icon name="location" class="icon-inline-sm"></ion-icon> {{ $cities->join(', ') }}
            </p>
        @endif

        <p class="color-white opacity-80 font-15">
            {{ $influencerProfile->bio ?: 'This influencer hasn’t added a bio yet.' }}
        </p>
    </div>
    <div class="card-overlay bg-gradient"></div>
</div>

<div class="card card-style">
    <div class="content mb-0">

        {{-- "Followers"/"Following"/"Posts" repurposed per explicit
             request: completed campaigns (across every brand, not just
             this one), a collaboration score derived from brands'
             recommend/don't-recommend calls on completed applications
             (green/yellow/red by threshold, "—" when nobody has
             weighed in yet), and average reply time
             (InfluencerProfile::averageReplyTimeLabel(), "12h/2d/1w/1m/1y"
             format). --}}
        <div class="row mb-0 text-center">
            <div class="col-4">
                <h1 class="mb-n1">{{ $completedCount }}</h1>
                <p class="font-10 mb-0 pb-0">Completed</p>
            </div>
            <div class="col-4">
                <h1 class="mb-n1 {{ $scoreColor }}">{{ $scorePercent !== null ? $scorePercent . '%' : '—' }}</h1>
                <p class="font-10 mb-0 pb-0">Collab. Score</p>
            </div>
            <div class="col-4">
                <h1 class="mb-n1">{{ $replyTimeLabel }}</h1>
                <p class="font-10 mb-0 pb-0">Avg Reply</p>
            </div>
        </div>

        <div class="divider mb-4 mt-3"></div>

        @if($canOfferOrMessage)
            <div class="row mb-0 pb-4">
                <div class="col-6">
                    <a href="#" id="influencer-offer-btn" class="btn btn-m btn-full rounded-s bg-highlight font-13 font-600">Offer</a>
                </div>
                <div class="col-6">
                    <form action="{{ route('brand.influencers.message', $influencerProfile) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn btn-m btn-full rounded-s border-highlight color-highlight font-13 font-600">Message</button>
                    </form>
                </div>
            </div>

            <div class="divider mb-4"></div>
        @endif

        <p class="color-highlight font-600 mb-n1 font-12">by {{ $influencerProfile->user->name }}</p>
        <h4>Completed Campaigns</h4>

        @if($completedApplications->isEmpty())

            <p class="color-theme opacity-60 mb-0">No completed campaigns yet.</p>

        @else

            <div class="row text-center row-cols-3 mb-n1">
                @foreach($completedApplications as $application)
                    @php $imageUrl = $application->campaign?->featureImageUrl(); @endphp

                    <div class="col mb-4">
                        @if($imageUrl)
                            <img src="{{ $imageUrl }}" class="img-fluid rounded-xs" alt="{{ $application->campaign->name }}" style="aspect-ratio:1/1; object-fit:cover; width:100%;">
                        @else
                            <div class="gradient-highlight rounded-xs d-flex align-items-center justify-content-center" style="aspect-ratio:1/1;">
                                <ion-icon name="megaphone" class="color-white" style="width:22px; height:22px;"></ion-icon>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($completedApplications->lastPage() > 1)
                <nav aria-label="Completed campaigns pagination">
                    <ul class="pagination justify-content-center">
                        <li class="page-item {{ $completedApplications->onFirstPage() ? 'disabled' : '' }}">
                            <a class="page-link rounded-xs bg-highlight color-white border-0" href="{{ $completedApplications->previousPageUrl() ?? '#' }}">
                                <ion-icon name="chevron-back" style="width:14px; height:14px;"></ion-icon>
                            </a>
                        </li>
                        @for($page = 1; $page <= $completedApplications->lastPage(); $page++)
                            <li class="page-item">
                                <a class="page-link rounded-xs {{ $page === $completedApplications->currentPage() ? 'bg-theme color-theme' : 'bg-highlight color-white' }} border-0" href="{{ $completedApplications->url($page) }}">{{ $page }}</a>
                            </li>
                        @endfor
                        <li class="page-item {{ $completedApplications->hasMorePages() ? '' : 'disabled' }}">
                            <a class="page-link rounded-xs bg-highlight color-white border-0" href="{{ $completedApplications->nextPageUrl() ?? '#' }}">
                                <ion-icon name="chevron-forward" style="width:14px; height:14px;"></ion-icon>
                            </a>
                        </li>
                    </ul>
                </nav>
            @endif

        @endif

    </div>
</div>

@if($canOfferOrMessage)
    @include('components.offer-invite-sheet', ['influencerProfile' => $influencerProfile])

    <script>
    document.addEventListener('DOMContentLoaded', function () {

        const offerBtn = document.getElementById('influencer-offer-btn');

        if (!offerBtn) {
            return;
        }

        offerBtn.addEventListener('click', function (event) {
            event.preventDefault();
            window.openOfferInviteSheet({{ $influencerProfile->id }});
        });

    });
    </script>
@endif

@endsection
