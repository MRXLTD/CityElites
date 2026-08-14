@extends('layouts.app')

@section('title', 'Dashboard')

@section('page_title', 'Dashboard')

@php
    $profile = auth()->user()->brandProfile;
    $location = $profile?->locations->first();
    $campaignCount = $profile?->campaigns->count() ?? 0;
    $topCampaign = $profile?->campaigns->sortByDesc('created_at')->first();
    $topCampaignOffer = $topCampaign?->offers->first();
    $topCampaignSlots = $topCampaign && $topCampaign->capacity_mode === 'campaign'
        ? $topCampaign->total_slots
        : $topCampaignOffer?->slots;
    // collaboration_type/payment/eligibility all moved to Campaign itself
    // this round — an Offer is now just a bookable date-slot, it no
    // longer carries its own type. $topCampaign->collaboration_type
    // below (not $topCampaignOffer) reflects that.
@endphp

@section('content')

{{-- At a glance --}}
<div class="card card-style" data-card-height="170" style="background-image:url('{{ asset('gfx/images/food/regular/7.jpg') }}');">
    <div class="card-bottom ps-3 pb-3">
        <h1 class="font-20 color-white mb-n3">Welcome Back, {{ $profile?->business_name }}</h1>
        <h4 class="font-13 color-white mb-4 opacity-50">Here's how your campaigns are performing</h4>
        <div class="d-flex">
            <div class="pe-4">
                <h5 class="color-white">{{ $campaignCount }}</h5>
                <h6 class="color-white opacity-60">Campaigns</h6>
            </div>
            <div class="pe-4">
                <h5 class="color-white">18</h5>
                <h6 class="color-white opacity-60">Applications</h6>
            </div>
            <div class="ms-auto text-end pe-3">
                <h5 class="color-white">45.2K</h5>
                <h6 class="color-white opacity-60">Total Reach</h6>
            </div>
        </div>
    </div>
    <div class="card-overlay bg-black opacity-60"></div>
</div>

{{-- Quick stats --}}
<div class="content mb-0 mt-3">
    <div class="row mb-0">
        <div class="col-6 pe-1">
            <div class="card card-style mx-0 mb-2 p-3">
                <h6 class="font-14">Pending</h6>
                <h3 class="color-highlight mb-0">5</h3>
            </div>
        </div>
        <div class="col-6 ps-1">
            <div class="card card-style mx-0 mb-2 p-3">
                <h6 class="font-14">Completed</h6>
                <h3 class="color-green-dark mb-0">12</h3>
            </div>
        </div>
        <div class="col-6 pe-1">
            <div class="card card-style mx-0 p-3">
                <h6 class="font-14">Approval Rate</h6>
                <h3 class="color-blue-dark mb-0">78%</h3>
            </div>
        </div>
        <div class="col-6 ps-1">
            <div class="card card-style mx-0 p-3">
                <h6 class="font-14">Avg. Response</h6>
                <h3 class="color-brown-dark mb-0">3h</h3>
            </div>
        </div>
    </div>
</div>

{{-- Campaign performance + applications --}}
<div class="content mt-0 mb-0">
    <div class="row mb-0">
        <div class="col-6">
            <div class="card mx-0 card-style" data-card-height="240">
                <div class="content">
                    <h5 class="font-14 opacity-50">Performance</h5>
                    <div class="divider mb-3"></div>

                    <div class="mb-4">
                        <h5>Reach<span class="opacity-30 float-end">74%</span></h5>
                        <div class="progress" style="height:8px;">
                            <div class="progress-bar border-0" role="progressbar" style="width: 74%"></div>
                        </div>
                    </div>
                    <div class="mb-4">
                        <h5>Engagement<span class="opacity-30 float-end">61%</span></h5>
                        <div class="progress" style="height:8px;">
                            <div class="progress-bar border-0" role="progressbar" style="width: 61%"></div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <h5>Budget Used<span class="opacity-30 float-end">40%</span></h5>
                        <div class="progress" style="height:8px;">
                            <div class="progress-bar border-0" role="progressbar" style="width: 40%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6">
            <div class="card mx-0 card-style" data-card-height="240">
                <div class="content">
                    <h5 class="font-14 opacity-50">Applications</h5>
                    <div class="divider mb-3"></div>
                </div>
                <div class="card-center text-center pb-4">
                    <span class="icon icon-xxl rounded-m gradient-highlight scale-box">
                        <ion-icon name="people"></ion-icon>
                    </span>
                </div>
                <div class="card-bottom text-center">
                    <div class="content pb-1">
                        <h1 class="mb-n1">7</h1>
                        <h5 class="opacity-30">This week</h5>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Notifications --}}
<div class="card card-style">
    <div class="content">
        <h5 class="font-14 opacity-50">Notifications</h5>
        <div class="divider mb-3"></div>

        <div class="list-group list-custom-small list-menu ms-0 me-2">
            <a href="#" class="no-click">
                <ion-icon name="person-add" class="gradient-blue color-white"></ion-icon>
                <span>New application from Jane Doe</span>
                <span class="badge gradient-blue color-white">NEW</span>
            </a>
            <a href="#" class="no-click">
                <ion-icon name="chatbubbles" class="gradient-teal color-white"></ion-icon>
                <span>Message from John Smith</span>
                <span class="badge gradient-teal color-white">1</span>
            </a>
            <a href="#" class="no-click">
                <ion-icon name="calendar" class="gradient-orange color-white"></ion-icon>
                <span>Visit confirmed — tomorrow, 2 PM</span>
            </a>
        </div>
    </div>
</div>

{{-- Recent activity --}}
<div class="card card-style mt-4">
    <div class="content">
        <h5 class="font-14 opacity-50">Recent Activity</h5>
        <div class="divider mb-3"></div>

        <div class="d-flex mb-3">
            <div class="me-3 pe-1">
                <span class="icon icon-m mt-1 rounded-m gradient-green color-white">
                    <ion-icon name="person-add"></ion-icon>
                </span>
            </div>
            <div>
                <p class="font-11 mb-0">Application received</p>
                <h5 class="mb-0">Jane Doe</h5>
            </div>
        </div>
        <div class="d-flex mb-3">
            <div class="me-3 pe-1">
                <span class="icon icon-m mt-1 rounded-m gradient-blue color-white">
                    <ion-icon name="qr-code"></ion-icon>
                </span>
            </div>
            <div>
                <p class="font-11 mb-0">Collaboration completed</p>
                <h5 class="mb-0">Mia Larsen</h5>
            </div>
        </div>
        <div class="d-flex">
            <div class="me-3 pe-1">
                <span class="icon icon-m mt-1 rounded-m gradient-magenta color-white">
                    <ion-icon name="chatbubbles"></ion-icon>
                </span>
            </div>
            <div>
                <p class="font-11 mb-0">New message</p>
                <h5 class="mb-0">John Smith</h5>
            </div>
        </div>
    </div>
</div>

{{-- Top applicants --}}
<div class="card card-style mt-4">
    <div class="content">
        <h5 class="font-14 opacity-50">Top Applicants</h5>
        <div class="divider mb-3"></div>

        <div class="list-group list-custom-small list-menu ms-0 me-1">
            <a href="#" class="no-click">
                <img src="{{ asset('gfx/images/avatars/3s.png') }}">
                <span>Jane Doe</span>
                <strong class="badge gradient-teal color-white">24K</strong>
            </a>
            <a href="#" class="no-click">
                <img src="{{ asset('gfx/images/avatars/6s.png') }}">
                <span>John Smith</span>
                <strong class="badge gradient-blue color-white">58K</strong>
            </a>
            <a href="#" class="no-click">
                <img src="{{ asset('gfx/images/avatars/8s.png') }}">
                <span>Mia Larsen</span>
                <strong class="badge gradient-teal color-white">102K</strong>
            </a>
        </div>
    </div>
</div>

{{-- Featured campaign --}}
<div class="card card-style mt-4">
    <div class="content">
        <h5 class="font-14 opacity-50">Your Top Campaign</h5>
        <div class="divider mb-3"></div>

        @if($topCampaign)
            <div class="card card-style mx-0" data-card-height="200"
                 style="background-image:url('{{ $topCampaign->feature_image ? asset('gfx/images/pictures/' . $topCampaign->feature_image) : asset('gfx/images/food/regular/1.jpg') }}');">
                <div class="card-bottom mb-3 ms-3">
                    <h1 class="color-white mb-n2">{{ $topCampaign->name }}</h1>
                    <p class="color-white opacity-70">
                        {{ $topCampaign->collaboration_type ? ucfirst($topCampaign->collaboration_type) : '—' }}
                        @if($topCampaignSlots)
                            &middot; {{ $topCampaignSlots }} {{ Str::plural('Slot', $topCampaignSlots) }}
                        @endif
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
<div class="card card-style mt-4">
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

@endsection
