/*
 * WEB PUSH — per-device opt-in (loaded once in layouts/app.blade.php).
 *
 * - window.AppPush: isSupported(), needsInstall(), permission(),
 *   isEnabled(), enable(), disable() — used by the App Settings toggle
 *   and the dashboard prompt card (wired below via delegation, since
 *   those elements come and go with Turbo navigations).
 * - Worker: /push-sw.js (push + notificationclick only, no fetch
 *   handler). app-sw-cleanup.js lets exactly that path register.
 * - Server: POST/DELETE /push/subscriptions. Logging out deletes this
 *   device's subscription server-side (endpoint remembered in session).
 * - Re-sync: on each full load, if THIS user opted in on this device
 *   (localStorage list, per user id) and the browser still holds a
 *   subscription, it's re-posted — re-attaching it after a re-login
 *   without silently subscribing a different account on a shared device.
 *
 * iOS: push exists only for a Home Screen app (16.4+), so in a Safari
 * tab needsInstall() is true and the UI shows an "Add to Home Screen"
 * hint instead of a toggle.
 */
(function () {
    'use strict';

    if (window.AppPush) {
        return;
    }

    var OPTED_IN_KEY = 'InfluencerApp-PushUsers';
    var DISMISS_KEY = 'InfluencerApp-PushPromptDismissed';

    function body() {
        return document.body || { dataset: {} };
    }

    function vapidKey() {
        return body().dataset.vapidPublicKey || '';
    }

    function userId() {
        return body().dataset.userId || '';
    }

    function csrf() {
        var meta = document.querySelector('meta[name="csrf-token"]');

        return meta ? meta.content : '';
    }

    function storageGet(key) {
        try { return localStorage.getItem(key); } catch (e) { return null; }
    }

    function storageSet(key, value) {
        try { localStorage.setItem(key, value); } catch (e) { /* private mode */ }
    }

    function optedInUsers() {
        try { return JSON.parse(storageGet(OPTED_IN_KEY) || '[]'); } catch (e) { return []; }
    }

    function setOptedIn(on) {
        var id = userId();
        var list = optedInUsers().filter(function (x) { return x !== id; });

        if (on && id) {
            list.push(id);
        }

        storageSet(OPTED_IN_KEY, JSON.stringify(list));
    }

    function isIos() {
        return /iPad|iPhone|iPod/.test(navigator.userAgent)
            || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    }

    function isStandalone() {
        return window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    }

    function urlBase64ToUint8Array(base64) {
        var padding = '='.repeat((4 - base64.length % 4) % 4);
        var raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));
        var output = new Uint8Array(raw.length);

        for (var i = 0; i < raw.length; i++) {
            output[i] = raw.charCodeAt(i);
        }

        return output;
    }

    function apiSupported() {
        return 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    }

    function registration() {
        return navigator.serviceWorker.register(window.APP_PUSH_SW_PATH || '/push-sw.js', { scope: '/' })
            .then(function () { return navigator.serviceWorker.ready; });
    }

    function existingSubscription() {
        if (!apiSupported()) {
            return Promise.resolve(null);
        }

        return navigator.serviceWorker.getRegistration('/').then(function (reg) {
            return reg ? reg.pushManager.getSubscription() : null;
        });
    }

    function send(method, payload) {
        return fetch('/push/subscriptions', {
            method: method,
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': csrf(),
            },
            body: JSON.stringify(payload),
        }).then(function (response) {
            if (!response.ok) {
                throw new Error('Push subscription request failed');
            }
        });
    }

    function postSubscription(subscription) {
        var json = subscription.toJSON();
        var encodings = (window.PushManager && PushManager.supportedContentEncodings) || ['aes128gcm'];

        return send('POST', {
            endpoint: json.endpoint,
            keys: json.keys,
            content_encoding: encodings.indexOf('aes128gcm') !== -1 ? 'aes128gcm' : 'aesgcm',
        });
    }

    var AppPush = {
        /** Push can be turned on right here, right now. */
        isSupported: function () {
            return !!vapidKey() && !!userId() && apiSupported() && !(isIos() && !isStandalone());
        },

        /** iOS Safari tab: push needs the Home Screen app first. */
        needsInstall: function () {
            return !!vapidKey() && !!userId() && isIos() && !isStandalone();
        },

        permission: function () {
            return 'Notification' in window ? Notification.permission : 'denied';
        },

        isEnabled: function () {
            if (!AppPush.isSupported() || AppPush.permission() !== 'granted') {
                return Promise.resolve(false);
            }

            return existingSubscription().then(function (sub) {
                return !!sub && optedInUsers().indexOf(userId()) !== -1;
            });
        },

        enable: function () {
            if (!AppPush.isSupported()) {
                return Promise.reject(new Error('unsupported'));
            }

            // requestPermission() must run inside the user's tap — called
            // first, before any other await.
            return Notification.requestPermission().then(function (result) {
                if (result !== 'granted') {
                    throw new Error(result === 'denied' ? 'denied' : 'dismissed');
                }

                return registration();
            }).then(function (reg) {
                return reg.pushManager.getSubscription().then(function (sub) {
                    return sub || reg.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(vapidKey()),
                    });
                });
            }).then(function (sub) {
                return postSubscription(sub);
            }).then(function () {
                setOptedIn(true);
            });
        },

        disable: function () {
            setOptedIn(false);

            return existingSubscription().then(function (sub) {
                if (!sub) {
                    return;
                }

                var endpoint = sub.endpoint;

                // The browser subscription is shared by every account on
                // this device, so only unsubscribe it when nobody else
                // here has opted in; the server row goes either way.
                var others = optedInUsers().length > 0;

                return send('DELETE', { endpoint: endpoint }).then(function () {
                    return others ? null : sub.unsubscribe();
                });
            });
        },
    };

    window.AppPush = AppPush;

    function errorMessage(error) {
        if (error && error.message === 'denied') {
            return 'Notifications are blocked for this site. Allow them in your browser or device settings, then try again.';
        }

        if (error && error.message === 'dismissed') {
            return 'Notifications were not enabled.';
        }

        return 'Could not turn on notifications. Please try again.';
    }

    function toast(kind, message) {
        if (window.AppToast && AppToast[kind]) {
            AppToast[kind](message);
        }
    }

    /* ---- Per-page UI (App Settings toggle, dashboard prompt) ---- */

    // !important so it also beats utility classes like .d-flex.
    function show(el, visible) {
        if (!el) {
            return;
        }

        if (visible) {
            el.style.removeProperty('display');
        } else {
            el.style.setProperty('display', 'none', 'important');
        }
    }

    function refreshUi() {
        var toggle = document.getElementById('pref-push-toggle');
        var row = document.getElementById('pref-push-row');
        var installHint = document.getElementById('pref-push-install-hint');
        var unsupported = document.getElementById('pref-push-unsupported');

        if (row) {
            show(row, AppPush.isSupported());
            show(installHint, AppPush.needsInstall());
            show(unsupported, !AppPush.isSupported() && !AppPush.needsInstall() && !!vapidKey());

            if (toggle) {
                AppPush.isEnabled().then(function (on) { toggle.checked = on; });
            }
        }

        var prompt = document.getElementById('push-prompt-card');

        if (prompt) {
            var dismissed = storageGet(DISMISS_KEY) === '1';
            var installMode = AppPush.needsInstall();
            var askMode = AppPush.isSupported() && AppPush.permission() === 'default';

            show(prompt, !dismissed && (installMode || askMode));
            prompt.querySelectorAll('[data-push-mode]').forEach(function (el) {
                show(el, el.dataset.pushMode === (installMode ? 'install' : 'ask'));
            });
        }
    }

    document.addEventListener('change', function (event) {
        var toggle = event.target.closest && event.target.closest('#pref-push-toggle');

        if (!toggle) {
            return;
        }

        var wantOn = toggle.checked;
        toggle.disabled = true;

        (wantOn ? AppPush.enable() : AppPush.disable())
            .then(function () {
                toast('success', wantOn ? 'Push notifications are on for this device.' : 'Push notifications are off for this device.');
            })
            .catch(function (error) {
                toggle.checked = !wantOn;
                toast('error', errorMessage(error));
            })
            .finally(function () {
                toggle.disabled = false;
            });
    });

    document.addEventListener('click', function (event) {
        var enableBtn = event.target.closest && event.target.closest('[data-push-enable]');
        var dismissBtn = event.target.closest && event.target.closest('[data-push-dismiss]');

        if (enableBtn) {
            event.preventDefault();
            AppPush.enable()
                .then(function () {
                    toast('success', 'Push notifications are on for this device.');
                    refreshUi();
                })
                .catch(function (error) {
                    toast('error', errorMessage(error));
                    refreshUi();
                });
        } else if (dismissBtn) {
            event.preventDefault();
            storageSet(DISMISS_KEY, '1');
            refreshUi();
        }
    });

    document.addEventListener('turbo:load', refreshUi);

    // Notification tapped while the app was already open: navigate in-app.
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.addEventListener('message', function (event) {
            if (event.data && event.data.type === 'push-open' && event.data.url) {
                if (window.Turbo) {
                    Turbo.visit(event.data.url);
                } else {
                    window.location.href = event.data.url;
                }
            }
        });
    }

    // Re-attach this device for a user who opted in here before.
    window.addEventListener('load', function () {
        if (!AppPush.isSupported() || AppPush.permission() !== 'granted') {
            return;
        }

        if (optedInUsers().indexOf(userId()) === -1) {
            return;
        }

        registration()
            .then(function (reg) { return reg.pushManager.getSubscription(); })
            .then(function (sub) { return sub ? postSubscription(sub) : null; })
            .catch(function () { /* best effort */ });
    });
})();
