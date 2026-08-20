{{-- Advertisement content-approval sheet — only reachable for a completed
     visit whose offer is collaboration_type === 'advertisement'
     (Visit::requiresContentApproval()); a 'review' offer never opens this,
     going straight from completed to rating instead, unchanged. Same
     "single shared sheet, populated via the existing GET /visits/{id}
     fetch" convention as every other visit sheet — reachable from the
     post-completion handoff in visit-complete-sheet.blade.php (brand,
     right after scanning/PIN-matching) and from the shared
     window.openVisitSheetForId router in visit-schedule-sheet.blade.php
     (either party, tapping a content_submitted/content_approved/
     content_changes_requested event card, or reopening a completed visit
     from application-detail-sheet.blade.php/offer-detail-sheet.blade.php
     while their own content action is still outstanding). Rendered as
     an action MODAL (menu-box-modal), not a bottom sheet — see
     CLAUDE.md's "Action sheets redesigned as action modals /
     drawer-corner fix" entry for why. --}}
<div id="menu-visit-content" class="menu menu-box-modal rounded-m visit-action-modal" data-menu-width="350">
    <div class="menu-title">
        <p class="color-highlight" id="visit-content-context">&nbsp;</p>
        <h1>Content Approval</h1>
        <a href="#" class="close-menu"><ion-icon name="close-circle"></ion-icon></a>
    </div>
    <div class="content mt-n2">

        {{-- Influencer: nothing submitted yet, or resubmitting after changes were requested. --}}
        <div id="visit-content-inf-form-block" style="display:none;">
            <p class="font-11 color-orange-dark mb-3" id="visit-content-inf-review-note" style="display:none;"></p>
            <p class="font-11 opacity-70 mb-2">Share a link to the posted content, a note describing it, or both.</p>
            <div class="input-style has-borders mb-3">
                <input type="url" id="visit-content-url-input" class="form-control" placeholder="https://...">
                <label>Content Link (optional)</label>
            </div>
            <div class="input-style has-borders mb-3">
                <textarea id="visit-content-note-input" class="form-control" rows="3" placeholder="e.g. Posted as an Instagram Story on..."></textarea>
                <label>Note (optional)</label>
            </div>
            <a href="#" id="visit-content-submit-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Submit for Review</a>
        </div>

        {{-- Influencer: submitted, waiting on the brand. --}}
        <div id="visit-content-inf-pending-block" style="display:none;" class="text-center">
            <ion-icon name="hourglass-outline" class="color-highlight mb-2" style="width:40px; height:40px;"></ion-icon>
            <p class="font-13 opacity-70 mb-0">Your content is submitted and waiting for the brand's review.</p>
        </div>

        {{-- Influencer: approved. --}}
        <div id="visit-content-inf-approved-block" style="display:none;" class="text-center">
            <ion-icon name="checkmark-circle" class="color-green-dark mb-2" style="width:40px; height:40px;"></ion-icon>
            <p class="font-13 opacity-70 mb-3">Your content was approved!</p>
            <a href="#" id="visit-content-continue-btn" class="btn btn-full btn-m bg-highlight font-600 rounded-s">Continue</a>
        </div>

        {{-- Brand: nothing submitted yet. --}}
        <p class="font-11 color-theme opacity-60 mb-0 text-center" id="visit-content-brand-waiting-block" style="display:none;">
            Waiting for the influencer to submit their content for review.
        </p>

        {{-- Brand: a submission is pending review. --}}
        <div id="visit-content-brand-review-block" style="display:none;">
            <div class="mb-3" id="visit-content-brand-url-wrap" style="display:none;">
                <p class="font-11 text-uppercase font-600 opacity-60 mb-1">Content Link</p>
                <a href="#" id="visit-content-brand-url-link" target="_blank" rel="noopener" class="font-12 color-highlight" style="word-break:break-all;"></a>
            </div>
            <div class="mb-3" id="visit-content-brand-note-wrap" style="display:none;">
                <p class="font-11 text-uppercase font-600 opacity-60 mb-1">Note</p>
                <p class="font-12 opacity-80 mb-0" id="visit-content-brand-note-text"></p>
            </div>
            <div class="input-style has-borders mb-3">
                <textarea id="visit-content-brand-review-note-input" class="form-control" rows="2" placeholder="Optional — what needs to change?"></textarea>
                <label>Feedback (optional)</label>
            </div>
            <a href="#" id="visit-content-approve-btn" class="btn btn-full btn-m bg-green-dark font-600 rounded-s mb-2">Approve</a>
            <a href="#" id="visit-content-request-changes-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Request Changes</a>
        </div>

        {{-- Brand: already resolved (approved or changes requested). --}}
        <div id="visit-content-brand-resolved-block" style="display:none;" class="text-center">
            <ion-icon id="visit-content-brand-resolved-icon" name="checkmark-circle" class="color-green-dark mb-2" style="width:40px; height:40px;"></ion-icon>
            <p class="font-13 opacity-70 mb-0" id="visit-content-brand-resolved-text"></p>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const contextEl = document.getElementById('visit-content-context');

    const infFormBlock = document.getElementById('visit-content-inf-form-block');
    const infReviewNote = document.getElementById('visit-content-inf-review-note');
    const urlInput = document.getElementById('visit-content-url-input');
    const noteInput = document.getElementById('visit-content-note-input');
    const submitBtn = document.getElementById('visit-content-submit-btn');

    const infPendingBlock = document.getElementById('visit-content-inf-pending-block');

    const infApprovedBlock = document.getElementById('visit-content-inf-approved-block');
    const continueBtn = document.getElementById('visit-content-continue-btn');

    const brandWaitingBlock = document.getElementById('visit-content-brand-waiting-block');

    const brandReviewBlock = document.getElementById('visit-content-brand-review-block');
    const brandUrlWrap = document.getElementById('visit-content-brand-url-wrap');
    const brandUrlLink = document.getElementById('visit-content-brand-url-link');
    const brandNoteWrap = document.getElementById('visit-content-brand-note-wrap');
    const brandNoteText = document.getElementById('visit-content-brand-note-text');
    const brandReviewNoteInput = document.getElementById('visit-content-brand-review-note-input');
    const approveBtn = document.getElementById('visit-content-approve-btn');
    const requestChangesBtn = document.getElementById('visit-content-request-changes-btn');

    const brandResolvedBlock = document.getElementById('visit-content-brand-resolved-block');
    const brandResolvedIcon = document.getElementById('visit-content-brand-resolved-icon');
    const brandResolvedText = document.getElementById('visit-content-brand-resolved-text');

    if (!submitBtn || !approveBtn || !requestChangesBtn || !continueBtn) {
        return;
    }

    let activeVisitId = null;
    let busy = false;

    const allBlocks = [
        infFormBlock, infPendingBlock, infApprovedBlock,
        brandWaitingBlock, brandReviewBlock, brandResolvedBlock,
    ];

    function showOnly(block) {
        allBlocks.forEach(function (b) { b.style.display = b === block ? '' : 'none'; });
    }

    function openMenu() {
        const menu = document.getElementById('menu-visit-content');
        const hider = document.querySelector('.menu-hider');

        if (!menu || !hider) return;

        document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
        menu.classList.add('menu-active');
        hider.classList.add('menu-active');
    }

    function render(data) {
        activeVisitId = data.id;
        contextEl.textContent = data.campaign_name + ' · ' + (data.is_brand ? data.influencer_name : data.business_name);

        infReviewNote.style.display = 'none';
        brandReviewNoteInput.value = '';

        if (data.is_brand) {
            if (data.content_status === 'pending') {
                if (data.content_url) {
                    brandUrlLink.href = data.content_url;
                    brandUrlLink.textContent = data.content_url;
                    brandUrlWrap.style.display = '';
                } else {
                    brandUrlWrap.style.display = 'none';
                }

                if (data.content_note) {
                    brandNoteText.textContent = data.content_note;
                    brandNoteWrap.style.display = '';
                } else {
                    brandNoteWrap.style.display = 'none';
                }

                showOnly(brandReviewBlock);
                return;
            }

            if (data.content_status === 'approved' || data.content_status === 'changes_requested') {
                brandResolvedIcon.setAttribute('name', data.content_status === 'approved' ? 'checkmark-circle' : 'alert-circle');
                brandResolvedIcon.className = data.content_status === 'approved' ? 'color-green-dark mb-2' : 'color-orange-dark mb-2';
                brandResolvedText.textContent = data.content_status === 'approved'
                    ? 'You approved this content.'
                    : 'You requested changes' + (data.content_review_note ? ': ' + data.content_review_note : '.');
                showOnly(brandResolvedBlock);
                return;
            }

            showOnly(brandWaitingBlock);
            return;
        }

        // Influencer.
        if (data.content_status === 'approved') {
            showOnly(infApprovedBlock);
            return;
        }

        if (data.content_status === 'pending') {
            showOnly(infPendingBlock);
            return;
        }

        // null or 'changes_requested' — the submission form, optionally
        // preceded by the brand's feedback from the previous round.
        if (data.content_status === 'changes_requested' && data.content_review_note) {
            infReviewNote.textContent = 'Changes requested: ' + data.content_review_note;
            infReviewNote.style.display = '';
        }

        urlInput.value = data.content_url || '';
        noteInput.value = data.content_note || '';
        showOnly(infFormBlock);
    }

    window.openVisitContentSheet = function (visitId, prefetchedData) {
        openMenu();

        if (prefetchedData) {
            render(prefetchedData);
            return;
        }

        fetch('/visits/' + visitId, { headers: { 'Accept': 'application/json' } })
            .then(function (r) { return r.json(); })
            .then(render)
            .catch(function () {
                AppToast.error('Could not load this visit. Please try again.');
            });
    };

    submitBtn.addEventListener('click', function (event) {
        event.preventDefault();

        if (busy || !activeVisitId) return;

        if (!urlInput.value && !noteInput.value) {
            AppToast.error('Please provide a content link or a note describing what was posted.');
            return;
        }

        busy = true;
        const originalText = submitBtn.textContent;
        submitBtn.textContent = 'Submitting...';

        fetch('/visits/' + activeVisitId + '/content/submit', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ content_url: urlInput.value || null, content_note: noteInput.value || null }),
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                busy = false;
                submitBtn.textContent = originalText;

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Submitted!');
                    showOnly(infPendingBlock);
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                busy = false;
                submitBtn.textContent = originalText;
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    continueBtn.addEventListener('click', function (event) {
        event.preventDefault();

        // No explicit close of THIS sheet first — see
        // application-detail-sheet.blade.php's identical comment for why
        // (the target sheet's own openMenu() already deactivates
        // whatever's currently open).
        if (activeVisitId && typeof window.openVisitRateSheet === 'function') {
            window.openVisitRateSheet(activeVisitId);
            return;
        }

        document.querySelector('#menu-visit-content .close-menu').click();
    });

    function submitReview(decision, button) {
        if (busy || !activeVisitId) return;

        busy = true;
        const originalText = button.textContent;
        button.textContent = decision === 'approved' ? 'Approving...' : 'Sending...';

        fetch('/visits/' + activeVisitId + '/content/review', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ decision: decision, review_note: brandReviewNoteInput.value || null }),
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                busy = false;
                button.textContent = originalText;

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Done!');
                    document.querySelector('#menu-visit-content .close-menu').click();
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

    approveBtn.addEventListener('click', function (event) { event.preventDefault(); submitReview('approved', approveBtn); });
    requestChangesBtn.addEventListener('click', function (event) { event.preventDefault(); submitReview('changes_requested', requestChangesBtn); });

});
</script>
