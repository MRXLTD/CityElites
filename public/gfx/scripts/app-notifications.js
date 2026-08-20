/*
 * In-app notification banners + chimes — the client-side half of
 * NotificationController::poll(). app-theme.js's existing global poll
 * (the one that already updates the footer Chats icon every 3s) calls
 * window.AppNotifications.handlePoll(data) with that SAME response
 * rather than this file running its own separate interval — explicit
 * steer: "we're already polling to know when to update the bottom menu
 * icon."
 *
 * Every suppression rule below is deliberately CLIENT-side: the server
 * always records every notification unconditionally
 * (AppNotification::send()), and this file decides how loudly to
 * surface each one based on the page actually open right now — the
 * server has no reliable way to know that itself (no websocket/
 * presence tracking exists anywhere in this app).
 */
document.addEventListener('DOMContentLoaded', function () {

    const bannerEl = document.getElementById('app-notification');

    if (!bannerEl) {
        return;
    }

    const iconEl = document.getElementById('app-notification-icon');
    const categoryEl = document.getElementById('app-notification-category');
    const avatarEl = document.getElementById('app-notification-avatar');
    const titleEl = document.getElementById('app-notification-title');
    const bodyEl = document.getElementById('app-notification-body');
    const chimeChat = document.getElementById('app-notification-chime-chat');
    const chimeNotification = document.getElementById('app-notification-chime-notification');

    let queue = [];
    let showing = false;
    let clickUrl = null;

    function bannersEnabled() {
        return document.body.dataset.notificationsEnabled === 'true';
    }

    function soundEnabled() {
        return document.body.dataset.notificationSoundEnabled === 'true';
    }

    function playChime(which) {
        if (!soundEnabled()) {
            return;
        }

        const audio = which === 'chat' ? chimeChat : chimeNotification;

        if (!audio) {
            return;
        }

        // A missing/not-yet-uploaded mp3 file 404s quietly here rather
        // than throwing — play() rejects via a promise, not a thrown error.
        audio.currentTime = 0;
        audio.play().catch(function () { /* autoplay/missing-file — best effort only */ });
    }

    function showNext() {
        if (showing || queue.length === 0) {
            return;
        }

        const notification = queue.shift();
        showing = true;
        clickUrl = notification.url || null;

        iconEl.setAttribute('name', notification.icon || 'notifications');
        categoryEl.textContent = notification.category || 'Notification';
        titleEl.textContent = notification.title || '';
        bodyEl.textContent = notification.body || '';

        if (notification.image_url) {
            avatarEl.src = notification.image_url;
            avatarEl.style.display = '';
            bannerEl.classList.remove('no-avatar');
        } else {
            avatarEl.removeAttribute('src');
            avatarEl.style.display = 'none';
            bannerEl.classList.add('no-avatar');
        }

        const toast = bootstrap.Toast.getOrCreateInstance(bannerEl);
        toast.show();
    }

    bannerEl.addEventListener('hidden.bs.toast', function () {
        showing = false;
        showNext();
    });

    bannerEl.addEventListener('click', function () {
        const toast = bootstrap.Toast.getInstance(bannerEl);

        if (toast) {
            toast.hide();
        }

        if (clickUrl) {
            Turbo.visit(clickUrl);
        }
    });

    /*
     * Which conversation id (if any) the CURRENT page is the open
     * thread for — parsed fresh from the URL every time rather than
     * tracked in a variable, so it's always correct across Turbo
     * navigations with no extra bookkeeping.
     */
    function openConversationId() {
        const match = window.location.pathname.match(/^\/chats\/(\d+)$/);
        return match ? match[1] : null;
    }

    function messageConversationId(notification) {
        const match = (notification.url || '').match(/^\/chats\/(\d+)$/);
        return match ? match[1] : null;
    }

    /*
     * The three suppression rules, in order — see this feature's own
     * spec: exactly on the relevant thread = fully silent (that
     * thread's own poll already renders it live); on the relevant LIST
     * page = chime only, no banner (the list doesn't need a banner
     * pointing at itself); anywhere else = full banner + chime.
     */
    window.AppNotifications = {
        handlePoll(data) {
            if (!data || !data.notifications || data.notifications.length === 0) {
                return;
            }

            const path = window.location.pathname;

            data.notifications.forEach(function (notification) {

                if (notification.type === 'message' && messageConversationId(notification) === openConversationId()) {
                    return;
                }

                const onRelevantList = notification.type === 'message'
                    ? path === '/chats'
                    : (path.startsWith('/offers') || path.startsWith('/applications'));

                playChime(notification.chime === 'chat' ? 'chat' : 'notification');

                if (onRelevantList || !bannersEnabled()) {
                    return;
                }

                queue.push(notification);
                showNext();
            });
        }
    };

});
