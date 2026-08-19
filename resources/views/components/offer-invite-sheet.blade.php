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
<div id="menu-offer-invite" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <h1 class="font-20 mb-1">Send an Offer</h1>
        <p class="font-11 opacity-60 mb-3">Choose one of your active campaigns, then a specific offer to send.</p>

        {{-- Personal note — same optional field/counter pattern as an
             influencer's own application message (campaign-detail-
             sheet.blade.php's #campaign-detail-message), just entered
             once here up front rather than per-offer, since sendOffer()
             below reuses this same field's value for whichever offer the
             brand ends up tapping. Shown to both parties as a quoted
             note on the resulting chat thread's event card, not sendable
             as a real message — see Conversation::logEvent()'s $note
             param. --}}
        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="chatbubbles"></ion-icon>
            <textarea class="form-control" id="offer-invite-message" rows="3" placeholder="Add a personal note for the influencer (optional)"></textarea>
            <label for="offer-invite-message" class="color-highlight">Personal Note</label>
        </div>
        <p class="font-11 color-theme opacity-60 mb-3 text-end">
            <span id="offer-invite-message-counter">0 / 500</span>
        </p>

        <div id="offer-invite-accordion"></div>

        <p class="font-11 color-theme opacity-60 mb-0" id="offer-invite-empty" style="display:none;">
            You don’t have any active campaigns with open offers right now.
        </p>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const accordionEl = document.getElementById('offer-invite-accordion');
    const emptyEl = document.getElementById('offer-invite-empty');
    const messageField = document.getElementById('offer-invite-message');
    const messageCounter = document.getElementById('offer-invite-message-counter');

    const MESSAGE_MAX = 500;

    let activeInfluencerProfileId = null;

    messageField.addEventListener('input', function () {

        if (this.value.length > MESSAGE_MAX) {
            this.value = this.value.slice(0, MESSAGE_MAX);
        }

        messageCounter.textContent = this.value.length + ' / ' + MESSAGE_MAX;
    });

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

    function sendOffer(campaignId, offerId, button) {
        if (!activeInfluencerProfileId) {
            return;
        }

        const originalText = button.textContent;
        button.textContent = '...';
        button.classList.add('btn-disabled');

        fetch('/influencers/' + activeInfluencerProfileId + '/invite', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ campaign_id: campaignId, offer_id: offerId, message: messageField.value }),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {
                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Offer sent!');
                    document.querySelector('#menu-offer-invite .close-menu').click();
                    return;
                }

                button.textContent = originalText;
                button.classList.remove('btn-disabled');
                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                button.textContent = originalText;
                button.classList.remove('btn-disabled');
                AppToast.error('Something went wrong. Please try again.');
            });
    }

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
                        + '</p>'
                    + '</div>'
                    + '<a href="#" class="btn btn-s rounded-s bg-highlight font-600 font-11 offer-invite-send-btn">Offer</a>';

                row.querySelector('.offer-invite-send-btn').addEventListener('click', function (event) {
                    event.preventDefault();
                    sendOffer(campaign.id, offer.id, event.currentTarget);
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
        accordionEl.innerHTML = '';
        emptyEl.style.display = 'none';
        messageField.value = '';
        messageCounter.textContent = '0 / ' + MESSAGE_MAX;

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
