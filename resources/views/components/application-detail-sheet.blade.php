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

     Chat is deliberately NOT one of the two main buttons — the two main
     buttons stay a plain Accept/Decline pair. It's a small separate link
     near the applicant's name instead, now wired to the real chat
     feature (find-or-create the conversation with this influencer,
     same as Accept does, then jump straight into it).

     The applicant's name/photo are their own link to
     brand/influencers/show.blade.php (explicit request) — a plain <a>
     with its href set once the sheet's data loads, not a click-
     delegation trick, since it's a genuine full-page navigation.

     Single shared sheet, populated on demand via fetch — same
     convention as every other detail sheet in this app
     (window.openCampaignDetail, window.openOfferEditSheet, etc). --}}
<div id="menu-application-detail" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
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
            </div>
        </a>

        <a href="#" id="application-detail-chat-btn" class="d-inline-flex align-items-center mb-3" style="text-decoration:none;">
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
             this row only shows for a still-pending decision. --}}
        <div class="row mb-0" id="application-detail-decision-row">
            <div class="col-6" id="application-detail-accept-col">
                <a href="#" id="application-detail-accept-btn" class="btn btn-full btn-m bg-green-dark font-600 rounded-s">Accept</a>
            </div>
            <div class="col-6" id="application-detail-decline-col">
                <a href="#" id="application-detail-decline-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Decline</a>
            </div>
        </div>

        {{-- Accepted, no visit proposed yet. --}}
        <div id="application-detail-propose-wrap" class="text-center" style="display:none;">
            <p class="font-11 opacity-70 mb-3">This application is accepted — propose a visit date to get started.</p>
            <a href="#" id="application-detail-propose-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Propose Visit Date</a>
        </div>

        {{-- Accepted, visit in progress (proposed/scheduled) or completed
             — one shared "open the right sheet" entry point, since
             visit-schedule-sheet.blade.php's own router already knows
             how to present whichever sub-state applies. --}}
        <div id="application-detail-visit-wrap" class="text-center" style="display:none;">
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
    const acceptCol = document.getElementById('application-detail-accept-col');
    const declineCol = document.getElementById('application-detail-decline-col');
    const proposeWrap = document.getElementById('application-detail-propose-wrap');
    const proposeBtn = document.getElementById('application-detail-propose-btn');
    const visitWrap = document.getElementById('application-detail-visit-wrap');
    const visitStatusText = document.getElementById('application-detail-visit-status-text');
    const visitBtn = document.getElementById('application-detail-visit-btn');

    // This component only exists on brand/applications/index.blade.php,
    // but its DOMContentLoaded listener lives on the shared `document`
    // object, not on any of these elements — so it's reachable from
    // app-turbo.js's redispatch on ANY future Turbo navigation, not just
    // ones back to this exact page. Confirmed live: "profileLink is
    // null" thrown from here after navigating away, meaning a stale
    // firing landed on a page that never had this markup at all. Every
    // .addEventListener() call below would throw the same way on
    // whichever element happened to come first — bail out entirely
    // rather than assume presence, matching every other sheet component
    // in this app (openOtpSheet, confirmAction, etc.).
    if (!profileLink || !chatBtn || !acceptBtn || !declineBtn || !acceptCol || !declineCol || !proposeBtn || !visitBtn) {
        return;
    }

    let activeApplicationId = null;
    let activeInfluencerProfileId = null;
    let activeCampaignName = '';
    let activeInfluencerName = '';
    let updating = false;

    // Submits a real POST (Turbo intercepts it like any other form) to
    // find-or-create the conversation with this influencer and land on
    // it — shared by both the Accept button's follow-up redirect target
    // AND the "Chat with Applicant" link, which needs to work even
    // before an application has been accepted.
    function goToConversationWith(influencerProfileId) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = '/influencers/' + influencerProfileId + '/message';
        form.style.display = 'none';

        const token = document.createElement('input');
        token.type = 'hidden';
        token.name = '_token';
        token.value = '{{ csrf_token() }}';
        form.appendChild(token);

        document.body.appendChild(form);
        form.submit();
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
                profileLink.href = '/' + data.influencer_username;

                contextEl.textContent = data.campaign_name + ' · ' + data.date_label;
                nameEl.textContent = data.influencer_name;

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
                    // can never accept one themselves; that decision
                    // belongs to the invited influencer alone. Accept is
                    // only ever meaningful for an influencer's own
                    // self-submitted application.
                    if (data.initiated_by === 'brand') {
                        acceptCol.style.display = 'none';
                        declineCol.className = 'col-12';
                    } else {
                        acceptCol.style.display = '';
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

        if (!activeInfluencerProfileId) {
            return;
        }

        goToConversationWith(activeInfluencerProfileId);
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

});
</script>
