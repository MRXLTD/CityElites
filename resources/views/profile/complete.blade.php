@extends('layouts.app')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Complete Profile</h1>
</div>

<div class="page-title-clear"></div>

{{-- Profile picture — same upload+crop mechanics as
     brand/onboarding/location.blade.php's own copy (see that file for
     the full reasoning on every choice here). Required before "Next"
     will actually submit — see InfluencerOnboardingController::
     updateAboutYou()'s own check. --}}
<div class="card card-style">
    <div class="content mb-3">

        <h3>Profile picture</h3>

        <p class="color-theme opacity-60">
            Shown to brands across the app. Required to continue.
        </p>

        <div class="text-center mb-3">

            <div id="influencer-image-preview-wrapper"
                 class="rounded-sm overflow-hidden w-100 mb-3 gradient-highlight color-white d-flex align-items-center justify-content-center"
                 style="aspect-ratio:1/1;">
                @if ($profileImageUrl)
                    <img id="influencer-image-preview" src="{{ $profileImageUrl }}" style="width:100%; height:100%; object-fit:cover;">
                @else
                    <ion-icon name="person" id="influencer-image-placeholder-icon" style="width:64px; height:64px;"></ion-icon>
                    <img id="influencer-image-preview" src="" style="width:100%; height:100%; object-fit:cover; display:none;">
                @endif
            </div>

            <label id="influencer-image-upload-btn" class="btn btn-full btn-m rounded-s border-highlight color-highlight font-700 mb-0">
                <span id="influencer-image-upload-label">{{ $profileImageUrl ? 'Change Photo' : 'Upload Photo' }}</span>
                <input type="file" id="influencer-image-file-input" accept="image/*" class="d-none">
            </label>

            <div id="influencer-image-required-tag" class="font-11 color-red-dark mt-2 {{ $profileImageUrl ? 'disabled' : '' }}">
                Required
            </div>

        </div>

    </div>
</div>

<div class="card card-style">
    <div class="content mb-3">

        <h3>About You</h3>

        <p class="color-theme opacity-60">
            Tell us a little about yourself so we can build your influencer profile.
        </p>

        <form id="influencer-about-you-form"
              method="POST"
              action="{{ url('/onboarding/about-you') }}"
              novalidate>

            @csrf

            {{-- Full Name --}}
            <div class="input-style has-borders has-icon validate-field mb-4">
                <ion-icon name="person"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="name"
                    name="name"
                    placeholder="Full Name"
                    value="{{ old('name', auth()->user()->name) }}"
                    autocomplete="name"
                >

                <label for="name" class="color-highlight">Full Name</label>

                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>

                <em>(required)</em>
            </div>

            {{-- Known As --}}
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="star"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="known_as"
                    name="known_as"
                    placeholder="Known As"
                    value="{{ old('known_as') }}"
                    autocomplete="nickname"
                >

                <label for="known_as" class="color-highlight">Known As</label>

                <em>(optional)</em>
            </div>

            {{-- Phone --}}
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="call"></ion-icon>

                <input
                    type="tel"
                    class="form-control"
                    id="phone"
                    name="phone"
                    placeholder="+371 20000000"
                    value="{{ old('phone') }}"
                    autocomplete="tel"
                >

                <label for="phone" class="color-highlight">Phone</label>

                <em>(required)</em>
            </div>

            {{-- Locations --}}
            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="location"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="location-search"
                    placeholder="Start typing a city"
                    autocomplete="off"
                >

                <label for="location-search" class="color-highlight">Based in</label>
            </div>

            <div id="location-results" class="mb-3" style="display:none;"></div>

            <p class="font-11 color-theme opacity-60 mb-3">
                Select up to 3 locations where you are based or work.
            </p>

            {{-- Selected locations --}}
            <div id="selected-locations" class="mb-4"></div>

            <div id="location-inputs"></div>

            {{-- Next --}}
            <button
                type="submit"
                id="about-you-submit"
                class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-4"
            >
                Next
            </button>

        </form>

    </div>
</div>

{{-- Crop Profile Picture — identical mechanics to
     brand/onboarding/location.blade.php's own copy (see that file's
     script block for the full reasoning behind every choice here). --}}
<div id="menu-influencer-profile-crop" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" id="influencer-crop-close-btn" class="position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <h1 class="pb-2">Frame Your Photo</h1>
        <p class="font-11 color-theme opacity-60 mb-3">
            Drag to reposition, use the slider to zoom. The photo must fill the frame before you can crop it.
        </p>

        <div id="influencer-crop-frame" class="position-relative rounded-sm mb-3 mx-auto" style="aspect-ratio:1/1; width:260px; background:#000; overflow:hidden; touch-action:none;">
            <img id="influencer-crop-image" src="" draggable="false" style="position:absolute; top:0; left:0; max-width:none; cursor:grab;">
        </div>

        <input type="range" class="form-range mb-4" id="influencer-crop-zoom-slider" min="0" max="1" step="0.001" value="0">

        <button type="button" id="influencer-crop-confirm-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase mb-4">
            <span id="influencer-crop-confirm-label">Crop</span>
            <ion-icon name="sync" id="influencer-crop-spinner" class="spin-icon ms-2" style="width:18px; height:18px; display:none;"></ion-icon>
        </button>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('influencer-about-you-form');
    const submitButton = document.getElementById('about-you-submit');

    const locationSearch = document.getElementById('location-search');
    const locationResults = document.getElementById('location-results');
    const selectedLocations = document.getElementById('selected-locations');
    const locationInputs = document.getElementById('location-inputs');

    const selected = [];

    let searchTimeout = null;
    let requestId = 0;
    let profileImageSet = {{ $profileImageUrl ? 'true' : 'false' }};

    // ---- Profile picture: upload + crop ----
    // Same mechanics as brand/onboarding/location.blade.php's own copy.

    (function () {
        const fileInput = document.getElementById('influencer-image-file-input');
        const uploadLabel = document.getElementById('influencer-image-upload-label');
        const previewImage = document.getElementById('influencer-image-preview');
        const placeholderIcon = document.getElementById('influencer-image-placeholder-icon');
        const requiredTag = document.getElementById('influencer-image-required-tag');

        const cropFrame = document.getElementById('influencer-crop-frame');
        const cropImage = document.getElementById('influencer-crop-image');
        const cropZoomSlider = document.getElementById('influencer-crop-zoom-slider');
        const cropConfirmBtn = document.getElementById('influencer-crop-confirm-btn');
        const cropConfirmLabel = document.getElementById('influencer-crop-confirm-label');
        const cropSpinner = document.getElementById('influencer-crop-spinner');
        const cropCloseBtn = document.getElementById('influencer-crop-close-btn');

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
                openMenu('menu-influencer-profile-crop');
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

            fetch('{{ route('influencer.onboarding.profile-image') }}', {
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
                        requiredTag.classList.add('disabled');

                        profileImageSet = true;
                        refreshAboutYouGate();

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
    })();

    /*
     * Phone number always starts with "+" and it can't be removed: any
     * edit that would strip the leading "+" (backspacing it, pasting a
     * number without it, selecting-all and retyping) gets it re-added
     * on the very next input event.
     */
    const phoneInput = document.getElementById('phone');

    phoneInput.addEventListener('input', function () {

        const cursorPos = this.selectionStart;
        const before = this.value;
        const after = '+' + before.replace(/\+/g, '');

        if (after === before) {
            return;
        }

        const newPos = Math.max(1, cursorPos + (after.length - before.length));

        this.value = after;
        this.setSelectionRange(newPos, newPos);
    });

    function renderLocations() {

        selectedLocations.innerHTML = '';
        locationInputs.innerHTML = '';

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
                    class="btn btn-xxs rounded-s bg-red-dark color-white remove-location"
                    data-index="${index}"
                >
                    <ion-icon name="close"></ion-icon>
                </button>
            `;

            selectedLocations.appendChild(item);

            const input = document.createElement('input');

            input.type = 'hidden';
            input.name = `locations[${index}][id]`;
            input.value = location.id;

            locationInputs.appendChild(input);
        });

        document.querySelectorAll('.remove-location').forEach(function (button) {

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

        refreshAboutYouGate();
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

    // ---- Live Next-button gating ----
    // Greys out and disables Next (.btn-disabled, see app-theme.css)
    // until every required field on this step is actually filled,
    // updated as the user types/selects rather than only surfacing a
    // toast after a click — same convention as the campaign wizard's own
    // step*Filled()/refreshStep*Gate() functions. The click-time checks
    // inside the submit handler below stay in place as a fallback
    // (pointer-events:none doesn't block a keyboard-triggered click on
    // an anchor).
    const nameField = document.getElementById('name');

    function aboutYouFilled() {
        return profileImageSet
            && !!nameField.value.trim()
            && /^\+[1-9][0-9\s().-]{6,28}$/.test(phoneInput.value.trim())
            && selected.length > 0;
    }

    function refreshAboutYouGate() {
        submitButton.classList.toggle('btn-disabled', !aboutYouFilled());
    }

    nameField.addEventListener('input', refreshAboutYouGate);
    phoneInput.addEventListener('input', refreshAboutYouGate);

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        if (!profileImageSet) {
            AppToast.warning('Please upload a profile picture.');
            return;
        }

        const name = document.getElementById('name').value.trim();
        const knownAs = document.getElementById('known_as').value.trim();
        const phone = document.getElementById('phone').value.trim();

        if (!name) {
            AppToast.warning('Please enter your full name.');
            document.getElementById('name').focus();
            return;
        }

        if (!phone) {
            AppToast.warning('Please enter your phone number.');
            document.getElementById('phone').focus();
            return;
        }

        if (!/^\+[1-9][0-9\s().-]{6,28}$/.test(phone)) {
            AppToast.warning('Please enter a valid phone number.');
            document.getElementById('phone').focus();
            return;
        }

        const normalizedPhone = phone.replace(/\s+/g, '');

        if (selected.length === 0) {
            AppToast.warning('Please select at least one location.');
            locationSearch.focus();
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
            body: JSON.stringify({
                name: name,
                known_as: knownAs,
                phone: normalizedPhone,
                locations: selected.map(function (location) {
                    return { id: location.id };
                })
            })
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
                        Turbo.visit('{{ route('influencer.onboarding.socials') }}');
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

    renderLocations();
});
</script>

@endsection
