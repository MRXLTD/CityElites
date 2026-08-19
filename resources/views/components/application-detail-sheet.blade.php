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

     Chat is deliberately NOT one of the two main buttons — chat as a
     feature doesn't exist anywhere in this app yet (see CLAUDE.md's
     "Not started yet"). It's a small separate link near the applicant's
     name instead; tapping it shows a "coming soon" toast rather than
     doing nothing silently, until real in-app chat gets built.

     Single shared sheet, populated on demand via fetch — same
     convention as every other detail sheet in this app
     (window.openCampaignDetail, window.openOfferEditSheet, etc). --}}
<div id="menu-application-detail" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <div class="d-flex align-items-center mb-3">
            <div class="rounded-sm me-3 gradient-highlight d-flex align-items-center justify-content-center" style="width:50px; height:50px; flex-shrink:0;">
                <ion-icon name="person" class="color-white" style="width:24px; height:24px;"></ion-icon>
            </div>
            <div>
                <p class="font-600 color-highlight mb-n1" id="application-detail-context">&nbsp;</p>
                <h1 class="mb-0 font-20" id="application-detail-name">&nbsp;</h1>
            </div>
        </div>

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

        <div class="row mb-0">
            <div class="col-6">
                <a href="#" id="application-detail-accept-btn" class="btn btn-full btn-m bg-green-dark font-600 rounded-s">Accept</a>
            </div>
            <div class="col-6">
                <a href="#" id="application-detail-decline-btn" class="btn btn-full btn-m bg-red-dark font-600 rounded-s">Decline</a>
            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const contextEl = document.getElementById('application-detail-context');
    const nameEl = document.getElementById('application-detail-name');
    const chatBtn = document.getElementById('application-detail-chat-btn');
    const citiesWrap = document.getElementById('application-detail-cities-wrap');
    const citiesEl = document.getElementById('application-detail-cities');
    const reachEl = document.getElementById('application-detail-reach');
    const nichesWrap = document.getElementById('application-detail-niches-wrap');
    const nichesEl = document.getElementById('application-detail-niches');
    const messageWrap = document.getElementById('application-detail-message-wrap');
    const messageEl = document.getElementById('application-detail-message');
    const noMessageEl = document.getElementById('application-detail-no-message');
    const acceptBtn = document.getElementById('application-detail-accept-btn');
    const declineBtn = document.getElementById('application-detail-decline-btn');

    let activeApplicationId = null;
    let updating = false;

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

        fetch('/brand/applications/' + applicationId, {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Request failed');
                }
                return response.json();
            })
            .then(function (data) {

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
            })
            .catch(function () {
                AppToast.error('Could not load applicant details. Please try again.');
            });

        openMenu('menu-application-detail');
    };

    chatBtn.addEventListener('click', function (event) {
        event.preventDefault();
        AppToast.warning('Chat isn’t available yet — coming soon.');
    });

    function updateStatus(status, button) {

        if (updating || !activeApplicationId) {
            return;
        }

        updating = true;

        const originalText = button.textContent;
        button.textContent = '...';

        fetch('/brand/applications/' + activeApplicationId + '/status', {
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
