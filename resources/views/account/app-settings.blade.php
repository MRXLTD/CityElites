{{-- App Settings — theme (appearance/accent) + notification preferences,
     split out of Account Settings (which stays profile/identity data)
     and out of the sidebar's old Theme popup sheet + inline Dark Mode
     toggle (both relocated here as real page content instead — explicit
     request). Same for both account types. --}}
@extends('layouts.app')

@section('title', 'App Settings')

@section('content')

<div class="page-title page-title-fixed">
    <h1>App Settings</h1>
</div>

<div class="page-title-clear"></div>

{{-- Theme — Appearance segmented (Auto/Light/Dark) + quick Dark Mode
     toggle + Accent Color swatches, moved verbatim from the old
     components/menu-colors.blade.php sheet and menu-main.blade.php's
     own inline toggle. [data-set-theme-mode]/[data-set-accent]/
     [data-toggle-theme] are handled by app-theme.js's existing
     document-level delegated listeners (never scoped to the old sheet
     specifically), and updatePickerActiveStates() already runs on every
     page load — so this content works identically as plain page
     content with no JS changes needed. --}}
<style>
    .appearance-segmented {
        display: flex;
        gap: 4px;
        padding: 4px;
        border-radius: 14px;
        background-color: rgba(120, 120, 128, .12);
    }

    body.theme-dark .appearance-segmented {
        background-color: rgba(120, 120, 128, .24);
    }

    .appearance-segmented a {
        flex: 1;
        text-align: center;
        padding: 10px 0;
        border-radius: 10px;
        font-size: 12px;
        font-weight: 600;
        color: inherit;
        opacity: .6;
    }

    .appearance-segmented a ion-icon {
        /* font-size does nothing on <ion-icon> — sizing is width/height
           only. display:block + margin:0 auto centers it under
           text-align:center, which alone only aligns inline content. */
        display: block;
        width: 16px;
        height: 16px;
        margin: 0 auto 3px;
    }

    .appearance-segmented a.active {
        background-color: #fff;
        box-shadow: 0 1px 4px rgba(0, 0, 0, .15);
        opacity: 1;
    }

    body.theme-dark .appearance-segmented a.active {
        background-color: #3a3a3c;
    }

    .accent-swatch-grid {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        gap: 14px;
        justify-items: center;
    }

    .accent-swatch-grid a {
        width: 42px;
        height: 42px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #fff;
        font-size: 15px;
        box-shadow: 0 2px 6px rgba(0, 0, 0, .15);
    }

    .accent-swatch-grid a ion-icon {
        opacity: 0;
        transform: scale(.5);
        transition: all 150ms ease;
    }

    .accent-swatch-grid a.active {
        box-shadow: 0 0 0 3px rgba(120, 120, 128, .25), 0 2px 6px rgba(0, 0, 0, .15);
    }

    .accent-swatch-grid a.active ion-icon {
        opacity: 1;
        transform: scale(1);
    }

    .ios-switch-icon ion-icon {
        position: absolute;
        top: 50%;
        width: 12px;
        height: 12px;
        transform: translateY(-50%);
        pointer-events: none;
        z-index: 5;
    }

    .ios-switch-icon ion-icon:first-of-type {
        left: 9px;
    }

    .ios-switch-icon ion-icon:last-of-type {
        right: 9px;
    }

    /* Vendor's `.ios-switch{margin-right:-32px}` (bootstrap.css) assumes
       it's the LAST element in a `.list-menu` row, which carries its own
       generous right padding to compensate — this page instead places the
       switch as the trailing item in a plain `.d-flex` row inside a card's
       `.content` (this app's only current use of .ios-switch; there's no
       .list-menu context here to absorb that negative margin), so the
       switch was bleeding well past the card's own right edge instead of
       stopping at its padding. Reset to 0 so it stays inside the row like
       every other trailing control in this app. */
    .ios-switch {
        margin-right: 0;
    }
</style>

<div class="card card-style">
    <div class="content mb-3">

        <h3>Appearance</h3>

        <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Theme</p>

        <div class="appearance-segmented mb-3">
            <a href="#" data-set-theme-mode="auto">
                <ion-icon name="contrast"></ion-icon> Auto
            </a>
            <a href="#" data-set-theme-mode="light">
                <ion-icon name="sunny"></ion-icon> Light
            </a>
            <a href="#" data-set-theme-mode="dark">
                <ion-icon name="moon"></ion-icon> Dark
            </a>
        </div>

        <div class="d-flex align-items-center">
            <div class="flex-grow-1 pe-3">
                <h5 class="font-600 font-14 mb-0">Dark Mode</h5>
                <p class="font-11 opacity-60 mb-0">Quick toggle between Light and Dark.</p>
            </div>
            <div class="custom-control small-switch ios-switch">
                <input data-toggle-theme type="checkbox" class="ios-input" id="toggle-dark-app-settings">
                <label class="custom-control-label" for="toggle-dark-app-settings"></label>
            </div>
        </div>

    </div>
</div>

<div class="card card-style">
    <div class="content mb-3">

        <h3>Accent Color</h3>

        <div class="accent-swatch-grid mb-1">
            <a href="#" data-set-accent="blue"   style="background-color:#007AFF"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="purple" style="background-color:#AF52DE"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="pink"   style="background-color:#FF2D55"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="red"    style="background-color:#FF3B30"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="orange" style="background-color:#FF9500"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="yellow" style="background-color:#FFCC00"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="green"  style="background-color:#34C759"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="teal"   style="background-color:#5AC8FA"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="indigo" style="background-color:#5856D6"><ion-icon name="checkmark"></ion-icon></a>
            <a href="#" data-set-accent="gray"   style="background-color:#8E8E93"><ion-icon name="checkmark"></ion-icon></a>
        </div>

    </div>
</div>

{{-- Preferences — iOS Toggle Style 2, relocated from Account Settings.
     Independently toggleable — in-app banners and sound chimes can be
     in any combination — so each switch posts its own value the instant
     it's flipped, same "instant-save, no separate Save button"
     convention as the Theme controls above. --}}
<div class="card card-style">
    <div class="content mb-3">

        <h3>Notifications</h3>

        {{-- Web push, per device — driven entirely by app-push.js
             (shown/hidden and checked from the browser's real state). --}}
        <div class="d-flex align-items-center mb-3" id="pref-push-row" style="display:none !important;">
            <div class="flex-grow-1 pe-3">
                <h5 class="font-600 font-14 mb-0">Push Notifications</h5>
                <p class="font-11 opacity-60 mb-0">Alerts on this device for messages, offers and visits, even when the app is closed.</p>
            </div>
            <div class="custom-control ios-switch ios-switch-icon">
                <input type="checkbox" class="ios-input" id="pref-push-toggle">
                <label class="custom-control-label" for="pref-push-toggle"></label>
                <ion-icon name="checkmark" class="color-white"></ion-icon>
                <ion-icon name="close" class="color-white"></ion-icon>
            </div>
        </div>

        <div class="d-flex mb-3" id="pref-push-install-hint" style="display:none !important;">
            <ion-icon name="share" class="color-highlight me-2 flex-shrink-0" style="width:18px; height:18px;"></ion-icon>
            <p class="font-12 mb-0 line-height-s">
                <strong>Push notifications:</strong> on iPhone and iPad, tap Share → <strong>Add to Home Screen</strong>,
                open the app from your Home Screen, then turn them on here.
            </p>
        </div>

        <p class="font-11 opacity-60 mb-3" id="pref-push-unsupported" style="display:none !important;">
            Push notifications aren't available in this browser.
        </p>

        <div class="d-flex align-items-center">
            <div class="flex-grow-1 pe-3">
                <h5 class="font-600 font-14 mb-0">Sound Notifications</h5>
                <p class="font-11 opacity-60 mb-0">Play a chime when a new message arrives.</p>
            </div>
            <div class="custom-control ios-switch ios-switch-icon">
                <input type="checkbox" class="ios-input" id="pref-sound-toggle" data-pref="notification_sound_enabled" {{ $user->notification_sound_enabled ? 'checked' : '' }}>
                <label class="custom-control-label" for="pref-sound-toggle"></label>
                <ion-icon name="checkmark" class="color-white"></ion-icon>
                <ion-icon name="close" class="color-white"></ion-icon>
            </div>
        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // ---- Preferences ----
    // Instant-save on toggle, same convention as the Theme controls
    // above. Each switch posts only its own field
    // (NotificationPreferenceController::update() accepts either
    // independently), and updates document.body's own data attributes
    // immediately so app-notifications.js's live poll respects the new
    // setting within this same session, without waiting for a fresh
    // page load to re-render <body>.
    document.querySelectorAll('.ios-input[data-pref]').forEach(function (toggle) {
        toggle.addEventListener('change', function () {

            const field = this.dataset.pref;
            const value = this.checked;

            fetch('{{ route('preferences.notifications') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify({ [field]: value }),
            })
                .then(function (response) {
                    if (!response.ok) {
                        throw new Error('Request failed');
                    }

                    if (field === 'notification_sound_enabled') {
                        document.body.dataset.notificationSoundEnabled = value ? 'true' : 'false';
                    }
                })
                .catch(function () {
                    toggle.checked = !value;
                    AppToast.error('Something went wrong. Please try again.');
                });
        });
    });

});
</script>

@endsection
