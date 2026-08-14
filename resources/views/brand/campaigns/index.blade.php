@extends('layouts.app')

@section('title', 'Campaigns')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Campaigns</h1>

    <a href="#"
       id="wizard-open-trigger"
       class="page-title-icon shadow-xl bg-theme color-theme"
       data-menu="menu-wizard-step-1">
        <ion-icon name="add"></ion-icon>
    </a>
</div>

<div class="page-title-clear"></div>

@if($campaigns->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <img src="{{ asset('gfx/images/undraw/1.svg') }}" class="img-fluid mb-3" style="max-height:160px;">
            <h4>No campaigns yet</h4>
            <p class="color-theme opacity-60">
                Tap the + button above to create your first campaign and start attracting influencers.
            </p>
        </div>
    </div>

@else

    @foreach($campaigns as $campaign)
        <a href="{{ route('brand.campaigns.offers.index', $campaign) }}"
           class="card card-style {{ $campaign->feature_image ? '' : 'gradient-highlight' }}"
           data-card-height="150"
           @if($campaign->feature_image) style="background-image:url('{{ asset('gfx/images/pictures/' . $campaign->feature_image) }}');" @endif>

            <div class="card-center ps-3">
                <h1 class="color-white mb-n1 font-30">{{ $campaign->name }}</h1>
                @if($campaign->is_featured)
                    <p class="color-white opacity-70 mb-0">Featured</p>
                @endif
            </div>
            <div class="card-center">
                <span class="icon icon-s float-end bg-theme color-black me-3 rounded-xl">
                    <ion-icon name="arrow-forward"></ion-icon>
                </span>
            </div>

            @if($campaign->feature_image)
                <div class="card-overlay bg-black opacity-40"></div>
            @endif
        </a>
    @endforeach

@endif

@include('components.campaign-wizard')

@endsection
