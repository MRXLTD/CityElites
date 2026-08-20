@extends('layouts.app')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Your Presence</h1>
</div>

<div class="page-title-clear"></div>

<div class="card card-style">
    <div class="content mb-3">

        <h3>Your Social Media</h3>

        <p class="color-theme opacity-60">
            Select the platforms you use as an influencer.
        </p>

        <form id="influencer-socials-form"
              method="POST"
              action="{{ url('/onboarding/socials') }}"
              novalidate>

            @csrf

            {{-- Instagram --}}
            <div class="form-check icon-check mb-3">
                <input
                    class="form-check-input social-platform-check"
                    type="checkbox"
                    value="instagram"
                    id="social-instagram"
                >
                <label class="form-check-label" for="social-instagram">
                    Instagram
                </label>
                <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

            <div class="social-platform-fields mb-4" data-platform="instagram" style="display:none;"></div>

            {{-- TikTok --}}
            <div class="form-check icon-check mb-3">
                <input
                    class="form-check-input social-platform-check"
                    type="checkbox"
                    value="tiktok"
                    id="social-tiktok"
                >
                <label class="form-check-label" for="social-tiktok">
                    TikTok
                </label>
                <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

            <div class="social-platform-fields mb-4" data-platform="tiktok" style="display:none;"></div>

            {{-- Facebook --}}
            <div class="form-check icon-check mb-3">
                <input
                    class="form-check-input social-platform-check"
                    type="checkbox"
                    value="facebook"
                    id="social-facebook"
                >
                <label class="form-check-label" for="social-facebook">
                    Facebook
                </label>
                <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

            <div class="social-platform-fields mb-4" data-platform="facebook" style="display:none;"></div>

            {{-- X --}}
            <div class="form-check icon-check mb-3">
                <input
                    class="form-check-input social-platform-check"
                    type="checkbox"
                    value="x"
                    id="social-x"
                >
                <label class="form-check-label" for="social-x">
                    X
                </label>
                <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

            <div class="social-platform-fields mb-4" data-platform="x" style="display:none;"></div>

            {{-- YouTube --}}
            <div class="form-check icon-check mb-3">
                <input
                    class="form-check-input social-platform-check"
                    type="checkbox"
                    value="youtube"
                    id="social-youtube"
                >
                <label class="form-check-label" for="social-youtube">
                    YouTube
                </label>
                <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

            <div class="social-platform-fields mb-4" data-platform="youtube" style="display:none;"></div>

            {{-- Navigation --}}
            <div class="d-flex gap-2 mb-4">

                <a
                    href="{{ url('/profile/complete') }}"
                    class="btn btn-full btn-m rounded-s shadow-xl bg-theme color-theme text-uppercase font-700"
                >
                    Back
                </a>

                <button
                    type="submit"
                    id="socials-submit"
                    class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700"
                >
                    Next
                </button>

            </div>

        </form>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('influencer-socials-form');
    const submitButton = document.getElementById('socials-submit');

    const platforms = [
        'instagram',
        'tiktok',
        'facebook',
        'x',
        'youtube'
    ];

    const accounts = {};

    function platformName(platform) {

        const names = {
            instagram: 'Instagram',
            tiktok: 'TikTok',
            facebook: 'Facebook',
            x: 'X',
            youtube: 'YouTube'
        };

        return names[platform] || platform;
    }

    function createPlatformFields(platform) {

        const container = document.querySelector(
            '.social-platform-fields[data-platform="' + platform + '"]'
        );

        if (!container) {
            return;
        }

        container.innerHTML = `
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="at-outline"></ion-icon>

                <input
                    type="text"
                    class="form-control social-username"
                    data-platform="${platform}"
                    placeholder="username"
                    autocomplete="off"
                >

                <label class="color-highlight">
                    ${platformName(platform)} Username
                </label>
            </div>

            <div class="social-following-wrapper" data-platform="${platform}">

                <div class="text-center mb-2">
                    <span class="font-700 font-18 social-following-display">
                        2,000
                    </span>
                    <span class="opacity-60">
                        followers
                    </span>
                </div>

                <input
                    type="range"
                    class="form-range social-following-slider"
                    data-platform="${platform}"
                    min="2000"
                    max="1000000"
                    step="1000"
                    value="2000"
                >

                <div class="form-check icon-check mt-3 mb-3">
                    <input
                        class="form-check-input social-over-million"
                        type="checkbox"
                        data-platform="${platform}"
                        id="over-million-${platform}"
                    >

                    <label
                        class="form-check-label"
                        for="over-million-${platform}"
                    >
                        More than 1 million
                    </label>

                    <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                    <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
                </div>

            </div>
        `;

        const usernameInput = container.querySelector('.social-username');
        const slider = container.querySelector('.social-following-slider');
        const display = container.querySelector('.social-following-display');
        const overMillion = container.querySelector('.social-over-million');

        usernameInput.addEventListener('input', refreshSocialsGate);

        function updateSliderFill() {
            const min = Number(slider.min);
            const max = Number(slider.max);
            const percent = max > min
                ? ((Number(slider.value) - min) / (max - min)) * 100
                : 0;

            slider.style.setProperty('--range-fill', percent + '%');
        }

        updateSliderFill();

        slider.addEventListener('input', function () {

            display.textContent =
                Number(this.value).toLocaleString();

            updateSliderFill();

        });

        overMillion.addEventListener('change', function () {

            if (this.checked) {

                slider.min = '1000000';
                slider.max = '50000000';
                slider.step = '50000';
                slider.value = '1000000';

            } else {

                slider.min = '2000';
                slider.max = '1000000';
                slider.step = '1000';
                slider.value = '2000';

            }

            display.textContent =
                Number(slider.value).toLocaleString();

            updateSliderFill();
        });

        accounts[platform] = {
            usernameInput: usernameInput,
            slider: slider
        };
    }

    function showPlatform(platform, visible) {

        const container = document.querySelector(
            '.social-platform-fields[data-platform="' + platform + '"]'
        );

        if (!container) {
            return;
        }

        container.style.display = visible ? 'block' : 'none';
    }

    platforms.forEach(function (platform) {

        createPlatformFields(platform);

        const checkbox = document.getElementById(
            'social-' + platform
        );

        checkbox.addEventListener('change', function () {

            showPlatform(platform, this.checked);
            refreshSocialsGate();

        });

    });

    // ---- Live Next-button gating ----
    // Greys out and disables Next (.btn-disabled, see app-theme.css)
    // until at least one platform is selected AND every selected
    // platform has a username entered — same requirement the submit
    // handler below already enforces, just checked live instead of only
    // after a click. Same convention as the campaign wizard's own
    // step*Filled()/refreshStep*Gate() functions.
    function socialsFilled() {
        const checkedPlatforms = platforms.filter(function (platform) {
            return document.getElementById('social-' + platform).checked;
        });

        if (checkedPlatforms.length === 0) {
            return false;
        }

        return checkedPlatforms.every(function (platform) {
            const account = accounts[platform];
            return account && account.usernameInput.value.trim().length > 0;
        });
    }

    function refreshSocialsGate() {
        submitButton.classList.toggle('btn-disabled', !socialsFilled());
    }

    refreshSocialsGate();

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        const socials = [];

        for (const platform of platforms) {

            const checkbox = document.getElementById('social-' + platform);

            if (!checkbox.checked) {
                continue;
            }

            const usernameInput = accounts[platform].usernameInput;
            const slider = accounts[platform].slider;

            const username = usernameInput.value.trim().replace(/^@+/, '');

            if (!username) {

                AppToast.warning(
                    'Please enter your ' +
                    platformName(platform) +
                    ' username.'
                );

                usernameInput.focus();

                return;
            }

            socials.push({
                platform: platform,
                username: username,
                following_count: parseInt(slider.value, 10)
            });
        }

        if (socials.length === 0) {

            AppToast.warning(
                'Please select at least one social media platform.'
            );

            return;
        }

        submitButton.disabled = true;

        fetch(form.action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value
            },
            body: JSON.stringify({ socials: socials })
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {

                    AppToast.success(result.body.message || 'Saved.');

                    setTimeout(function () {
                        Turbo.visit('{{ route('influencer.onboarding.content') }}');
                    }, 600);

                    return;
                }

                const errors = result.body.errors;

                const message = errors
                    ? Object.values(errors)[0][0]
                    : (result.body.message || 'Something went wrong.');

                AppToast.error(message);

                submitButton.disabled = false;
            })
            .catch(function () {

                AppToast.error('Something went wrong. Please try again.');

                submitButton.disabled = false;
            });
    });

});
</script>

@endsection
