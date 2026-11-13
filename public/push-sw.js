/*
 * Web push service worker — PUSH ONLY.
 *
 * Deliberately has NO 'fetch' handler and no caches: a fetch-intercepting
 * worker once broke Turbo Drive navigation on iOS (see
 * app-sw-cleanup.js). Without a fetch handler the browser never routes
 * page requests through this worker at all.
 *
 * Payload (App\Models\AppNotification::deliverPush()):
 *   { title, body, url, icon, tag, type }
 */
self.addEventListener('install', function () {
    self.skipWaiting();
});

self.addEventListener('activate', function (event) {
    event.waitUntil(self.clients.claim());
});

// WebKit (iOS/macOS Safari) revokes the subscription after a few pushes
// that show nothing, so there every push is displayed.
var IS_WEBKIT = /AppleWebKit/.test(self.navigator.userAgent) && !/Chrome|Chromium|Edg|Android/.test(self.navigator.userAgent);

self.addEventListener('push', function (event) {
    var data = {};

    try {
        data = event.data ? event.data.json() : {};
    } catch (e) {
        data = { title: event.data ? event.data.text() : '' };
    }

    var url = data.url || '/notifications';
    var targetUrl = new URL(url, self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clients) {
            // Already looking at that exact screen (e.g. the open chat
            // thread) — the in-app poll shows it; skip the system banner.
            var onScreen = clients.some(function (client) {
                return client.focused && client.visibilityState === 'visible' && client.url === targetUrl;
            });

            if (onScreen && !IS_WEBKIT) {
                return;
            }

            return self.registration.showNotification(data.title || 'New notification', {
                body: data.body || '',
                icon: data.icon || '/gfx/app/icons/icon-192x192.png',
                badge: '/gfx/app/icons/icon-128x128.png',
                tag: data.tag || undefined,
                renotify: !!data.tag,
                data: { url: url },
            });
        })
    );
});

self.addEventListener('notificationclick', function (event) {
    event.notification.close();

    var url = (event.notification.data && event.notification.data.url) || '/notifications';
    var targetUrl = new URL(url, self.location.origin).href;

    event.waitUntil(
        self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then(function (clients) {
            for (var i = 0; i < clients.length; i++) {
                var client = clients[i];

                if (new URL(client.url).origin === self.location.origin && 'focus' in client) {
                    // Hand the URL to the page so Turbo navigates (keeps
                    // app state); fall back to a hard navigate.
                    client.postMessage({ type: 'push-open', url: url });

                    return client.focus();
                }
            }

            return self.clients.openWindow(targetUrl);
        })
    );
});
