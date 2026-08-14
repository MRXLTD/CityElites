@extends('layouts.app')

@section('title', 'Dashboard')

@section('page_title', 'Dashboard')

@php
    $profile = auth()->user()->influencerProfile;
    $displayName = $profile?->known_as ?: explode(' ', trim(auth()->user()->name))[0];
    $cities = $profile?->locations->pluck('location')->filter();
    $niches = $profile?->niches->pluck('contentNiche')->filter();
    $socials = $profile?->socials ?? collect();
@endphp

@section('content')

{{-- At a glance --}}
<div class="card card-style" data-card-height="170" style="background-image:url('{{ asset('gfx/images/pictures/11.jpg') }}');">
    <div class="card-bottom ps-3 pb-3">
        <h1 class="font-20 color-white mb-n3">Welcome Back, {{ $displayName }}</h1>
        <h4 class="font-13 color-white mb-4 opacity-50">Here's what's happening with your profile</h4>
        <div class="d-flex">
            <div class="pe-4">
                <h5 class="color-white">3</h5>
                <h6 class="color-white opacity-60">Applications</h6>
            </div>
            <div class="pe-4">
                <h5 class="color-white">128</h5>
                <h6 class="color-white opacity-60">Profile Views</h6>
            </div>
            <div class="ms-auto text-end pe-3">
                <h5 class="color-white">&euro;245</h5>
                <h6 class="color-white opacity-60">Total Earned</h6>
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
                <h3 class="color-highlight mb-0">2</h3>
            </div>
        </div>
        <div class="col-6 ps-1">
            <div class="card card-style mx-0 mb-2 p-3">
                <h6 class="font-14">Completed Visits</h6>
                <h3 class="color-green-dark mb-0">5</h3>
            </div>
        </div>
        <div class="col-6 pe-1">
            <div class="card card-style mx-0 p-3">
                <h6 class="font-14">Response Rate</h6>
                <h3 class="color-blue-dark mb-0">92%</h3>
            </div>
        </div>
        <div class="col-6 ps-1">
            <div class="card card-style mx-0 p-3">
                <h6 class="font-14">Profile Score</h6>
                <h3 class="color-brown-dark mb-0">8.4</h3>
            </div>
        </div>
    </div>
</div>

{{-- Reach + new offers --}}
<div class="content mt-0 mb-0">
    <div class="row mb-0">
        <div class="col-6">
            <div class="card mx-0 card-style" data-card-height="240">
                <div class="content">
                    <h5 class="font-14 opacity-50">Your Reach</h5>
                    <div class="divider mb-3"></div>

                    <div class="mb-4">
                        <h5>Engagement<span class="opacity-30 float-end">68%</span></h5>
                        <div class="progress" style="height:8px;">
                            <div class="progress-bar border-0" role="progressbar" style="width: 68%"></div>
                        </div>
                    </div>
                    <div class="mb-4">
                        <h5>Response<span class="opacity-30 float-end">92%</span></h5>
                        <div class="progress" style="height:8px;">
                            <div class="progress-bar border-0" role="progressbar" style="width: 92%"></div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <h5>Profile<span class="opacity-30 float-end">100%</span></h5>
                        <div class="progress" style="height:8px;">
                            <div class="progress-bar border-0" role="progressbar" style="width: 100%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6">
            <div class="card mx-0 card-style" data-card-height="240">
                <div class="content">
                    <h5 class="font-14 opacity-50">New Offers</h5>
                    <div class="divider mb-3"></div>
                </div>
                <div class="card-center text-center pb-4">
                    <span class="icon icon-xxl rounded-m gradient-highlight scale-box">
                        <ion-icon name="paper-plane"></ion-icon>
                    </span>
                </div>
                <div class="card-bottom text-center">
                    <div class="content pb-1">
                        <h1 class="mb-n1">12</h1>
                        <h5 class="opacity-30">This week, near you</h5>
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
                <ion-icon name="paper-plane" class="gradient-blue color-white"></ion-icon>
                <span>New offer from Bloom Coffee House</span>
                <span class="badge gradient-blue color-white">NEW</span>
            </a>
            <a href="#" class="no-click">
                <ion-icon name="chatbubbles" class="gradient-teal color-white"></ion-icon>
                <span>Message from Ocean Bay Resort</span>
                <span class="badge gradient-teal color-white">2</span>
            </a>
            <a href="#" class="no-click">
                <ion-icon name="calendar" class="gradient-orange color-white"></ion-icon>
                <span>Visit reminder — tomorrow, 2 PM</span>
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
                    <ion-icon name="checkmark-circle"></ion-icon>
                </span>
            </div>
            <div>
                <p class="font-11 mb-0">Application accepted</p>
                <h5 class="mb-0">Ocean Bay Resort</h5>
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
                <h5 class="mb-0">Bloom Coffee House</h5>
            </div>
        </div>
        <div class="d-flex">
            <div class="me-3 pe-1">
                <span class="icon icon-m mt-1 rounded-m gradient-magenta color-white">
                    <ion-icon name="chatbubbles"></ion-icon>
                </span>
            </div>
            <div>
                <p class="font-11 mb-0">Chat started</p>
                <h5 class="mb-0">Harbor Grill</h5>
            </div>
        </div>
    </div>
</div>

{{-- Recommended offers --}}
<div class="card card-style mt-4">
    <div class="content">
        <h5 class="font-14 opacity-50">Recommended For You</h5>
        <div class="divider mb-3"></div>

        <div class="list-group list-custom-small list-menu ms-0 me-1">
            <a href="#" class="no-click">
                <img src="{{ asset('gfx/images/food/small/3s.jpg') }}">
                <span>Bloom Coffee House</span>
                <strong class="badge gradient-teal color-white">Review</strong>
            </a>
            <a href="#" class="no-click">
                <img src="{{ asset('gfx/images/food/small/9s.jpg') }}">
                <span>Harbor Grill</span>
                <strong class="badge gradient-blue color-white">Ad</strong>
            </a>
            <a href="#" class="no-click">
                <img src="{{ asset('gfx/images/food/small/7s.jpg') }}">
                <span>Sunset Rooftop Bar</span>
                <strong class="badge gradient-teal color-white">Review</strong>
            </a>
        </div>
    </div>
</div>

{{-- Featured offer --}}
<div class="card card-style mt-4">
    <div class="content">
        <h5 class="font-14 opacity-50">Featured Collaboration</h5>
        <div class="divider mb-3"></div>

        <div class="card card-style mx-0" data-card-height="200" style="background-image:url('{{ asset('gfx/images/food/regular/3.jpg') }}');">
            <div class="card-bottom mb-3 ms-3">
                <h1 class="color-white mb-n2">Bloom Coffee House</h1>
                <p class="color-white opacity-70">Review Collaboration &middot; Comped + Cash</p>
            </div>
            <div class="card-overlay bg-gradient"></div>
        </div>
    </div>
</div>

{{-- Your profile (real data) --}}
<div class="card card-style mt-4">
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

@endsection
