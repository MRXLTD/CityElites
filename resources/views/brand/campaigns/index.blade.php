@extends('layouts.app')

@section('title', 'Campaigns')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Campaigns</h1>

    <a href="#"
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

    <div class="content mb-0">
        <div class="row text-center mb-0">
            @foreach($campaigns as $campaign)
                @php
                    $offer = $campaign->offers->first();
                    $slots = $campaign->capacity_mode === 'campaign'
                        ? $campaign->total_slots
                        : $offer?->slots;
                @endphp

                <div class="col-6 mb-4">
                    @if($campaign->feature_image)
                        <img src="{{ asset('gfx/images/pictures/' . $campaign->feature_image) }}"
                             class="rounded-sm shadow-xl img-fluid">
                    @else
                        <div class="rounded-sm shadow-xl gradient-highlight"
                             style="height:120px;"></div>
                    @endif

                    <div class="mt-2">
                        <h5 class="mt-1 mb-0">{{ $campaign->name }}</h5>

                        @if($campaign->is_featured)
                            <span class="color-yellow-dark font-10">Featured</span>
                        @endif

                        <p class="font-11 opacity-60 mb-0">
                            {{ $offer ? ucfirst($offer->collaboration_type) : '—' }}
                            @if($slots)
                                &middot; {{ $slots }} {{ Str::plural('Slot', $slots) }}
                            @endif
                        </p>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

@endif

@include('components.campaign-wizard')

@endsection
