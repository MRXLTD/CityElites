{{-- Influencer's own "Offers" page — every application they've made
     (Application model, not Offer — this page is what the bottom-nav's
     "Offers" tab actually meant to point at all along, see CLAUDE.md's
     nav-icon history). Plain server-rendered, query-string-driven filter/
     sort (no AJAX) — see ApplicationController::index()'s own docblock
     for why that's the right call here, unlike the discovery page's
     live-fetch approach. --}}
@extends('layouts.app')

@section('title', 'Offers')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Offers</h1>
</div>

<div class="page-title-clear"></div>

<div class="card card-style">
    <div class="content mb-0">

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Status</p>
        <div class="segmented-control mb-3">
            @foreach(['all' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'expired' => 'Expired'] as $value => $label)
                <a href="{{ route('offers.index', ['status' => $value, 'sort' => $sort]) }}"
                   class="{{ $status === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Sort By</p>
        <div class="segmented-control mb-3">
            @foreach(['newest' => 'Newest', 'oldest' => 'Oldest', 'visit' => 'Visit Date'] as $value => $label)
                <a href="{{ route('offers.index', ['status' => $status, 'sort' => $value]) }}"
                   class="{{ $sort === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

    </div>
</div>

@if($applications->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <h4>No applications {{ $status === 'all' ? 'yet' : 'here' }}</h4>
            <p class="color-theme opacity-60 mb-3">
                @if($status === 'all')
                    Browse campaigns and apply to start collaborating.
                @else
                    Try a different status filter.
                @endif
            </p>
            @if($status === 'all')
                <a href="{{ route('campaigns.discover') }}" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700">
                    Discover Campaigns
                </a>
            @endif
        </div>
    </div>

@else

    <div class="card card-style">
        <div class="content mb-0">
            @foreach($applications as $application)
                <a href="#" class="d-flex mb-3 offer-row" data-application-id="{{ $application->id }}" style="text-decoration:none;">
                    <div>
                        @if($application->campaign->featureImageUrl())
                            <img src="{{ $application->campaign->featureImageUrl() }}" class="rounded-sm" width="70" style="height:70px; object-fit:cover;">
                        @else
                            <span class="icon icon-m rounded-sm gradient-highlight">
                                <ion-icon name="{{ $application->offer?->collaboration_type === 'advertisement' ? 'megaphone' : 'star' }}"></ion-icon>
                            </span>
                        @endif
                    </div>
                    <div class="w-100 ms-3 pt-1">
                        <h6 class="font-500 font-14 mb-0 text-truncate color-theme">{{ $application->campaign->name }}</h6>
                        <p class="font-11 opacity-60 mb-1">
                            {{ $application->campaign->brandProfile?->business_name }}
                            @if($application->initiated_by === 'brand')
                                <span class="badge rounded-s color-white font-10 bg-blue-dark ms-1">Invited You</span>
                            @endif
                        </p>
                        <p class="font-11 opacity-60 mb-0">
                            <ion-icon name="calendar" class="icon-inline-sm"></ion-icon> {{ $application->date_label }}
                        </p>
                    </div>
                    <div class="align-self-center ms-2 text-end">
                        <span class="badge rounded-s color-white font-10 {{ $application->badge_class }}">{{ $application->status_label }}</span>
                    </div>
                </a>

                @if(!$loop->last)
                    <div class="divider mb-3"></div>
                @endif
            @endforeach
        </div>
    </div>

@endif

@include('components.offer-detail-sheet')

<script>
document.addEventListener('DOMContentLoaded', function () {

    document.querySelectorAll('.offer-row').forEach(function (row) {
        row.addEventListener('click', function (event) {
            event.preventDefault();

            if (window.openOfferDetail) {
                window.openOfferDetail(row.dataset.applicationId);
            }
        });
    });

});
</script>

@endsection
