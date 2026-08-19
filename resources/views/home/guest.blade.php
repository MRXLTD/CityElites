@extends('layouts.app')

@section('title', 'Influencer')

@section('page_title', 'Welcome')

@section('content')

{{-- Hero --}}
<div class="card card-style" data-card-height="260" style="background-image:url('{{ asset('gfx/images/travel/1l.jpg') }}');">
    <div class="card-bottom pb-3 ps-3 ms-2">
        <h1 class="color-white font-28 line-height-xl">Where Brands <br>Meet Influencers</h1>
        <h4 class="color-white opacity-70 font-14">
            Comped stays, real reviews — premium hospitality &amp; lifestyle collaborations.
        </h4>
    </div>
    <div class="card-overlay bg-gradient"></div>
</div>

{{-- Sign up / log in CTA --}}
<div class="card card-style">
    <div class="content">

        <h1 class="font-24">
            Get Started
        </h1>

        <p class="color-theme opacity-60">
            Join as an influencer to apply for collaborations, or as a brand to post offers and find creators.
        </p>

        <div class="row mb-0">

            <div class="col-6">
                <a href="#"
                   data-menu="menu-signup"
                   class="btn btn-full btn-m rounded-s text-uppercase font-700 bg-highlight">
                    Get Started
                </a>
            </div>

            <div class="col-6">
                <a href="#"
                   data-menu="menu-signin"
                   class="btn btn-full btn-m rounded-s text-uppercase font-700 border-highlight color-highlight">
                    Log In
                </a>
            </div>

        </div>

    </div>
</div>

{{-- For Influencers --}}
<div class="card card-style" data-card-height="200" style="background-image:url('{{ asset('gfx/images/travel/9l.jpg') }}');">
    <div class="card-bottom pb-3 ps-3 ms-2">
        <h1 class="color-white font-24">For Influencers</h1>
        <h4 class="color-white opacity-80 font-13">
            Apply to offers, create content your way, get paid in comped experiences or cash.
        </h4>
    </div>
    <div class="card-overlay bg-black opacity-40"></div>
</div>

{{-- For Brands --}}
<div class="card card-style" data-card-height="200" style="background-image:url('{{ asset('gfx/images/travel/8l.jpg') }}');">
    <div class="card-bottom pb-3 ps-3 ms-2">
        <h1 class="color-white font-24">For Brands</h1>
        <h4 class="color-white opacity-80 font-13">
            Post offers, meet verified creators, and track every collaboration through to completion.
        </h4>
    </div>
    <div class="card-overlay bg-black opacity-40"></div>
</div>

{{-- How it works --}}
<div class="card card-style">
    <div class="content">
        <h5 class="font-14 opacity-50">How It Works</h5>

        <div class="divider mb-3"></div>

        <div class="list-group list-custom-small list-menu ms-0 me-2">
            <a href="#" class="no-click">
                <ion-icon name="paper-plane" class="gradient-blue color-white"></ion-icon>
                <span>Apply to an offer</span>
            </a>

            <a href="#" class="no-click">
                <ion-icon name="chatbubbles" class="gradient-teal color-white"></ion-icon>
                <span>Chat &amp; agree a visit date</span>
            </a>

            <a href="#" class="no-click">
                <ion-icon name="calendar" class="gradient-orange color-white"></ion-icon>
                <span>Visit and create your content</span>
            </a>

            <a href="#" class="no-click">
                <ion-icon name="qr-code" class="gradient-green color-white"></ion-icon>
                <span>Scan on-site to complete</span>
            </a>
        </div>
    </div>
</div>

{{-- Positioning --}}
<div class="card card-style">
    <div class="content">
        <div class="d-flex">
            <div class="me-3 pe-1">
                <span class="icon icon-m mt-1 rounded-m gradient-highlight color-white">
                    <ion-icon name="star"></ion-icon>
                </span>
            </div>
            <div>
                <h5 class="mb-1">Premium, selective collaborations</h5>
                <p class="font-13 color-theme opacity-60 mb-0">
                    We match verified brands with the right influencers — not a mass discount app. Every
                    collaboration is agreed and completed with care.
                </p>
            </div>
        </div>
    </div>
</div>

{{-- See layouts/app.blade.php's own copy of this same check for why
     account_status, not email_verified_at, is the right gate here. --}}
@if (auth()->check() && auth()->user()->account_status < 1 && session('verification_pending'))
    @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                setTimeout(function () {
                    const menu = document.getElementById('menu-otp');
                    const hider = document.querySelector('.menu-hider');

                    if (!menu || !hider) {
                        console.error('OTP menu could not be found.');
                        return;
                    }

                    document.querySelectorAll('.menu-active').forEach(function (element) {
                        element.classList.remove('menu-active');
                    });

                    menu.classList.add('menu-active');
                    hider.classList.add('menu-active');
                }, 500);
            });
        </script>
    @endpush
@endif

@endsection
