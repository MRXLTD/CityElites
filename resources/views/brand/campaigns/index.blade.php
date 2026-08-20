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

@if($activeCampaigns->isEmpty() && $inactiveCampaigns->isEmpty() && $endedCampaigns->isEmpty())

    <div class="card card-style">
        <div class="content text-center">
            <h4>No campaigns yet</h4>
            <p class="color-theme opacity-60 mb-3">
                Create your first campaign to start attracting influencers.
            </p>
            <a href="#"
               data-menu="menu-wizard-step-1"
               class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700">
                Create a Campaign
            </a>
        </div>
    </div>

@else

    @if($activeCampaigns->isNotEmpty())
        <div class="content mb-n3">
            <h3>Active Campaigns</h3>
        </div>

        <div class="card-grid">
            @foreach($activeCampaigns as $campaign)
                @include('components.campaign-card', ['campaign' => $campaign])
            @endforeach
        </div>
    @endif

    {{-- Inactive and Ended render as horizontal Splide sliders rather
         than the Active section's vertical stack — per explicit request,
         to save screen space on sections that are typically lower-
         priority than what's currently live. Structurally mirrors
         theme-source/page-grocery-home-2.html's own "single-slider"
         pattern exactly (same splide/splide__track/splide__list/
         splide__slide nesting, same single-slider slider-no-arrows
         visible-slider slider-no-dots class combo) — vendor's own
         custom.js auto-initializes any .single-slider element on
         DOMContentLoaded purely by that class name, so no bespoke JS is
         needed here beyond loading the Splide library itself (pushed
         below, since it isn't otherwise part of this app — see CLAUDE.md
         for why: custom.js already calls `new Splide(...)`, but nothing
         previously loaded the actual library). --}}
    @if($inactiveCampaigns->isNotEmpty())
        <div class="content mb-n3">
            <h3>Inactive Campaigns</h3>
        </div>

        <div class="splide single-slider slider-no-arrows visible-slider slider-no-dots" id="inactive-campaigns-slider">
            <div class="splide__track">
                <div class="splide__list">
                    @foreach($inactiveCampaigns as $campaign)
                        <div class="splide__slide">
                            @include('components.campaign-card', ['campaign' => $campaign, 'inSlider' => true])
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    {{-- Ended: every offer's own visit window has passed — takes
         priority over the Active/Inactive toggle above (see
         CampaignController::index()), since a campaign with no bookable
         dates left can't meaningfully sit in either of those. --}}
    @if($endedCampaigns->isNotEmpty())
        <div class="content mb-n3">
            <h3>Ended Campaigns</h3>
        </div>

        <div class="splide single-slider slider-no-arrows visible-slider slider-no-dots" id="ended-campaigns-slider">
            <div class="splide__track">
                <div class="splide__list">
                    @foreach($endedCampaigns as $campaign)
                        <div class="splide__slide">
                            @include('components.campaign-card', ['campaign' => $campaign, 'isEnded' => true, 'inSlider' => true])
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

@endif

@if($inactiveCampaigns->isNotEmpty() || $endedCampaigns->isNotEmpty())
    @push('scripts')
        <script type="text/javascript" src="{{ asset('gfx/scripts/splide/splide.min.js') }}"></script>
    @endpush
@endif

@include('components.campaign-wizard')
@include('components.campaign-edit-sheet')
@include('components.campaign-edit-wizard')

<script>
document.addEventListener('DOMContentLoaded', function () {

    const editSheetName = document.getElementById('campaign-edit-sheet-name');
    const editLink = document.getElementById('campaign-edit-link');
    const toggleStatusLink = document.getElementById('campaign-edit-toggle-status');
    const toggleStatusLabel = document.getElementById('campaign-edit-toggle-label');
    const deleteLink = document.getElementById('campaign-edit-delete');

    // See CLAUDE.md's Turbo Drive gotchas — this page-specific script's
    // own DOMContentLoaded registration can be re-invoked by app-turbo.js's
    // redispatch after navigating to a DIFFERENT page; bail out entirely
    // rather than assume these elements exist, same convention as every
    // other page-specific script here.
    if (!editSheetName || !editLink || !toggleStatusLink || !toggleStatusLabel || !deleteLink) {
        return;
    }

    let activeCampaignId = null;
    let activeCampaignStatus = null;

    document.addEventListener('click', function (event) {
        const trigger = event.target.closest('.campaign-edit-trigger');

        if (!trigger) {
            return;
        }

        activeCampaignId = trigger.dataset.campaignId;
        activeCampaignStatus = trigger.dataset.campaignStatus;

        editSheetName.textContent = trigger.dataset.campaignName || 'Campaign';
        toggleStatusLabel.textContent = activeCampaignStatus === 'active' ? 'Deactivate' : 'Activate';
    });

    // Tapping anywhere on a campaign card opens its offers page — per
    // explicit request, requiring a precise tap on the small arrow-forward
    // icon (now purely decorative, see campaign-card.blade.php) cost real
    // UX. Bails out early for a click on the Manage Campaign trigger (its
    // own listener, just above, handles that instead) so the two never
    // both fire for the same tap. Also naturally excludes swipe/drag
    // gestures on the Inactive/Ended Splide sliders — Splide suppresses
    // the click event it would otherwise fire at the end of a drag past
    // its own threshold, so this only ever fires for a genuine tap.
    document.addEventListener('click', function (event) {
        if (event.target.closest('.campaign-edit-trigger')) {
            return;
        }

        const card = event.target.closest('.campaign-card-tap-target');

        if (!card) {
            return;
        }

        Turbo.visit(card.dataset.offersUrl);
    });

    // Edit Campaign now opens the edit action-sheet (components/
    // campaign-edit-wizard.blade.php) in place, instead of navigating to
    // a dedicated page — window.openEditWizardForCampaign (defined in
    // that component) fetches the campaign's current data and populates
    // the shared sheet with it before opening step 1.
    editLink.addEventListener('click', function (event) {
        event.preventDefault();

        if (!activeCampaignId) {
            return;
        }

        window.openEditWizardForCampaign(activeCampaignId);
    });

    toggleStatusLink.addEventListener('click', function (event) {
        event.preventDefault();

        if (!activeCampaignId) {
            return;
        }

        fetch('/campaigns/' + activeCampaignId + '/toggle-status', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {
                if (result.status >= 200 && result.status < 300) {
                    Turbo.visit(window.location.href, { action: 'replace' });
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong.');
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    deleteLink.addEventListener('click', function (event) {
        event.preventDefault();

        if (!activeCampaignId) {
            return;
        }

        const campaignIdToDelete = activeCampaignId;

        window.confirmAction({
            title: 'Delete this campaign?',
            body: 'This permanently deletes the campaign and all of its offers. This cannot be undone.',
            onConfirm: function () {
                fetch('/campaigns/' + campaignIdToDelete, {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                })
                    .then(function (response) {
                        return response.json().then(function (data) {
                            return { status: response.status, body: data };
                        });
                    })
                    .then(function (result) {
                        if (result.status >= 200 && result.status < 300) {
                            Turbo.visit(window.location.href, { action: 'replace' });
                            return;
                        }

                        AppToast.error(result.body.message || 'Something went wrong.');
                    })
                    .catch(function () {
                        AppToast.error('Something went wrong. Please try again.');
                    });
            },
        });
    });

});
</script>

@endsection
