document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const modeStorageKey = 'InfluencerApp-Theme';
    const accentStorageKey = 'InfluencerApp-Accent';
    const isAuthenticated = body.hasAttribute('data-authenticated');

    /*
     * Appearance ("mode") is auto/light/dark and is what gets saved.
     * The visible body class is always the *resolved* light/dark, since
     * 'auto' has no CSS of its own — it just means "track the system".
     */
    let currentMode = body.getAttribute('data-theme-mode')
        || localStorage.getItem(modeStorageKey)
        || 'auto';

    function getSystemTheme() {
        return window.matchMedia('(prefers-color-scheme: dark)').matches
            ? 'dark'
            : 'light';
    }

    function resolveTheme(mode) {
        return mode === 'auto' ? getSystemTheme() : mode;
    }

    function updatePickerActiveStates() {
        document.querySelectorAll('[data-set-theme-mode]').forEach(function (el) {
            el.classList.toggle('active', el.dataset.setThemeMode === currentMode);
        });

        document.querySelectorAll('[data-set-accent]').forEach(function (el) {
            el.classList.toggle('active', el.dataset.setAccent === body.getAttribute('data-accent'));
        });
    }

    function applyResolvedTheme(resolved) {
        body.classList.remove('theme-light', 'theme-dark', 'detect-theme');
        body.classList.add('theme-' + resolved);

        /*
         * Queried fresh every call rather than cached once at DOMContentLoaded:
         * the sidebar menu's Dark Mode switch lives in menu-main.blade.php,
         * which is only injected into the DOM later via data-menu-load AJAX
         * when the user first opens the menu — a NodeList captured up front
         * would never contain it, and the switch would stay stuck "off".
         */
        document.querySelectorAll('input[type="checkbox"][data-toggle-theme]').forEach(function (control) {
            control.checked = resolved === 'dark';
        });
    }

    function syncPreferencesToServer() {
        if (!isAuthenticated) {
            return;
        }

        const csrfToken = document.querySelector('meta[name="csrf-token"]');

        if (!csrfToken) {
            return;
        }

        fetch('/preferences/theme', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken.content,
                'Accept': 'application/json',
            },
            body: JSON.stringify({
                theme_mode: currentMode,
                accent_color: body.getAttribute('data-accent'),
            }),
        }).catch(function () {
            /* Best-effort sync — the choice still applies locally either way. */
        });
    }

    function setMode(mode) {
        currentMode = mode;
        localStorage.setItem(modeStorageKey, mode);
        applyResolvedTheme(resolveTheme(mode));
        updatePickerActiveStates();
        syncPreferencesToServer();
    }

    function setAccent(accent) {
        body.setAttribute('data-accent', accent);
        localStorage.setItem(accentStorageKey, accent);
        updatePickerActiveStates();
        syncPreferencesToServer();
    }

    /*
     * Initial paint. Authenticated users already have the correct
     * data-theme-mode/data-accent rendered server-side from their saved
     * account preference (layouts/app.blade.php) — for an explicit
     * light/dark mode the body class is already right too, we just need
     * to resolve 'auto'. Guests fall back to localStorage, then system
     * preference.
     */
    if (!isAuthenticated) {
        const storedAccent = localStorage.getItem(accentStorageKey);

        if (storedAccent) {
            body.setAttribute('data-accent', storedAccent);
        }
    }

    applyResolvedTheme(resolveTheme(currentMode));
    updatePickerActiveStates();

    /*
     * app-theme.css only animates colour changes on body.theme-transitions-
     * ready — .detect-theme has no styling of its own, so the very first
     * resolution above (e.g. system-preference/auto users going from
     * "unstyled" to their real theme) would otherwise visibly fade in
     * instead of just appearing, on every single page load. Arm
     * transitions only after that first paint has already happened, so
     * they still animate every *later* change (toggle clicks, etc.).
     */
    requestAnimationFrame(function () {
        requestAnimationFrame(function () {
            body.classList.add('theme-transitions-ready');
        });
    });

    document.addEventListener('click', function (event) {
        const modeControl = event.target.closest('[data-set-theme-mode]');

        if (modeControl) {
            event.preventDefault();
            setMode(modeControl.dataset.setThemeMode);
            return;
        }

        const accentControl = event.target.closest('[data-set-accent]');

        if (accentControl) {
            event.preventDefault();
            setAccent(accentControl.dataset.setAccent);
            return;
        }

        const toggleControl = event.target.closest('[data-toggle-theme]');

        if (!toggleControl) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        const nextMode = resolveTheme(currentMode) === 'dark' ? 'light' : 'dark';

        setMode(nextMode);
    }, true);

    const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

    const systemThemeChanged = function (event) {
        if (currentMode === 'auto') {
            applyResolvedTheme(event.matches ? 'dark' : 'light');
        }
    };

    if (mediaQuery.addEventListener) {
        mediaQuery.addEventListener('change', systemThemeChanged);
    } else {
        mediaQuery.addListener(systemThemeChanged);
    }

    /*
     * Catches the moment menu-main.blade.php's Dark Mode switch is actually
     * added to the page (AJAX-injected on first menu open) so it shows the
     * correct state immediately, even if the user opens the menu without
     * having triggered applyResolvedTheme() again since page load.
     */
    const themeSwitchObserver = new MutationObserver(function (mutations) {
        mutations.forEach(function (mutation) {
            mutation.addedNodes.forEach(function (node) {
                if (!(node instanceof HTMLElement)) {
                    return;
                }

                const inputs = node.matches('input[type="checkbox"][data-toggle-theme]')
                    ? [node]
                    : Array.from(node.querySelectorAll('input[type="checkbox"][data-toggle-theme]'));

                inputs.forEach(function (input) {
                    input.checked = resolveTheme(currentMode) === 'dark';
                });
            });
        });
    });

    themeSwitchObserver.observe(document.body, { childList: true, subtree: true });


    /*
     * ============================================================
     * OTP VERIFICATION
     * ============================================================
     */

    function setupOtpInputs() {
        const inputs = Array.from(
            document.querySelectorAll('#menu-otp .otp')
        );

        const hiddenCode = document.getElementById('otp-code');

        const otpForm = document.querySelector(
            '#menu-otp form[action*="verification/verify"]'
        );

        if (!inputs.length || !hiddenCode || !otpForm) {
            return;
        }

        function updateCode() {
            hiddenCode.value = inputs
                .map(function (input) {
                    return input.value.replace(/\D/g, '');
                })
                .join('');
        }

        function submitOtp() {
            updateCode();

            if (hiddenCode.value.length !== inputs.length) {
                return;
            }

            const submitButton = otpForm.querySelector(
                'button[type="submit"]'
            );

            /*
             * requestSubmit() actually triggers the normal form
             * submission/validation process.
             */
            if (typeof otpForm.requestSubmit === 'function') {
                if (submitButton) {
                    submitButton.disabled = true;
                }

                otpForm.requestSubmit(submitButton);
                return;
            }

            /*
             * Fallback for older browsers.
             */
            otpForm.submit();
        }

        inputs.forEach(function (input, index) {

            input.setAttribute('inputmode', 'numeric');
            input.setAttribute('maxlength', '1');

            if (index === 0) {
                input.setAttribute('autocomplete', 'one-time-code');
            } else {
                input.setAttribute('autocomplete', 'off');
            }

            input.addEventListener('input', function () {

                this.value = this.value
                    .replace(/\D/g, '')
                    .slice(0, 1);

                updateCode();

                if (this.value && index < inputs.length - 1) {
                    inputs[index + 1].focus();
                    inputs[index + 1].select();
                    return;
                }

                /*
                 * Fourth digit entered:
                 * submit the real form.
                 */
                if (
                    index === inputs.length - 1 &&
                    hiddenCode.value.length === inputs.length
                ) {
                    submitOtp();
                }
            });

            input.addEventListener('keydown', function (event) {

                if (
                    event.key === 'Backspace' &&
                    !this.value &&
                    index > 0
                ) {
                    inputs[index - 1].focus();
                    inputs[index - 1].select();
                }

                if (
                    event.key === 'ArrowLeft' &&
                    index > 0
                ) {
                    event.preventDefault();
                    inputs[index - 1].focus();
                }

                if (
                    event.key === 'ArrowRight' &&
                    index < inputs.length - 1
                ) {
                    event.preventDefault();
                    inputs[index + 1].focus();
                }
            });

            input.addEventListener('paste', function (event) {

                event.preventDefault();

                const pasted = (
                    event.clipboardData || window.clipboardData
                )
                    .getData('text')
                    .replace(/\D/g, '')
                    .slice(0, 4);

                if (!pasted) {
                    return;
                }

                pasted.split('').forEach(function (digit, digitIndex) {
                    if (inputs[digitIndex]) {
                        inputs[digitIndex].value = digit;
                    }
                });

                updateCode();

                if (hiddenCode.value.length === inputs.length) {
                    submitOtp();
                    return;
                }

                const nextIndex = Math.min(
                    pasted.length,
                    inputs.length - 1
                );

                inputs[nextIndex].focus();
                inputs[nextIndex].select();
            });
        });
    }

    setupOtpInputs();


    /*
     * ============================================================
     * AJAX REGISTRATION -> OTP (no page redirect in between)
     * ============================================================
     *
     * Fortify's RegisteredUserController, for a JSON-accepting request,
     * returns a bare 201 with an empty body (not a redirect) — see
     * vendor/laravel/fortify/src/Http/Responses/RegisterResponse.php.
     * That's what lets this stay on the same page: submit via fetch(),
     * and on success open #menu-otp directly instead of relying on the
     * next full page load + the verification_pending session flag
     * (layouts/app.blade.php still does that too, as the fallback for a
     * user who closes this sheet and comes back later unverified).
     */
    function setupAjaxRegistration() {
        document.querySelectorAll('form.ajax-register-form').forEach(function (form) {

            form.addEventListener('submit', function (event) {
                event.preventDefault();

                const submitButton = form.querySelector('button[type="submit"]');
                const emailInput = form.querySelector('input[name="email"]');
                const token = form.querySelector('input[name="_token"]');

                if (submitButton) {
                    submitButton.disabled = true;
                }

                fetch(form.action, {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': token ? token.value : '',
                        'Accept': 'application/json',
                    },
                    body: new FormData(form),
                })
                    .then(function (response) {
                        if (response.ok) {
                            openOtpSheet(emailInput ? emailInput.value : '');
                            return;
                        }

                        return response.json()
                            .catch(function () {
                                return {};
                            })
                            .then(function (data) {
                                showRegistrationError(data);
                            });
                    })
                    .catch(function () {
                        if (window.AppToast) {
                            AppToast.error('Something went wrong. Please try again.');
                        }
                    })
                    .finally(function () {
                        if (submitButton) {
                            submitButton.disabled = false;
                        }
                    });
            });
        });
    }

    function openOtpSheet(email) {
        const otpMenu = document.getElementById('menu-otp');
        const hider = document.querySelector('.menu-hider');

        if (!otpMenu || !hider) {
            window.location.reload();
            return;
        }

        const emailDisplay = document.getElementById('otp-email');

        if (emailDisplay && email) {
            emailDisplay.textContent = email;
        }

        document.querySelectorAll('.menu-active').forEach(function (element) {
            element.classList.remove('menu-active');
        });

        otpMenu.classList.add('menu-active');
        hider.classList.add('menu-active');
    }

    function showRegistrationError(data) {
        const message = data && data.errors
            ? Object.values(data.errors)[0][0]
            : (data && data.message) || 'Something went wrong. Please try again.';

        if (window.AppToast) {
            AppToast.error(message);
        }
    }

    setupAjaxRegistration();


    /*
     * ============================================================
     * CHECKBOX / RADIO ROW CLICK DELEGATION
     * ============================================================
     *
     * AppKit's icon-check pattern renders the visible checkmark as
     * separate <i> icon elements next to (not inside) the <label>, so
     * clicking the label text or the icons doesn't reliably toggle the
     * underlying input via the native label[for] association.
     *
     * This delegates clicks anywhere inside a .form-check row to the
     * row's checkbox/radio input, so the whole row is clickable. Uses
     * a single document-level listener so it also covers rows created
     * dynamically after page load (e.g. the social "More than 1M"
     * checkbox), without needing to be wired up per-page.
     */
    document.addEventListener('click', function (event) {

        const row = event.target.closest('.form-check');

        if (!row) {
            return;
        }

        const input = row.querySelector('input[type="checkbox"], input[type="radio"]');

        if (!input || input.disabled || event.target === input) {
            return;
        }

        event.preventDefault();

        if (input.type === 'radio') {
            if (input.checked) {
                return;
            }

            input.checked = true;
        } else {
            input.checked = !input.checked;
        }

        input.dispatchEvent(new Event('change', { bubbles: true }));
    });
});

/*
 * PINCH-TO-ZOOM DISABLE (app-wide)
 *
 * touch-action:pan-x pan-y (app-theme.css) already blocks it on
 * Android/Chromium. iOS Safari also fires non-standard "gesture*" events
 * for pinch independent of touch-action, and can still zoom via a
 * two-finger touchmove in some versions — both are blocked here as a
 * safety net. Registered outside DOMContentLoaded since touch/gesture
 * listeners don't need the DOM ready, and { passive: false } is required
 * on touchmove for preventDefault() to actually take effect.
 */
['gesturestart', 'gesturechange', 'gestureend'].forEach(function (type) {
    document.addEventListener(type, function (event) {
        event.preventDefault();
    });
});

document.addEventListener('touchmove', function (event) {
    if (event.touches.length > 1) {
        event.preventDefault();
    }
}, { passive: false });