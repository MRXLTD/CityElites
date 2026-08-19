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

<div class="card card-style">
    <div class="content mb-0">

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Status</p>
        <div class="segmented-control mb-3" id="offers-status-control">
            @foreach(['all' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'rejected' => 'Rejected', 'expired' => 'Expired'] as $value => $label)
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

<div id="offers-results">
    @include('influencer.offers-list', ['applications' => $applications, 'status' => $status])
</div>

@include('components.offer-detail-sheet')

<script>
document.addEventListener('DOMContentLoaded', function () {

    const statusControl = document.getElementById('offers-status-control');
    const sortControl = document.getElementById('offers-sort-control');
    const resultsEl = document.getElementById('offers-results');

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
