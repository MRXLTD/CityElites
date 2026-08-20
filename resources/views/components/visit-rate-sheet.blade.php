{{-- Post-completion rating — role-conditional, blind until both sides
     have rated (VisitController::rate()/show() both enforce this
     server-side; this sheet just reflects whatever the server is
     willing to reveal). A one-sided rating never counts toward either
     party's collaboration score and is never shown to the other side —
     explicit anti-retaliation decision. Rendered as an action MODAL
     (menu-box-modal), not a bottom sheet — see CLAUDE.md's "Action
     sheets redesigned as action modals / drawer-corner fix" entry for
     why. --}}
<div id="menu-visit-rate" class="menu menu-box-modal rounded-m visit-action-modal" data-menu-width="350">
    <div class="menu-title">
        <p class="color-highlight" id="visit-rate-context">&nbsp;</p>
        <h1>Visit Completed</h1>
        <a href="#" class="close-menu"><ion-icon name="close-circle"></ion-icon></a>
    </div>
    <div class="content text-center mt-n2">

        <div id="visit-rate-prompt-block" style="display:none;">
            <p class="font-13 opacity-70 mb-4" id="visit-rate-question"></p>
            <div class="d-flex justify-content-center" style="gap:10px;">
                <a href="#" id="visit-rate-yes-btn" class="btn btn-m rounded-s bg-green-dark font-600">
                    <ion-icon name="thumbs-up-outline" class="icon-inline-sm"></ion-icon> Yes
                </a>
                <a href="#" id="visit-rate-no-btn" class="btn btn-m rounded-s bg-red-dark font-600">
                    <ion-icon name="thumbs-down-outline" class="icon-inline-sm"></ion-icon> No
                </a>
            </div>
        </div>

        <div id="visit-rate-waiting-block" style="display:none;">
            <ion-icon name="hourglass-outline" class="color-highlight mb-2" style="width:40px; height:40px;"></ion-icon>
            <p class="font-13 opacity-70 mb-0">Thanks — your rating is recorded. It'll count toward the collaboration score once the other party rates too.</p>
        </div>

        <div id="visit-rate-revealed-block" style="display:none;">
            <p class="font-13 mb-2" id="visit-rate-my-result"></p>
            <p class="font-13 mb-0" id="visit-rate-their-result"></p>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const contextEl = document.getElementById('visit-rate-context');
    const promptBlock = document.getElementById('visit-rate-prompt-block');
    const questionEl = document.getElementById('visit-rate-question');
    const yesBtn = document.getElementById('visit-rate-yes-btn');
    const noBtn = document.getElementById('visit-rate-no-btn');
    const waitingBlock = document.getElementById('visit-rate-waiting-block');
    const revealedBlock = document.getElementById('visit-rate-revealed-block');
    const myResultEl = document.getElementById('visit-rate-my-result');
    const theirResultEl = document.getElementById('visit-rate-their-result');

    if (!yesBtn || !noBtn) {
        return;
    }

    let activeVisitId = null;
    let submitting = false;

    function openMenu() {
        const menu = document.getElementById('menu-visit-rate');
        const hider = document.querySelector('.menu-hider');

        if (!menu || !hider) return;

        document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
        menu.classList.add('menu-active');
        hider.classList.add('menu-active');
    }

    function render(data) {
        activeVisitId = data.id;

        const otherPartyName = data.is_brand ? data.influencer_name : data.business_name;
        contextEl.textContent = data.campaign_name;

        promptBlock.style.display = 'none';
        waitingBlock.style.display = 'none';
        revealedBlock.style.display = 'none';

        if (data.mutually_rated) {
            myResultEl.innerHTML = 'You ' + (data.my_rating ? '<strong class="color-green-dark">recommended</strong>' : '<strong class="color-red-dark">did not recommend</strong>') + ' working with ' + otherPartyName + '.';
            theirResultEl.innerHTML = otherPartyName + ' ' + (data.other_party_rating ? '<strong class="color-green-dark">recommended</strong>' : '<strong class="color-red-dark">did not recommend</strong>') + ' working with you.';
            revealedBlock.style.display = '';
            return;
        }

        if (data.has_rated) {
            waitingBlock.style.display = '';
            return;
        }

        questionEl.textContent = 'Do you recommend working with ' + otherPartyName + '?';
        promptBlock.style.display = '';
    }

    window.openVisitRateSheet = function (visitId, prefetchedData) {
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

    function submitRating(recommended) {
        if (submitting || !activeVisitId) return;

        submitting = true;

        fetch('/visits/' + activeVisitId + '/rate', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ recommended: recommended }),
        })
            .then(function (r) { return r.json().then(function (b) { return { status: r.status, body: b }; }); })
            .then(function (result) {
                submitting = false;

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Thanks!');
                    promptBlock.style.display = 'none';
                    waitingBlock.style.display = '';
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong. Please try again.');
            })
            .catch(function () {
                submitting = false;
                AppToast.error('Something went wrong. Please try again.');
            });
    }

    yesBtn.addEventListener('click', function (event) { event.preventDefault(); submitRating(true); });
    noBtn.addEventListener('click', function (event) { event.preventDefault(); submitRating(false); });

});
</script>
