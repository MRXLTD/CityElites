@extends('layouts.app')

@section('title', 'Applications')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Applications</h1>
</div>

<div class="page-title-clear"></div>

{{-- Same .segmented-control filter/sort pattern as influencer/
     offers.blade.php — see BrandApplicationController::index()'s own
     docblock for why "Completed" replaces that page's "Expired" here.
     The controls themselves fetch and swap only #applications-results
     below (see this file's own script) rather than a full Turbo
     navigation, which used to fade the whole page — controls included —
     for what's really just a content update. --}}
<div class="card card-style">
    <div class="content mb-3">

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Type</p>
        <div class="segmented-control mb-3" id="applications-type-control">
            @foreach(['applications' => 'Applications', 'offers' => 'My Offers', 'all' => 'All'] as $value => $label)
                <a href="{{ route('brand.applications.index', ['type' => $value, 'status' => $status, 'sort' => $sort]) }}"
                   data-type="{{ $value }}"
                   class="{{ $type === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Status</p>
        <div class="segmented-control mb-3" id="applications-status-control">
            @foreach(['all' => 'All', 'pending' => 'Pending', 'accepted' => 'Accepted', 'proposed' => 'Proposed', 'scheduled' => 'Scheduled', 'completed' => 'Completed', 'no_show' => 'No-Show', 'rejected' => 'Rejected', 'expired' => 'Expired'] as $value => $label)
                <a href="{{ route('brand.applications.index', ['type' => $type, 'status' => $value, 'sort' => $sort]) }}"
                   data-status="{{ $value }}"
                   class="{{ $status === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Sort By</p>
        <div class="segmented-control mb-3" id="applications-sort-control">
            @foreach(['newest' => 'Newest', 'oldest' => 'Oldest', 'visit' => 'Visit Date'] as $value => $label)
                <a href="{{ route('brand.applications.index', ['type' => $type, 'status' => $status, 'sort' => $value]) }}"
                   data-sort="{{ $value }}"
                   class="{{ $sort === $value ? 'active' : '' }}">{{ $label }}</a>
            @endforeach
        </div>

    </div>
</div>

<div id="applications-results">
    @include('brand.applications.list', ['applications' => $applications, 'status' => $status, 'type' => $type])
</div>

@include('components.application-detail-sheet')
@include('components.visit-schedule-sheet')
@include('components.visit-complete-sheet')
@include('components.visit-content-sheet')
@include('components.visit-rate-sheet')

<script>
document.addEventListener('DOMContentLoaded', function () {

    const typeControl = document.getElementById('applications-type-control');
    const statusControl = document.getElementById('applications-status-control');
    const sortControl = document.getElementById('applications-sort-control');
    const resultsEl = document.getElementById('applications-results');

    // This page-specific script's own DOMContentLoaded registration can
    // still be re-invoked by app-turbo.js's redispatch mechanism after a
    // Turbo navigation to a DIFFERENT page (the {once:true} self-removal
    // patch is call-stack-based and can misfire in edge cases — see
    // CLAUDE.md's Turbo Drive gotchas) — bail out entirely rather than
    // assume these elements exist, same convention as every other
    // page-specific script in this app. Reported live: an unguarded
    // reference here threw ("typeControl is null") on completely
    // unrelated pages, confirming this specific listener was misfiring
    // app-wide rather than staying scoped to /applications.
    if (!typeControl || !statusControl || !sortControl || !resultsEl) {
        return;
    }

    document.addEventListener('click', function (event) {
        const row = event.target.closest('.application-row');

        if (!row) {
            return;
        }

        event.preventDefault();

        window.openApplicationDetail(row.dataset.applicationId);
    });

    let currentType = '{{ $type }}';
    let currentStatus = '{{ $status }}';
    let currentSort = '{{ $sort }}';
    let requestId = 0;

    function setActive(control, dataAttr, value) {
        control.querySelectorAll('a').forEach(function (link) {
            link.classList.toggle('active', link.dataset[dataAttr] === value);
        });
    }

    function fetchResults() {

        const thisRequest = ++requestId;

        fetch('{{ route('brand.applications.index') }}?type=' + currentType + '&status=' + currentStatus + '&sort=' + currentSort, {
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
            })
            .catch(function () {
                AppToast.error('Could not load applications. Please try again.');
            });
    }

    typeControl.addEventListener('click', function (event) {
        const link = event.target.closest('a[data-type]');

        if (!link) {
            return;
        }

        event.preventDefault();

        if (link.dataset.type === currentType) {
            return;
        }

        currentType = link.dataset.type;
        setActive(typeControl, 'type', currentType);
        fetchResults();
    });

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
