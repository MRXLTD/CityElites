{{-- Applicant detail action-sheet (brand-side) — opened by tapping an
     application row on brand/applications/index.blade.php. Based on
     theme-source/component-action-sheets.html's "Option Bar"
     (#menu-option-1) for the action-button row specifically — a plain
     2-column Accept/Decline pair, matching that template's own
     No-cancel/Yes-proceed shape exactly — but, like campaign-detail-
     sheet.blade.php before it, skips Option Bar's fixed .menu-title
     (icon + eyebrow + h1) header in favour of a custom one built
     directly in .content, since an applicant's name/photo/context needs
     more room than that fixed slot allows.

     Accept/Decline/Chat mirrors offer-detail-sheet.blade.php's own
     Accept (full width) + Decline/Chat (paired row) layout exactly —
     Chat has the same unlock effect as Accept but doesn't touch the
     application's status, it's an explicit "let's talk before deciding"
     option. Shown only while pending AND this brand is the receiver
     (initiated_by !== 'brand' — a brand reviewing its own still-pending
     proactive offer only ever gets Decline, full width, no Accept/Chat,
     since that decision belongs to the invited influencer alone). The
     small "Chat with Applicant" link near the applicant's name is
     separate — navigation-only, shown once a conversation already
     exists (post-accept, or the influencer already chose Chat), same as
     offer-detail-sheet.blade.php's own persistent chat link.

     The applicant's name/photo are their own link to
     brand/influencers/show.blade.php (explicit request) — a plain <a>
     with its href set once the sheet's data loads, not a click-
     delegation trick, since it's a genuine full-page navigation.

     Single shared sheet, populated on demand via fetch — same
     convention as every other detail sheet in this app
     (window.openCampaignDetail, window.openOfferEditSheet, etc). --}}
<div id="menu-application-detail" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <a href="#" id="application-detail-profile-link" class="d-flex align-items-center mb-3" style="text-decoration:none;">
            <div class="rounded-sm me-3 gradient-highlight d-flex align-items-center justify-content-center" style="width:50px; height:50px; flex-shrink:0;">
                <ion-icon name="person" class="color-white" style="width:24px; height:24px;"></ion-icon>
            </div>
            <div>
                <p class="font-600 color-highlight mb-n1" id="application-detail-context">&nbsp;</p>
                <h1 class="mb-0 font-20 color-theme" id="application-detail-name">&nbsp;</h1>
                <span class="badge rounded-s color-white font-10" id="application-detail-badge" style="display:none;"></span>
            </div>
        </a>

        <a href="#" id="application-detail-chat-btn" class="d-inline-flex align-items-center mb-3" style="text-decoration:none; display:none;">
            <ion-icon name="chatbubbles-outline" class="color-highlight me-1" style="width:16px; height:16px;"></ion-icon>
            <span class="font-11 color-highlight">Chat with Applicant</span>
        </a>

        <div id="application-detail-cities-wrap" class="d-flex align-items-center mb-2" style="display:none;">
            <ion-icon name="location" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
            <p class="font-11 opacity-60 mb-0" id="application-detail-cities">&mdash;</p>
        </div>

        <div class="d-flex align-items-center mb-3">
            <ion-icon name="people" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
            <p class="font-11 opacity-60 mb-0" id="application-detail-reach">&mdash;</p>
        </div>

        <div id="application-detail-visit-location-wrap" class="d-flex align-items-center mb-3" style="display:none;">
            <ion-icon name="storefront" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
            <p class="font-11 opacity-60 mb-0" id="application-detail-visit-location">&mdash;</p>
        </div>

        <div id="application-detail-niches-wrap" class="mb-3" style="display:none;">
            <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Content Niches</p>
            <div id="application-detail-niches"></div>
        </div>

        <div class="divider mt-3 mb-3"></div>

        <div id="application-detail-message-wrap" style="display:none;">
            <p class="font-11 text-uppercase font-600 opacity-60 mb-1">Message from Applicant</p>
            <p class="mb-3" id="application-detail-message"></p>
        </div>

        <p class="font-11 color-theme opacity-60 mb-3" id="application-detail-no-message" style="display:none;">
            No personal message was included with this application.
        </p>

        {{-- Once accepted, the visit lifecycle takes over (see
             visit-schedule/visit-complete/visit-rate-sheet.blade.php) —
             this block only shows for a still-pending decision. --}}
        <div id="application-detail-decision-row" class="mb-3">
            <a href="#" id="application-detail-accept-btn" class="btn btn-full btn-m bg-green-dark font-600 rounded-s mb-2">Accept</a>
            <div class="row">
                <div class="col-6" id="application-detail-decline-col">
                    <a href="#" id="application-detail-decline-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Decline</a>
                </div>
                <div class="col-6" id="application-detail-chat-decision-col">
                    <a href="#" id="application-detail-chat-decision-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Chat</a>
                </div>
            </div>
        </div>

        {{-- Accepted, no visit proposed yet. --}}
        <div id="application-detail-propose-wrap" class="text-center mb-3" style="display:none;">
            <p class="font-11 opacity-70 mb-3">This application is accepted — propose a visit date to get started.</p>
            <a href="#" id="application-detail-propose-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s mb-2">Propose Visit Date</a>
            <a href="#" id="application-detail-cancel-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Cancel Offer</a>
        </div>

        {{-- Accepted, visit in progress (proposed/scheduled) or completed
             — one shared "open the right sheet" entry point, since
             visit-schedule-sheet.blade.php's own router already knows
             how to present whichever sub-state applies. --}}
        <div id="application-detail-visit-wrap" class="text-center mb-3" style="display:none;">
            <p class="font-11 opacity-70 mb-3" id="application-detail-visit-status-text"></p>
            <a href="#" id="application-detail-visit-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">View Visit</a>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const profileLink = document.getElementById('application-detail-profile-link');
    const contextEl = document.getElementById('application-detail-context');
    const nameEl = document.getElementById('application-detail-name');
    const badgeEl = document.getElementById('application-detail-badge');
    const chatBtn = document.getElementById('application-detail-chat-btn');
    const citiesWrap = document.getElementById('application-detail-cities-wrap');
    const citiesEl = document.getElementById('application-detail-cities');

    const visitLocationWrap = document.getElementById('application-detail-visit-location-wrap');
    const visitLocationEl = document.getElementById('application-detail-visit-location');
    const reachEl = document.getElementById('application-detail-reach');
    const nichesWrap = document.getElementById('application-detail-niches-wrap');
    const nichesEl = document.getElementById('application-detail-niches');
    const messageWrap = document.getElementById('application-detail-message-wrap');
    const messageEl = document.getElementById('application-detail-message');
    const noMessageEl = document.getElementById('application-detail-no-message');
    const decisionRow = document.getElementById('application-detail-decision-row');
    const acceptBtn = document.getElementById('application-detail-accept-btn');
    const declineBtn = document.getElementById('application-detail-decline-btn');
    const declineCol = document.getElementById('application-detail-decline-col');
    const chatDecisionBtn = document.getElementById('application-detail-chat-decision-btn');
    const chatDecisionCol = document.getElementById('application-detail-chat-decision-col');
    const proposeWrap = document.getElementById('application-detail-propose-wrap');
    const proposeBtn = document.getElementById('application-detail-propose-btn');
    const cancelBtn = document.getElementById('application-detail-cancel-btn');
    const visitWrap = document.getElementById('application-detail-visit-wrap');
    const visitStatusText = document.getElementById('application-detail-visit-status-text');
    const visitBtn = document.getElementById('application-detail-visit-btn');

    // This component exists on brand/applications/index.blade.php and
    // (for the offer_accepted chat event card) chat/show.blade.php, but
    // its DOMContentLoaded listener lives on the shared `document`
    // object, not on any of these elements — so it's reachable from
    // app-turbo.js's redispatch on ANY future Turbo navigation, not just
    // ones back to a page that actually includes it. Confirmed live:
    // "profileLink is null" thrown from here after navigating away,
    // meaning a stale firing landed on a page that never had this
    // markup at all. Every .addEventListener() call below would throw
    // the same way on whichever element happened to come first — bail
    // out entirely rather than assume presence, matching every other
    // sheet component in this app (openOtpSheet, confirmAction, etc.).
    if (!profileLink || !chatBtn || !acceptBtn || !declineBtn || !declineCol || !chatDecisionBtn || !chatDecisionCol || !proposeBtn || !cancelBtn || !visitBtn) {
        return;
    }

    let activeApplicationId = null;
    let activeInfluencerProfileId = null;
    let activeCampaignName = '';
    let activeInfluencerName = '';
    let activeConversationUrl = null;
    let updating = false;
    let cancelling = false;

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

    window.openApplicationDetail = function (applicationId) {

        activeApplicationId = applicationId;

        fetch('/applications/' + applicationId, {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }
                return response.json();
            })
            .then(function (data) {

                activeInfluencerProfileId = data.influencer_profile_id;
                activeCampaignName = data.campaign_name;
                activeInfluencerName = data.influencer_name;
                activeConversationUrl = data.conversation_url || null;
                profileLink.href = '/' + data.influencer_username;

                // Navigation-only — covers "a conversation already
                // exists" (post-accept, or the influencer already chose
                // Chat) independent of which decision-row state below is
                // currently shown.
                chatBtn.style.display = activeConversationUrl ? '' : 'none';

                contextEl.textContent = data.campaign_name + ' · ' + data.date_label;
                nameEl.textContent = data.influencer_name;

                if (data.influencer_reputation_badge) {
                    badgeEl.textContent = data.influencer_reputation_badge.label;
                    badgeEl.className = 'badge rounded-s color-white font-10 '
                        + (data.influencer_reputation_badge.tier === 'gold' ? 'bg-yellow-dark' : 'bg-teal-dark');
                    badgeEl.style.display = '';
                } else {
                    badgeEl.style.display = 'none';
                }

                if (data.cities && data.cities.length > 0) {
                    citiesEl.textContent = data.cities.join(', ');
                    citiesWrap.style.display = '';
                } else {
                    citiesWrap.style.display = 'none';
                }

                reachEl.textContent = data.reach > 0
                    ? Number(data.reach).toLocaleString() + ' followers'
                    : 'No follower count on file';

                if (data.location_label) {
                    visitLocationEl.textContent = data.location_label;
                    visitLocationWrap.style.display = '';
                } else {
                    visitLocationWrap.style.display = 'none';
                }

                if (data.niches && data.niches.length > 0) {
                    nichesEl.innerHTML = data.niches.map(function (niche) {
                        return '<span class="badge rounded-s bg-theme color-theme font-11 me-1 mb-1 py-2 px-3">' + escapeHtml(niche) + '</span>';
                    }).join('');
                    nichesWrap.style.display = '';
                } else {
                    nichesWrap.style.display = 'none';
                }

                if (data.message) {
                    messageEl.textContent = data.message;
                    messageWrap.style.display = '';
                    noMessageEl.style.display = 'none';
                } else {
                    messageWrap.style.display = 'none';
                    noMessageEl.style.display = '';
                }

                if (data.status === 'pending') {
                    decisionRow.style.display = '';
                    proposeWrap.style.display = 'none';
                    visitWrap.style.display = 'none';

                    // A brand can withdraw its own proactive offer
                    // (Decline, which the backend logs as "cancelled" —
                    // see BrandApplicationController::updateStatus()) but
                    // can never accept or chat about one themselves; that
                    // decision belongs to the invited influencer alone.
                    // Accept/Chat are only ever meaningful for an
                    // influencer's own self-submitted application, where
                    // this brand is the receiver.
                    // Expired (window passed, never decided): accepting is
                    // refused server-side, so only Decline is offered.
                    if (data.initiated_by === 'brand' || data.is_expired) {
                        acceptBtn.style.display = 'none';
                        chatDecisionCol.style.display = 'none';
                        declineCol.className = 'col-12';
                    } else {
                        acceptBtn.style.display = '';
                        chatDecisionCol.style.display = '';
                        declineCol.className = 'col-6';
                    }
                } else if (data.status === 'accepted' && !data.visit_id) {
                    decisionRow.style.display = 'none';
                    proposeWrap.style.display = '';
                    visitWrap.style.display = 'none';
                } else if (data.status === 'accepted' && data.visit_id) {
                    decisionRow.style.display = 'none';
                    proposeWrap.style.display = 'none';
                    visitWrap.style.display = '';

                    visitStatusText.textContent = {
                        proposed: 'A visit date has been proposed — waiting on a response.',
                        scheduled: 'This visit is scheduled.',
                        completed: 'This visit is completed.',
                        cancelled: 'This visit was cancelled.',
                        no_show: 'This visit was marked as a no-show — a new date can still be proposed.',
                    }[data.visit_status] || '';

                    visitBtn.textContent = data.visit_status === 'completed' ? 'View Rating' : 'View Visit';
                    visitBtn.dataset.visitId = data.visit_id;
                } else {
                    decisionRow.style.display = 'none';
                    proposeWrap.style.display = 'none';
                    visitWrap.style.display = 'none';
                }
            })
            .catch(function () {
                AppToast.error('Could not load applicant details. Please try again.');
            });

        openMenu('menu-application-detail');
    };

    // Guards against the same race the chat link below already guards
    // against: the sheet opens immediately (see openApplicationDetail),
    // but profileLink.href is only ever set once the fetch resolves —
    // still bare "href=#" until then. Tapping the name/photo before that
    // happens would otherwise hit the browser's default same-page "#"
    // handling (a harmless hash-only URL change with no real navigation)
    // instead of Turbo picking up a real link. Once the href is set this
    // is a no-op and the click proceeds as a normal Turbo-intercepted
    // navigation.
    profileLink.addEventListener('click', function (event) {
        if (!activeInfluencerProfileId) {
            event.preventDefault();
        }
    });

    chatBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (!activeConversationUrl) {
            return;
        }

        Turbo.visit(activeConversationUrl);
    });

    // Deliberately no explicit close of THIS sheet before opening the
    // next one — each target sheet's own openMenu() already deactivates
    // whatever else is currently .menu-active as part of activating
    // itself (same pattern every other sheet transition in this app
    // relies on already). Explicitly closing first and then opening a
    // different sheet in the same tick raced against vendor's own
    // close-transition handling and left the next sheet mispositioned —
    // confirmed live.
    proposeBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (!activeApplicationId || typeof window.openVisitScheduleSheetForApplication !== 'function') {
            return;
        }

        window.openVisitScheduleSheetForApplication(activeApplicationId, activeCampaignName, activeInfluencerName);
    });

    cancelBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (cancelling || !activeApplicationId) {
            return;
        }

        window.confirmAction({
            title: 'Cancel this offer?',
            body: 'This withdraws the accepted offer and notifies ' + (activeInfluencerName || 'the influencer') + '. This cannot be undone.',
            onConfirm: function () {
                cancelling = true;
                cancelBtn.textContent = 'Cancelling...';

                fetch('/applications/' + activeApplicationId, {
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
                            AppToast.success(result.body.message || 'Offer cancelled.');
                            Turbo.visit(window.location.href, { action: 'replace' });
                            return;
                        }

                        cancelling = false;
                        cancelBtn.textContent = 'Cancel Offer';
                        AppToast.error(result.body.message || 'Something went wrong. Please try again.');
                    })
                    .catch(function () {
                        cancelling = false;
                        cancelBtn.textContent = 'Cancel Offer';
                        AppToast.error('Something went wrong. Please try again.');
                    });
            },
        });
    });

    visitBtn.addEventListener('click', function (event) {
        event.preventDefault();

        const visitId = visitBtn.dataset.visitId;

        if (!visitId || typeof window.openVisitSheetForId !== 'function') {
            return;
        }

        window.openVisitSheetForId(visitId);
    });

    function updateStatus(status, button) {

        if (updating || !activeApplicationId) {
            return;
        }

        updating = true;

        const originalText = button.textContent;
        button.textContent = '...';

        fetch('/applications/' + activeApplicationId + '/status', {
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

                updating = false;
                button.textContent = originalText;

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Updated.');

                    // Accepting jumps straight into a conversation with
                    // the influencer, per explicit request — declining
                    // has nowhere useful to jump to, so it just reloads
                    // the list like every other status change in this
                    // app already does.
                    if (result.body.conversation_url) {
                        Turbo.visit(result.body.conversation_url);
                        return;
                    }

                    Turbo.visit(window.location.href, { action: 'replace' });
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                updating = false;
                button.textContent = originalText;
                AppToast.error('Something went wrong. Please try again.');
            });
    }

    acceptBtn.addEventListener('click', function (event) {
        event.preventDefault();
        updateStatus('accepted', acceptBtn);
    });

    declineBtn.addEventListener('click', function (event) {
        event.preventDefault();
        updateStatus('rejected', declineBtn);
    });

    chatDecisionBtn.addEventListener('click', function (event) {
        event.preventDefault();
        updateStatus('chat', chatDecisionBtn);
    });

});
</script>
