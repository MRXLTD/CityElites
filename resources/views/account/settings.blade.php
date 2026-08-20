@extends('layouts.app')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Account Settings</h1>
</div>

<div class="page-title-clear"></div>

@php
    // Shared between brand and influencer — same square upload+crop
    // widget, pointed at whichever account type's own upload endpoint
    // (both controllers expose the identical uploadProfileImage()
    // shape — see BrandOnboardingController/InfluencerOnboardingController).
    $profileImageUrl = $brandProfile?->profileImageUrl() ?? $influencerProfile?->profileImageUrl();
    $profileImageUploadRoute = $brandProfile ? 'brand.onboarding.profile-image' : 'influencer.onboarding.profile-image';
    $profileImagePlaceholderIcon = $brandProfile ? 'business' : 'person';

    // Precomputed here rather than inline in the script block below —
    // Blade's @json directive doesn't reliably parse a multi-line
    // expression (a real compile break, confirmed live: it silently
    // truncated a multi-line ->map(fn () => [...]) call mid-array,
    // producing invalid PHP), so keep the argument a single simple
    // variable reference.
    $accountInfluencerLocationsForJs = $influencerLocations->map(fn ($influencerLocation) => [
        'id' => $influencerLocation->location->id,
        'name' => $influencerLocation->location->name,
        'country' => $influencerLocation->location->country,
    ]);
@endphp

@if ($brandProfile || $influencerProfile)
    {{-- Profile picture — same upload+crop mechanics as
         brand/onboarding/location.blade.php's own copy (see that file for
         the full reasoning on every choice here), just without the
         "Required" gating language, since this is an already-completed
         profile being edited rather than being set up for the first
         time. --}}
    <div class="card card-style">
        <div class="content mb-3">

            <h3>{{ $brandProfile ? 'Business profile picture' : 'Profile picture' }}</h3>

            <p class="color-theme opacity-60">
                Shown to {{ $brandProfile ? 'influencers' : 'brands' }} across the app.
            </p>

            <div class="text-center mb-3">

                <div id="profile-image-preview-wrapper"
                     class="rounded-sm overflow-hidden w-100 mb-3 gradient-highlight color-white d-flex align-items-center justify-content-center"
                     style="aspect-ratio:1/1;">
                    @if ($profileImageUrl)
                        <img id="profile-image-preview" src="{{ $profileImageUrl }}" style="width:100%; height:100%; object-fit:cover;">
                    @else
                        <ion-icon name="{{ $profileImagePlaceholderIcon }}" id="profile-image-placeholder-icon" style="width:64px; height:64px;"></ion-icon>
                        <img id="profile-image-preview" src="" style="width:100%; height:100%; object-fit:cover; display:none;">
                    @endif
                </div>

                <label id="profile-image-upload-btn" class="btn btn-full btn-m rounded-s border-highlight color-highlight font-700 mb-0">
                    <span id="profile-image-upload-label">{{ $profileImageUrl ? 'Change Photo' : 'Upload Photo' }}</span>
                    <input type="file" id="profile-image-file-input" accept="image/*" class="d-none">
                </label>

            </div>

        </div>
    </div>
@endif

@if ($brandProfile)
    {{-- Business locations — same add/remove mechanics as
         brand/onboarding/location.blade.php's own copy. --}}
    <div class="card card-style">
        <div class="content mb-3">

            <h3>Business locations</h3>

            <p class="color-theme opacity-60">
                Where influencers visit to complete collaborations. Up to {{ $maxLocations }}.
            </p>

            <div id="locations-list" class="mb-3">
                @foreach ($locations as $location)
                    <div class="d-flex align-items-center justify-content-between bg-theme rounded-s px-3 py-2 mb-2"
                         data-location-row
                         data-location-id="{{ $location->id }}">
                        <div class="d-flex align-items-center">
                            <ion-icon name="location" class="color-highlight me-2"></ion-icon>
                            <span class="color-theme">{{ $location->formatted_address }}</span>
                        </div>

                        <button type="button"
                                class="btn btn-xxs rounded-s bg-red-dark color-white location-remove-btn"
                                data-location-id="{{ $location->id }}">
                            <ion-icon name="close"></ion-icon>
                        </button>
                    </div>
                @endforeach
            </div>

            <div id="locations-count" class="font-11 opacity-60 mb-3">
                {{ $locations->count() }} of {{ $maxLocations }} locations added
            </div>

            <a href="#" id="add-location-toggle" class="btn btn-full btn-m rounded-s border-highlight color-highlight font-700 text-uppercase mb-3">
                <ion-icon name="add-circle" class="me-1"></ion-icon>
                Add Location
            </a>

            <div id="add-location-panel" style="display:none;">

                <div class="input-style has-borders has-icon mb-1">
                    <ion-icon name="location"></ion-icon>

                    <input
                        type="text"
                        class="form-control"
                        id="address-search"
                        placeholder="Start typing your address"
                        autocomplete="off"
                    >

                    <label for="address-search" class="color-highlight">Business Address</label>
                </div>

                <div id="address-results" class="mb-3" style="display:none;"></div>

                <button type="button"
                        id="add-location-cancel"
                        class="btn btn-full btn-s rounded-s color-theme opacity-60 mb-3">
                    Cancel
                </button>

            </div>

        </div>
    </div>
@endif

{{-- Username — same live-availability check as onboarding.username.edit
     (AccountSettingsController::updateUsername() reuses that exact rule
     set, and this form calls that same onboarding.username.check route
     directly rather than duplicating it), just editable afterward now
     instead of a one-time onboarding choice. --}}
<div class="card card-style">
    <div class="content mb-3">

        <h3>Username</h3>

        <p class="color-theme opacity-60">
            This is how brands and influencers find and mention you across the app.
        </p>

        <div class="input-style has-borders has-icon validate-field mb-1">
            <ion-icon name="at-outline"></ion-icon>

            <input
                type="text"
                class="form-control"
                id="account-username"
                value="{{ $user->username }}"
                autocomplete="off"
                autocapitalize="off"
                spellcheck="false"
            >

            <label for="account-username" class="color-highlight">Username</label>

            <ion-icon name="close" id="account-username-invalid-icon" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" id="account-username-valid-icon" class="disabled valid color-green-dark"></ion-icon>
        </div>

        <p class="font-11 opacity-60 mb-3" id="account-username-hint">Lowercase letters, numbers, and hyphens only.</p>

        <a href="#" id="account-save-username-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-0">
            Save
        </a>

    </div>
</div>

{{-- Personal details --}}
<div class="card card-style">
    <div class="content mb-3">

        <h3>Personal details</h3>

        {{-- No generic "Name" field for a brand account — its business
             name (below) and its Contact Person's name (also below)
             already covered the same ground, reported as double work.
             An influencer still has just the one personal name. --}}
        @unless ($brandProfile)
            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="person"></ion-icon>
                <input type="text" class="form-control" id="account-name" value="{{ $user->name }}" placeholder="Name">
                <label for="account-name" class="color-highlight">Name</label>
            </div>
        @endunless

        @if ($brandProfile)
            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="business"></ion-icon>
                <input type="text" class="form-control" id="account-business-name" value="{{ $brandProfile->business_name }}" placeholder="Business Name">
                <label for="account-business-name" class="color-highlight">Business Name</label>
            </div>

            <div class="divider mt-1 mb-3"></div>

            <p class="font-11 text-uppercase font-600 opacity-60 mb-2">Contact Person</p>
            <p class="font-11 color-theme opacity-60 mb-3">
                Who influencers or support should actually reach, if that's not you as the business itself.
            </p>

            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="person-circle"></ion-icon>
                <input type="text" class="form-control" id="account-contact-name" value="{{ $brandProfile->contact_name }}" placeholder="Contact Name">
                <label for="account-contact-name" class="color-highlight">Contact Name</label>
            </div>

            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="call"></ion-icon>
                <input type="tel" class="form-control" id="account-contact-phone" value="{{ $brandProfile->contact_phone }}" placeholder="+371 20000000">
                <label for="account-contact-phone" class="color-highlight">Contact Phone</label>
            </div>
        @endif

        <a href="#" id="account-save-profile-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-0">
            Save
        </a>

    </div>
</div>

@if ($influencerProfile)
    {{-- Cities — same search-and-select-up-to-3 widget as profile/
         complete.blade.php's own onboarding step (see that file for the
         full reasoning), just pre-populated from $influencerLocations and
         posting to account.locations.update instead of the onboarding
         about-you endpoint. --}}
    <div class="card card-style">
        <div class="content mb-3">

            <h3>Cities</h3>

            <p class="color-theme opacity-60">
                Where you're based or work — shown on your public profile and used for "Near Me" sorting on Discover.
            </p>

            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="location"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="account-location-search"
                    placeholder="Start typing a city"
                    autocomplete="off"
                >
            </div>

            <div id="account-location-results" class="mb-3" style="display:none;"></div>

            <p class="font-11 color-theme opacity-60 mb-3">
                Select up to 3 locations where you are based or work.
            </p>

            <div id="account-selected-locations" class="mb-3"></div>

            <a href="#" id="account-save-locations-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-0">
                Save
            </a>

        </div>
    </div>

    {{-- Social accounts — same checkbox-reveals-username+follower-slider
         pattern as profile/socials.blade.php's own onboarding step (see
         that file for the full reasoning), just pre-populated from
         $socialAccounts and posting to account.socials.update instead of
         the onboarding endpoint. Username fields never show/accept a
         literal @ — see CLAUDE.md's "Social usernames" convention. --}}
    <div class="card card-style">
        <div class="content mb-3">

            <h3>Social accounts</h3>

            <p class="color-theme opacity-60">
                These show up on your public profile, and drive which offers you're eligible for.
            </p>

            @php
                $accountSettingsPlatforms = ['instagram' => 'Instagram', 'tiktok' => 'TikTok', 'facebook' => 'Facebook', 'x' => 'X', 'youtube' => 'YouTube'];
                $existingSocialsByPlatform = $socialAccounts->keyBy('platform');
            @endphp

            @foreach ($accountSettingsPlatforms as $platformValue => $platformLabel)
                @php $existingSocial = $existingSocialsByPlatform->get($platformValue); @endphp

                <div class="form-check icon-check mb-3">
                    <input
                        class="form-check-input account-social-platform-check"
                        type="checkbox"
                        value="{{ $platformValue }}"
                        id="account-social-{{ $platformValue }}"
                        {{ $existingSocial ? 'checked' : '' }}
                    >
                    <label class="form-check-label" for="account-social-{{ $platformValue }}">{{ $platformLabel }}</label>
                    <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                    <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
                </div>

                <div class="account-social-platform-fields mb-4"
                     data-platform="{{ $platformValue }}"
                     data-username="{{ $existingSocial->username ?? '' }}"
                     data-following="{{ $existingSocial->following_count ?? 2000 }}"
                     style="{{ $existingSocial ? '' : 'display:none;' }}"></div>
            @endforeach

            <a href="#" id="account-save-socials-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-0">
                Save
            </a>

        </div>
    </div>
@endif

{{-- Email — the field itself stays editable/dismissable at any time
     (per explicit product decision), but the actual users.email column
     is never written until the OTP sent to the NEW address is confirmed
     — see EmailChangeService. --}}
<div class="card card-style">
    <div class="content mb-3">

        <h3>Email address</h3>

        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="mail"></ion-icon>
            <input type="email" class="form-control" id="account-email" value="{{ $user->email }}" placeholder="Email">
            <label for="account-email" class="color-highlight">Email</label>
        </div>

        <p class="font-11 color-theme opacity-60 mb-3">
            Changing this requires confirming a code sent to the new address before it takes effect.
        </p>

        <a href="#" id="account-request-email-btn" class="btn btn-full btn-m rounded-s border-highlight color-highlight font-700 text-uppercase mb-0">
            Update Email
        </a>

        {{-- Pending-confirmation state — shown once requestEmailChange()
             succeeds, hidden again on cancel or on successful verify. --}}
        <div id="account-email-pending-wrap" style="display:none;">

            <div class="divider mt-3 mb-3"></div>

            <p class="font-13 color-theme mb-1">
                Confirm <strong id="account-email-pending-address">&nbsp;</strong>
            </p>
            <p class="font-11 color-theme opacity-60 mb-3">
                Enter the 4-digit code we sent there. Your email stays <strong>{{ $user->email }}</strong> until you confirm.
            </p>

            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="keypad"></ion-icon>
                <input type="text" class="form-control" id="account-email-otp" placeholder="4-digit code" inputmode="numeric" maxlength="4" autocomplete="one-time-code">
                <label for="account-email-otp" class="color-highlight">Confirmation Code</label>
            </div>

            <a href="#" id="account-verify-email-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-2">
                Confirm Change
            </a>

            <a href="#" id="account-cancel-email-btn" class="btn btn-full btn-s rounded-s color-theme opacity-60 mb-0">
                Cancel
            </a>

        </div>

    </div>
</div>

{{-- Danger zone — password re-entry required (see
     AccountSettingsController::destroy()'s own docblock for why a
     same-session confirm sheet alone isn't enough here), confirmed via
     the app's existing generic confirm-action sheet pattern
     (window.confirmAction — components/action-sheets.blade.php) rather
     than a bespoke one. --}}
<div class="card card-style">
    <div class="content mb-3">

        <h3 class="color-red-dark">Danger zone</h3>

        <p class="color-theme opacity-60 mb-3">
            Permanently deletes your account and everything tied to it —
            @if ($brandProfile)
                campaigns, offers, applications, conversations.
            @else
                applications, conversations, saved details.
            @endif
            This can't be undone.
        </p>

        <a href="#" id="account-delete-btn" class="btn btn-full btn-m rounded-s bg-red-dark color-white text-uppercase font-700 mb-0">
            Delete Account
        </a>

    </div>
</div>

{{-- Delete Account confirmation — its own sheet rather than the shared
     #menu-confirm (window.confirmAction), since this specifically needs
     a password field the generic yes/no sheet has no room for. --}}
<div id="menu-delete-account" class="menu menu-box-bottom rounded-m" data-menu-height="320">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <h1 class="pb-2">Delete Account?</h1>
        <p class="font-11 color-theme opacity-60 mb-3">
            Enter your password to confirm. This immediately and permanently deletes your account — there's no undo.
        </p>

        <div class="input-style has-borders has-icon mb-3">
            <ion-icon name="lock-closed"></ion-icon>
            <input type="password" class="form-control" id="account-delete-password" placeholder="Password" autocomplete="current-password">
            <label for="account-delete-password" class="color-highlight">Password</label>
        </div>

        <a href="#" id="account-delete-confirm-btn" class="btn btn-full btn-m rounded-s bg-red-dark color-white text-uppercase font-700 mb-0">
            Permanently Delete Account
        </a>

    </div>
</div>

{{-- Crop Profile Picture — identical mechanics to
     brand/onboarding/location.blade.php's own copy (see that file's
     script block for the full reasoning behind every choice here). --}}
@if ($brandProfile || $influencerProfile)
    <div id="menu-profile-crop" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
        <div class="content">

            <a href="#" id="profile-crop-close-btn" class="position-absolute" style="top:20px; right:20px; z-index:10;">
                <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
            </a>

            <h1 class="pb-2">Frame Your Photo</h1>
            <p class="font-11 color-theme opacity-60 mb-3">
                Drag to reposition, use the slider to zoom. The photo must fill the frame before you can crop it.
            </p>

            <div id="profile-crop-frame" class="position-relative rounded-sm mb-3 mx-auto" style="aspect-ratio:1/1; width:260px; background:#000; overflow:hidden; touch-action:none;">
                <img id="profile-crop-image" src="" draggable="false" style="position:absolute; top:0; left:0; max-width:none; cursor:grab;">
            </div>

            <input type="range" class="form-range mb-4" id="profile-crop-zoom-slider" min="0" max="1" step="0.001" value="0">

            <button type="button" id="profile-crop-confirm-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase mb-4">
                <span id="profile-crop-confirm-label">Crop</span>
                <ion-icon name="sync" id="profile-crop-spinner" class="spin-icon ms-2" style="width:18px; height:18px; display:none;"></ion-icon>
            </button>

        </div>
    </div>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Same guard as this app's other page-specific scripts (see
    // CLAUDE.md's Turbo Drive gotchas) — #account-save-profile-btn always
    // renders for both account types on this page, so it's a reliable
    // proxy for every other element this script touches further down
    // (saveProfileBtn/requestEmailBtn/verifyEmailBtn/cancelEmailBtn/
    // deleteBtn/deleteConfirmBtn/fileInput, etc. — this single early
    // check covers all of them without needing one guard per lookup).
    if (!document.getElementById('account-save-profile-btn')) {
        return;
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

    // ---- Personal details: Save ----

    const saveProfileBtn = document.getElementById('account-save-profile-btn');
    const nameField = document.getElementById('account-name');
    const businessNameField = document.getElementById('account-business-name');
    const contactNameField = document.getElementById('account-contact-name');
    const contactPhoneField = document.getElementById('account-contact-phone');

    // Same "+ can't be removed" enforcement as every other phone field
    // in this app (see profile/complete.blade.php's identical block).
    if (contactPhoneField) {
        contactPhoneField.addEventListener('input', function () {
            const cursorPos = this.selectionStart;
            const before = this.value;
            const after = before ? '+' + before.replace(/\+/g, '') : '';

            if (after === before) {
                return;
            }

            const newPos = Math.max(1, cursorPos + (after.length - before.length));
            this.value = after;
            this.setSelectionRange(newPos, newPos);
        });
    }

    saveProfileBtn.addEventListener('click', function (event) {

        event.preventDefault();

        const payload = {};

        if (nameField) {
            payload.name = nameField.value;
        }

        if (businessNameField) {
            payload.business_name = businessNameField.value;
            payload.contact_name = contactNameField.value.trim() || null;
            payload.contact_phone = contactPhoneField.value.trim().replace(/\s+/g, '') || null;
        }

        fetch('{{ route('account.profile.update') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify(payload),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Saved.');
                    return;
                }

                const errors = result.body.errors;
                const message = errors ? Object.values(errors)[0][0] : (result.body.message || 'Something went wrong.');
                AppToast.error(message);
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    // ---- Username ----
    // Same debounced live-check pattern as onboarding/username.blade.php,
    // reusing that same onboarding.username.check route directly (it
    // already excludes the current user's own row via
    // `where('id', '!=', $user->id)`, which is exactly what an edit
    // needs too). Starts enabled/valid since the pre-filled value is
    // already the user's own current username — only re-gated while
    // actively typing a change.
    (function () {
        const usernameField = document.getElementById('account-username');
        const invalidIcon = document.getElementById('account-username-invalid-icon');
        const validIcon = document.getElementById('account-username-valid-icon');
        const hint = document.getElementById('account-username-hint');
        const saveBtn = document.getElementById('account-save-username-btn');

        if (!usernameField || !invalidIcon || !validIcon || !hint || !saveBtn) {
            return;
        }

        const originalUsername = usernameField.value;
        let searchTimeout = null;
        let requestId = 0;
        let isAvailable = true;

        function setChecking() {
            invalidIcon.classList.add('disabled');
            validIcon.classList.add('disabled');
            hint.textContent = 'Lowercase letters, numbers, and hyphens only.';
        }

        function setValid() {
            invalidIcon.classList.add('disabled');
            validIcon.classList.remove('disabled');
            hint.textContent = 'This username is available.';
        }

        function setInvalid(message) {
            invalidIcon.classList.remove('disabled');
            validIcon.classList.add('disabled');
            hint.textContent = message || 'This username is already taken.';
        }

        function refreshGate() {
            saveBtn.classList.toggle('btn-disabled', !isAvailable);
        }

        usernameField.addEventListener('input', function () {

            const cleaned = this.value.toLowerCase().replace(/[^a-z0-9-]/g, '');

            if (cleaned !== this.value) {
                this.value = cleaned;
            }

            clearTimeout(searchTimeout);

            const value = this.value.trim();

            if (value === originalUsername) {
                isAvailable = true;
                setValid();
                refreshGate();
                return;
            }

            isAvailable = false;
            refreshGate();

            if (value.length < 2) {
                setChecking();
                return;
            }

            searchTimeout = setTimeout(function () {

                const currentRequest = ++requestId;

                fetch('{{ route('onboarding.username.check') }}?username=' + encodeURIComponent(value), {
                    headers: { 'Accept': 'application/json' }
                })
                    .then(function (response) {
                        return response.json();
                    })
                    .then(function (data) {

                        if (currentRequest !== requestId) {
                            return;
                        }

                        isAvailable = !!data.available;

                        isAvailable ? setValid() : setInvalid();
                        refreshGate();
                    })
                    .catch(function () {
                        if (currentRequest !== requestId) {
                            return;
                        }

                        isAvailable = false;
                        setInvalid('Could not check availability. Please try again.');
                        refreshGate();
                    });

            }, 300);
        });

        saveBtn.addEventListener('click', function (event) {

            event.preventDefault();

            if (saveBtn.classList.contains('btn-disabled')) {
                return;
            }

            fetch('{{ route('account.username.update') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify({ username: usernameField.value }),
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { status: response.status, body: data };
                    });
                })
                .then(function (result) {

                    if (result.status >= 200 && result.status < 300) {
                        AppToast.success(result.body.message || 'Saved.');
                        return;
                    }

                    const errors = result.body.errors;
                    const message = errors ? Object.values(errors)[0][0] : (result.body.message || 'Something went wrong.');
                    AppToast.error(message);
                })
                .catch(function () {
                    AppToast.error('Something went wrong. Please try again.');
                });
        });
    })();

    // ---- Cities ----
    // Same search-and-select-up-to-3 mechanics as profile/complete.
    // blade.php's own onboarding step (see that file for the full
    // reasoning) — this copy just pre-populates `selected` from
    // $influencerLocations instead of starting empty, and posts to
    // account.locations.update instead of the onboarding endpoint.

    @if ($influencerProfile)
    (function () {
        const locationSearch = document.getElementById('account-location-search');
        const locationResults = document.getElementById('account-location-results');
        const selectedLocations = document.getElementById('account-selected-locations');
        const saveLocationsBtn = document.getElementById('account-save-locations-btn');

        if (!locationSearch || !locationResults || !selectedLocations || !saveLocationsBtn) {
            return;
        }

        let selected = @json($accountInfluencerLocationsForJs);

        let searchTimeout = null;
        let requestId = 0;

        function renderLocations() {

            selectedLocations.innerHTML = '';

            selected.forEach(function (location, index) {

                const item = document.createElement('div');

                item.className = 'd-flex align-items-center justify-content-between bg-theme rounded-s px-3 py-2 mb-2';

                item.innerHTML = `
                    <div>
                        <span class="font-600">${location.name}</span>
                        <span class="font-11 opacity-60 d-block">${location.country}</span>
                    </div>

                    <button
                        type="button"
                        class="btn btn-xxs rounded-s bg-red-dark color-white account-remove-location"
                        data-index="${index}"
                    >
                        <ion-icon name="close"></ion-icon>
                    </button>
                `;

                selectedLocations.appendChild(item);
            });

            selectedLocations.querySelectorAll('.account-remove-location').forEach(function (button) {

                button.addEventListener('click', function () {

                    const index = parseInt(this.dataset.index, 10);

                    selected.splice(index, 1);

                    renderLocations();
                });
            });

            locationSearch.disabled = selected.length >= 3;
            locationSearch.placeholder = selected.length >= 3
                ? 'Maximum of 3 locations selected'
                : 'Start typing a city';
        }

        function hideResults() {
            locationResults.innerHTML = '';
            locationResults.style.display = 'none';
        }

        function renderResults(locations) {

            locationResults.innerHTML = '';

            if (locations.length === 0) {
                hideResults();
                return;
            }

            locations.forEach(function (location) {

                if (selected.some(function (item) { return item.id === location.id; })) {
                    return;
                }

                const result = document.createElement('a');

                result.href = '#';
                result.className = 'd-flex align-items-center bg-theme rounded-s px-3 py-2 mb-2';
                result.style.textDecoration = 'none';

                result.innerHTML = `
                    <ion-icon name="location" class="color-highlight me-2"></ion-icon>
                    <span class="color-theme">${location.name}, ${location.country}</span>
                `;

                result.addEventListener('click', function (event) {

                    event.preventDefault();

                    if (selected.length >= 3) {
                        AppToast.warning('You can select a maximum of 3 locations.');
                        return;
                    }

                    selected.push(location);

                    locationSearch.value = '';

                    hideResults();
                    renderLocations();
                });

                locationResults.appendChild(result);
            });

            locationResults.style.display = locationResults.children.length > 0 ? 'block' : 'none';
        }

        locationSearch.addEventListener('input', function () {

            const query = this.value.trim();

            clearTimeout(searchTimeout);

            if (query.length < 2) {
                hideResults();
                return;
            }

            searchTimeout = setTimeout(function () {

                const currentRequest = ++requestId;

                fetch('{{ route('locations.search') }}?q=' + encodeURIComponent(query), {
                    headers: { 'Accept': 'application/json' }
                })
                    .then(function (response) {
                        return response.json();
                    })
                    .then(function (locations) {

                        if (currentRequest !== requestId) {
                            return;
                        }

                        renderResults(locations);
                    })
                    .catch(function () {
                        hideResults();
                    });

            }, 250);
        });

        locationSearch.addEventListener('blur', function () {
            setTimeout(hideResults, 150);
        });

        saveLocationsBtn.addEventListener('click', function (event) {

            event.preventDefault();

            if (selected.length === 0) {
                AppToast.warning('Please select at least one location.');
                locationSearch.focus();
                return;
            }

            fetch('{{ route('account.locations.update') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify({
                    locations: selected.map(function (location) {
                        return { id: location.id };
                    }),
                }),
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { status: response.status, body: data };
                    });
                })
                .then(function (result) {

                    if (result.status >= 200 && result.status < 300) {
                        AppToast.success(result.body.message || 'Saved.');
                        return;
                    }

                    const errors = result.body.errors;
                    const message = errors ? Object.values(errors)[0][0] : (result.body.message || 'Something went wrong.');
                    AppToast.error(message);
                })
                .catch(function () {
                    AppToast.error('Something went wrong. Please try again.');
                });
        });

        renderLocations();
    })();
    @endif

    // ---- Social accounts ----
    // Same mechanics as profile/socials.blade.php's own onboarding step
    // (see that file for the full reasoning) — checkbox reveals a
    // username + follower-count-slider block per platform, pre-filled
    // here from whatever's already saved instead of starting empty.

    @if ($influencerProfile)
    (function () {
        const saveSocialsBtn = document.getElementById('account-save-socials-btn');
        const platforms = ['instagram', 'tiktok', 'facebook', 'x', 'youtube'];
        const accounts = {};

        function platformName(platform) {
            const names = { instagram: 'Instagram', tiktok: 'TikTok', facebook: 'Facebook', x: 'X', youtube: 'YouTube' };
            return names[platform] || platform;
        }

        function createPlatformFields(platform) {

            const container = document.querySelector('.account-social-platform-fields[data-platform="' + platform + '"]');

            if (!container) {
                return;
            }

            const existingUsername = container.dataset.username || '';
            const existingFollowing = parseInt(container.dataset.following, 10) || 2000;
            const startsOverMillion = existingFollowing > 1000000;

            container.innerHTML = `
                <div class="input-style has-borders has-icon mb-4">
                    <ion-icon name="at-outline"></ion-icon>
                    <input type="text" class="form-control account-social-username" placeholder="username" autocomplete="off" value="${existingUsername.replace(/"/g, '&quot;')}">
                    <label class="color-highlight">${platformName(platform)} Username</label>
                </div>

                <div class="account-social-following-wrapper">
                    <div class="text-center mb-2">
                        <span class="font-700 font-18 account-social-following-display">${existingFollowing.toLocaleString()}</span>
                        <span class="opacity-60">followers</span>
                    </div>

                    <input type="range" class="form-range account-social-following-slider"
                           min="${startsOverMillion ? 1000000 : 2000}"
                           max="${startsOverMillion ? 50000000 : 1000000}"
                           step="${startsOverMillion ? 50000 : 1000}"
                           value="${existingFollowing}">

                    <div class="form-check icon-check mt-3 mb-0">
                        <input class="form-check-input account-social-over-million" type="checkbox" id="account-over-million-${platform}" ${startsOverMillion ? 'checked' : ''}>
                        <label class="form-check-label" for="account-over-million-${platform}">More than 1 million</label>
                        <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                        <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
                    </div>
                </div>
            `;

            const usernameInput = container.querySelector('.account-social-username');
            const slider = container.querySelector('.account-social-following-slider');
            const display = container.querySelector('.account-social-following-display');
            const overMillion = container.querySelector('.account-social-over-million');

            function updateSliderFill() {
                const min = Number(slider.min);
                const max = Number(slider.max);
                const percent = max > min ? ((Number(slider.value) - min) / (max - min)) * 100 : 0;
                slider.style.setProperty('--range-fill', percent + '%');
            }

            updateSliderFill();

            slider.addEventListener('input', function () {
                display.textContent = Number(this.value).toLocaleString();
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
                display.textContent = Number(slider.value).toLocaleString();
                updateSliderFill();
            });

            accounts[platform] = { usernameInput: usernameInput, slider: slider };
        }

        function showPlatform(platform, visible) {
            const container = document.querySelector('.account-social-platform-fields[data-platform="' + platform + '"]');
            if (container) {
                container.style.display = visible ? 'block' : 'none';
            }
        }

        platforms.forEach(function (platform) {
            createPlatformFields(platform);

            const checkbox = document.getElementById('account-social-' + platform);
            checkbox.addEventListener('change', function () {
                showPlatform(platform, this.checked);
            });
        });

        saveSocialsBtn.addEventListener('click', function (event) {

            event.preventDefault();

            const socials = [];

            for (const platform of platforms) {

                const checkbox = document.getElementById('account-social-' + platform);

                if (!checkbox.checked) {
                    continue;
                }

                const usernameInput = accounts[platform].usernameInput;
                const slider = accounts[platform].slider;
                const username = usernameInput.value.trim().replace(/^@+/, '');

                if (!username) {
                    AppToast.warning('Please enter your ' + platformName(platform) + ' username.');
                    usernameInput.focus();
                    return;
                }

                socials.push({
                    platform: platform,
                    username: username,
                    following_count: parseInt(slider.value, 10),
                });
            }

            fetch('{{ route('account.socials.update') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                },
                body: JSON.stringify({ socials: socials }),
            })
                .then(function (response) {
                    return response.json().then(function (data) {
                        return { status: response.status, body: data };
                    });
                })
                .then(function (result) {

                    if (result.status >= 200 && result.status < 300) {
                        AppToast.success(result.body.message || 'Saved.');
                        return;
                    }

                    const errors = result.body.errors;
                    const message = errors ? Object.values(errors)[0][0] : (result.body.message || 'Something went wrong.');
                    AppToast.error(message);
                })
                .catch(function () {
                    AppToast.error('Something went wrong. Please try again.');
                });
        });
    })();
    @endif

    // ---- Email: request / verify / cancel ----

    const emailField = document.getElementById('account-email');
    const requestEmailBtn = document.getElementById('account-request-email-btn');
    const pendingWrap = document.getElementById('account-email-pending-wrap');
    const pendingAddressEl = document.getElementById('account-email-pending-address');
    const otpField = document.getElementById('account-email-otp');
    const verifyEmailBtn = document.getElementById('account-verify-email-btn');
    const cancelEmailBtn = document.getElementById('account-cancel-email-btn');

    requestEmailBtn.addEventListener('click', function (event) {

        event.preventDefault();

        fetch('{{ route('account.email.request') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ email: emailField.value }),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Code sent.');
                    pendingAddressEl.textContent = result.body.pending_email;
                    pendingWrap.style.display = '';
                    otpField.value = '';
                    otpField.focus();
                    return;
                }

                const errors = result.body.errors;
                const message = errors ? Object.values(errors)[0][0] : (result.body.message || 'Something went wrong.');
                AppToast.error(message);
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    verifyEmailBtn.addEventListener('click', function (event) {

        event.preventDefault();

        fetch('{{ route('account.email.verify') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ code: otpField.value }),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {
                    AppToast.success(result.body.message || 'Email updated.');
                    emailField.value = result.body.email;
                    pendingWrap.style.display = 'none';
                    return;
                }

                const errors = result.body.errors;
                const message = errors ? Object.values(errors)[0][0] : (result.body.message || 'Something went wrong.');
                AppToast.error(message);
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    // "Dismissable" — cancelling reverts the field to the real current
    // email and drops the pending change server-side, no confirmation
    // ever applied.
    cancelEmailBtn.addEventListener('click', function (event) {

        event.preventDefault();

        fetch('{{ route('account.email.cancel') }}', {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function () {
                emailField.value = '{{ $user->email }}';
                pendingWrap.style.display = 'none';
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    @if ($brandProfile)
    // ---- Locations: add ----

    const maxLocations = {{ $maxLocations }};
    let locationsCount = {{ $locations->count() }};

    const addToggle = document.getElementById('add-location-toggle');
    const addPanel = document.getElementById('add-location-panel');
    const addCancel = document.getElementById('add-location-cancel');
    const addressSearch = document.getElementById('address-search');
    const addressResults = document.getElementById('address-results');
    const locationsList = document.getElementById('locations-list');
    const locationsCountEl = document.getElementById('locations-count');

    let searchTimeout = null;
    let requestId = 0;

    function updateLocationsCount() {
        locationsCountEl.textContent = locationsCount + ' of ' + maxLocations + ' locations added';
    }

    function closeAddPanel() {
        addPanel.style.display = 'none';
        addressSearch.value = '';
        hideResults();
    }

    addToggle.addEventListener('click', function (event) {
        event.preventDefault();

        if (locationsCount >= maxLocations) {
            AppToast.warning('You can add up to ' + maxLocations + ' locations.');
            return;
        }

        addPanel.style.display = addPanel.style.display === 'none' ? '' : 'none';

        if (addPanel.style.display !== 'none') {
            addressSearch.focus();
        }
    });

    addCancel.addEventListener('click', function () {
        closeAddPanel();
    });

    function hideResults() {
        addressResults.innerHTML = '';
        addressResults.style.display = 'none';
    }

    function renderResults(results) {

        addressResults.innerHTML = '';

        if (results.length === 0) {
            hideResults();
            return;
        }

        results.forEach(function (result) {

            const item = document.createElement('a');

            item.href = '#';
            item.className = 'd-flex align-items-center bg-theme rounded-s px-3 py-2 mb-2';
            item.style.textDecoration = 'none';

            item.innerHTML = `
                <ion-icon name="location" class="color-highlight me-2"></ion-icon>
                <span class="color-theme">${result.display_name}</span>
            `;

            item.addEventListener('click', function (event) {
                event.preventDefault();
                hideResults();
                submitLocation(result);
            });

            addressResults.appendChild(item);
        });

        addressResults.style.display = 'block';
    }

    addressSearch.addEventListener('input', function () {

        const query = this.value.trim();

        clearTimeout(searchTimeout);

        if (query.length < 3) {
            hideResults();
            return;
        }

        searchTimeout = setTimeout(function () {

            const currentRequest = ++requestId;

            fetch('{{ route('brand.onboarding.location.search') }}?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (results) {

                    if (currentRequest !== requestId) {
                        return;
                    }

                    renderResults(results);
                })
                .catch(function () {
                    hideResults();
                });

        }, 350);
    });

    function appendLocationRow(location) {

        const row = document.createElement('div');

        row.className = 'd-flex align-items-center justify-content-between bg-theme rounded-s px-3 py-2 mb-2';
        row.setAttribute('data-location-row', '');
        row.setAttribute('data-location-id', location.id);

        row.innerHTML = `
            <div class="d-flex align-items-center">
                <ion-icon name="location" class="color-highlight me-2"></ion-icon>
                <span class="color-theme">${location.formatted_address}</span>
            </div>

            <button type="button" class="btn btn-xxs rounded-s bg-red-dark color-white location-remove-btn" data-location-id="${location.id}">
                <ion-icon name="close"></ion-icon>
            </button>
        `;

        locationsList.appendChild(row);
    }

    function submitLocation(result) {

        fetch('{{ route('brand.onboarding.location.add') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({
                formatted_address: result.display_name,
                address_line1: result.address_line1,
                city: result.city,
                admin_area: result.admin_area,
                country: result.country,
                country_code: result.country_code,
                postal_code: result.postal_code,
                latitude: result.latitude,
                longitude: result.longitude,
                place_id: result.place_id,
            })
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {
                    appendLocationRow(result.body.location);
                    locationsCount += 1;
                    updateLocationsCount();
                    closeAddPanel();
                    AppToast.success('Location added.');
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong.');
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
            });
    }

    // ---- Locations: remove ----

    locationsList.addEventListener('click', function (event) {

        const btn = event.target.closest('.location-remove-btn');

        if (!btn) {
            return;
        }

        const id = btn.getAttribute('data-location-id');

        btn.disabled = true;

        fetch('{{ url('/onboarding/location') }}/' + id, {
            method: 'DELETE',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {
                    const row = locationsList.querySelector('[data-location-row][data-location-id="' + id + '"]');
                    if (row) {
                        row.remove();
                    }
                    locationsCount = Math.max(0, locationsCount - 1);
                    updateLocationsCount();
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong.');
                btn.disabled = false;
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
                btn.disabled = false;
            });
    });
    @endif

    // ---- Profile picture: upload + crop ----

    const fileInput = document.getElementById('profile-image-file-input');
    const uploadLabel = document.getElementById('profile-image-upload-label');
    const previewImage = document.getElementById('profile-image-preview');
    const placeholderIcon = document.getElementById('profile-image-placeholder-icon');

    const cropFrame = document.getElementById('profile-crop-frame');
    const cropImage = document.getElementById('profile-crop-image');
    const cropZoomSlider = document.getElementById('profile-crop-zoom-slider');
    const cropConfirmBtn = document.getElementById('profile-crop-confirm-btn');
    const cropConfirmLabel = document.getElementById('profile-crop-confirm-label');
    const cropSpinner = document.getElementById('profile-crop-spinner');
    const cropCloseBtn = document.getElementById('profile-crop-close-btn');

    let cropNaturalWidth = 0;
    let cropNaturalHeight = 0;
    let cropScale = 1;
    let cropOffsetX = 0;
    let cropOffsetY = 0;
    let cropSelectedFile = null;
    let cropDragging = false;
    let cropDragStartX = 0;
    let cropDragStartY = 0;
    let cropDragOffsetStartX = 0;
    let cropDragOffsetStartY = 0;
    let cropSheetOpen = false;

    function closeCropSheet() {
        document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });
        cropSheetOpen = false;
    }

    cropCloseBtn.addEventListener('click', function (event) {
        event.preventDefault();
        closeCropSheet();
    });

    document.addEventListener('click', function (event) {
        if (event.target.classList && event.target.classList.contains('menu-hider') && cropSheetOpen) {
            cropSheetOpen = false;
        }
    });

    function applyCropTransform() {
        cropImage.style.width = (cropNaturalWidth * cropScale) + 'px';
        cropImage.style.height = (cropNaturalHeight * cropScale) + 'px';
        cropImage.style.transform = 'translate(' + cropOffsetX + 'px, ' + cropOffsetY + 'px)';
        updateCropValidity();
    }

    function updateCropZoomFill() {
        const min = Number(cropZoomSlider.min);
        const max = Number(cropZoomSlider.max);
        const percent = max > min ? ((Number(cropZoomSlider.value) - min) / (max - min)) * 100 : 0;
        cropZoomSlider.style.setProperty('--range-fill', percent + '%');
    }

    function cropImageFillsFrame() {
        const frameWidth = cropFrame.clientWidth;
        const frameHeight = cropFrame.clientHeight;
        const width = cropNaturalWidth * cropScale;
        const height = cropNaturalHeight * cropScale;

        return cropOffsetX <= 0.5
            && cropOffsetY <= 0.5
            && (cropOffsetX + width) >= (frameWidth - 0.5)
            && (cropOffsetY + height) >= (frameHeight - 0.5);
    }

    function updateCropValidity() {
        cropConfirmBtn.classList.toggle('btn-disabled', !cropImageFillsFrame());
    }

    fileInput.addEventListener('change', function () {
        const file = fileInput.files && fileInput.files[0];

        if (!file) {
            return;
        }

        cropSelectedFile = file;
        cropImage.src = URL.createObjectURL(file);

        cropImage.onload = function () {
            cropNaturalWidth = cropImage.naturalWidth;
            cropNaturalHeight = cropImage.naturalHeight;

            const frameWidth = cropFrame.clientWidth;
            const frameHeight = cropFrame.clientHeight;

            const minScale = Math.max(frameWidth / cropNaturalWidth, frameHeight / cropNaturalHeight);

            cropScale = minScale;
            cropOffsetX = (frameWidth - cropNaturalWidth * cropScale) / 2;
            cropOffsetY = (frameHeight - cropNaturalHeight * cropScale) / 2;

            cropZoomSlider.min = minScale;
            cropZoomSlider.max = minScale * 3;
            cropZoomSlider.step = (minScale * 3 - minScale) / 200;
            cropZoomSlider.value = cropScale;

            applyCropTransform();
            updateCropZoomFill();
            openMenu('menu-profile-crop');
            cropSheetOpen = true;
        };
    });

    cropZoomSlider.addEventListener('input', function () {
        const newScale = Number(cropZoomSlider.value);
        const frameWidth = cropFrame.clientWidth;
        const frameHeight = cropFrame.clientHeight;

        const centerX = frameWidth / 2;
        const centerY = frameHeight / 2;
        const imageCenterX = (centerX - cropOffsetX) / cropScale;
        const imageCenterY = (centerY - cropOffsetY) / cropScale;

        cropScale = newScale;
        cropOffsetX = centerX - imageCenterX * cropScale;
        cropOffsetY = centerY - imageCenterY * cropScale;

        applyCropTransform();
        updateCropZoomFill();
    });

    cropImage.addEventListener('pointerdown', function (event) {
        cropDragging = true;
        cropDragStartX = event.clientX;
        cropDragStartY = event.clientY;
        cropDragOffsetStartX = cropOffsetX;
        cropDragOffsetStartY = cropOffsetY;
        cropImage.setPointerCapture(event.pointerId);
        cropImage.style.cursor = 'grabbing';
    });

    cropImage.addEventListener('pointermove', function (event) {
        if (!cropDragging) {
            return;
        }

        cropOffsetX = cropDragOffsetStartX + (event.clientX - cropDragStartX);
        cropOffsetY = cropDragOffsetStartY + (event.clientY - cropDragStartY);

        applyCropTransform();
    });

    function endCropDrag() {
        cropDragging = false;
        cropImage.style.cursor = 'grab';
    }

    cropImage.addEventListener('pointerup', endCropDrag);
    cropImage.addEventListener('pointercancel', endCropDrag);

    cropConfirmBtn.addEventListener('click', function () {

        if (cropConfirmBtn.classList.contains('btn-disabled') || !cropSelectedFile) {
            return;
        }

        const frameWidth = cropFrame.clientWidth;
        const frameHeight = cropFrame.clientHeight;

        const cropX = -cropOffsetX / cropScale;
        const cropY = -cropOffsetY / cropScale;
        const cropWidth = frameWidth / cropScale;
        const cropHeight = frameHeight / cropScale;

        cropConfirmBtn.classList.add('btn-disabled');
        cropConfirmLabel.textContent = 'Uploading';
        cropSpinner.style.display = 'inline-block';

        const formData = new FormData();
        formData.append('image', cropSelectedFile);
        formData.append('crop_x', cropX);
        formData.append('crop_y', cropY);
        formData.append('crop_width', cropWidth);
        formData.append('crop_height', cropHeight);

        fetch('{{ route($profileImageUploadRoute) }}', {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: formData,
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                cropConfirmBtn.classList.remove('btn-disabled');
                cropConfirmLabel.textContent = 'Crop';
                cropSpinner.style.display = 'none';

                if (result.status >= 200 && result.status < 300) {
                    closeCropSheet();

                    previewImage.src = result.body.url + '?v=' + Date.now();
                    previewImage.style.display = '';

                    if (placeholderIcon) {
                        placeholderIcon.style.display = 'none';
                    }

                    uploadLabel.textContent = 'Change Photo';

                    AppToast.success('Profile picture updated.');
                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong.');
            })
            .catch(function () {
                cropConfirmBtn.classList.remove('btn-disabled');
                cropConfirmLabel.textContent = 'Crop';
                cropSpinner.style.display = 'none';
                AppToast.error('Something went wrong. Please try again.');
            });
    });

    // ---- Danger zone: delete account ----

    const deleteBtn = document.getElementById('account-delete-btn');
    const deleteConfirmBtn = document.getElementById('account-delete-confirm-btn');
    const deletePasswordField = document.getElementById('account-delete-password');

    deleteBtn.addEventListener('click', function (event) {
        event.preventDefault();
        deletePasswordField.value = '';
        openMenu('menu-delete-account');
    });

    deleteConfirmBtn.addEventListener('click', function (event) {

        event.preventDefault();

        if (!deletePasswordField.value) {
            AppToast.warning('Please enter your password.');
            return;
        }

        deleteConfirmBtn.classList.add('btn-disabled');

        fetch('{{ route('account.destroy') }}', {
            method: 'DELETE',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
            },
            body: JSON.stringify({ password: deletePasswordField.value }),
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {
                    // A hard reload, not Turbo.visit — the session was
                    // just invalidated server-side, and every in-memory
                    // bit of app-theme.js/app-turbo.js state (currentMode,
                    // the footer-icon poll, etc.) assumes a still-valid
                    // logged-in session underneath it.
                    window.location.href = result.body.redirect || '/';
                    return;
                }

                deleteConfirmBtn.classList.remove('btn-disabled');

                const errors = result.body.errors;
                const message = errors ? Object.values(errors)[0][0] : (result.body.message || 'Something went wrong.');
                AppToast.error(message);
            })
            .catch(function () {
                deleteConfirmBtn.classList.remove('btn-disabled');
                AppToast.error('Something went wrong. Please try again.');
            });
    });
});
</script>

@endsection
