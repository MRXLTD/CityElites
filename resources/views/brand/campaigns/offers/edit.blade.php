@extends('layouts.app')

@section('title', 'Edit Offer')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Edit Offer</h1>
</div>

<div class="page-title-clear"></div>

<div class="card card-style">
    <div class="content mb-0">

        <p class="color-theme opacity-60 mb-4">
            Part of <strong>{{ $campaign->name }}</strong>.
        </p>

        <h5>Collaboration Type</h5>
        <div class="mb-2">
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-collaboration-type-radio" type="radio" name="edit_offer_collaboration_type" value="advertisement" id="edit-offer-collab-advertisement" @checked($offer->collaboration_type === 'advertisement')>
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-collab-advertisement">Advertisement</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="megaphone" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-collaboration-type-radio" type="radio" name="edit_offer_collaboration_type" value="review" id="edit-offer-collab-review" @checked($offer->collaboration_type === 'review')>
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-collab-review">Review</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="star" class="interest-check-default"></ion-icon>
            </div>
        </div>
        <p class="font-11 color-theme opacity-60 mb-3" id="edit-offer-collab-type-description"></p>

        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="chatbubbles"></ion-icon>
            <textarea class="form-control" id="edit-offer-brief" rows="3" placeholder="Script or suggested talking points">{{ $offer->brand_brief }}</textarea>
            <label for="edit-offer-brief" id="edit-offer-brief-label" class="color-highlight">Script</label>
            <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
            <em>(required)</em>
        </div>
        <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
            <span>Minimum 30 characters</span>
            <span id="edit-offer-brief-counter">{{ mb_strlen($offer->brand_brief ?? '') }} / 500</span>
        </div>

        <h5>Cover Image <em id="edit-offer-cover-required-tag" class="font-11 opacity-60 disabled">(required)</em></h5>

        <div id="edit-offer-cover-preview-wrapper" class="rounded-sm overflow-hidden mb-3" style="aspect-ratio:16/9; {{ $offer->featureImageUrl() ? '' : 'display:none;' }}">
            <img id="edit-offer-cover-preview" class="w-100 h-100" style="object-fit:cover; display:block;" src="{{ $offer->featureImageUrl() }}">
        </div>

        <div class="cover-upload-wrapper mb-4">
            <input type="file" accept="image/*" id="edit-offer-cover-file-input" class="cover-upload-input btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">
            <p class="cover-upload-label color-white mb-0">
                <ion-icon name="cloud-upload" style="width:18px; height:18px;" class="me-2"></ion-icon>
                <span id="edit-offer-cover-upload-label-text">{{ $offer->featureImageUrl() ? 'Change Cover Image' : 'Upload Cover Image' }}</span>
            </p>
        </div>

        <input type="hidden" id="edit-offer-feature-image" value="{{ $offer->feature_image }}">

        <h5>Payment Type</h5>
        <div class="mb-3">
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-payment-type-radio" type="radio" name="edit_offer_payment_type" value="cash" id="edit-offer-payment-cash" @checked($offer->payment_type === 'cash')>
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-payment-cash">Cash</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="wallet" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-payment-type-radio" type="radio" name="edit_offer_payment_type" value="comped" id="edit-offer-payment-comped" @checked($offer->payment_type === 'comped')>
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-payment-comped">Experience</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="gift" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-payment-type-radio" type="radio" name="edit_offer_payment_type" value="both" id="edit-offer-payment-both" @checked($offer->payment_type === 'both')>
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-payment-both">Both</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="layers" class="interest-check-default"></ion-icon>
            </div>
        </div>

        <div id="edit-offer-cash-amount-wrapper">
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="logo-euro"></ion-icon>
                <input type="number" inputmode="numeric" min="0" step="1" class="form-control" id="edit-offer-cash-amount" placeholder="Cash Amount" value="{{ $offer->cash_amount !== null ? (int) $offer->cash_amount : '' }}">
                <label for="edit-offer-cash-amount" class="color-highlight">Cash Amount</label>
            </div>

            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="document-text"></ion-icon>
                <textarea class="form-control" id="edit-offer-cash-description" rows="3" placeholder="Cash Payment Details">{{ $offer->cash_description }}</textarea>
                <label for="edit-offer-cash-description" id="edit-offer-cash-description-label" class="color-highlight">Cash Payment Details</label>
                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
                <em>(required)</em>
            </div>
            <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
                <span>Minimum 30 characters</span>
                <span id="edit-offer-cash-description-counter">{{ mb_strlen($offer->cash_description ?? '') }} / 200</span>
            </div>
        </div>

        <div id="edit-offer-comped-description-wrapper" style="display:none;">
            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="gift"></ion-icon>
                <textarea class="form-control" id="edit-offer-comped-description" rows="3" placeholder="Comped Experience">{{ $offer->comped_description }}</textarea>
                <label for="edit-offer-comped-description" class="color-highlight">Comped Experience</label>
                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
                <em>(required)</em>
            </div>
            <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
                <span>Minimum 30 characters</span>
                <span id="edit-offer-comped-description-counter">{{ mb_strlen($offer->comped_description ?? '') }} / 200</span>
            </div>
        </div>

        <h5>Minimum Reach</h5>
        <div class="text-center mb-2">
            <span class="font-700 font-18" id="edit-offer-min-followers-display">{{ number_format($offer->min_followers ?? 2000) }}</span>
            <span class="opacity-60">followers</span>
        </div>
        <input type="range" class="form-range mb-4" id="edit-offer-min-followers-slider" min="2000" max="1000000" step="1000" value="{{ $offer->min_followers ?? 2000 }}">

        @php
            $editOfferPlatformIcons = [
                'instagram' => 'logo-instagram',
                'tiktok' => 'logo-tiktok',
                'facebook' => 'logo-facebook',
                'x' => 'logo-x',
                'youtube' => 'logo-youtube',
            ];
            $editOfferPlatformNames = [
                'instagram' => 'Instagram',
                'tiktok' => 'TikTok',
                'facebook' => 'Facebook',
                'x' => 'X',
                'youtube' => 'YouTube',
            ];
        @endphp

        <h5>Platforms Required</h5>
        <div class="mb-0">
            @foreach($editOfferPlatformIcons as $platform => $icon)
                <div class="form-check interest-check">
                    <input class="form-check-input edit-offer-platform-check" type="checkbox" value="{{ $platform }}" id="edit-offer-platform-{{ $platform }}" @checked($offerPlatforms->contains($platform))>
                    <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-platform-{{ $platform }}">{{ $editOfferPlatformNames[$platform] }}</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="{{ $icon }}" class="interest-check-default"></ion-icon>
                </div>
            @endforeach
        </div>

        <div class="form-check icon-check mb-3 mt-3">
            <input class="form-check-input" type="checkbox" id="edit-offer-allow-ineligible" @checked($offer->allow_ineligible_to_apply)>
            <label class="form-check-label" for="edit-offer-allow-ineligible">Allow ineligible influencers to apply anyway</label>
            <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        <div class="divider divider-margins"></div>

        @include('components.offer-timing-fields', [
            'maxDates' => 1,
            'timingMode' => $timingMode,
            'prefillStart' => $prefillStart,
            'prefillEnd' => $prefillEnd,
            'prefillDates' => $prefillDates,
        ])

        @if($campaign->capacity_mode === 'offer')
            <h5>Slots For This Offer</h5>
            <div class="stepper rounded-s mb-4">
                <a href="#" class="stepper-sub"><ion-icon name="remove"></ion-icon></a>
                <input type="number" min="1" max="999" value="{{ $offer->slots ?? 1 }}" id="edit-offer-slots">
                <a href="#" class="stepper-add"><ion-icon name="add"></ion-icon></a>
            </div>
        @else
            <p class="font-11 color-theme opacity-60 mb-3">
                This campaign uses one shared slot pool — no separate slot count needed for this offer.
            </p>
        @endif

        <h5>Guests Allowed</h5>
        <p class="font-11 color-theme opacity-60 mb-2">
            How many guests can each influencer bring along? 0 means the influencer only.
        </p>
        <div class="stepper rounded-s mb-4">
            <a href="#" class="stepper-sub"><ion-icon name="remove"></ion-icon></a>
            <input type="number" min="0" max="20" value="{{ $offer->guests_allowed }}" id="edit-offer-guests-allowed">
            <a href="#" class="stepper-add"><ion-icon name="add"></ion-icon></a>
        </div>

        <button type="button" id="edit-offer-save-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-4 mt-2">
            Save Changes
        </button>

    </div>
</div>

{{-- Crop Cover Image — same pattern as the wizards' own crop sheets,
     duplicated here (this is a plain page, not a sheet-driven wizard,
     but the crop interaction itself is identical). --}}
<div id="menu-edit-offer-cover-crop" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" id="edit-offer-crop-close-btn" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <h1 class="pb-2">Frame Your Cover Image</h1>
        <p class="font-11 color-theme opacity-60 mb-3">
            Drag to reposition, use the slider to zoom. The photo must fill the frame before you can crop it.
        </p>

        <div id="edit-offer-crop-frame" class="position-relative rounded-sm mb-3" style="aspect-ratio:16/9; background:#000; overflow:hidden; touch-action:none;">
            <img id="edit-offer-crop-image" src="" draggable="false" style="position:absolute; top:0; left:0; max-width:none; cursor:grab;">
        </div>

        <input type="range" class="form-range mb-4" id="edit-offer-crop-zoom-slider" min="0" max="1" step="0.001" value="0">

        <button type="button" id="edit-offer-crop-confirm-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase mb-4">
            <span id="edit-offer-crop-confirm-label">Crop</span>
            <ion-icon name="sync" id="edit-offer-crop-spinner" class="spin-icon ms-2" style="width:18px; height:18px; display:none;"></ion-icon>
        </button>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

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

    function fieldValue(id) {
        const el = document.getElementById(id);
        return el ? el.value : '';
    }

    // ---- Cover image: upload + crop — this page has no wizard sheet to
    // return to after cropping (it's a plain page, not a sheet flow), so
    // the crop sheet just closes itself back to the page underneath
    // rather than reopening a "step 1" sheet. ----
    const coverFileInput = document.getElementById('edit-offer-cover-file-input');
    const coverUploadLabelText = document.getElementById('edit-offer-cover-upload-label-text');
    const coverPreviewWrapper = document.getElementById('edit-offer-cover-preview-wrapper');
    const coverPreviewImage = document.getElementById('edit-offer-cover-preview');
    const featureImageField = document.getElementById('edit-offer-feature-image');
    const coverRequiredTag = document.getElementById('edit-offer-cover-required-tag');

    const cropFrame = document.getElementById('edit-offer-crop-frame');
    const cropImage = document.getElementById('edit-offer-crop-image');
    const cropZoomSlider = document.getElementById('edit-offer-crop-zoom-slider');
    const cropConfirmBtn = document.getElementById('edit-offer-crop-confirm-btn');
    const cropConfirmLabel = document.getElementById('edit-offer-crop-confirm-label');
    const cropSpinner = document.getElementById('edit-offer-crop-spinner');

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

    coverFileInput.addEventListener('change', function () {
        const file = coverFileInput.files && coverFileInput.files[0];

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
            openMenu('menu-edit-offer-cover-crop');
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

        fetch('{{ route('brand.campaigns.cover-image.upload') }}', {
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

                if (result.status >= 200 && result.status < 300) {
                    featureImageField.value = result.body.path;
                    coverPreviewImage.src = result.body.url + '?v=' + Date.now();
                    coverPreviewWrapper.style.display = '';
                    coverUploadLabelText.textContent = 'Change Cover Image';
                    coverRequiredTag.classList.add('disabled');

                    document.querySelectorAll('.menu-active').forEach(function (el) { el.classList.remove('menu-active'); });

                    AppToast.success('Cover image uploaded.');

                    return;
                }

                AppToast.error(result.body.message || 'That image could not be uploaded.');
            })
            .catch(function () {
                AppToast.error('Something went wrong uploading that image. Please try again.');
            })
            .finally(function () {
                cropConfirmLabel.textContent = 'Crop';
                cropSpinner.style.display = 'none';
                updateCropValidity();
                coverFileInput.value = '';
            });
    });

    // ---- Collaboration type toggles the brief field's label/description ----
    const collabRadios = Array.from(document.querySelectorAll('.edit-offer-collaboration-type-radio'));
    const briefLabel = document.getElementById('edit-offer-brief-label');
    const collabDescription = document.getElementById('edit-offer-collab-type-description');
    const COLLAB_DESCRIPTIONS = {
        advertisement: 'Brand-scripted and needs your approval before posting.',
        review: 'Gives the influencer creative control, though you may suggest talking points.',
    };

    function updateBriefLabel() {
        const checked = collabRadios.find(function (r) { return r.checked; });
        briefLabel.textContent = checked && checked.value === 'review' ? 'Suggested Talking Points' : 'Script';
    }

    function updateCollabDescription() {
        const checked = collabRadios.find(function (r) { return r.checked; });
        const value = checked ? checked.value : 'advertisement';
        collabDescription.textContent = COLLAB_DESCRIPTIONS[value] || '';
    }

    collabRadios.forEach(function (r) {
        r.addEventListener('change', updateBriefLabel);
        r.addEventListener('change', updateCollabDescription);
    });
    updateBriefLabel();
    updateCollabDescription();

    // ---- Payment type shows/hides cash amount & comped description ----
    const paymentRadios = Array.from(document.querySelectorAll('.edit-offer-payment-type-radio'));
    const cashWrapper = document.getElementById('edit-offer-cash-amount-wrapper');
    const compedWrapper = document.getElementById('edit-offer-comped-description-wrapper');

    function updatePaymentFields() {
        const checked = paymentRadios.find(function (r) { return r.checked; });
        const value = checked ? checked.value : 'cash';
        cashWrapper.style.display = (value === 'cash' || value === 'both') ? '' : 'none';
        compedWrapper.style.display = (value === 'comped') ? '' : 'none';
        updateCashDescriptionLabel(value);
    }

    function updateCashDescriptionLabel(paymentValue) {
        const isCombined = paymentValue === 'both';
        const text = isCombined ? 'Payment Details' : 'Cash Payment Details';
        cashDescField.placeholder = text;
        cashDescLabel.textContent = text;
    }

    const cashAmountField = document.getElementById('edit-offer-cash-amount');
    cashAmountField.addEventListener('input', function () {
        const digitsOnly = cashAmountField.value.replace(/[^0-9]/g, '');
        if (digitsOnly !== cashAmountField.value) {
            cashAmountField.value = digitsOnly;
        }
    });

    paymentRadios.forEach(function (r) { r.addEventListener('change', updatePaymentFields); });

    const cashDescField = document.getElementById('edit-offer-cash-description');
    const cashDescLabel = document.getElementById('edit-offer-cash-description-label');
    const cashDescValidIcon = cashDescField.parentElement.querySelector('.valid');
    const cashDescInvalidIcon = cashDescField.parentElement.querySelector('.invalid');
    const cashDescRequiredTag = cashDescField.parentElement.querySelector('em');
    const cashDescCounter = document.getElementById('edit-offer-cash-description-counter');
    const CASH_DESC_MIN = 30;
    const CASH_DESC_MAX = 200;

    function cashDescLength() { return cashDescField.value.length; }
    function cashDescInRange() {
        const length = cashDescLength();
        return length >= CASH_DESC_MIN && length <= CASH_DESC_MAX;
    }

    function updateCashDescIcons() {
        const length = cashDescLength();

        cashDescCounter.textContent = length + ' / ' + CASH_DESC_MAX;
        cashDescCounter.classList.remove('color-red-dark', 'color-green-dark');

        if (length === 0) {
            cashDescValidIcon.classList.add('disabled');
            cashDescInvalidIcon.classList.add('disabled');
            cashDescRequiredTag.classList.remove('disabled');
            return;
        }

        const inRange = cashDescInRange();
        cashDescValidIcon.classList.toggle('disabled', !inRange);
        cashDescInvalidIcon.classList.toggle('disabled', inRange);
        cashDescRequiredTag.classList.add('disabled');
        cashDescCounter.classList.add(inRange ? 'color-green-dark' : 'color-red-dark');
    }

    cashDescField.addEventListener('input', updateCashDescIcons);
    updateCashDescIcons();

    const compedField = document.getElementById('edit-offer-comped-description');
    const compedValidIcon = compedField.parentElement.querySelector('.valid');
    const compedInvalidIcon = compedField.parentElement.querySelector('.invalid');
    const compedRequiredTag = compedField.parentElement.querySelector('em');
    const compedCounter = document.getElementById('edit-offer-comped-description-counter');
    const COMPED_MIN = 30;
    const COMPED_MAX = 200;

    function compedLength() { return compedField.value.length; }
    function compedInRange() {
        const length = compedLength();
        return length >= COMPED_MIN && length <= COMPED_MAX;
    }

    function updateCompedIcons() {
        const length = compedLength();

        compedCounter.textContent = length + ' / ' + COMPED_MAX;
        compedCounter.classList.remove('color-red-dark', 'color-green-dark');

        if (length === 0) {
            compedValidIcon.classList.add('disabled');
            compedInvalidIcon.classList.add('disabled');
            compedRequiredTag.classList.remove('disabled');
            return;
        }

        const inRange = compedInRange();
        compedValidIcon.classList.toggle('disabled', !inRange);
        compedInvalidIcon.classList.toggle('disabled', inRange);
        compedRequiredTag.classList.add('disabled');
        compedCounter.classList.add(inRange ? 'color-green-dark' : 'color-red-dark');
    }

    compedField.addEventListener('input', updateCompedIcons);
    updateCompedIcons();

    const briefField = document.getElementById('edit-offer-brief');
    const briefValidIcon = briefField.parentElement.querySelector('.valid');
    const briefInvalidIcon = briefField.parentElement.querySelector('.invalid');
    const briefRequiredTag = briefField.parentElement.querySelector('em');
    const briefCounter = document.getElementById('edit-offer-brief-counter');
    const BRIEF_MIN = 30;
    const BRIEF_MAX = 500;

    function briefLength() { return briefField.value.length; }
    function briefInRange() {
        const length = briefLength();
        return length >= BRIEF_MIN && length <= BRIEF_MAX;
    }

    function updateBriefIcons() {
        const length = briefLength();

        briefCounter.textContent = length + ' / ' + BRIEF_MAX;
        briefCounter.classList.remove('color-red-dark', 'color-green-dark');

        if (length === 0) {
            briefValidIcon.classList.add('disabled');
            briefInvalidIcon.classList.add('disabled');
            briefRequiredTag.classList.remove('disabled');
            return;
        }

        const inRange = briefInRange();
        briefValidIcon.classList.toggle('disabled', !inRange);
        briefInvalidIcon.classList.toggle('disabled', inRange);
        briefRequiredTag.classList.add('disabled');
        briefCounter.classList.add(inRange ? 'color-green-dark' : 'color-red-dark');
    }

    briefField.addEventListener('input', updateBriefIcons);
    updateBriefIcons();

    // Deferred until here — same TDZ note as the two wizards.
    updatePaymentFields();

    const followersSlider = document.getElementById('edit-offer-min-followers-slider');
    const followersDisplay = document.getElementById('edit-offer-min-followers-display');

    function updateFollowersFill() {
        const min = Number(followersSlider.min);
        const max = Number(followersSlider.max);
        const percent = max > min ? ((Number(followersSlider.value) - min) / (max - min)) * 100 : 0;
        followersSlider.style.setProperty('--range-fill', percent + '%');
    }

    followersSlider.addEventListener('input', function () {
        followersDisplay.textContent = Number(this.value).toLocaleString();
        updateFollowersFill();
    });

    updateFollowersFill();

    function setupStepper(inputId, min, max) {
        const input = document.getElementById(inputId);
        if (!input) { return; }
        const stepper = input.closest('.stepper');

        function clamp() {
            let value = parseInt(input.value, 10);
            if (isNaN(value)) { value = min; }
            input.value = Math.max(min, Math.min(max, value));
        }

        stepper.querySelectorAll('.stepper-add, .stepper-sub').forEach(function (btn) {
            btn.addEventListener('click', clamp);
        });

        input.addEventListener('change', clamp);
    }

    setupStepper('edit-offer-guests-allowed', 0, 20);
    setupStepper('edit-offer-slots', 1, 999);

    const saveButton = document.getElementById('edit-offer-save-btn');

    saveButton.addEventListener('click', function () {

        if (briefLength() < BRIEF_MIN || briefLength() > BRIEF_MAX) {
            AppToast.warning('Script must be between ' + BRIEF_MIN + ' and ' + BRIEF_MAX + ' characters.');
            return;
        }

        if (!featureImageField.value) {
            AppToast.warning('Please upload a cover image.');
            return;
        }

        const paymentChecked = paymentRadios.find(function (r) { return r.checked; });
        const paymentValue = paymentChecked ? paymentChecked.value : 'cash';

        if (paymentValue === 'cash' || paymentValue === 'both') {
            if (!fieldValue('edit-offer-cash-amount').trim()) {
                AppToast.warning('Please enter a cash amount.');
                return;
            }

            if (!cashDescInRange()) {
                AppToast.warning('Cash payment details must be between ' + CASH_DESC_MIN + ' and ' + CASH_DESC_MAX + ' characters.');
                return;
            }
        }

        if (paymentValue === 'comped' && !compedInRange()) {
            AppToast.warning('Comped experience must be between ' + COMPED_MIN + ' and ' + COMPED_MAX + ' characters.');
            return;
        }

        if (document.querySelectorAll('.edit-offer-platform-check:checked').length === 0) {
            AppToast.warning('Please select at least one required platform.');
            return;
        }

        if (!window.validateOfferTimingFields()) {
            return;
        }

        const timing = window.readOfferTimingPayload();
        const collabChecked = collabRadios.find(function (r) { return r.checked; });

        const platforms = Array.from(document.querySelectorAll('.edit-offer-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.value; });

        const payload = {
            collaboration_type: collabChecked ? collabChecked.value : 'advertisement',
            brand_brief: fieldValue('edit-offer-brief'),
            feature_image: fieldValue('edit-offer-feature-image') || null,
            payment_type: paymentValue,
            cash_amount: (paymentValue === 'cash' || paymentValue === 'both') && fieldValue('edit-offer-cash-amount')
                ? parseInt(fieldValue('edit-offer-cash-amount'), 10)
                : null,
            cash_description: (paymentValue === 'cash' || paymentValue === 'both')
                ? fieldValue('edit-offer-cash-description')
                : null,
            comped_description: paymentValue === 'comped' ? fieldValue('edit-offer-comped-description') : null,
            min_followers: parseInt(fieldValue('edit-offer-min-followers-slider'), 10),
            platforms: platforms,
            allow_ineligible_to_apply: document.getElementById('edit-offer-allow-ineligible').checked,
            slots: fieldValue('edit-offer-slots') ? parseInt(fieldValue('edit-offer-slots'), 10) : null,
            guests_allowed: parseInt(fieldValue('edit-offer-guests-allowed'), 10) || 0,
            timing_mode: timing.timing_mode,
            visit_window_start: timing.visit_window_start,
            visit_window_end: timing.visit_window_end,
            dates: timing.dates,
        };

        saveButton.disabled = true;

        fetch('{{ route('brand.campaigns.offers.update', [$campaign, $offer]) }}', {
            method: 'PUT',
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
                    AppToast.success(result.body.message || 'Offer updated!');

                    setTimeout(function () {
                        window.location.href = result.body.redirect || '{{ route('brand.campaigns.offers.index', $campaign) }}';
                    }, 600);

                    return;
                }

                const errors = result.body.errors;

                const message = errors
                    ? Object.values(errors)[0][0]
                    : (result.body.message || 'Something went wrong.');

                AppToast.error(message);

                saveButton.disabled = false;
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
                saveButton.disabled = false;
            });
    });

});
</script>

@endsection
