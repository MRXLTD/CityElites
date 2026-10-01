{{-- "Offer" action-sheet (brand-side) — opened from the Offer button on
     an influencer's profile page (brand/influencers/show.blade.php).
     theme-source/component-accordions.html's "Captioned" accordion
     pattern: one accordion per active campaign (cover image or
     gradient-highlight fallback as the collapsed header, matching the
     campaign-card convention used everywhere else in this app), expanding
     to list that campaign's still-bookable offers, each with its own
     "Offer" button — explicit request: "a proactive method for brands to
     offer specific offers to influencers from their profile page".

     Bootstrap's collapse plugin (already bundled in custom.js/
     bootstrap.min.js, used nowhere else in this app until now) handles
     the expand/collapse via its own data-bs-toggle delegation — no
     custom JS needed for that part, including for accordion markup
     inserted dynamically after page load, since Bootstrap's data-api
     listens on `document`, not on the accordion container itself.

     Single shared sheet, populated on demand via fetch — same
     convention as every other detail sheet in this app. --}}
<div id="menu-offer-invite" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        {{-- Step chrome — same numbered-circle pattern as the campaign
             creation/edit wizards and campaign-detail-sheet.blade.php's
             own mirrored apply flow. --}}
        <span class="font-600 color-highlight d-block mb-n2" id="offer-invite-step-label">Step 1 / 2</span>
        <div class="d-flex pb-3 mt-3 mb-1">
            <a href="#" id="offer-invite-circle-1" style="width:35px; line-height:35px;" class="me-auto font-700 rounded-sm text-center color-white gradient-highlight">1</a>
            <a href="#" id="offer-invite-circle-2" style="width:35px; line-height:35px;" class="ms-auto font-700 rounded-sm text-center color-black bg-gray-light">2</a>
        </div>
        <div class="divider mb-3"></div>

        {{-- Step 1 — browse campaigns/offers only, nothing to fill in yet. --}}
        <div id="offer-invite-step1">
            <h1 class="font-20 mb-1">Send an Offer</h1>
            <p class="font-11 opacity-60 mb-3">Choose one of your active campaigns, then a specific offer to send.</p>

            <div id="offer-invite-accordion"></div>

            <p class="font-11 color-theme opacity-60 mb-0" id="offer-invite-empty" style="display:none;">
                You don’t have any active campaigns with open offers right now.
            </p>
        </div>

        {{-- Step 2 — revealed once a specific offer row is tapped: a
             suggested visit date (ALWAYS shown/required, regardless of
             the offer's own shape — pre-filled with the offer's own
             date when it's specific-date, but freely editable, since the
             brand may want a different date for this influencer; same
             "doesn't need to fall within the offer's original window"
             precedent as VisitController::propose()) + the personal note
             (same optional field/counter pattern as an influencer's own
             application message, campaign-detail-sheet.blade.php's
             #campaign-detail-message — relocated here from Step 1, now
             tied to the specific offer chosen rather than entered once
             up front for whichever offer ends up tapped). Shown to both
             parties as a quoted note on the resulting chat thread's
             event card, not sendable as a real message — see
             Conversation::logEvent()'s $note param. --}}
        <div id="offer-invite-step2" style="display:none;">

            <a href="#" id="offer-invite-back-btn" class="d-inline-flex align-items-center mb-3" style="text-decoration:none;">
                <ion-icon name="chevron-back" class="color-highlight me-1" style="width:16px; height:16px;"></ion-icon>
                <span class="font-11 color-highlight">Back</span>
            </a>

            <p class="font-11 text-uppercase font-600 opacity-60 mb-1">Sending Offer For</p>
            <p class="font-14 font-600 color-theme mb-3" id="offer-invite-step2-recap">&mdash;</p>

            <p class="font-11 opacity-70 mb-2">Suggest a visit date — it doesn't need to match the offer's own window.</p>
            <div class="input-style has-borders mb-3">
                <input type="date" id="offer-invite-date-input" class="form-control">
                <label>Suggested Visit Date</label>
            </div>

            <div id="offer-invite-location-single" class="d-flex align-items-center mb-3" style="display:none;">
                <ion-icon name="storefront" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
                <p class="font-11 opacity-60 mb-0" id="offer-invite-location-single-text">&mdash;</p>
            </div>

            <div id="offer-invite-location-picker" class="mb-3" style="display:none;">
                <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Choose a Location</p>
                <div id="offer-invite-location-options"></div>
            </div>

            {{-- No personal-note field here anymore — explicit request:
                 sending the offer now navigates straight to the
                 resulting conversation instead, where the brand can
                 send exactly one opening message (see
                 Conversation::canUserSendMessage()'s "one message, then
                 locked until a decision" rule). --}}
            <a href="#" id="offer-invite-send-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-3">
                Send Offer
            </a>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const step1El = document.getElementById('offer-invite-step1');
    const step2El = document.getElementById('offer-invite-step2');
    const backBtn = document.getElementById('offer-invite-back-btn');
    const stepLabelEl = document.getElementById('offer-invite-step-label');
    const circle1El = document.getElementById('offer-invite-circle-1');
    const circle2El = document.getElementById('offer-invite-circle-2');
    const step2RecapEl = document.getElementById('offer-invite-step2-recap');
    const dateInputEl = document.getElementById('offer-invite-date-input');
    const locationSingleWrap = document.getElementById('offer-invite-location-single');
    const locationSingleText = document.getElementById('offer-invite-location-single-text');
    const locationPickerWrap = document.getElementById('offer-invite-location-picker');
    const locationOptionsEl = document.getElementById('offer-invite-location-options');
    const sendBtn = document.getElementById('offer-invite-send-btn');
    const accordionEl = document.getElementById('offer-invite-accordion');
    const emptyEl = document.getElementById('offer-invite-empty');

    let activeInfluencerProfileId = null;
    let selectedCampaignId = null;
    let selectedOfferId = null;
    let selectedLocationId = null;

    // Same "single eligible location needs no choice, several show the
    // interest-check pill pattern" convention as campaign-detail-sheet
    // .blade.php's own renderLocationSection() — an offer with zero
    // eligible locations is a defensive case that shouldn't happen in
    // practice (BrandLocation::isInUse() blocks deleting a location still
    // referenced by a live offer) but is handled rather than left to
    // silently submit a null offer_location_id.
    function renderLocationSection(offer) {

        selectedLocationId = null;
        locationSingleWrap.style.display = 'none';
        locationPickerWrap.style.display = 'none';
        locationOptionsEl.innerHTML = '';

        if (!offer) {
            return;
        }

        const locations = offer.locations || [];

        if (locations.length === 1) {
            selectedLocationId = locations[0].id;
            locationSingleText.textContent = locations[0].label;
            locationSingleWrap.style.display = '';
            return;
        }

        if (locations.length === 0) {
            return;
        }

        locations.forEach(function (location) {

            const pill = document.createElement('div');
            pill.className = 'form-check interest-check';
            pill.innerHTML =
                '<input class="form-check-input" type="radio" name="offer-invite-location-radio" value="' + location.id + '" id="offer-invite-location-' + location.id + '">'
                + '<label class="form-check-label shadow-xl rounded-xl" for="offer-invite-location-' + location.id + '">' + escapeHtml(location.label) + '</label>'
                + '<ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>'
                + '<ion-icon name="storefront" class="interest-check-default"></ion-icon>';

            const input = pill.querySelector('input');
            input.addEventListener('change', function () {
                selectedLocationId = location.id;
            });

            locationOptionsEl.appendChild(pill);
        });

        locationPickerWrap.style.display = '';
    }

    function escapeHtml(value) {
        const div = document.createElement('div');
        div.textContent = value ?? '';
        return div.innerHTML;
    }

    function openMenu(id) {
        const menu = document.getElementById(id);
        const hider = document.querySelector('.menu-hider');

        if (!menu || !hider) {
            return;
        }

        document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
        menu.classList.add('menu-active');
        hider.classList.add('menu-active');
    }

    // Mirrors campaign-detail-sheet.blade.php's own setStep() exactly —
    // see that file for the full reasoning.
    function setStep(step) {
        stepLabelEl.textContent = 'Step ' + step + ' / 2';

        if (step === 2) {
            circle1El.classList.remove('bg-gray-light', 'color-black');
            circle1El.classList.add('gradient-highlight', 'color-white');
            circle2El.classList.remove('bg-gray-light', 'color-black');
            circle2El.classList.add('gradient-highlight', 'color-white');
        } else {
            circle1El.classList.remove('bg-gray-light', 'color-black');
            circle1El.classList.add('gradient-highlight', 'color-white');
            circle2El.classList.remove('gradient-highlight', 'color-white');
            circle2El.classList.add('bg-gray-light', 'color-black');
        }
    }

    // Opens Step 2 for a specific offer — reads campaign/offer data
    // already present in the fetched accordion payload, no extra request
    // needed. Pre-fills the date with the offer's own date when it's
    // specific-date (still freely editable — the brand may want a
    // different date for this influencer).
    function openStep2(campaignId, offer) {
        selectedCampaignId = campaignId;
        selectedOfferId = offer.id;

        step2RecapEl.textContent = offer.date_label;
        dateInputEl.value = offer.is_specific_date ? offer.visit_window_start : '';
        // InfluencerProfileController::invite() requires today or later
        // (no window bound — see its own validation comment).
        dateInputEl.min = (function () { const n = new Date(); return n.getFullYear() + '-' + String(n.getMonth() + 1).padStart(2, '0') + '-' + String(n.getDate()).padStart(2, '0'); })();
        renderLocationSection(offer);

        step1El.style.display = 'none';
        step2El.style.display = '';
        setStep(2);
    }

    function backToStep1() {
        step2El.style.display = 'none';
        step1El.style.display = '';
        setStep(1);
    }

    backBtn.addEventListener('click', function (event) {
        event.preventDefault();
        backToStep1();
    });

    // Circle 1 is only really clickable once Step 2 is showing (Step 1
    // is already visible otherwise, so clicking it would be a no-op).
    circle1El.addEventListener('click', function (event) {
        event.preventDefault();
        backToStep1();
    });

    sendBtn.addEventListener('click', function (event) {

        event.preventDefault();

        if (!activeInfluencerProfileId || !selectedCampaignId || !selectedOfferId) {
            return;
        }

        if (!dateInputEl.value) {
            AppToast.warning('Please choose a visit date.');
            return;
        }

        if (!selectedLocationId) {
            AppToast.warning('Please choose a location.');
            return;
        }

        const originalText = sendBtn.textContent;
        sendBtn.textContent = '...';
        sendBtn.classList.add('btn-disabled');

        fetch('/influencers/' + activeInfluencerProfileId + '/invite', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({
                campaign_id: selectedCampaignId,
                offer_id: selectedOfferId,
                offer_location_id: selectedLocationId,
                proposed_visit_date: dateInputEl.value,
            }),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {
                // Navigates straight to the resulting conversation
                // instead of a toast-and-close — explicit request: the
                // brand lands there and can send exactly one opening
                // message (Conversation::canUserSendMessage()'s "one
                // message, then locked until a decision" rule).
                if (result.status >= 200 && result.status < 300 && result.body.conversation_url) {
                    Turbo.visit(result.body.conversation_url);
                    return;
                }

                sendBtn.textContent = originalText;
                sendBtn.classList.remove('btn-disabled');
                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                sendBtn.textContent = originalText;
                sendBtn.classList.remove('btn-disabled');
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    function renderCampaigns(campaigns) {

        accordionEl.innerHTML = '';

        if (!campaigns || campaigns.length === 0) {
            emptyEl.style.display = '';
            return;
        }

        emptyEl.style.display = 'none';

        const accordion = document.createElement('div');
        accordion.className = 'accordion mb-2';
        accordion.id = 'offer-invite-accordion-inner';

        campaigns.forEach(function (campaign, index) {

            const collapseId = 'offer-invite-collapse-' + campaign.id;

            const header = document.createElement('div');
            header.className = 'card card-style bg-25 mb-0 mt-2 rounded-m' + (campaign.feature_image_url ? '' : ' gradient-highlight');
            // data-card-height is only ever applied by vendor custom.js in
            // a ONE-TIME pass at DOMContentLoaded — an element created
            // dynamically afterwards (like this one, built from the fetch
            // response) never gets its height set that way and renders at
            // 0px, invisible despite having real content inside. Set the
            // height directly instead, same fix already applied to
            // influencer/discover.blade.php's own dynamically-created
            // cards for the identical reason.
            header.style.height = '90px';
            if (campaign.feature_image_url) {
                header.style.backgroundImage = "url('" + campaign.feature_image_url + "')";
                header.style.backgroundSize = 'cover';
                header.style.backgroundPosition = 'center';
            }

            header.innerHTML =
                '<div class="card-center">'
                    + '<button class="btn accordion-btn" type="button" data-bs-toggle="collapse" data-bs-target="#' + collapseId + '">'
                        + '<h4 class="color-white text-uppercase">' + escapeHtml(campaign.name) + '</h4>'
                        + '<p class="color-white opacity-70 mb-0 mt-n2 font-400 font-11">' + campaign.offers.length + ' offer' + (campaign.offers.length === 1 ? '' : 's') + ' available</p>'
                    + '</button>'
                + '</div>'
                + (campaign.feature_image_url ? '<div class="card-overlay rounded-s bg-black opacity-70"></div>' : '');

            accordion.appendChild(header);

            const body = document.createElement('div');
            body.id = collapseId;
            body.className = 'collapse';
            body.dataset.bsParent = '#offer-invite-accordion-inner';

            const list = document.createElement('div');
            list.className = 'pt-3 pb-2 ps-3 pe-3';

            campaign.offers.forEach(function (offer) {
                const row = document.createElement('div');
                row.className = 'd-flex align-items-center mb-2';
                row.innerHTML =
                    '<div class="flex-grow-1">'
                        + '<p class="mb-0 font-14 font-600 color-theme">' + escapeHtml(offer.date_label) + '</p>'
                        + '<p class="mb-0 font-11 opacity-60 color-theme">'
                            + '<ion-icon name="' + (offer.collaboration_type === 'advertisement' ? 'megaphone' : 'star') + '" class="icon-inline-sm"></ion-icon> '
                            + (offer.collaboration_type === 'advertisement' ? 'Advertisement' : 'Review')
                            // Informational only, same as the apply-side
                            // sheets — a brand can still invite into a
                            // full offer (only ACCEPTING enforces
                            // capacity), just sees it's already full.
                            + (offer.spots_left !== null ? (offer.is_full ? ' &middot; <span class="color-red-dark">Full</span>' : ' &middot; ' + offer.spots_left + ' spot' + (offer.spots_left === 1 ? '' : 's') + ' left') : '')
                        + '</p>'
                    + '</div>'
                    + '<a href="#" class="btn btn-s rounded-s bg-highlight font-600 font-11 offer-invite-send-btn">Offer</a>';

                row.querySelector('.offer-invite-send-btn').addEventListener('click', function (event) {
                    event.preventDefault();
                    openStep2(campaign.id, offer);
                });

                list.appendChild(row);
            });

            body.appendChild(list);
            accordion.appendChild(body);
        });

        accordionEl.appendChild(accordion);
    }

    window.openOfferInviteSheet = function (influencerProfileId) {

        activeInfluencerProfileId = influencerProfileId;
        selectedCampaignId = null;
        selectedOfferId = null;
        selectedLocationId = null;
        step2El.style.display = 'none';
        step1El.style.display = '';
        setStep(1);
        accordionEl.innerHTML = '';
        emptyEl.style.display = 'none';

        fetch('/influencers/' + influencerProfileId + '/campaigns', {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }
                return response.json();
            })
            .then(function (data) {
                renderCampaigns(data.campaigns);
            })
            .catch(function () {
                AppToast.error('Could not load your campaigns. Please try again.');
            });

        openMenu('menu-offer-invite');
    };

});
</script>
