@extends('layouts.app')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Complete Your Profile</h1>
</div>

<div class="page-title-clear"></div>

{{-- Profile picture --}}
<div class="card card-style">
    <div class="content mb-3">

        <h3>Business profile picture</h3>

        <p class="color-theme opacity-60">
            Shown to influencers across the app. Required to finish setting up your account.
        </p>

        <div class="text-center mb-3">

            <div id="profile-image-preview-wrapper"
                 class="rounded-sm overflow-hidden w-100 mb-3 gradient-highlight color-white d-flex align-items-center justify-content-center"
                 style="aspect-ratio:1/1;">
                @if ($profileImageUrl)
                    <img id="profile-image-preview" src="{{ $profileImageUrl }}" style="width:100%; height:100%; object-fit:cover;">
                @else
                    <ion-icon name="business" id="profile-image-placeholder-icon" style="width:64px; height:64px;"></ion-icon>
                    <img id="profile-image-preview" src="" style="width:100%; height:100%; object-fit:cover; display:none;">
                @endif
            </div>

            <label id="profile-image-upload-btn" class="btn btn-full btn-m rounded-s border-highlight color-highlight font-700 mb-0">
                <span id="profile-image-upload-label">{{ $profileImageUrl ? 'Change Photo' : 'Upload Photo' }}</span>
                <input type="file" id="profile-image-file-input" accept="image/*" class="d-none">
            </label>

            <div id="profile-image-required-tag" class="font-11 color-red-dark mt-2 {{ $profileImageUrl ? 'disabled' : '' }}">
                Required
            </div>

        </div>

    </div>
</div>

{{-- Business locations --}}
<div class="card card-style">
    <div class="content mb-3">

        <h3>Business locations</h3>

        <p class="color-theme opacity-60">
            Where influencers visit to complete collaborations. Add at least one — up to {{ $maxLocations }}.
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

<div class="px-3">
    <button
        type="button"
        id="onboarding-complete-btn"
        class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-4"
        disabled
    >
        Complete Setup
    </button>
</div>

{{-- Crop Profile Picture — opens automatically once a photo is picked
     above. Same drag/zoom crop mechanics as campaign-wizard.blade.php's
     cover-image cropper (see its own script block for the full
     reasoning on every one of these choices — this is a square, 1:1
     adaptation of the exact same interaction), pointed at its own
     upload endpoint. --}}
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

<script>
document.addEventListener('DOMContentLoaded', function () {

    const maxLocations = {{ $maxLocations }};
    let locationsCount = {{ $locations->count() }};
    let profileImageSet = {{ $profileImageUrl ? 'true' : 'false' }};

    const completeBtn = document.getElementById('onboarding-complete-btn');

    function refreshCompleteGate() {
        completeBtn.disabled = !(profileImageSet && locationsCount >= 1);
    }

    refreshCompleteGate();

    completeBtn.addEventListener('click', function () {

        if (completeBtn.disabled) {
            return;
        }

        completeBtn.disabled = true;

        fetch('{{ route('brand.onboarding.complete') }}', {
            method: 'POST',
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
                    AppToast.success(result.body.message || 'Saved.');

                    setTimeout(function () {
                        Turbo.visit(result.body.redirect || '{{ route('dashboard') }}');
                    }, 600);

                    return;
                }

                AppToast.error(result.body.message || 'Something went wrong.');
                refreshCompleteGate();
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
                refreshCompleteGate();
            });
    });

    // ---- Locations: add ----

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
        refreshCompleteGate();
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
    // Delegated (not bound per-row) so it also covers rows appended
    // dynamically above, same reasoning as this app's other delegated
    // click handlers.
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

    // ---- Profile picture: upload + crop ----
    // Same mechanics as campaign-wizard.blade.php's cover-image cropper,
    // adapted to a 1:1 frame and this page's own endpoint/elements.

    const fileInput = document.getElementById('profile-image-file-input');
    const uploadLabel = document.getElementById('profile-image-upload-label');
    const previewImage = document.getElementById('profile-image-preview');
    const placeholderIcon = document.getElementById('profile-image-placeholder-icon');
    const requiredTag = document.getElementById('profile-image-required-tag');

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

    // See campaign-wizard.blade.php's own identical listener for why this
    // is delegated on document rather than bound to .menu-hider directly.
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

        fetch('{{ route('brand.onboarding.profile-image') }}', {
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
                    refreshCompleteGate();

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
});
</script>

@endsection
