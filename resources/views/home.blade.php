@extends('layouts.app')

@section('title', 'Influencer')

@section('page_title', 'Welcome')

@section('content')

<div class="card card-style">
    <div class="content">

        <h1 class="font-28">
            Welcome to Influencer
        </h1>

        <p class="color-theme opacity-60">
            The platform connecting influencers with brands and opportunities.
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

@if (auth()->check() && !auth()->user()->email_verified_at && session('verification_pending'))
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