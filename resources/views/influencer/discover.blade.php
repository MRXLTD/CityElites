{{-- Campaign discovery (influencer-side). Page skeleton follows theme-
     source/page-places.html and page-contact.html (both use the same
     `.card-fixed`/`.card-clear` pattern: a full-bleed, edge-to-edge,
     position:fixed hero occupying the entire top area of the screen
     rather than a boxed/margined card, with an in-flow zero-visibility
     spacer reserving the equivalent scroll space beneath it) — including
     a real interactive map this time, a self-hosted Leaflet map with free
     OpenStreetMap tiles, not those templates' own literal Google Maps
     iframe (this app has no Maps API key/integration; LocationIQ is used
     server-side only, for brand address geocoding, see CLAUDE.md's "Data
     model patterns" — the key never reaches the client, so it can't
     drive client-side map tiles either without exposing it). Pins mark
     each currently-listed campaign's brand location. Per explicit
     request, each result card is styled like theme-source/portfolio-
     one.html's "Project One" hero card (full-bleed background image, a
     3-column meta row pinned to the top, and an eyebrow + title pinned to
     the bottom) rather than an earlier round's two-column "Featured
     Products" grid.

     No `page-title` bar on this page, per explicit request — the map
     itself starts right at the very top of the viewport (y=0, bleeding
     under iOS's translucent status bar, which `apple-mobile-web-app-
     status-bar-style: black-translucent` exists specifically to allow —
     an intentional immersive look here, not an oversight) rather than
     sitting below a title bar like every other page in this app. The
     "Discover" branding lives in the search card's own heading instead
     (see below). Since the map is now the very first element in
     `@section('content')`, its `.card-fixed` static-position naturally
     lands at the top of the page — no page-title-clear spacer needed to
     push it down anymore. --}}
@extends('layouts.app')

@section('title', 'Discover')

@push('styles')
    <link id="leaflet-css" rel="stylesheet" type="text/css" href="{{ asset('gfx/scripts/leaflet/leaflet.css') }}">
@endpush

@section('content')

<div class="card card-fixed discover-map" id="discover-map"></div>
<div class="card card-clear discover-map"></div>

<div class="card card-style">
    <div class="content mb-3">

        <div class="d-flex align-items-center mb-1">
            <p class="mb-0 font-600 color-highlight" id="discover-location-status">
                @if($fallbackCityName)
                    Showing campaigns near {{ $fallbackCityName }}
                @else
                    Showing campaigns
                @endif
            </p>
            <a href="#" id="discover-locate-trigger" class="ms-auto icon icon-xs bg-theme color-theme rounded-xl">
                <ion-icon name="locate"></ion-icon>
            </a>
        </div>
        <h2 class="mb-3">Discover</h2>

        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="search"></ion-icon>

            <input
                type="text"
                class="form-control"
                id="discover-search"
                placeholder="Search campaigns, businesses, cities"
                autocomplete="off"
            >

            <label for="discover-search" class="color-highlight">Search</label>
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2 mt-3">Sort By</p>
        <div class="segmented-control mb-3" id="discover-sort">
            <a href="#" data-sort="near" class="active">Near Me</a>
            <a href="#" data-sort="newest">Newest</a>
            <a href="#" data-sort="oldest">Oldest</a>
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Show</p>
        <div class="segmented-control mb-3" id="discover-eligibility">
            <a href="#" data-eligibility="eligible" class="active">Eligible</a>
            <a href="#" data-eligibility="ineligible">Ineligible</a>
            <a href="#" data-eligibility="all">All</a>
        </div>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Content Niche</p>
        <div class="input-style has-borders has-icon mb-3">
            <ion-icon name="layers"></ion-icon>

            <select id="discover-niche" class="form-control">
                <option value="">All Niches</option>
                @foreach($niches as $niche)
                    <option value="{{ $niche->id }}">{{ $niche->name }}</option>
                @endforeach
            </select>

            <ion-icon name="chevron-down" class="select-chevron-icon"></ion-icon>
        </div>

    </div>
</div>

<div id="discover-results" class="card-grid"></div>

<div id="discover-empty" class="card card-style" style="display:none;">
    <div class="content text-center">
        <ion-icon name="search" class="opacity-30" style="width:40px;height:40px;"></ion-icon>
        <h4 class="mt-2 mb-1">No campaigns found</h4>
        <p class="color-theme opacity-60">Try a different search, or check back soon.</p>
    </div>
</div>

@include('components.campaign-detail-sheet')

<script>
window.__discoverInitialResults = @json($results);
window.__discoverOrigin = @json($originLat !== null && $originLng !== null ? ['lat' => $originLat, 'lng' => $originLng] : null);
</script>

<script id="leaflet-js" type="text/javascript" src="{{ asset('gfx/scripts/leaflet/leaflet.js') }}"></script>

<script>
// Turbo re-executes body scripts by cloning them with .async = false, which
// only guarantees relative execution ORDER between this inline block and
// the leaflet.js <script src> above it when the browser actually honors
// that "in-order" queue for dynamically-inserted scripts — live testing
// showed this isn't reliable enough on Turbo-driven navigations TO this
// page (leaflet.js's fetch hadn't resolved yet, throwing "L is not
// defined"). So instead of trusting script order, explicitly wait for L
// to exist — same readiness-check pattern already used below for
// leaflet.css. On a hard reload L is already defined by the time
// DOMContentLoaded's real handler runs (the browser's parser genuinely
// blocks on the external script), so this takes the immediate branch.
function initDiscoverPage() {

    const searchInput = document.getElementById('discover-search');
    const resultsContainer = document.getElementById('discover-results');
    const emptyState = document.getElementById('discover-empty');
    const locationStatus = document.getElementById('discover-location-status');
    const locateTrigger = document.getElementById('discover-locate-trigger');

    const sortControl = document.getElementById('discover-sort');
    const eligibilityControl = document.getElementById('discover-eligibility');
    const nicheSelect = document.getElementById('discover-niche');

    let deviceCoords = null;
    let currentSearch = '';
    let currentSort = 'near';
    let currentEligibility = 'eligible';
    let currentNiche = '';
    let searchTimeout = null;
    let requestId = 0;

    function setActiveSegment(container, value) {
        container.querySelectorAll('a').forEach(function (link) {
            link.classList.toggle('active', link.dataset.sort === value || link.dataset.eligibility === value);
        });
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value ?? '';
        return div.innerHTML;
    }

    // --- Map (Leaflet, self-hosted, free OpenStreetMap tiles) ---

    const map = L.map('discover-map', { attributionControl: true, zoomControl: true });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 18,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors',
    }).addTo(map);

    const initialOrigin = window.__discoverOrigin;

    map.setView(initialOrigin ? [initialOrigin.lat, initialOrigin.lng] : [50, 15], initialOrigin ? 11 : 3);

    const mapEl = document.getElementById('discover-map');

    // leaflet.css is loaded via the pushed 'styles' stack (see the top
    // of this file) — a <link rel="stylesheet"> that does NOT block script
    // execution while it downloads, unlike leaflet.js itself (a plain
    // blocking <script src>, guaranteed to have already run by here).
    // Turbo-driven navigations TO this page correctly await it via
    // Turbo's own head-merging (mergeHead()/copyNewHeadStylesheetElements()
    // in turbo.umd.js, which explicitly waits for each new stylesheet's
    // load event before the body swap — and hence this script — ever
    // runs) — but the very FIRST real page load of a session (a hard
    // reload, or landing here directly rather than via a Turbo click)
    // never goes through that mechanism at all: the browser's native
    // DOMContentLoaded fires as soon as HTML parsing finishes, without
    // waiting for any non-blocking stylesheet. Reported live as the map
    // rendering blank/broken until navigating away and back — exactly
    // the shape of bug a genuinely-still-loading leaflet.css at init
    // time produces (Leaflet's own JS runs fine regardless, but panes/
    // tiles end up positioned against incomplete styling), and exactly
    // why "navigate away and back" fixed it: leaflet.css is already
    // cached AND Turbo's own visit correctly awaited it that time. Self-
    // heals by reusing the exact invalidateSize() mechanism the resize
    // listener below already relies on for the analogous "container
    // size changed after init" problem, rather than restructuring
    // startup to block on the stylesheet.
    const leafletStylesheetLink = document.getElementById('leaflet-css');

    if (leafletStylesheetLink && !leafletStylesheetLink.sheet) {
        leafletStylesheetLink.addEventListener('load', function () {
            map.invalidateSize();
            mapFadeHeight = mapEl.offsetHeight || 1;
        });
    }

    // Fades the fixed map out as the page scrolls down and back in as it
    // scrolls back up — a pure function of the current scroll position
    // (not a one-shot animation), so "reappear on scroll up" falls out
    // naturally rather than needing separate up/down handling. Fades over
    // exactly the map's own height, so it's fully transparent right
    // around where it would have scrolled out of view anyway. Driven
    // directly by scroll position every frame (rAF-throttled, but no CSS
    // transition) rather than an eased/delayed animation — a transition
    // here would visibly lag behind the actual scroll instead of tracking
    // it 1:1, which reads as janky for a scroll-linked effect like this.
    let mapFadeHeight = mapEl.offsetHeight || 1;
    let fadeTicking = false;

    function updateMapFade() {
        const progress = Math.min(1, Math.max(0, window.scrollY / mapFadeHeight));
        mapEl.style.opacity = String(1 - progress);
        fadeTicking = false;
    }

    function handleDiscoverMapScroll() {
        if (!fadeTicking) {
            fadeTicking = true;
            window.requestAnimationFrame(updateMapFade);
        }
    }

    // Leaflet measures its container's pixel size once, at init, and
    // caches it — it has no way to know the container later changed size
    // (e.g. mobile Safari's address bar collapsing/expanding as the page
    // scrolls, which changes the dvh/vh-based height of #discover-map
    // after the map already initialized against the old size) unless
    // told to re-measure. Without this, the map's internal tile grid can
    // end up smaller than its actual visible CSS box, leaving a blank/
    // stale strip visible at the edge. The fade distance is recomputed
    // here too, for the same reason.
    function handleDiscoverMapResize() {
        map.invalidateSize();
        mapFadeHeight = mapEl.offsetHeight || 1;
    }

    window.addEventListener('scroll', handleDiscoverMapScroll, { passive: true });
    window.addEventListener('resize', handleDiscoverMapResize);

    // These are window-level listeners, not page-scoped ones — nothing
    // tears them down automatically the way a Turbo body-swap tears down
    // this page's own DOM. Same standing convention as this app's
    // setInterval cleanup rule, extended to these: without it, every visit
    // to /discover this session adds another leaked pair, each still
    // firing against this (by-then-detached) map/mapEl closure forever
    // after.
    document.addEventListener('turbo:before-render', function cleanupDiscoverMapListeners() {
        window.removeEventListener('scroll', handleDiscoverMapScroll);
        window.removeEventListener('resize', handleDiscoverMapResize);
        document.removeEventListener('turbo:before-render', cleanupDiscoverMapListeners);
    }, { once: true });

    const youAreHereIcon = L.divIcon({
        className: 'discover-you-are-here-marker',
        html: '<span></span>',
        iconSize: [18, 18],
    });

    let resultMarkers = [];
    let deviceMarker = null;

    function renderMap(results) {

        resultMarkers.forEach(function (marker) { map.removeLayer(marker); });
        resultMarkers = [];

        const points = [];

        results.forEach(function (item) {

            if (item.lat === null || item.lng === null) {
                return;
            }

            const marker = L.marker([item.lat, item.lng]).addTo(map);

            const distanceLine = item.distance_km !== null ? item.distance_km + ' km away' : '';

            marker.bindPopup(
                '<strong>' + escapeHtml(item.name) + '</strong><br>' +
                escapeHtml(item.business_name || '') +
                (distanceLine ? '<br>' + escapeHtml(distanceLine) : '')
            );

            marker.on('click', function () {
                const card = document.getElementById('discover-card-' + item.id);
                if (card) {
                    card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            });

            resultMarkers.push(marker);
            points.push([item.lat, item.lng]);
        });

        if (deviceMarker) {
            points.push(deviceMarker.getLatLng());
        }

        if (points.length > 0) {
            map.fitBounds(points, { padding: [30, 30], maxZoom: 14 });
        }
    }

    function renderResults(results) {

        resultsContainer.innerHTML = '';

        if (!results || results.length === 0) {
            emptyState.style.display = '';
            renderMap([]);
            return;
        }

        emptyState.style.display = 'none';

        results.forEach(function (item) {

            const card = document.createElement('div');
            card.className = 'card card-style'
                + (item.feature_image_url ? '' : ' gradient-highlight');
            card.id = 'discover-card-' + item.id;

            // data-card-height is normally read by vendor custom.js on
            // DOMContentLoaded to set a plain height — these cards don't
            // exist yet at that point (rendered dynamically), so the
            // height (and, since these are inline-background cards, the
            // cover/position/no-repeat that a real photo needs) is set
            // directly here instead.
            card.style.height = '220px';
            card.style.backgroundSize = 'cover';
            card.style.backgroundPosition = 'center';
            card.style.backgroundRepeat = 'no-repeat';
            card.style.cursor = 'pointer';

            if (item.feature_image_url) {
                card.style.backgroundImage = "url('" + item.feature_image_url + "')";
            }

            // Opens the shared detail sheet (components/campaign-detail-
            // sheet.blade.php, included below) — that component fetches
            // the campaign's full details itself, this just triggers it.
            card.addEventListener('click', function () {
                window.openCampaignDetail(item.id);
            });

            const distanceLine = item.distance_km !== null
                ? item.distance_km + ' km away'
                : (item.city || '');

            // Different offers within this campaign can now have different
            // collaboration type/payment/reach (see the Twenty-second-round
            // rearchitecture in CLAUDE.md) — a single campaign-level badge
            // for those no longer makes sense, so the meta row shows how
            // many of the campaign's offers this influencer actually
            // qualifies for instead. Confirmed with the user: campaign
            // cards stay the discovery unit; the eligible-offer-count is
            // how differing offers surface here.
            const offersLine = item.offers_count === 1
                ? '1 offer'
                : item.offers_count + ' offers';

            const eligibleLine = item.eligible_offers_count + ' of ' + item.offers_count + ' eligible';

            card.innerHTML = `
                <div class="card-top pt-3 pe-3 ps-3">
                    <div class="row mb-0">
                        <div class="col-4 text-start">
                            <span class="color-white opacity-70 font-11">
                                ${distanceLine ? '<ion-icon name="location" class="color-white icon-inline-sm"></ion-icon> ' + escapeHtml(distanceLine) : ''}
                            </span>
                        </div>
                        <div class="col-4 text-center">
                            <span class="color-white opacity-70 font-11">
                                <ion-icon name="gift" class="color-white icon-inline-sm"></ion-icon>
                                ${escapeHtml(offersLine)}
                            </span>
                        </div>
                        <div class="col-4 text-end">
                            <span class="color-white opacity-70 font-11">
                                <ion-icon name="checkmark-circle" class="color-white icon-inline-sm"></ion-icon>
                                ${escapeHtml(eligibleLine)}
                            </span>
                        </div>
                    </div>
                </div>
                <div class="card-bottom p-3">
                    <p class="color-white font-600 mb-n1 opacity-70 discover-card-business-link" data-brand-username="${item.brand_username || ''}">
                        ${escapeHtml(item.business_name || '')}
                        ${item.brand_reputation_badge ? '<ion-icon name="' + (item.brand_reputation_badge.tier === 'gold' ? 'trophy' : 'shield-checkmark') + '" class="icon-inline-sm ms-1" title="' + escapeHtml(item.brand_reputation_badge.label) + '"></ion-icon>' : ''}
                    </p>
                    <h1 class="color-white font-24">${escapeHtml(item.name)}</h1>
                    ${item.all_offers_full ? `
                    <span class="badge rounded-s color-white font-10 mt-1 bg-gray-dark">Full</span>
                    ` : ''}
                    ${!item.is_eligible ? `
                    <span class="badge rounded-s color-white font-10 mt-1 ${item.allows_ineligible_apply ? 'bg-orange-dark' : 'bg-red-dark'}">
                        ${item.allows_ineligible_apply ? 'Criteria not met — you can still apply' : 'Criteria not met'}
                    </span>
                    ` : ''}
                </div>
                ${item.is_featured ? `
                <div class="card-bottom pb-3 mb-2 pe-3">
                    <span class="opacity-90 icon icon-s bg-theme color-yellow-dark float-end rounded-xl">
                        <ion-icon name="star"></ion-icon>
                    </span>
                </div>
                ` : ''}
                <div class="card-overlay bg-gradient rounded-0"></div>
            `;

            resultsContainer.appendChild(card);

            // The business name is its own tap target to the brand's
            // profile page (brand/profile/show.blade.php) — separate from
            // the rest of the card, which opens the campaign detail sheet
            // (the click listener registered on `card` itself, above).
            // stopPropagation() is required so tapping the name doesn't
            // ALSO trigger the card's own listener underneath it.
            const businessLink = card.querySelector('.discover-card-business-link');

            if (businessLink && item.brand_username) {
                businessLink.addEventListener('click', function (event) {
                    event.stopPropagation();
                    Turbo.visit('/' + item.brand_username);
                });
            }
        });

        renderMap(results);
    }

    function fetchResults() {

        const thisRequestId = ++requestId;

        const params = new URLSearchParams();

        if (deviceCoords) {
            params.set('lat', deviceCoords.lat);
            params.set('lng', deviceCoords.lng);
        }

        if (currentSearch) {
            params.set('q', currentSearch);
        }

        params.set('sort', currentSort);
        params.set('eligibility', currentEligibility);

        if (currentNiche) {
            params.set('niche', currentNiche);
        }

        fetch('{{ route('campaigns.search') }}?' + params.toString(), {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) { return response.json(); })
            .then(function (data) {
                // Debouncing already limits how often this fires, but a
                // slow response can still resolve after a newer request
                // — ignore anything that isn't the latest one.
                if (thisRequestId !== requestId) {
                    return;
                }

                renderResults(data.results);
            })
            .catch(function () {
                if (thisRequestId === requestId) {
                    AppToast.error('Could not load campaigns. Please try again.');
                }
            });
    }

    renderResults(window.__discoverInitialResults || []);

    searchInput.addEventListener('input', function () {

        currentSearch = this.value.trim();

        clearTimeout(searchTimeout);

        searchTimeout = setTimeout(fetchResults, 300);
    });

    nicheSelect.addEventListener('change', function () {

        currentNiche = this.value;

        fetchResults();
    });

    sortControl.addEventListener('click', function (event) {

        const link = event.target.closest('a[data-sort]');

        if (!link) {
            return;
        }

        event.preventDefault();

        currentSort = link.dataset.sort;

        setActiveSegment(sortControl, currentSort);

        fetchResults();
    });

    eligibilityControl.addEventListener('click', function (event) {

        const link = event.target.closest('a[data-eligibility]');

        if (!link) {
            return;
        }

        event.preventDefault();

        currentEligibility = link.dataset.eligibility;

        setActiveSegment(eligibilityControl, currentEligibility);

        fetchResults();
    });

    function requestLocation() {

        if (!navigator.geolocation) {
            return;
        }

        navigator.geolocation.getCurrentPosition(
            function (position) {

                deviceCoords = {
                    lat: position.coords.latitude,
                    lng: position.coords.longitude,
                };

                locationStatus.textContent = 'Showing campaigns near your location';

                if (deviceMarker) {
                    map.removeLayer(deviceMarker);
                }

                deviceMarker = L.marker([deviceCoords.lat, deviceCoords.lng], { icon: youAreHereIcon })
                    .addTo(map)
                    .bindPopup('You are here');

                fetchResults();
            },
            function (error) {

                if (error.code === error.PERMISSION_DENIED) {
                    AppToast.warning('Location access denied — showing results near your saved city instead.');
                }
            },
            { timeout: 8000, maximumAge: 300000 }
        );
    }

    locateTrigger.addEventListener('click', function (event) {
        event.preventDefault();
        requestLocation();
    });

    requestLocation();

}

document.addEventListener('DOMContentLoaded', function () {
    // Same guard as this app's other page-specific scripts (see
    // CLAUDE.md's Turbo Drive gotchas) — #discover-map only exists when
    // this page actually rendered. Checking `typeof L !== 'undefined'`
    // alone isn't enough to prove that: L stays defined globally for the
    // rest of the session once loaded once, so a misfire on a later,
    // unrelated page would otherwise still reach initDiscoverPage()
    // (which itself starts by looking up #discover-map's own children).
    if (!document.getElementById('discover-map')) {
        return;
    }

    if (typeof L !== 'undefined') {
        initDiscoverPage();
    } else {
        const leafletScript = document.getElementById('leaflet-js');

        if (leafletScript) {
            leafletScript.addEventListener('load', initDiscoverPage);
        }
    }
});
</script>

@endsection
