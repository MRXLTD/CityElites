{{-- Influencer's own "Offers" page — every application they've made
     (Application model, not Offer — this page is what the bottom-nav's
     "Offers" tab actually meant to point at all along, see CLAUDE.md's
     nav-icon history). Server-rendered on first load (still a plain
     query-string GET, so a direct link/bookmark/back-button works and
     reflects a specific status+sort), but the Status/Sort controls
     themselves fetch and swap only the #offers-results fragment below —
     changing a filter used to be a full Turbo navigation, which faded
     the ENTIRE page including these static controls even though only
     the list beneath them actually changes; reported live as looking
     like the whole page was reloading for a plain filter tap. --}}
@extends('layouts.app')

@section('title', 'Offers')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Offers</h1>
</div>

<div class="page-title-clear"></div>

@if($similarOffers->isNotEmpty())
    {{-- Re-engagement — only rendered at all when the influencer actually
         has a recent decline/expiry (see ApplicationController::
         similarOffersFor()'s own docblock for why), so this doesn't
         become permanent noise on an otherwise-normal visit to this page. --}}
    <div class="card card-style" id="similar-offers-card">
        <div class="content mb-3">
            <p class="font-11 text-uppercase font-600 opacity-60 mb-2">You Might Also Like</p>
            @foreach($similarOffers as $campaign)
                <a href="#" class="d-flex mb-3 similar-offer-row" data-campaign-id="{{ $campaign->id }}" style="text-decoration:none;">
                    <div>
                        @if($campaign->featureImageUrl())
                            <img src="{{ $campaign->featureImageUrl() }}" class="rounded-sm" width="70" style="height:70px; object-fit:cover;">
                        @else
                            <span class="icon icon-m rounded-sm gradient-highlight">
                                <ion-icon name="gift"></ion-icon>
                            </span>
                        @endif
                    </div>
                    <div class="w-100 ms-3 pt-1">
                        <h6 class="font-500 font-14 mb-0 text-truncate color-theme">{{ $campaign->name }}</h6>
                        <p class="font-11 opacity-60 mb-0">{{ $campaign->brandProfile?->business_name }}</p>
                    </div>
                    <div class="align-self-center ms-2">
                        <ion-icon name="chevron-forward" class="opacity-40"></ion-icon>
                    </div>
                </a>

                @if(!$loop->last)
                    <div class="divider mb-3"></div>
                @endif
            @endforeach
        </div>
    </div>
@endif

<div class="card card-style">
    <div class="content mb-3">

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Status</p>
        <div class="segmented-control mb-3" id="offers-status-control">
            @foreach(['all' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'proposed' => 'Proposed', 'scheduled' => 'Scheduled', 'completed' => 'Completed', 'no_show' => 'No-Show', 'rejected' => 'Rejected', 'expired' => 'Expired'] as $value => $label)
                <a href="{{ route('offers.index', ['status' => $value, 'sort' => $sort]) }}"
                   data-status="{{ $value }}"
                   class="{{ $status === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Sort By</p>
        <div class="segmented-control mb-3" id="offers-sort-control">
            @foreach(['newest' => 'Newest', 'oldest' => 'Oldest', 'visit' => 'Visit Date'] as $value => $label)
                <a href="{{ route('offers.index', ['status' => $status, 'sort' => $value]) }}"
                   data-sort="{{ $value }}"
                   class="{{ $sort === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

    </div>
</div>

@if($upcomingVisits->isNotEmpty())
    <div class="card card-style" id="upcoming-visits-card">
        <div class="content mb-3">
            <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Upcoming Visits</p>
            @foreach($upcomingVisits as $visit)
                <a href="#" class="d-flex mb-3 upcoming-visit-row" data-visit-id="{{ $visit->id }}" style="text-decoration:none;">
                    <div>
                        @if($visit->application->campaign->featureImageUrl())
                            <img src="{{ $visit->application->campaign->featureImageUrl() }}" class="rounded-sm" width="70" style="height:70px; object-fit:cover;">
                        @else
                            <span class="icon icon-m rounded-sm gradient-highlight">
                                <ion-icon name="calendar"></ion-icon>
                            </span>
                        @endif
                    </div>
                    <div class="w-100 ms-3 pt-1">
                        <h6 class="font-500 font-14 mb-0 text-truncate color-theme">{{ $visit->application->campaign->name }}</h6>
                        <p class="font-11 opacity-60 mb-1">{{ $visit->application->campaign->brandProfile?->business_name }}</p>
                        <p class="font-11 opacity-60 mb-0">
                            <ion-icon name="calendar" class="icon-inline-sm"></ion-icon> {{ $visit->scheduled_date->format('M j, Y') }}
                        </p>
                    </div>
                    <div class="align-self-center ms-2 text-end">
                        @if($visit->isVisitDateReached())
                            <span class="badge rounded-s color-white font-10 bg-highlight">Complete Offer</span>
                        @else
                            <span class="badge rounded-s color-white font-10 bg-teal-dark">Scheduled</span>
                        @endif
                    </div>
                </a>

                @if(!$loop->last)
                    <div class="divider mb-3"></div>
                @endif
            @endforeach
        </div>
    </div>
@endif

<div id="offers-results">
    @include('influencer.offers-list', ['applications' => $applications, 'status' => $status])
</div>

@include('components.offer-detail-sheet')
@include('components.visit-schedule-sheet')
@include('components.visit-complete-sheet')
@include('components.visit-content-sheet')
@include('components.visit-rate-sheet')
@if($similarOffers->isNotEmpty())
    @include('components.campaign-detail-sheet')
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {

    const statusControl = document.getElementById('offers-status-control');
    const sortControl = document.getElementById('offers-sort-control');
    const resultsEl = document.getElementById('offers-results');

    // See CLAUDE.md's Turbo Drive gotchas — this page-specific script's
    // own DOMContentLoaded registration can be re-invoked by app-turbo.js's
    // redispatch after navigating to a DIFFERENT page ({once:true}'s
    // call-stack-based self-removal can misfire); bail out entirely
    // rather than assume these elements exist, same convention as every
    // other page-specific script here.
    if (!statusControl || !sortControl || !resultsEl) {
        return;
    }

    let currentStatus = '{{ $status }}';
    let currentSort = '{{ $sort }}';
    let requestId = 0;

    function wireOfferRows() {
        resultsEl.querySelectorAll('.offer-row').forEach(function (row) {
            row.addEventListener('click', function (event) {
                event.preventDefault();

                if (window.openOfferDetail) {
                    window.openOfferDetail(row.dataset.applicationId);
                }
            });
        });
    }

    wireOfferRows();

    document.querySelectorAll('.upcoming-visit-row').forEach(function (row) {
        row.addEventListener('click', function (event) {
            event.preventDefault();

            if (typeof window.openVisitSheetForId === 'function') {
                window.openVisitSheetForId(row.dataset.visitId);
            }
        });
    });

    document.querySelectorAll('.similar-offer-row').forEach(function (row) {
        row.addEventListener('click', function (event) {
            event.preventDefault();

            if (typeof window.openCampaignDetail === 'function') {
                window.openCampaignDetail(row.dataset.campaignId);
            }
        });
    });

    function setActive(control, dataAttr, value) {
        control.querySelectorAll('a').forEach(function (link) {
            link.classList.toggle('active', link.dataset[dataAttr] === value);
        });
    }

    function fetchResults() {

        const thisRequest = ++requestId;

        fetch('{{ route('offers.index') }}?status=' + currentStatus + '&sort=' + currentSort, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then(function (response) {
                return response.text();
            })
            .then(function (html) {

                if (thisRequest !== requestId) {
                    return;
                }

                resultsEl.innerHTML = html;
                wireOfferRows();
            })
            .catch(function () {
                AppToast.error('Could not load offers. Please try again.');
            });
    }

    statusControl.addEventListener('click', function (event) {
        const link = event.target.closest('a[data-status]');

        if (!link) {
            return;
        }

        event.preventDefault();

        if (link.dataset.status === currentStatus) {
            return;
        }

        currentStatus = link.dataset.status;
        setActive(statusControl, 'status', currentStatus);
        fetchResults();
    });

    sortControl.addEventListener('click', function (event) {
        const link = event.target.closest('a[data-sort]');

        if (!link) {
            return;
        }

        event.preventDefault();

        if (link.dataset.sort === currentSort) {
            return;
        }

        currentSort = link.dataset.sort;
        setActive(sortControl, 'sort', currentSort);
        fetchResults();
    });

});
</script>

@endsection
