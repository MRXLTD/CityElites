/*
 * Chat message chime — the client-side half of NotificationController::
 * poll(). app-theme.js's existing global poll (the one that already
 * updates the footer Chats icon every 3s) calls
 * window.AppNotifications.handlePoll(data) with that SAME response
 * rather than this file running its own separate interval — explicit
 * steer: "we're already polling to know when to update the bottom menu
 * icon."
 *
 * Banner notifications (a popup for every notification type) were built
 * and then scrapped by explicit request — they never worked reliably
 * live, and the only piece worth keeping was the chat chime. Only a
 * 'message' notification triggers anything here now; every other type
 * (offer_invite/application_received/accept/decline/cancel/visit_
 * scheduled) is still recorded server-side for the Notifications history
 * page, but is silently ignored by this file — no chime, no popup.
 */
document.addEventListener('DOMContentLoaded', function () {

    const chimeChat = document.getElementById('app-notification-chime-chat');

    if (!chimeChat) {
        return;
    }

    function soundEnabled() {
        return document.body.dataset.notificationSoundEnabled === 'true';
    }

    function playChime() {
        if (!soundEnabled()) {
            return;
        }

        // A missing/not-yet-uploaded mp3 file 404s quietly here rather
        // than throwing — play() rejects via a promise, not a thrown error.
        chimeChat.currentTime = 0;
        chimeChat.play().catch(function () { /* autoplay/missing-file — best effort only */ });
    }

    /*
     * Which conversation id (if any) the CURRENT page is the open
     * thread for — parsed fresh from the URL every time rather than
     * tracked in a variable, so it's always correct across Turbo
     * navigations with no extra bookkeeping. A message notification
     * about that exact thread stays silent (that thread's own poll
     * already renders it live); anywhere else, including the Chats
     * list itself, it chimes.
     */
    function openConversationId() {
        const match = window.location.pathname.match(/^\/chats\/(\d+)$/);
        return match ? match[1] : null;
    }

    function messageConversationId(notification) {
        const match = (notification.url || '').match(/^\/chats\/(\d+)$/);
        return match ? match[1] : null;
    }

    window.AppNotifications = {
        handlePoll(data) {
            if (!data || !data.notifications || data.notifications.length === 0) {
                return;
            }

            data.notifications.forEach(function (notification) {
                if (notification.type !== 'message') {
                    return;
                }

                if (messageConversationId(notification) === openConversationId()) {
                    return;
                }

                playChime();
            });
        }
    };

});
