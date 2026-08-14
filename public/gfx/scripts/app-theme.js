document.addEventListener('DOMContentLoaded', function () {
    const body = document.body;
    const themeControls = document.querySelectorAll('[data-toggle-theme]');
    const storageKey = 'InfluencerApp-Theme';

    function applyTheme(theme) {
        body.classList.remove('theme-light', 'theme-dark', 'detect-theme');
        body.classList.add('theme-' + theme);

        themeControls.forEach(function (control) {
            if (control instanceof HTMLInputElement && control.type === 'checkbox') {
                control.checked = theme === 'dark';
            }
        });
    }

    function getSystemTheme() {
        return window.matchMedia('(prefers-color-scheme: dark)').matches
            ? 'dark'
            : 'light';
    }

    const savedTheme = localStorage.getItem(storageKey);

    if (savedTheme === 'light' || savedTheme === 'dark') {
        applyTheme(savedTheme);
    } else {
        applyTheme(getSystemTheme());
    }

    document.addEventListener('click', function (event) {
        const control = event.target.closest('[data-toggle-theme]');

        if (!control) {
            return;
        }

        event.preventDefault();
        event.stopImmediatePropagation();

        const currentTheme = body.classList.contains('theme-dark')
            ? 'dark'
            : 'light';

        const nextTheme = currentTheme === 'dark'
            ? 'light'
            : 'dark';

        localStorage.setItem(storageKey, nextTheme);
        applyTheme(nextTheme);
    }, true);

    const mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');

    const systemThemeChanged = function (event) {
        if (!localStorage.getItem(storageKey)) {
            applyTheme(event.matches ? 'dark' : 'light');
        }
    };

    if (mediaQuery.addEventListener) {
        mediaQuery.addEventListener('change', systemThemeChanged);
    } else {
        mediaQuery.addListener(systemThemeChanged);
    }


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