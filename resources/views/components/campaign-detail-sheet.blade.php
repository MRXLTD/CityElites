{{-- Campaign detail action-sheet (influencer-side) — opened by tapping a
     result card on influencer/discover.blade.php. Structurally based on
     theme-source/component-action-sheets.html's "Cart Items List"
     (#menu-cart) pattern: menu-title-less here since the campaign name
     itself needs more room than that pattern's fixed eyebrow+title slot
     allows, so it's rendered directly in .content instead, but the same
     "d-flex list of items, divider, total/summary block, divider, action
     buttons" shape carries over — the campaign's available offers fill
     the "items" role, and the I'm Interested / message / Send
     Application block fills the "checkout" role.

     Rebuilt in the Twenty-second-round rearchitecture (see CLAUDE.md):
     collaboration type, brand brief, payment, and reach/platform
     eligibility all moved DOWN from Campaign to Offer, since different
     offers within one campaign can genuinely differ (a restaurant's
     "three-course dinner + IG Story" offer vs. its "wine tasting +
     TikTok Reel" offer). The old flat row of date-label pills is now a
     list of full SELECTABLE OFFER ROWS — each with its own cover image,
     collaboration type, payment, and reach requirement — and eligibility
     is recomputed against whichever offer is currently selected, not a
     single campaign-wide value. "Already applied" still applies at the
     campaign level (one application per influencer per campaign, however
     many offers it has).

     Single shared sheet, populated on demand via fetch — same convention
     as components/campaign-edit-wizard.blade.php's
     window.openEditWizardForCampaign(). Same wizard-menu-step wrapper
     class as the campaign wizard (plain menu-box-bottom drawer, the
     established GPU-layer Safari-blur-fix + max-height treatment — see
     CLAUDE.md's Eleventh/Twelfth-round entries for why this class exists
     and what it fixes, and the "Action sheets redesigned as action
     modals / drawer-corner fix" entry for why menu-box-detached was
     dropped) rather than inventing a new sheet chrome. --}}
<div id="menu-campaign-detail" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        {{-- Step chrome — same numbered-circle pattern as the campaign
             creation/edit wizards (campaign-edit-wizard.blade.php),
             adapted for a single sheet with two JS-toggled sections
             instead of that wizard's separate per-step .menu elements:
             circle 1 stays clickable (back to Step 1) once Step 2 is
             reached, same "only a COMPLETED step is clickable, not a
             future one" convention. --}}
        <span class="font-600 color-highlight d-block mb-n2" id="campaign-detail-step-label">Step 1 / 2</span>
        <div class="d-flex pb-3 mt-3 mb-1">
            <a href="#" id="campaign-detail-circle-1" style="width:35px; line-height:35px;" class="me-auto font-700 rounded-sm text-center color-white gradient-highlight">1</a>
            <a href="#" id="campaign-detail-circle-2" style="width:35px; line-height:35px;" class="ms-auto font-700 rounded-sm text-center color-black bg-gray-light">2</a>
        </div>
        <div class="divider mb-3"></div>

        {{-- Step 1 — browsing only. Wrapped so it can be hidden entirely
             once Step 2 opens (previously only the "I'm Interested"
             button itself hid, leaving the whole offer list/description/
             eligibility note stacked above Step 2's own fields instead
             of the wizard's "each step is its own screen" feel —
             reported live as not actually looking/feeling like two
             steps despite the step-chrome header above). --}}
        <div id="campaign-detail-step1">

            <a href="#" class="font-600 color-highlight mb-n1 d-inline-block" id="campaign-detail-business">&nbsp;</a>
            <h1 class="pb-2" id="campaign-detail-name">&nbsp;</h1>

            <div id="campaign-detail-image-wrap" class="mb-3" style="display:none;">
                <img id="campaign-detail-image" src="" alt="" class="rounded-sm w-100" style="height:160px; object-fit:cover;">
            </div>

            <p class="mb-3" id="campaign-detail-description"></p>

            <div class="d-flex align-items-center mb-3">
                <ion-icon name="location" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
                <p class="font-11 opacity-60 mb-0" id="campaign-detail-location">&mdash;</p>
            </div>

            <div id="campaign-detail-niches-wrap" class="mb-3" style="display:none;">
                <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Content Niches</p>
                <div id="campaign-detail-niches"></div>
            </div>

            <div class="divider mt-3 mb-3"></div>

            <div id="campaign-detail-offers-wrap" class="mb-3">
                <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Available Offers</p>
                <div id="campaign-detail-offers"></div>
                <p class="font-11 color-theme opacity-60 mb-0" id="campaign-detail-no-offers" style="display:none;">
                    No available offers right now.
                </p>
            </div>

            <div id="campaign-detail-brief-wrap" style="display:none;">
                <p class="font-11 text-uppercase font-600 opacity-60 mb-1" id="campaign-detail-brief-label">Script</p>
                <p class="mb-3" id="campaign-detail-brief"></p>
            </div>

            <div id="campaign-detail-eligibility-note" class="mb-3" style="display:none;"></div>

            <div id="campaign-detail-applied-note" class="text-center mb-3" style="display:none;">
                <ion-icon name="checkmark-circle" class="color-green-dark" style="width:32px; height:32px;"></ion-icon>
                <p class="color-theme opacity-60 mb-0" id="campaign-detail-applied-text">You've already applied to this campaign.</p>
            </div>

            <a href="#" id="campaign-detail-interested-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-3">
                I'm Interested
            </a>

        </div>

        {{-- Step 2 — revealed only once "I'm Interested" is tapped: date
             choice (nothing to pick for a specific-date offer, a required
             in-window picker for a range offer), location choice (moved
             here from what used to render eagerly on offer selection —
             a single-location offer just states it as plain text, several
             locations show the same interest-check pill pattern as
             everywhere else in this app), and the personal message. --}}
        <div id="campaign-detail-step2" style="display:none;">

            <a href="#" id="campaign-detail-back-btn" class="d-inline-flex align-items-center mb-3" style="text-decoration:none;">
                <ion-icon name="chevron-back" class="color-highlight me-1" style="width:16px; height:16px;"></ion-icon>
                <span class="font-11 color-highlight">Back</span>
            </a>

            {{-- Context recap — Step 1's own campaign name is now hidden,
                 same "Sending Offer For" + recap pattern already
                 established in offer-invite-sheet.blade.php's own
                 Step 2, so the applicant still knows what they're
                 applying to without Step 1 staying visible. --}}
            <p class="font-11 text-uppercase font-600 opacity-60 mb-1">Applying To</p>
            <p class="font-14 font-600 color-theme mb-3" id="campaign-detail-step2-recap">&mdash;</p>

            <div id="campaign-detail-date-specific" class="d-flex align-items-center mb-3" style="display:none;">
                <ion-icon name="calendar" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
                <p class="font-11 opacity-60 mb-0" id="campaign-detail-date-specific-text">&mdash;</p>
            </div>

            <div id="campaign-detail-date-picker" class="mb-3" style="display:none;">
                <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Choose Your Visit Date</p>
                <div class="input-style has-borders mb-1">
                    <input type="date" id="campaign-detail-date-input" class="form-control">
                    <label>Visit Date</label>
                </div>
            </div>

            <div id="campaign-detail-visit-location-single" class="d-flex align-items-center mb-3" style="display:none;">
                <ion-icon name="storefront" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
                <p class="font-11 opacity-60 mb-0" id="campaign-detail-visit-location-single-text">&mdash;</p>
            </div>

            <div id="campaign-detail-visit-location-picker" class="mb-3" style="display:none;">
                <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Choose a Location</p>
                <div id="campaign-detail-location-options"></div>
            </div>

            {{-- No personal-message field here anymore — explicit
                 request: sending the application now navigates straight
                 to the resulting conversation instead, where the
                 applicant can send exactly one opening message (see
                 Conversation::canUserSendMessage()'s "one message, then
                 locked until a decision" rule). --}}
            <a href="#" id="campaign-detail-submit-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-3">
                Send Application
            </a>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const sheet = document.getElementById('menu-campaign-detail');
    const businessEl = document.getElementById('campaign-detail-business');
    const nameEl = document.getElementById('campaign-detail-name');
    const imageWrap = document.getElementById('campaign-detail-image-wrap');
    const imageEl = document.getElementById('campaign-detail-image');
    const descriptionEl = document.getElementById('campaign-detail-description');
    const locationEl = document.getElementById('campaign-detail-location');
    const briefWrap = document.getElementById('campaign-detail-brief-wrap');
    const briefLabelEl = document.getElementById('campaign-detail-brief-label');
    const briefEl = document.getElementById('campaign-detail-brief');
    const locationSingleWrap = document.getElementById('campaign-detail-visit-location-single');
    const locationSingleText = document.getElementById('campaign-detail-visit-location-single-text');
    const locationPickerWrap = document.getElementById('campaign-detail-visit-location-picker');
    const locationOptionsEl = document.getElementById('campaign-detail-location-options');
    const nichesWrap = document.getElementById('campaign-detail-niches-wrap');
    const nichesEl = document.getElementById('campaign-detail-niches');
    const offersEl = document.getElementById('campaign-detail-offers');
    const noOffersEl = document.getElementById('campaign-detail-no-offers');
    const eligibilityNoteEl = document.getElementById('campaign-detail-eligibility-note');
    const appliedNoteEl = document.getElementById('campaign-detail-applied-note');
    const appliedTextEl = document.getElementById('campaign-detail-applied-text');
    const interestedBtn = document.getElementById('campaign-detail-interested-btn');
    const step1El = document.getElementById('campaign-detail-step1');
    const step2El = document.getElementById('campaign-detail-step2');
    const step2RecapEl = document.getElementById('campaign-detail-step2-recap');
    const backBtn = document.getElementById('campaign-detail-back-btn');
    const stepLabelEl = document.getElementById('campaign-detail-step-label');
    const circle1El = document.getElementById('campaign-detail-circle-1');
    const circle2El = document.getElementById('campaign-detail-circle-2');
    const dateSpecificWrap = document.getElementById('campaign-detail-date-specific');
    const dateSpecificTextEl = document.getElementById('campaign-detail-date-specific-text');
    const datePickerWrap = document.getElementById('campaign-detail-date-picker');
    const dateInputEl = document.getElementById('campaign-detail-date-input');
    const submitBtn = document.getElementById('campaign-detail-submit-btn');

    let activeCampaignId = null;
    let currentOffers = [];
    let selectedOfferId = null;
    let selectedLocationId = null;
    let alreadyApplied = false;
    let submitting = false;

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

    function paymentLabel(type, cashAmount) {
        if (type === 'cash') {
            return cashAmount ? '€' + cashAmount : 'Cash';
        }

        if (type === 'comped') {
            return 'Comped';
        }

        return cashAmount ? '€' + cashAmount + ' + Comped' : 'Cash + Comped';
    }

    function selectedOffer() {
        return currentOffers.find(function (offer) { return offer.id === selectedOfferId; }) || null;
    }

    // Eligibility now varies per offer within the same campaign, so this
    // is recomputed every time the influencer picks a different offer
    // row, not just once when the sheet opens.
    function refreshEligibilityDisplay() {

        const offer = selectedOffer();

        if (alreadyApplied || !offer) {
            eligibilityNoteEl.style.display = 'none';
            return;
        }

        if (offer.is_eligible) {
            eligibilityNoteEl.style.display = 'none';
            interestedBtn.style.display = '';
            return;
        }

        eligibilityNoteEl.style.display = '';

        if (offer.allow_ineligible_to_apply) {
            eligibilityNoteEl.className = 'mb-3 font-11 color-theme opacity-60';
            eligibilityNoteEl.textContent = 'This offer is open to all influencers, including those who don’t fully meet its usual eligibility criteria.';
            interestedBtn.style.display = '';
        } else {
            eligibilityNoteEl.className = 'mb-3 font-11 color-red-dark';
            eligibilityNoteEl.textContent = 'You don’t meet the eligibility requirements for this offer.';
            interestedBtn.style.display = 'none';
        }
    }

    // A single eligible location needs no choice (just stated as plain
    // text); zero is a defensive "not currently available" case that
    // shouldn't happen in practice (an offer keeps at least one eligible
    // location as long as the brand has at least one at all — see
    // BrandLocation::isInUse()'s deletion guard) but is handled rather
    // than left to silently submit a null offer_location_id.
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
                '<input class="form-check-input" type="radio" name="campaign-detail-location-radio" value="' + location.id + '" id="campaign-detail-location-' + location.id + '">'
                + '<label class="form-check-label shadow-xl rounded-xl" for="campaign-detail-location-' + location.id + '">' + escapeHtml(location.label) + '</label>'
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

    function selectOffer(offerId) {

        selectedOfferId = offerId;

        offersEl.querySelectorAll('.campaign-detail-offer-row').forEach(function (row) {
            row.classList.toggle('active', Number(row.dataset.offerId) === offerId);
        });

        const offer = selectedOffer();

        if (offer && offer.brand_brief) {
            briefLabelEl.textContent = offer.collaboration_type === 'review' ? 'Suggested Talking Points' : 'Script';
            briefEl.textContent = offer.brand_brief;
            briefWrap.style.display = '';
        } else {
            briefWrap.style.display = 'none';
        }

        refreshEligibilityDisplay();
    }

    // Called only when Step 2 opens (not on offer selection) — a
    // specific-date offer has nothing to pick, just states the date; a
    // range offer gets a required native date picker bounded to the
    // offer's own window via min/max.
    function renderDateSection(offer) {

        dateSpecificWrap.style.display = 'none';
        datePickerWrap.style.display = 'none';
        dateInputEl.value = '';

        if (!offer) {
            return;
        }

        if (offer.is_specific_date) {
            dateSpecificTextEl.textContent = offer.date_label;
            dateSpecificWrap.style.display = '';
        } else {
            // Never earlier than today, even when the window opened in the
            // past — ApplicationController::store() rejects a past date.
            // ISO date strings compare correctly as plain strings.
            const todayIso = (function () { const n = new Date(); return n.getFullYear() + '-' + String(n.getMonth() + 1).padStart(2, '0') + '-' + String(n.getDate()).padStart(2, '0'); })();
            dateInputEl.min = offer.visit_window_start > todayIso ? offer.visit_window_start : todayIso;
            dateInputEl.max = offer.visit_window_end;
            datePickerWrap.style.display = '';
        }
    }

    function renderOffers(offers) {

        offersEl.innerHTML = '';
        currentOffers = offers || [];
        selectedOfferId = null;
        renderLocationSection(null);

        if (currentOffers.length === 0) {
            noOffersEl.style.display = '';
            return;
        }

        noOffersEl.style.display = 'none';

        currentOffers.forEach(function (offer, index) {

            const row = document.createElement('a');
            row.href = '#';
            row.className = 'd-flex align-items-center rounded-sm mb-2 p-2 campaign-detail-offer-row'
                + (offer.is_eligible ? '' : ' discover-card-ineligible');
            row.dataset.offerId = offer.id;
            row.style.cssText = 'background:rgba(120,120,128,.12); text-decoration:none;';

            const thumbHtml = offer.feature_image_url
                ? '<img src="' + offer.feature_image_url + '" alt="" style="width:50px; height:50px; object-fit:cover; border-radius:10px;">'
                : '<div class="gradient-highlight d-flex align-items-center justify-content-center" style="width:50px; height:50px; border-radius:10px;">'
                    + '<ion-icon name="' + (offer.collaboration_type === 'advertisement' ? 'megaphone' : 'star') + '" class="color-white" style="width:22px; height:22px;"></ion-icon>'
                    + '</div>';

            let subLine = escapeHtml(paymentLabel(offer.payment_type, offer.cash_amount));

            if (offer.min_followers) {
                subLine += ' &middot; ' + Number(offer.min_followers).toLocaleString() + '+ followers';
            }

            if (offer.guests_allowed > 0) {
                subLine += ' &middot; +' + offer.guests_allowed + ' guest' + (offer.guests_allowed === 1 ? '' : 's');
            }

            // spots_left is null for an unlimited offer/campaign — only
            // shown once a real cap exists. Informational only: applying
            // was never slot-gated and stays that way (only accepting is),
            // so a full offer still shows here, just labeled.
            if (offer.spots_left !== null) {
                subLine += offer.is_full
                    ? ' &middot; <span class="color-red-dark">Full</span>'
                    : ' &middot; ' + offer.spots_left + ' spot' + (offer.spots_left === 1 ? '' : 's') + ' left';
            }

            row.innerHTML =
                '<div class="me-3">' + thumbHtml + '</div>'
                + '<div class="flex-grow-1">'
                    + '<p class="font-14 font-600 mb-0 color-theme">' + escapeHtml(offer.date_label) + '</p>'
                    + '<p class="font-11 opacity-60 mb-0 color-theme">'
                        + '<ion-icon name="' + (offer.collaboration_type === 'advertisement' ? 'megaphone' : 'star') + '" class="icon-inline-sm"></ion-icon> '
                        + (offer.collaboration_type === 'advertisement' ? 'Advertisement' : 'Review')
                        + '</p>'
                    + '<p class="font-11 opacity-60 mb-0 color-theme">' + subLine + '</p>'
                + '</div>'
                + '<ion-icon name="checkmark-circle" class="campaign-detail-offer-check color-highlight" style="width:22px; height:22px;"></ion-icon>';

            row.addEventListener('click', function (event) {
                event.preventDefault();
                selectOffer(offer.id);
            });

            offersEl.appendChild(row);

            // Earliest offer (offers arrive sorted by visit_window_start)
            // is selected by default so a single-offer campaign needs no
            // extra tap.
            if (index === 0) {
                selectOffer(offer.id);
            }
        });
    }

    // Mirrors the campaign wizard's own circle styling exactly —
    // gradient-highlight + white text for the current/completed step,
    // bg-gray-light + black text otherwise. Circle 1 stays clickable
    // (back to Step 1) once Step 2 is current; circle 2 is never
    // clickable forward, same "only a completed step can be jumped
    // back to" convention.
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

    function resetMessageStage() {
        setStep(1);
        step1El.style.display = '';
        step2El.style.display = 'none';
        dateInputEl.value = '';
        // Hidden here, not shown again until refreshEligibilityDisplay()
        // explicitly decides to reveal it (once an offer is actually
        // loaded and selected) — the sheet opens immediately, synchronously,
        // well before the /campaigns/{id}/details fetch below resolves,
        // so leaving this visible in the meantime let a click during that
        // loading window reach the "Please choose an offer first" branch
        // even though there was nothing yet TO choose — reported live as
        // that warning firing despite having picked an offer, because the
        // click that actually mattered landed in this window on a
        // previous, slower load.
        interestedBtn.style.display = 'none';
        interestedBtn.textContent = "I'm Interested";
        submitting = false;
    }

    window.openCampaignDetail = function (campaignId) {

        activeCampaignId = campaignId;

        resetMessageStage();

        fetch('/campaigns/' + campaignId + '/details', {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }
                return response.json();
            })
            .then(function (data) {

                businessEl.textContent = data.business_name || '';
                businessEl.dataset.brandUsername = data.brand_username || '';
                nameEl.textContent = data.name;
                descriptionEl.textContent = data.description || '';

                if (data.feature_image_url) {
                    imageEl.src = data.feature_image_url;
                    imageWrap.style.display = '';
                } else {
                    imageWrap.style.display = 'none';
                }

                locationEl.textContent = data.city || '—';

                if (data.niches && data.niches.length > 0) {
                    nichesEl.innerHTML = data.niches.map(function (niche) {
                        return '<span class="badge rounded-s bg-theme color-theme font-11 me-1 mb-1 py-2 px-3">' + escapeHtml(niche) + '</span>';
                    }).join('');
                    nichesWrap.style.display = '';
                } else {
                    nichesWrap.style.display = 'none';
                }

                renderOffers(data.offers);

                alreadyApplied = !!data.already_applied;

                if (alreadyApplied) {
                    appliedTextEl.textContent = 'You applied to this campaign — status: '
                        + (data.application_status ? data.application_status.charAt(0).toUpperCase() + data.application_status.slice(1) : 'Pending')
                        + '.';
                    appliedNoteEl.style.display = '';
                    eligibilityNoteEl.style.display = 'none';
                    interestedBtn.style.display = 'none';
                    return;
                }

                appliedNoteEl.style.display = 'none';

                if (currentOffers.length === 0) {
                    interestedBtn.style.display = 'none';
                    eligibilityNoteEl.style.display = 'none';
                    return;
                }

                refreshEligibilityDisplay();
            })
            .catch(function () {
                AppToast.error('Could not load campaign details. Please try again.');
            });

        openMenu('menu-campaign-detail');
    };

    // Business name is its own tap target to the brand's profile page
    // (brand/profile/show.blade.php) — same "using the same mechanics as
    // in the discover campaigns page" business-name link discover.blade.
    // php's own result cards already have.
    businessEl.addEventListener('click', function (event) {
        event.preventDefault();

        if (businessEl.dataset.brandUsername) {
            Turbo.visit('/' + businessEl.dataset.brandUsername);
        }
    });

    interestedBtn.addEventListener('click', function (event) {

        event.preventDefault();

        if (!selectedOfferId) {
            AppToast.warning('Please choose an offer first.');
            return;
        }

        const offer = selectedOffer();

        renderDateSection(offer);
        renderLocationSection(offer);

        step2RecapEl.textContent = nameEl.textContent;
        step1El.style.display = 'none';
        step2El.style.display = '';
        setStep(2);
    });

    // Explicit close of Step 1 before showing Step 2 (and vice versa on
    // Back) — unlike a sheet-to-sheet transition (application-detail-
    // sheet.blade.php's own comment on THAT case), this is two sections
    // within the SAME sheet, so there's no vendor close-transition race
    // to avoid; the whole point here is that Step 1 needs to actually
    // disappear, not just have its own "I'm Interested" button hide.
    function goBackToStep1(event) {
        event.preventDefault();
        step2El.style.display = 'none';
        step1El.style.display = '';
        setStep(1);
        refreshEligibilityDisplay();
    }

    backBtn.addEventListener('click', goBackToStep1);

    // Circle 1 is only really clickable once Step 2 is showing (Step 1
    // is already visible otherwise, so clicking it would be a no-op) —
    // no extra guard needed since goBackToStep1() is idempotent either way.
    circle1El.addEventListener('click', goBackToStep1);

    submitBtn.addEventListener('click', function (event) {

        event.preventDefault();

        if (submitting || !activeCampaignId || !selectedOfferId) {
            return;
        }

        const offer = selectedOffer();
        let proposedVisitDate = null;

        if (offer && !offer.is_specific_date) {
            if (!dateInputEl.value) {
                AppToast.warning('Please choose a visit date.');
                return;
            }
            proposedVisitDate = dateInputEl.value;
        }

        if (!selectedLocationId) {
            AppToast.warning('Please choose a location.');
            return;
        }

        submitting = true;
        submitBtn.textContent = 'Sending...';

        fetch('{{ route('applications.store') }}', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({
                campaign_id: activeCampaignId,
                offer_id: selectedOfferId,
                offer_location_id: selectedLocationId,
                proposed_visit_date: proposedVisitDate,
            }),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                submitting = false;
                submitBtn.textContent = 'Send Application';

                // Navigates straight to the resulting conversation
                // instead of a toast-and-close — explicit request: the
                // applicant lands there and can send exactly one
                // opening message (Conversation::canUserSendMessage()'s
                // "one message, then locked until a decision" rule).
                if (result.status >= 200 && result.status < 300 && result.body.conversation_url) {
                    Turbo.visit(result.body.conversation_url);
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                submitting = false;
                submitBtn.textContent = 'Send Application';
                AppToast.error('Something went wrong. Please try again.');
            });
    });

});
</script>
