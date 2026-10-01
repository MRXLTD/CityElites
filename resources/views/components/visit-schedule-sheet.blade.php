{{-- Visit scheduling sheet — shared by both sides, role-conditional.
     Covers: no visit yet (brand's initial "Propose Visit"), a pending
     proposal (accept / propose an alternative / cancel & withdraw, shown
     to whichever side did NOT make the current proposal — the proposer
     sees a waiting state with their own propose-again/cancel options), a
     scheduled visit whose date hasn't arrived yet (info + cancel only —
     once the date arrives, visit-complete-sheet takes over), and a
     cancelled visit (terminal — see VisitController::cancel(), which
     also rejects the underlying Application). Same "single shared sheet,
     populated via fetch" convention as every other detail sheet in this
     app. Reachable from application-detail-sheet.blade.php/offer-detail-
     sheet.blade.php AND from a clickable visit_proposed/visit_scheduled/
     visit_cancelled chat event card (see window.openVisitSheetForId
     below, the shared router every visit card's click handler calls).
     Rendered as an action MODAL (menu-box-modal), not a bottom sheet —
     see CLAUDE.md's "Action sheets redesigned as action modals /
     drawer-corner fix" entry for why (matches theme-source's own
     component-action-modals.html #menu-maps pattern, same as this app's
     existing chat/show.blade.php #menu-chat-location/#menu-chat-image
     modals). --}}
<div id="menu-visit-schedule" class="menu menu-box-modal rounded-m visit-action-modal" data-menu-width="350">
    <div class="menu-title">
        <p class="color-highlight" id="visit-schedule-context">&nbsp;</p>
        <h1 id="visit-schedule-title">&nbsp;</h1>
        <a href="#" class="close-menu"><ion-icon name="close-circle"></ion-icon></a>
    </div>
    <div class="content mt-n2">

        {{-- No visit yet — brand's initial proposal form. --}}
        <div id="visit-schedule-propose-block" style="display:none;">
            <p class="font-11 opacity-70 mb-2">Propose a date for this visit — it doesn't need to fall within the offer's original window.</p>
            <div class="input-style has-borders mb-3">
                <input type="date" id="visit-schedule-date-input" class="form-control">
                <label>Visit Date</label>
            </div>
            <a href="#" id="visit-schedule-propose-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Propose Date</a>
        </div>

        {{-- A proposal is pending and I made it — waiting on the other party. --}}
        <div id="visit-schedule-waiting-block" style="display:none;">
            <p class="mb-3" id="visit-schedule-waiting-text"></p>
            <a href="#" id="visit-schedule-reproposal-toggle" class="d-inline-flex align-items-center mb-3" style="text-decoration:none;">
                <ion-icon name="calendar-outline" class="color-highlight me-1" style="width:16px; height:16px;"></ion-icon>
                <span class="font-11 color-highlight">Propose a Different Date</span>
            </a>
            <div id="visit-schedule-reproposal-form" style="display:none;">
                <div class="input-style has-borders mb-3">
                    <input type="date" id="visit-schedule-reproposal-date" class="form-control">
                    <label>New Visit Date</label>
                </div>
                <a href="#" id="visit-schedule-reproposal-submit" class="btn btn-full btn-m bg-highlight font-600 rounded-s mb-3">Send New Proposal</a>
            </div>
            <a href="#" id="visit-schedule-waiting-cancel-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Cancel &amp; Withdraw</a>
        </div>

        {{-- A proposal is pending and it's the other party's date — I get to respond. --}}
        <div id="visit-schedule-respond-block" style="display:none;">
            <p class="mb-3" id="visit-schedule-respond-text"></p>
            <a href="#" id="visit-schedule-accept-btn" class="btn btn-full btn-m bg-green-dark font-600 rounded-s mb-2">Accept</a>
            {{-- Only shown for a RESCHEDULE request (previous_scheduled_date
                 set) — a first-time proposal has no confirmed date to fall
                 back to, so it keeps its existing accept-or-counter-
                 propose-or-cancel-only design (see VisitController::
                 declineReschedule()'s own docblock). Declining reverts to
                 the date that was already confirmed, rather than ending
                 the collaboration the way Cancel & Withdraw does. --}}
            <a href="#" id="visit-schedule-decline-reschedule-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s mb-2" style="display:none;">Decline &mdash; Keep Original Date</a>
            <a href="#" id="visit-schedule-alternative-toggle" class="d-inline-flex align-items-center mb-3" style="text-decoration:none;">
                <ion-icon name="calendar-outline" class="color-highlight me-1" style="width:16px; height:16px;"></ion-icon>
                <span class="font-11 color-highlight">Propose an Alternative Date</span>
            </a>
            <div id="visit-schedule-alternative-form" style="display:none;">
                <div class="input-style has-borders mb-3">
                    <input type="date" id="visit-schedule-alternative-date" class="form-control">
                    <label>Alternative Visit Date</label>
                </div>
                <a href="#" id="visit-schedule-alternative-submit" class="btn btn-full btn-m bg-highlight font-600 rounded-s mb-3">Send Alternative Date</a>
            </div>
            <a href="#" id="visit-schedule-respond-cancel-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Cancel &amp; Withdraw</a>
        </div>

        {{-- Scheduled, date still ahead. --}}
        <div id="visit-schedule-upcoming-block" style="display:none;">
            <div class="d-flex align-items-center mb-3">
                <ion-icon name="calendar" class="color-blue-dark me-1" style="width:18px; height:18px;"></ion-icon>
                <p class="font-11 opacity-70 mb-0">Visit scheduled for <strong id="visit-schedule-upcoming-date"></strong></p>
            </div>
            {{-- Re-proposing while already 'scheduled' is what
                 VisitController::propose() detects as a reschedule request
                 (previous_scheduled_date gets set, event card/notification
                 read differently) — same submitPropose() call as every
                 other propose-a-date form in this sheet, no separate
                 endpoint needed for the request side itself. --}}
            <a href="#" id="visit-schedule-reschedule-toggle" class="d-inline-flex align-items-center mb-3" style="text-decoration:none;">
                <ion-icon name="calendar-outline" class="color-highlight me-1" style="width:16px; height:16px;"></ion-icon>
                <span class="font-11 color-highlight">Propose a Different Date</span>
            </a>
            <div id="visit-schedule-reschedule-form" style="display:none;">
                <div class="input-style has-borders mb-3">
                    <input type="date" id="visit-schedule-reschedule-date" class="form-control">
                    <label>New Visit Date</label>
                </div>
                <a href="#" id="visit-schedule-reschedule-submit" class="btn btn-full btn-m bg-highlight font-600 rounded-s mb-3">Send Reschedule Request</a>
            </div>
            <a href="#" id="visit-schedule-upcoming-cancel-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Cancel &amp; Withdraw</a>
        </div>

        {{-- Cancelled — terminal, no actions (the Application itself was rejected). --}}
        <p class="font-11 color-theme opacity-60 mb-0 text-center" id="visit-schedule-cancelled-block" style="display:none;">
            This visit was cancelled and the application withdrawn.
        </p>

        {{-- No-show — NOT terminal, unlike cancelled: the application stays
             intact and a new date can still be proposed (see
             VisitController::propose()'s own no_show allowance). --}}
        <div id="visit-schedule-noshow-block" style="display:none;">
            <div class="d-flex align-items-center mb-3">
                <ion-icon name="alert-circle" class="color-orange-dark me-1" style="width:18px; height:18px;"></ion-icon>
                <p class="font-11 opacity-70 mb-0">This visit was marked as a no-show.</p>
            </div>
            <div class="input-style has-borders mb-3">
                <input type="date" id="visit-schedule-noshow-date-input" class="form-control">
                <label>New Visit Date</label>
            </div>
            <a href="#" id="visit-schedule-noshow-propose-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Propose New Date</a>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const contextEl = document.getElementById('visit-schedule-context');
    const titleEl = document.getElementById('visit-schedule-title');

    const proposeBlock = document.getElementById('visit-schedule-propose-block');
    const dateInput = document.getElementById('visit-schedule-date-input');
    const proposeBtn = document.getElementById('visit-schedule-propose-btn');

    const waitingBlock = document.getElementById('visit-schedule-waiting-block');
    const waitingText = document.getElementById('visit-schedule-waiting-text');
    const reproposalToggle = document.getElementById('visit-schedule-reproposal-toggle');
    const reproposalForm = document.getElementById('visit-schedule-reproposal-form');
    const reproposalDate = document.getElementById('visit-schedule-reproposal-date');
    const reproposalSubmit = document.getElementById('visit-schedule-reproposal-submit');
    const waitingCancelBtn = document.getElementById('visit-schedule-waiting-cancel-btn');

    const respondBlock = document.getElementById('visit-schedule-respond-block');
    const respondText = document.getElementById('visit-schedule-respond-text');
    const acceptBtn = document.getElementById('visit-schedule-accept-btn');
    const declineRescheduleBtn = document.getElementById('visit-schedule-decline-reschedule-btn');
    const alternativeToggle = document.getElementById('visit-schedule-alternative-toggle');
    const alternativeForm = document.getElementById('visit-schedule-alternative-form');
    const alternativeDate = document.getElementById('visit-schedule-alternative-date');
    const alternativeSubmit = document.getElementById('visit-schedule-alternative-submit');
    const respondCancelBtn = document.getElementById('visit-schedule-respond-cancel-btn');

    const upcomingBlock = document.getElementById('visit-schedule-upcoming-block');
    const upcomingDateEl = document.getElementById('visit-schedule-upcoming-date');
    const rescheduleToggle = document.getElementById('visit-schedule-reschedule-toggle');
    const rescheduleForm = document.getElementById('visit-schedule-reschedule-form');
    const rescheduleDate = document.getElementById('visit-schedule-reschedule-date');
    const rescheduleSubmit = document.getElementById('visit-schedule-reschedule-submit');
    const upcomingCancelBtn = document.getElementById('visit-schedule-upcoming-cancel-btn');

    const cancelledBlock = document.getElementById('visit-schedule-cancelled-block');

    const noshowBlock = document.getElementById('visit-schedule-noshow-block');
    const noshowDateInput = document.getElementById('visit-schedule-noshow-date-input');
    const noshowProposeBtn = document.getElementById('visit-schedule-noshow-propose-btn');

    if (!proposeBtn || !acceptBtn || !declineRescheduleBtn || !waitingCancelBtn || !respondCancelBtn
        || !rescheduleToggle || !rescheduleSubmit || !upcomingCancelBtn || !noshowProposeBtn) {
        return;
    }

    // VisitController::propose() rejects past dates (after_or_equal:today)
    // — mirror that in every picker here so a past day can't be chosen at
    // all, instead of only failing with a toast after submitting. Local
    // date parts, not toISOString() (UTC could be a day off).
    (function () {
        const now = new Date();
        const today = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        document.querySelectorAll('#menu-visit-schedule input[type="date"]').forEach(function (input) {
            input.min = today;
        });
    })();

    let activeApplicationId = null;
    let activeVisitId = null;
    let busy = false;

    const allBlocks = [proposeBlock, waitingBlock, respondBlock, upcomingBlock, cancelledBlock, noshowBlock];

    function showOnly(block) {
        allBlocks.forEach(function (b) { b.style.display = b === block ? '' : 'none'; });
    }

    function openMenu() {
        const menu = document.getElementById('menu-visit-schedule');
        const hider = document.querySelector('.menu-hider');

        if (!menu || !hider) {
            return;
        }

        document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
        menu.classList.add('menu-active');
        hider.classList.add('menu-active');
    }

    function formatDate(isoDate) {
        if (!isoDate) return '';
        const parts = isoDate.split('-');
        const d = new Date(Date.UTC(parts[0], parts[1] - 1, parts[2]));
        return d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric', timeZone: 'UTC' });
    }

    function renderFromVisitData(data) {
        activeVisitId = data.id;
        activeApplicationId = data.application_id;

        contextEl.textContent = data.campaign_name;
        titleEl.textContent = data.is_brand ? data.influencer_name : data.business_name;

        reproposalForm.style.display = 'none';
        alternativeForm.style.display = 'none';
        rescheduleForm.style.display = 'none';

        if (data.status === 'cancelled') {
            showOnly(cancelledBlock);
            return;
        }

        if (data.status === 'completed') {
            // Shouldn't normally route here (the router sends completed
            // visits to the rate sheet instead) — defensive fallback only.
            if (typeof window.openVisitRateSheet === 'function') {
                window.openVisitRateSheet(data.id, data);
            }
            return;
        }

        if (data.status === 'scheduled') {
            if (data.is_visit_date_reached && typeof window.openVisitCompleteSheet === 'function') {
                window.openVisitCompleteSheet(data.id, data);
                return;
            }

            upcomingDateEl.textContent = formatDate(data.scheduled_date);
            showOnly(upcomingBlock);
            return;
        }

        if (data.status === 'no_show') {
            noshowDateInput.value = '';
            showOnly(noshowBlock);
            return;
        }

        // status === 'proposed'
        const iProposed = (data.is_brand && data.proposed_by_brand) || (!data.is_brand && !data.proposed_by_brand);
        const isReschedule = !!data.previous_scheduled_date;
        const otherPartyName = data.is_brand ? data.influencer_name : data.business_name;

        if (iProposed) {
            waitingText.textContent = isReschedule
                ? 'Waiting for a response to your reschedule request — from ' + formatDate(data.previous_scheduled_date) + ' to ' + formatDate(data.proposed_date) + '.'
                : 'Waiting for a response to your proposed visit date of ' + formatDate(data.proposed_date) + '.';
            showOnly(waitingBlock);
        } else {
            respondText.textContent = isReschedule
                ? otherPartyName + ' requested rescheduling — from ' + formatDate(data.previous_scheduled_date) + ' to ' + formatDate(data.proposed_date) + '.'
                : otherPartyName + ' proposed a visit for ' + formatDate(data.proposed_date) + '.';
            declineRescheduleBtn.style.display = isReschedule ? '' : 'none';
            showOnly(respondBlock);
        }
    }

    function fetchVisit(visitId) {
        return fetch('/visits/' + visitId, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { if (!r.ok) throw new Error('Request failed'); return r.json(); });
    }

    // Entry point for an application that has no Visit yet at all — the
    // brand's very first "Propose Visit" tap.
    window.openVisitScheduleSheetForApplication = function (applicationId, campaignName, otherPartyName) {
        activeApplicationId = applicationId;
        activeVisitId = null;

        contextEl.textContent = campaignName || '';
        titleEl.textContent = otherPartyName || '';
        dateInput.value = '';

        showOnly(proposeBlock);
        openMenu();
    };

    // Entry point for an existing Visit — either called directly (with a
    // prefetched payload, e.g. from the shared router below) or with just
    // an id (fetches itself).
    window.openVisitScheduleSheet = function (visitId, prefetchedData) {
        openMenu();

        if (prefetchedData) {
            renderFromVisitData(prefetchedData);
            return;
        }

        fetchVisit(visitId).then(renderFromVisitData).catch(function () {
            AppToast.error('Could not load this visit. Please try again.');
        });
    };

    // Shared router — every clickable chat event card (visit_proposed/
    // visit_scheduled/visit_cancelled/visit_completed) calls this exact
    // function regardless of which sheet ends up opening; it fetches once
    // and dispatches based on the visit's current status, so a card
    // logged when a visit was 'proposed' still opens the right sheet
    // later even if the visit has since moved on to 'scheduled' or
    // 'completed' by the time it's tapped.
    window.openVisitSheetForId = function (visitId) {
        fetchVisit(visitId).then(function (data) {
            if (data.status === 'completed') {
                // An 'advertisement' offer routes through content
                // approval first, whenever THIS viewer still has a
                // content action outstanding (influencer: nothing
                // submitted yet or changes were requested; brand: a
                // submission is pending their review) — rating stays
                // reachable independently of content approval (see
                // visit-content-sheet.blade.php's own "Continue" handoff),
                // this only decides which sheet a reopen lands on first.
                const needsContentAction = data.requires_content_approval && (
                    (data.is_brand && data.content_status === 'pending')
                    || (!data.is_brand && data.content_status !== 'approved' && data.content_status !== 'pending')
                );

                if (needsContentAction && typeof window.openVisitContentSheet === 'function') {
                    window.openVisitContentSheet(data.id, data);
                    return;
                }

                if (typeof window.openVisitRateSheet === 'function') {
                    window.openVisitRateSheet(data.id, data);
                    return;
                }
            }

            if (data.status === 'scheduled' && data.is_visit_date_reached && typeof window.openVisitCompleteSheet === 'function') {
                window.openVisitCompleteSheet(data.id, data);
                return;
            }

            window.openVisitScheduleSheet(data.id, data);
        }).catch(function () {
            AppToast.error('Could not load this visit. Please try again.');
        });
    };

    function submitPropose(dateValue, button) {
        if (busy || !activeApplicationId || !dateValue) {
            if (!dateValue) AppToast.error('Please choose a date.');
            return;
        }

        busy = true;
        const originalText = button.textContent;
        button.textContent = 'Sending...';

        fetch('/applications/' + activeApplicationId + '/visit/propose', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ date: dateValue }),
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                busy = false;
                button.textContent = originalText;

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Sent!');
                    document.querySelector('#menu-visit-schedule .close-menu').click();
                    Turbo.visit(window.location.href, { action: 'replace' });
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                busy = false;
                button.textContent = originalText;
                AppToast.error('Something went wrong. Please try again.');
            });
    }

    proposeBtn.addEventListener('click', function (event) {
        event.preventDefault();
        submitPropose(dateInput.value, proposeBtn);
    });

    reproposalToggle.addEventListener('click', function (event) {
        event.preventDefault();
        reproposalForm.style.display = reproposalForm.style.display === 'none' ? '' : 'none';
    });

    reproposalSubmit.addEventListener('click', function (event) {
        event.preventDefault();
        submitPropose(reproposalDate.value, reproposalSubmit);
    });

    alternativeToggle.addEventListener('click', function (event) {
        event.preventDefault();
        alternativeForm.style.display = alternativeForm.style.display === 'none' ? '' : 'none';
    });

    alternativeSubmit.addEventListener('click', function (event) {
        event.preventDefault();
        submitPropose(alternativeDate.value, alternativeSubmit);
    });

    rescheduleToggle.addEventListener('click', function (event) {
        event.preventDefault();
        rescheduleForm.style.display = rescheduleForm.style.display === 'none' ? '' : 'none';
    });

    rescheduleSubmit.addEventListener('click', function (event) {
        event.preventDefault();
        submitPropose(rescheduleDate.value, rescheduleSubmit);
    });

    acceptBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (busy || !activeVisitId) return;

        busy = true;
        acceptBtn.textContent = 'Scheduling...';

        fetch('/visits/' + activeVisitId + '/accept', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                busy = false;
                acceptBtn.textContent = 'Accept';

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Scheduled!');
                    document.querySelector('#menu-visit-schedule .close-menu').click();
                    Turbo.visit(window.location.href, { action: 'replace' });
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                busy = false;
                acceptBtn.textContent = 'Accept';
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    declineRescheduleBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (busy || !activeVisitId) return;

        busy = true;
        const originalText = declineRescheduleBtn.textContent;
        declineRescheduleBtn.textContent = 'Declining...';

        fetch('/visits/' + activeVisitId + '/decline-reschedule', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                busy = false;
                declineRescheduleBtn.textContent = originalText;

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Reschedule declined.');
                    document.querySelector('#menu-visit-schedule .close-menu').click();
                    Turbo.visit(window.location.href, { action: 'replace' });
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                busy = false;
                declineRescheduleBtn.textContent = originalText;
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    function submitCancel(button) {
        if (busy || !activeVisitId) return;

        busy = true;
        const originalText = button.textContent;
        button.textContent = 'Cancelling...';

        fetch('/visits/' + activeVisitId + '/cancel', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                busy = false;
                button.textContent = originalText;

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Cancelled.');
                    document.querySelector('#menu-visit-schedule .close-menu').click();
                    Turbo.visit(window.location.href, { action: 'replace' });
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                busy = false;
                button.textContent = originalText;
                AppToast.error('Something went wrong. Please try again.');
            });
    }

    noshowProposeBtn.addEventListener('click', function (event) {
        event.preventDefault();
        submitPropose(noshowDateInput.value, noshowProposeBtn);
    });

    waitingCancelBtn.addEventListener('click', function (event) { event.preventDefault(); submitCancel(waitingCancelBtn); });
    respondCancelBtn.addEventListener('click', function (event) { event.preventDefault(); submitCancel(respondCancelBtn); });
    upcomingCancelBtn.addEventListener('click', function (event) { event.preventDefault(); submitCancel(upcomingCancelBtn); });

});
</script>
