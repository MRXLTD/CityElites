{{-- Application detail sheet (influencer-side) — opened by tapping a row
     on influencer/offers.blade.php. Shows the campaign + specific offer
     this application is for, with status-dependent action buttons:
     Pending (incl. derived "Expired") gets Cancel alone; Accepted gets
     Cancel + Chat; Rejected gets neither. Single shared sheet, populated
     on demand via fetch — same convention as every other detail sheet in
     this app (application-detail-sheet.blade.php, campaign-detail-
     sheet.blade.php, etc). --}}
<div id="menu-offer-detail" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <div id="offer-detail-image-wrap" class="mb-3" style="display:none;">
            <img id="offer-detail-image" src="" alt="" class="rounded-sm w-100" style="height:160px; object-fit:cover;">
        </div>

        <div class="d-flex align-items-center mb-n1" style="gap:8px;">
            <a href="#" class="font-600 color-highlight d-inline-block" id="offer-detail-business">&nbsp;</a>
            <span class="badge rounded-s color-white font-10" id="offer-detail-reputation-badge" style="display:none;"></span>
            <span class="badge rounded-s color-white font-10" id="offer-detail-status-badge">&nbsp;</span>
        </div>
        <h1 class="pb-2" id="offer-detail-name">&nbsp;</h1>

        <p class="mb-3" id="offer-detail-description"></p>

        <div class="d-flex align-items-center mb-2">
            <ion-icon name="calendar" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
            <p class="font-11 opacity-60 mb-0" id="offer-detail-date">&mdash;</p>
        </div>

        <div id="offer-detail-location-wrap" class="d-flex align-items-center mb-2" style="display:none;">
            <ion-icon name="storefront" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
            <p class="font-11 opacity-60 mb-0" id="offer-detail-location">&mdash;</p>
        </div>

        <div class="d-flex align-items-center mb-2">
            <ion-icon name="wallet" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
            <p class="font-11 opacity-60 mb-0" id="offer-detail-payment">&mdash;</p>
        </div>

        <div id="offer-detail-guests-wrap" class="d-flex align-items-center mb-2" style="display:none;">
            <ion-icon name="people" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
            <p class="font-11 opacity-60 mb-0" id="offer-detail-guests">&mdash;</p>
        </div>

        <div id="offer-detail-message-wrap" style="display:none;">
            <div class="divider mt-3 mb-3"></div>
            <p class="font-11 text-uppercase font-600 opacity-60 mb-1">Your Message</p>
            <p class="mb-3" id="offer-detail-message"></p>
        </div>

        <div class="divider mt-3 mb-3"></div>

        {{-- Brand-initiated proactive offer still awaiting a decision —
             Accept (jumps straight into a chat with the brand, same as
             the brand's own Accept does in application-detail-sheet.
             blade.php) / Decline, plus Chat available even before
             deciding so the influencer can ask questions first. Mutually
             exclusive with #offer-detail-actions below (self-applied
             pending, or already-accepted regardless of origin). --}}
        <div id="offer-detail-invite-actions" class="mb-3" style="display:none;">
            <a href="#" id="offer-detail-accept-btn" class="btn btn-full btn-m bg-green-dark font-600 rounded-s mb-2">Accept</a>
            <div class="row">
                <div class="col-6">
                    <a href="#" id="offer-detail-decline-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Decline</a>
                </div>
                <div class="col-6">
                    <a href="#" id="offer-detail-invite-chat-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Chat</a>
                </div>
            </div>
        </div>

        <div class="row mb-3" id="offer-detail-actions">
            <div class="col-6" id="offer-detail-cancel-col">
                <a href="#" id="offer-detail-cancel-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Withdraw</a>
            </div>
            <div class="col-6" id="offer-detail-chat-col" style="display:none;">
                <a href="#" id="offer-detail-chat-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Chat</a>
            </div>
        </div>

        {{-- Accepted and a Visit exists (proposed/scheduled/completed) —
             opens the right sheet, same shared entry point as
             application-detail-sheet.blade.php's own visit block. Chat
             stays reachable alongside it. --}}
        <div id="offer-detail-visit-wrap" class="mb-3" style="display:none;">
            <p class="font-11 opacity-70 mb-3 text-center" id="offer-detail-visit-status-text"></p>
            <div class="row">
                <div class="col-6">
                    <a href="#" id="offer-detail-visit-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">View Visit</a>
                </div>
                <div class="col-6">
                    <a href="#" id="offer-detail-visit-chat-btn" class="btn btn-full btn-m bg-theme color-theme font-600 rounded-s">Chat</a>
                </div>
            </div>
        </div>

        <p class="font-11 color-theme opacity-60 mb-3 text-center" id="offer-detail-no-actions" style="display:none;">
            This application was declined — no further action is available.
        </p>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const businessEl = document.getElementById('offer-detail-business');
    const reputationBadgeEl = document.getElementById('offer-detail-reputation-badge');
    const statusBadgeEl = document.getElementById('offer-detail-status-badge');
    const nameEl = document.getElementById('offer-detail-name');
    const descriptionEl = document.getElementById('offer-detail-description');
    const imageWrap = document.getElementById('offer-detail-image-wrap');
    const imageEl = document.getElementById('offer-detail-image');
    const dateEl = document.getElementById('offer-detail-date');
    const locationWrap = document.getElementById('offer-detail-location-wrap');
    const locationEl = document.getElementById('offer-detail-location');
    const paymentEl = document.getElementById('offer-detail-payment');
    const guestsWrap = document.getElementById('offer-detail-guests-wrap');
    const guestsEl = document.getElementById('offer-detail-guests');
    const messageWrap = document.getElementById('offer-detail-message-wrap');
    const messageEl = document.getElementById('offer-detail-message');
    const actionsRow = document.getElementById('offer-detail-actions');
    const cancelCol = document.getElementById('offer-detail-cancel-col');
    const cancelBtn = document.getElementById('offer-detail-cancel-btn');
    const chatCol = document.getElementById('offer-detail-chat-col');
    const chatBtn = document.getElementById('offer-detail-chat-btn');
    const noActionsEl = document.getElementById('offer-detail-no-actions');
    const inviteActionsBlock = document.getElementById('offer-detail-invite-actions');
    const acceptBtn = document.getElementById('offer-detail-accept-btn');
    const declineBtn = document.getElementById('offer-detail-decline-btn');
    const inviteChatBtn = document.getElementById('offer-detail-invite-chat-btn');
    const visitWrap = document.getElementById('offer-detail-visit-wrap');
    const visitStatusText = document.getElementById('offer-detail-visit-status-text');
    const visitBtn = document.getElementById('offer-detail-visit-btn');
    const visitChatBtn = document.getElementById('offer-detail-visit-chat-btn');

    if (!businessEl || !nameEl || !cancelBtn || !chatBtn || !acceptBtn || !declineBtn || !inviteChatBtn || !visitBtn || !visitChatBtn) {
        return;
    }

    let activeApplicationId = null;
    let cancelling = false;
    let deciding = false;

    function paymentLabel(type, cashAmount) {
        if (type === 'cash') {
            return cashAmount ? '€' + cashAmount : 'Cash';
        }

        if (type === 'comped') {
            return 'Comped Experience';
        }

        return cashAmount ? '€' + cashAmount + ' + Comped' : 'Cash + Comped';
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

    window.openOfferDetail = function (applicationId) {

        activeApplicationId = applicationId;
        cancelling = false;
        deciding = false;
        cancelBtn.textContent = 'Withdraw';
        acceptBtn.textContent = 'Accept';
        declineBtn.textContent = 'Decline';

        fetch('/offers/' + applicationId, {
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
                businessEl.dataset.conversationUrl = data.conversation_url || '';

                if (data.brand_reputation_badge) {
                    reputationBadgeEl.textContent = data.brand_reputation_badge.label;
                    reputationBadgeEl.className = 'badge rounded-s color-white font-10 '
                        + (data.brand_reputation_badge.tier === 'gold' ? 'bg-yellow-dark' : 'bg-teal-dark');
                    reputationBadgeEl.style.display = '';
                } else {
                    reputationBadgeEl.style.display = 'none';
                }

                statusBadgeEl.textContent = data.status_label;
                statusBadgeEl.className = 'badge rounded-s color-white font-10 ' + data.badge_class;

                nameEl.textContent = data.campaign_name;
                descriptionEl.textContent = data.campaign_description || '';

                if (data.feature_image_url) {
                    imageEl.src = data.feature_image_url;
                    imageWrap.style.display = '';
                } else {
                    imageWrap.style.display = 'none';
                }

                dateEl.textContent = data.date_label || '—';

                if (data.location_label) {
                    locationEl.textContent = data.location_label;
                    locationWrap.style.display = '';
                } else {
                    locationWrap.style.display = 'none';
                }

                const paymentDescription = data.payment_type === 'cash'
                    ? data.cash_description
                    : (data.payment_type === 'comped' ? data.comped_description : (data.cash_description || data.comped_description));

                paymentEl.textContent = paymentLabel(data.payment_type, data.cash_amount)
                    + (paymentDescription ? ' — ' + paymentDescription : '');

                if (data.guests_allowed > 0) {
                    guestsEl.textContent = '+' + data.guests_allowed + ' guest' + (data.guests_allowed === 1 ? '' : 's') + ' allowed';
                    guestsWrap.style.display = '';
                } else {
                    guestsWrap.style.display = 'none';
                }

                if (data.message) {
                    messageEl.textContent = data.message;
                    messageWrap.style.display = '';
                } else {
                    messageWrap.style.display = 'none';
                }

                visitWrap.style.display = 'none';

                if (data.can_accept_or_decline) {
                    inviteActionsBlock.style.display = '';
                    actionsRow.style.display = 'none';
                    noActionsEl.style.display = 'none';
                } else if (data.visit_id) {
                    inviteActionsBlock.style.display = 'none';
                    actionsRow.style.display = 'none';
                    noActionsEl.style.display = 'none';
                    visitWrap.style.display = '';
                    visitBtn.dataset.visitId = data.visit_id;
                    visitStatusText.textContent = {
                        proposed: 'A visit date has been proposed — respond to it below.',
                        scheduled: 'This visit is scheduled.',
                        completed: 'This visit is completed.',
                        cancelled: 'This visit was cancelled.',
                        no_show: 'This visit was marked as a no-show — a new date can still be proposed.',
                    }[data.visit_status] || '';
                    visitBtn.textContent = data.visit_status === 'completed' ? 'View Rating' : 'View Visit';
                } else if (data.can_cancel || data.can_chat) {
                    inviteActionsBlock.style.display = 'none';
                    actionsRow.style.display = '';
                    noActionsEl.style.display = 'none';
                    cancelCol.style.display = data.can_cancel ? '' : 'none';
                    chatCol.style.display = data.can_chat ? '' : 'none';
                } else {
                    inviteActionsBlock.style.display = 'none';
                    actionsRow.style.display = 'none';
                    noActionsEl.style.display = '';
                }
            })
            .catch(function () {
                AppToast.error('Could not load application details. Please try again.');
            });

        openMenu('menu-offer-detail');
    };

    businessEl.addEventListener('click', function (event) {
        event.preventDefault();

        if (businessEl.dataset.brandUsername) {
            Turbo.visit('/' + businessEl.dataset.brandUsername);
        }
    });

    chatBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (businessEl.dataset.conversationUrl) {
            Turbo.visit(businessEl.dataset.conversationUrl);
        }
    });

    visitChatBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (businessEl.dataset.conversationUrl) {
            Turbo.visit(businessEl.dataset.conversationUrl);
        }
    });

    // No explicit close of THIS sheet first — see application-detail-
    // sheet.blade.php's identical comment on its own visitBtn handler for
    // why (the target sheet's own openMenu() already deactivates
    // whatever's currently open).
    visitBtn.addEventListener('click', function (event) {
        event.preventDefault();

        const visitId = visitBtn.dataset.visitId;

        if (!visitId || typeof window.openVisitSheetForId !== 'function') {
            return;
        }

        window.openVisitSheetForId(visitId);
    });

    function decideInvite(status, button) {

        if (deciding || !activeApplicationId) {
            return;
        }

        deciding = true;
        const originalText = button.textContent;
        button.textContent = status === 'accepted' ? 'Accepting...' : (status === 'chat' ? 'Opening...' : 'Declining...');

        fetch('/offers/' + activeApplicationId + '/status', {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ status: status }),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {
                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Updated.');

                    // Accepting or choosing Chat both jump straight into
                    // the conversation with the brand — declining has
                    // nowhere useful to jump to, so it just reloads the
                    // list like Cancel does.
                    if (result.body.conversation_url) {
                        Turbo.visit(result.body.conversation_url);
                        return;
                    }

                    Turbo.visit(window.location.href, { action: 'replace' });
                    return;
                }

                deciding = false;
                button.textContent = originalText;
                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                deciding = false;
                button.textContent = originalText;
                AppToast.error('Something went wrong. Please try again.');
            });
    }

    acceptBtn.addEventListener('click', function (event) {
        event.preventDefault();
        decideInvite('accepted', acceptBtn);
    });

    declineBtn.addEventListener('click', function (event) {
        event.preventDefault();
        decideInvite('rejected', declineBtn);
    });

    inviteChatBtn.addEventListener('click', function (event) {
        event.preventDefault();
        decideInvite('chat', inviteChatBtn);
    });

    cancelBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (cancelling || !activeApplicationId) {
            return;
        }

        window.confirmAction({
            title: 'Withdraw this application?',
            body: 'This cannot be undone.',
            onConfirm: function () {
                cancelling = true;
                cancelBtn.textContent = 'Cancelling...';

                fetch('/offers/' + activeApplicationId, {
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
                            AppToast.success(result.body.message || 'Application cancelled.');
                            Turbo.visit(window.location.href, { action: 'replace' });
                            return;
                        }

                        cancelling = false;
                        cancelBtn.textContent = 'Withdraw';
                        AppToast.error(result.body.message || 'Something went wrong. Please try again.');
                    })
                    .catch(function () {
                        cancelling = false;
                        cancelBtn.textContent = 'Withdraw';
                        AppToast.error('Something went wrong. Please try again.');
                    });
            },
        });
    });

});
</script>
