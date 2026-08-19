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
     class as the campaign wizard (menu-box-bottom + menu-box-detached +
     the established GPU-layer Safari-blur-fix + max-height treatment —
     see CLAUDE.md's Eleventh/Twelfth-round entries for why this class
     exists and what it fixes) rather than inventing a new sheet chrome. --}}
<div id="menu-campaign-detail" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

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

        <div id="campaign-detail-message-block" style="display:none;">

            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="chatbubbles"></ion-icon>
                <textarea class="form-control" id="campaign-detail-message" rows="3" placeholder="Add a personal message to the host (optional)"></textarea>
                <label for="campaign-detail-message" class="color-highlight">Message to Host</label>
            </div>
            <p class="font-11 color-theme opacity-60 mb-3 text-end">
                <span id="campaign-detail-message-counter">0 / 500</span>
            </p>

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
    const nichesWrap = document.getElementById('campaign-detail-niches-wrap');
    const nichesEl = document.getElementById('campaign-detail-niches');
    const offersEl = document.getElementById('campaign-detail-offers');
    const noOffersEl = document.getElementById('campaign-detail-no-offers');
    const eligibilityNoteEl = document.getElementById('campaign-detail-eligibility-note');
    const appliedNoteEl = document.getElementById('campaign-detail-applied-note');
    const appliedTextEl = document.getElementById('campaign-detail-applied-text');
    const interestedBtn = document.getElementById('campaign-detail-interested-btn');
    const messageBlock = document.getElementById('campaign-detail-message-block');
    const messageField = document.getElementById('campaign-detail-message');
    const messageCounter = document.getElementById('campaign-detail-message-counter');
    const submitBtn = document.getElementById('campaign-detail-submit-btn');

    const MESSAGE_MAX = 500;

    let activeCampaignId = null;
    let currentOffers = [];
    let selectedOfferId = null;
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

    function renderOffers(offers) {

        offersEl.innerHTML = '';
        currentOffers = offers || [];
        selectedOfferId = null;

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

    function resetMessageStage() {
        messageBlock.style.display = 'none';
        messageField.value = '';
        messageCounter.textContent = '0 / ' + MESSAGE_MAX;
        interestedBtn.style.display = '';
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

        interestedBtn.style.display = 'none';
        messageBlock.style.display = '';
        messageField.focus();
    });

    messageField.addEventListener('input', function () {

        if (this.value.length > MESSAGE_MAX) {
            this.value = this.value.slice(0, MESSAGE_MAX);
        }

        messageCounter.textContent = this.value.length + ' / ' + MESSAGE_MAX;
    });

    submitBtn.addEventListener('click', function (event) {

        event.preventDefault();

        if (submitting || !activeCampaignId || !selectedOfferId) {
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
                message: messageField.value,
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

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Your application has been sent!');
                    sheet.querySelector('.close-menu').click();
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
