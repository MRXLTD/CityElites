/*
 * The web app's one service worker: web push, and the app without internet
 * (user decision 2026-12-25).
 *
 * Its 'fetch' handler only ever helps out. Until 2026-12 there was none: a
 * worker that answered pages from its own copies had once broken the retired
 * app's navigation on iPhones (see app-sw-cleanup.js). So:
 *   - a page comes from the server; the kept one only when the server does not
 *     answer, or takes too long, and only once the app has put one away
 *     (packages/features/src/offline.ts, for members alone),
 *   - the build's own files have their content in their name, so a kept one is
 *     always the right one,
 *   - a photo is kept the first time it is seen, for when there is no internet,
 *   - what the API says is none of its business: the app keeps that by itself.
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

var SHELL = 'shell';
var PHOTOS = 'photos';
var MAX_PHOTOS = 200;
/* How long a page may take before the kept one is shown instead. */
var PATIENCE = 7000;
/* The build's files (the sandbox has its own place for them), but for the list of them. */
var OURS = /^\/app(-sandbox)?\/assets\/.+\.(js|css|woff2)$/;
/* Pages and files that are not the app's own. */
var NOT_OURS = /^\/(admin|api|storage|share|push|sanctum|stripe|email|emails|up|telescope)(\/|$)|\.[a-z0-9]{2,5}$/i;

self.addEventListener('fetch', function (event) {
    var request = event.request;
    var url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== self.location.origin || request.headers.has('range')) {
        return;
    }
    if (request.mode === 'navigate') {
        if (!NOT_OURS.test(url.pathname)) {
            event.respondWith(page(request));
        }
    } else if (OURS.test(url.pathname)) {
        event.respondWith(kept(SHELL, request).then(function (copy) {
            return copy || fetch(request);
        }));
    } else if (request.destination === 'image' && url.pathname.indexOf('/api/') !== 0 && !/\.(mp4|svg|ico)$/i.test(url.pathname)) {
        event.respondWith(photo(event, request));
    }
});

function kept(name, request) {
    /* Not caches.open(): that would make the drawer again after Log out. */
    return self.caches.match(request, { cacheName: name }).catch(function () {
        return undefined;
    });
}

function page(request) {
    var late = new Promise(function (resolve) {
        setTimeout(function () {
            kept(SHELL, '/__shell').then(function (copy) {
                if (copy) { resolve(copy); }
            });
        }, PATIENCE);
    });
    var answer = fetch(request).then(function (response) {
        // The server itself is away: its own page says less than what the app has kept.
        // Closed by our team is something else (Site\Maintenance): that page says so.
        return response.status < 502 || response.status > 504 || response.headers.has('X-Closed') ? response : kept(SHELL, '/__shell').then(function (copy) {
            return copy || response;
        });
    }, function (error) {
        return kept(SHELL, '/__shell').then(function (copy) {
            if (copy) { return copy; }
            throw error;
        });
    });

    return Promise.race([answer, late]);
}

function photo(event, request) {
    return fetch(request).then(function (response) {
        if (response.ok && response.type === 'basic') {
            var copy = response.clone();
            event.waitUntil(keepPhoto(request, copy).catch(function () { /* No room: then not. */ }));
        }

        return response;
    }, function (error) {
        return kept(PHOTOS, request).then(function (copy) {
            if (copy) { return copy; }
            throw error;
        });
    });
}

/* Only for members: the app makes the drawer when somebody is signed in, and takes it away at Log out. */
function keepPhoto(request, copy) {
    return self.caches.has(PHOTOS).then(function (there) {
        return there && self.caches.open(PHOTOS).then(function (cache) {
            return cache.match(request).then(function (known) {
                return known || cache.put(request, copy).then(function () {
                    return cache.keys();
                }).then(function (keys) {
                    return Promise.all(keys.slice(0, Math.max(0, keys.length - MAX_PHOTOS)).map(function (old) {
                        return cache.delete(old);
                    }));
                });
            });
        });
    });
}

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
                icon: data.icon || '/icon-192.png',
                badge: '/push-badge.png',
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
