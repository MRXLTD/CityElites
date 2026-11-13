@extends('layouts.app')

@section('title', 'Dashboard')

@section('page_title', 'Dashboard')

@php
    // collaboration_type/payment/eligibility live on Offer, not Campaign
    // (see the Twenty-second-round rearchitecture in CLAUDE.md — different
    // offers within one campaign can now genuinely differ), so the caption
    // below reads $topCampaignOffer->collaboration_type, not the campaign's.
@endphp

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

    <div class="card card-style dashboard-hero-card" data-card-height="170" style="background-image:url('{{ $profile?->profileImageUrl() ?? asset('gfx/images/food/regular/7.jpg') }}');">
        <div class="card-bottom ps-3 pb-3">
            <h1 class="font-20 color-white mb-1 line-height-s">Welcome Back, {{ $profile?->business_name }}</h1>
            <h4 class="font-13 color-white mb-4 opacity-50">Here's how your campaigns are performing</h4>
            <div class="d-flex">
                <div class="pe-4">
                    <h5 class="color-white">{{ $campaignCount }}</h5>
                    <h6 class="color-white opacity-60">Campaigns</h6>
                </div>
                <div class="pe-4">
                    <h5 class="color-white">{{ $applicationsTotal }}</h5>
                    <h6 class="color-white opacity-60">Applications</h6>
                </div>
                <div class="ms-auto text-end pe-3">
                    <h5 class="color-white">{{ $totalReachLabel }}</h5>
                    <h6 class="color-white opacity-60">Total Reach</h6>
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
            <h6 class="font-14">Completed</h6>
            <h3 class="color-green-dark mb-0">{{ $completedCount }}</h3>
        </div>
        <div class="card card-style p-3">
            <h6 class="font-14">Approval Rate</h6>
            <h3 class="color-blue-dark mb-0">{{ $approvalRate !== null ? $approvalRate.'%' : '—' }}</h3>
        </div>
        <div class="card card-style p-3">
            <h6 class="font-14">Avg. Response</h6>
            <h3 class="color-brown-dark mb-0">{{ $replyTimeLabel }}</h3>
        </div>
    </div>

</div>

{{-- Main content cards — same responsive grid, same reasoning: on a
     wide screen these 4-5 cards (heights genuinely vary — Recent
     Activity/Recent Applicants can run long, Applications This Week
     never does) can sit side by side instead of always stacking
     full-width. .card-grid's own align-items:start (see app-theme.css)
     keeps a short card at its own height instead of stretching it to
     match a taller neighbor. --}}
@include('components.push-prompt-card')

<div class="card-grid mt-4">

    {{-- Applications this week --}}
    {{-- Plain flow layout (no fixed data-card-height / absolute card-center +
         card-bottom): those overlapped the icon and the number. --}}
    <div class="card card-style">
        <div class="content">
            <h5 class="font-14 opacity-50">Applications</h5>
            <div class="divider mb-3"></div>
            <div class="text-center pt-1">
            <span class="icon icon-xxl rounded-m gradient-highlight scale-box">
                <ion-icon name="people"></ion-icon>
            </span>
            </div>
            <div class="text-center pt-3 pb-1">
                <h1 class="mb-n1">{{ $applicationsThisWeek }}</h1>
                <h5 class="opacity-30">This week</h5>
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

    {{-- Recent applicants --}}
    <div class="card card-style">
        <div class="content mb-3">
            <h5 class="font-14 opacity-50">Recent Applicants</h5>
            <div class="divider mb-3"></div>

            @if($topApplicants->isEmpty())
                <p class="color-theme opacity-60 mb-0">No applications yet.</p>
            @else
                <div class="list-group list-custom-small list-menu ms-0 me-1">
                    @foreach($topApplicants as $applicant)
                        <a href="{{ url($applicant['username']) }}">
                            @if($applicant['image_url'])
                                <img src="{{ $applicant['image_url'] }}">
                            @else
                                <span class="icon icon-s bg-theme color-theme rounded-xl">
                                    <ion-icon name="person"></ion-icon>
                                </span>
                            @endif
                            <span>{{ $applicant['name'] }}</span>
                            <strong class="badge gradient-teal color-white">
                                {{ $applicant['followers_label'] }}
                            </strong>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    {{-- Top campaign --}}
    <div class="card card-style">
        <div class="content">
            <h5 class="font-14 opacity-50">Your Top Campaign</h5>
            <div class="divider mb-3"></div>

            @if($topCampaign)
                <div class="card card-style mx-0" data-card-height="200"
                     style="background-image:url('{{ $topCampaign->featureImageUrl() ?? asset('gfx/images/food/regular/1.jpg') }}');">
                    <div class="card-bottom mb-3 ms-3">
                        <h1 class="color-white mb-n2">{{ $topCampaign->name }}</h1>
                        <p class="color-white opacity-70">
                            {{ $topCampaignOffer?->collaboration_type ? ucfirst($topCampaignOffer->collaboration_type) : '—' }}
                            @if($topCampaignSlots)
                                &middot; {{ $topCampaignSlots }} {{ Str::plural('Slot', $topCampaignSlots) }}
                            @endif
                            &middot; {{ $topCampaign->applications_count }} {{ Str::plural('Applicant', $topCampaign->applications_count) }}
                        </p>
                    </div>
                    <div class="card-overlay bg-gradient"></div>
                </div>
            @else
                <p class="color-theme opacity-60 mb-0">No campaigns yet.</p>
            @endif
        </div>
    </div>

    {{-- Your location (real data) --}}
    <div class="card card-style">
        <div class="content">
            <h5 class="font-14 opacity-50">Your Location</h5>
            <div class="divider mb-3"></div>

            @if($location)
                <div class="d-flex">
                    <div class="me-3 pe-1">
                        <span class="icon icon-m mt-1 rounded-m gradient-highlight color-white">
                            <ion-icon name="location"></ion-icon>
                        </span>
                    </div>
                    <div>
                        <h5 class="mb-1">{{ $location->formatted_address }}</h5>
                        <p class="font-11 color-theme opacity-60 mb-0">
                            {{ collect([$location->city, $location->country])->filter()->implode(', ') }}
                        </p>
                    </div>
                </div>
            @else
                <p class="color-theme opacity-60 mb-0">No location set yet.</p>
            @endif
        </div>
    </div>

</div>

@endsection
