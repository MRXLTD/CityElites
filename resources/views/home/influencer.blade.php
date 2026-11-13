@extends('layouts.app')

@section('title', 'Dashboard')

@section('page_title', 'Dashboard')

@section('content')

{{-- At a glance + quick stats — a 2-column split at the desktop
     breakpoint (2026-08-20, .dashboard-hero-row, see app-theme.css's own
     comment): the hero photo on the left, the 4 stat tiles stacked in a
     single column on the right, instead of the hero full-width followed
     by the stats in their own row below it. Below that breakpoint both
     new classes are inert — today's stacked mobile/tablet layout
     (hero, then .card-grid's own 1/2-column stat responsiveness) is
     unchanged. --}}
<div class="dashboard-hero-row">

    <div class="card card-style dashboard-hero-card" data-card-height="170" style="background-image:url('{{ $profileImageUrl ?? asset('gfx/images/pictures/11.jpg') }}');">
        <div class="card-bottom ps-3 pb-3">
            <h1 class="font-20 color-white mb-1 line-height-s">Welcome Back, {{ $displayName }}</h1>
            <h4 class="font-13 color-white mb-4 opacity-50">Here's what's happening with your profile</h4>
            <div class="d-flex">
                <div class="pe-4">
                    <h5 class="color-white">{{ $applicationsTotal }}</h5>
                    <h6 class="color-white opacity-60">Applications</h6>
                </div>
                <div class="pe-4">
                    <h5 class="color-white">{{ $completedVisits }}</h5>
                    <h6 class="color-white opacity-60">Completed Visits</h6>
                </div>
                <div class="ms-auto text-end pe-3">
                    <h5 class="color-white">{{ $collaborationScore !== null ? $collaborationScore.'%' : '—' }}</h5>
                    <h6 class="color-white opacity-60">Collab. Score</h6>
                </div>
            </div>
        </div>
        <div class="card-overlay bg-black opacity-60"></div>
    </div>

    {{-- Quick stats — same .card-grid class/breakpoints as Discover/
         Campaigns/Offers/Applications (see app-theme.css's own comment)
         below the desktop breakpoint, so all 4 tiles can sit in one
         line on a tablet-width screen instead of always stacking
         2-per-row; forced to a single stacked column at the desktop
         breakpoint itself (.dashboard-hero-stats override) since that's
         when it moves beside the hero photo instead. --}}
    <div class="card-grid dashboard-hero-stats mt-3">
        <div class="card card-style p-3">
            <h6 class="font-14">Pending</h6>
            <h3 class="color-highlight mb-0">{{ $pendingCount }}</h3>
        </div>
        <div class="card card-style p-3">
            <h6 class="font-14">Upcoming Visits</h6>
            <h3 class="color-green-dark mb-0">{{ $upcomingCount }}</h3>
        </div>
        <div class="card card-style p-3">
            <h6 class="font-14">Avg. Reply Time</h6>
            <h3 class="color-blue-dark mb-0">{{ $replyTimeLabel }}</h3>
        </div>
        <div class="card card-style p-3">
            <h6 class="font-14">Offers For You</h6>
            <h3 class="color-brown-dark mb-0">{{ $eligibleOffersNow }}</h3>
        </div>
    </div>

</div>

{{-- Main content cards — same responsive grid, same reasoning: on a
     wide screen these 3-4 cards (heights genuinely vary — Recent
     Activity can run long, New This Week never does) can sit side by
     side instead of always stacking full-width. .card-grid's own
     align-items:start (see app-theme.css) keeps a short card at its own
     height instead of stretching it to match a taller neighbor. --}}
@include('components.push-prompt-card')

<div class="card-grid mt-4">

    {{-- New this week --}}
    {{-- Plain flow layout (no fixed data-card-height / absolute card-center +
         card-bottom): those overlapped the icon and the number. --}}
    <div class="card card-style">
        <div class="content">
            <h5 class="font-14 opacity-50">New For You This Week</h5>
            <div class="divider mb-3"></div>
            <div class="text-center pt-1">
            <span class="icon icon-xxl rounded-m gradient-highlight scale-box">
                <ion-icon name="paper-plane"></ion-icon>
            </span>
            </div>
            <div class="text-center pt-3 pb-1">
                <h1 class="mb-n1">{{ $newThisWeek }}</h1>
                <h5 class="opacity-30">{{ $newThisWeek === 1 ? 'New offer, eligible for you' : 'New offers, eligible for you' }}</h5>
            </div>
        </div>
    </div>

    {{-- Recent activity --}}
    @if($recentActivity->isNotEmpty())
    <div class="card card-style">
        <div class="content mb-3">
            <h5 class="font-14 opacity-50">Recent Activity</h5>
            <div class="divider mb-3"></div>

            @foreach($recentActivity as $event)
                <div class="d-flex {{ $loop->last ? '' : 'mb-3' }}">
                    <div class="me-3 pe-1">
                        <span class="icon icon-m mt-1 rounded-m {{ $event->eventGradientClass() ?? 'gradient-blue' }} color-white">
                            <ion-icon name="{{ $event->eventIcon() ?? 'information-circle' }}"></ion-icon>
                        </span>
                    </div>
                    <div>
                        <p class="font-11 mb-0">{{ $event->eventTitleFor($event->conversation, auth()->id()) }}</p>
                        @if($event->event_subtitle)
                            <h5 class="mb-0">{{ $event->event_subtitle }}</h5>
                        @endif
                        <p class="font-10 opacity-50 mb-0">{{ $event->created_at->diffForHumans() }}</p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Recommended for you --}}
    <div class="card card-style">
        <div class="content mb-3">
            <h5 class="font-14 opacity-50">Recommended For You</h5>
            <div class="divider mb-3"></div>

            @if($recommendedCampaigns->isEmpty())
                <p class="color-theme opacity-60 mb-0">No eligible campaigns right now — check back soon or adjust your profile in Account Settings.</p>
            @else
                <div class="list-group list-custom-small list-menu ms-0 me-1">
                    @foreach($recommendedCampaigns as $campaign)
                        @php
                            $offer = $campaign->offers->first();
                            $imageUrl = $campaign->featureImageUrl();
                        @endphp
                        <a href="#" class="dashboard-recommended-campaign" data-campaign-id="{{ $campaign->id }}">
                            @if($imageUrl)
                                <img src="{{ $imageUrl }}">
                            @else
                                <span class="icon icon-s bg-theme color-theme rounded-xl">
                                    <ion-icon name="megaphone"></ion-icon>
                                </span>
                            @endif
                            <span>{{ $campaign->name }}</span>
                            @if($offer)
                                <strong class="badge {{ $offer->collaboration_type === 'advertisement' ? 'gradient-blue' : 'gradient-teal' }} color-white">
                                    {{ ucfirst($offer->collaboration_type) }}
                                </strong>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Your profile (real data) --}}
    <div class="card card-style">
        <div class="content">
            <h5 class="font-14 opacity-50">Your Profile</h5>
            <div class="divider mb-3"></div>

            @if($cities && $cities->isNotEmpty())
                <p class="font-11 color-theme opacity-60 mb-2">Based in</p>
                <div class="mb-3">
                    @foreach($cities as $city)
                        <span class="badge rounded-s bg-theme color-theme font-11 me-1 mb-1 py-2 px-3">
                            <ion-icon name="location" class="color-highlight font-11"></ion-icon>
                            {{ $city->name }}
                        </span>
                    @endforeach
                </div>
            @endif

            @if($socials->isNotEmpty())
                <p class="font-11 color-theme opacity-60 mb-2">Platforms</p>
                <div class="mb-3">
                    @foreach($socials as $social)
                        <span class="badge rounded-s bg-theme color-theme font-11 me-1 mb-1 py-2 px-3">
                            {{ ucfirst($social->platform) }}
                        </span>
                    @endforeach
                </div>
            @endif

            @if($niches && $niches->isNotEmpty())
                <p class="font-11 color-theme opacity-60 mb-2">Content Niches</p>
                <div>
                    @foreach($niches as $niche)
                        <span class="badge rounded-s bg-theme color-theme font-11 me-1 mb-1 py-2 px-3">
                            {{ $niche->name }}
                        </span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

</div>

@include('components.campaign-detail-sheet')

<script>
document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.dashboard-recommended-campaign').forEach(function (el) {
        el.addEventListener('click', function (event) {
            event.preventDefault();

            if (window.openCampaignDetail) {
                window.openCampaignDetail(Number(this.dataset.campaignId));
            }
        });
    });

});
</script>

@endsection
