@extends('layouts.app')

@section('title', 'Edit Campaign')

@section('content')

@php
    $totalEditSteps = 4;

    $selectedNicheIds = $campaign->niches->pluck('content_niche_id')->all();
    $selectedPlatforms = $campaign->platforms->pluck('platform')->all();

    $nicheIcons = [
        'fashion' => 'shirt',
        'music' => 'musical-notes',
        'health-wellness' => 'heart',
        'fitness' => 'barbell',
        'beauty' => 'sparkles',
        'lifestyle' => 'cafe',
        'travel' => 'airplane',
        'food-drink' => 'restaurant',
        'adventure' => 'compass',
        'culture' => 'globe',
        'entertainment' => 'film',
        'technology' => 'hardware-chip',
        'mindfulness' => 'leaf',
        'humour' => 'happy',
        'arts' => 'color-palette',
    ];

    $platformIcons = [
        'instagram' => 'logo-instagram',
        'tiktok' => 'logo-tiktok',
        'facebook' => 'logo-facebook',
        'x' => 'logo-x',
        'youtube' => 'logo-youtube',
    ];

    $platformNames = [
        'instagram' => 'Instagram',
        'tiktok' => 'TikTok',
        'facebook' => 'Facebook',
        'x' => 'X',
        'youtube' => 'YouTube',
    ];

    $collabLabels = [
        'advertisement' => 'Advertisement',
        'review' => 'Review',
    ];

    $collabIcons = [
        'advertisement' => 'megaphone',
        'review' => 'star',
    ];

    $paymentLabels = [
        'cash' => 'Cash',
        'comped' => 'Experience',
        'both' => 'Cash + Experience',
    ];

    $paymentIcons = [
        'cash' => 'wallet',
        'comped' => 'gift',
        'both' => 'layers',
    ];
@endphp

<div class="page-title page-title-fixed">
    <h1>Edit Campaign</h1>
</div>

<div class="page-title-clear"></div>

<div class="card card-style">
    <div class="content text-center">
        <div class="spinner-border color-highlight" role="status"></div>
    </div>
</div>

{{-- Every step below (plus the crop sheet) is pushed to the 'sheets'
     stack — see layouts/app.blade.php's @stack('sheets') for why: keeps
     these .menu elements as siblings of .page-content instead of nested
     inside it, same treatment as the campaign/add-offer wizards. Only the
     loading-spinner card above stays as this page's actual @section
     content. --}}
@push('sheets')

{{-- Step 1: Campaign Basics (editable) --}}
<div id="menu-edit-step-1" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="{{ route('brand.campaigns.index') }}" class="position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <span class="font-600 color-highlight d-block mb-n2">Step 1 / {{ $totalEditSteps }}</span>
        <h1 class="pb-3">Campaign Basics</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditSteps; $i++)
                <a href="#"
                   @if($i < 4) data-menu="menu-edit-step-{{ $i }}" @endif
                   style="width:35px; line-height:35px;"
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i === 1 ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <p class="pt-4">Name, description, and cover image — freely editable.</p>

        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="briefcase"></ion-icon>
            <input type="text" class="form-control" id="campaign-name" placeholder="Campaign Name" value="{{ $campaign->name }}">
            <label for="campaign-name" class="color-highlight">Campaign Name</label>
            <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
            <em>(required)</em>
        </div>
        <p class="font-11 color-theme opacity-60 mb-4">
            e.g. "Summer Menu Launch" or "Rooftop Sunset Series"
        </p>

        <div class="input-style has-borders has-icon validate-field mb-1">
            <ion-icon name="document-text"></ion-icon>
            <textarea class="form-control" id="campaign-description" rows="3" placeholder="Campaign description">{{ $campaign->description }}</textarea>
            <label for="campaign-description" class="color-highlight">Campaign Description</label>
            <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
            <em>(required)</em>
        </div>
        <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
            <span>Minimum 30 characters</span>
            <span id="campaign-description-counter">0 / 200</span>
        </div>

        <h5>Cover Image</h5>

        <div id="campaign-cover-preview-wrapper" class="rounded-sm overflow-hidden mb-3" style="aspect-ratio:16/9; {{ $campaign->feature_image ? '' : 'display:none;' }}">
            <img id="campaign-cover-preview" class="w-100 h-100" style="object-fit:cover; display:block;" @if($campaign->feature_image) src="{{ $campaign->featureImageUrl() }}" @endif>
        </div>

        <div class="cover-upload-wrapper mb-4">
            <input type="file" accept="image/*" id="campaign-cover-file-input" class="cover-upload-input btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">
            <p class="cover-upload-label color-white mb-0">
                <ion-icon name="cloud-upload" style="width:18px; height:18px;" class="me-2"></ion-icon>
                <span id="campaign-cover-upload-label-text">{{ $campaign->feature_image ? 'Change Cover Image' : 'Upload Cover Image' }}</span>
            </p>
        </div>

        <input type="hidden" id="campaign-feature-image" value="{{ $campaign->feature_image }}">

        <div class="form-check icon-check mb-3">
            <input class="form-check-input" type="checkbox" id="campaign-featured" @if($campaign->is_featured) checked @endif>
            <label class="form-check-label" for="campaign-featured">Feature this campaign</label>
            <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="{{ route('brand.campaigns.index') }}" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Cancel</a>
            <a href="#" data-menu="menu-edit-step-2" id="edit-step1-next" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 2: Collaboration & Payment (locked — read-only) --}}
<div id="menu-edit-step-2" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="{{ route('brand.campaigns.index') }}" class="position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <span class="font-600 color-highlight d-block mb-n2">Step 2 / {{ $totalEditSteps }}</span>
        <h1 class="pb-3">Collaboration &amp; Payment</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditSteps; $i++)
                <a href="#"
                   data-menu="menu-edit-step-{{ $i }}"
                   style="width:35px; line-height:35px;"
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i <= 2 ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <div class="pt-4"></div>

        <div class="d-flex align-items-center p-3 mb-3 rounded-sm" style="background:rgba(120,120,128,.12);">
            <ion-icon name="lock-closed" style="width:18px; height:18px;" class="me-2 opacity-60"></ion-icon>
            <p class="font-11 color-theme opacity-60 mb-0">
                These define the deal influencers apply for and can't be changed here. Delete this campaign and create a new one if you need to change them.
            </p>
        </div>

        <h5>Collaboration Type</h5>
        <div class="form-check interest-check mb-2">
            <input class="form-check-input" type="checkbox" checked disabled>
            <label class="form-check-label shadow-xl rounded-xl opacity-100" style="pointer-events:none;">{{ $collabLabels[$campaign->collaboration_type] ?? $campaign->collaboration_type }}</label>
            <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
            <ion-icon name="{{ $collabIcons[$campaign->collaboration_type] ?? 'star' }}" class="interest-check-default"></ion-icon>
        </div>

        <h5 class="mt-4">{{ $campaign->collaboration_type === 'review' ? 'Suggested Talking Points' : 'Script' }}</h5>
        <p class="color-theme opacity-70 mb-4">{{ $campaign->brand_brief }}</p>

        <h5>Payment Type</h5>
        <div class="form-check interest-check mb-3">
            <input class="form-check-input" type="checkbox" checked disabled>
            <label class="form-check-label shadow-xl rounded-xl opacity-100" style="pointer-events:none;">{{ $paymentLabels[$campaign->payment_type] ?? $campaign->payment_type }}</label>
            <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
            <ion-icon name="{{ $paymentIcons[$campaign->payment_type] ?? 'wallet' }}" class="interest-check-default"></ion-icon>
        </div>

        @if($campaign->payment_type === 'cash' || $campaign->payment_type === 'both')
            <h5 class="mt-4">Cash Amount</h5>
            <p class="color-theme opacity-70 mb-2">€{{ number_format((float) $campaign->cash_amount) }}</p>
            <h5>{{ $campaign->payment_type === 'both' ? 'Payment Details' : 'Cash Payment Details' }}</h5>
            <p class="color-theme opacity-70 mb-4">{{ $campaign->cash_description }}</p>
        @endif

        @if($campaign->payment_type === 'comped')
            <h5 class="mt-4">Comped Experience</h5>
            <p class="color-theme opacity-70 mb-4">{{ $campaign->comped_description }}</p>
        @endif

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-edit-step-1" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <a href="#" data-menu="menu-edit-step-3" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 3: Eligibility (editable) --}}
<div id="menu-edit-step-3" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="{{ route('brand.campaigns.index') }}" class="position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <span class="font-600 color-highlight d-block mb-n2">Step 3 / {{ $totalEditSteps }}</span>
        <h1 class="pb-3">Eligibility</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditSteps; $i++)
                <a href="#"
                   data-menu="menu-edit-step-{{ $i }}"
                   style="width:35px; line-height:35px;"
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i <= 3 ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <p class="pt-4">Influencers outside these criteria will still see this campaign, greyed out, unless you allow them to apply anyway.</p>

        <h5>Content Niches</h5>
        <div class="mb-0">
            @foreach($niches as $niche)
                <div class="form-check interest-check">
                    <input class="form-check-input edit-niche-check" type="checkbox" value="{{ $niche->id }}" id="edit-niche-{{ $niche->id }}" @if(in_array($niche->id, $selectedNicheIds, true)) checked @endif>
                    <label class="form-check-label shadow-xl rounded-xl" for="edit-niche-{{ $niche->id }}">{{ $niche->name }}</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="{{ $nicheIcons[$niche->slug] ?? 'star' }}" class="interest-check-default"></ion-icon>
                </div>
            @endforeach
        </div>

        <h5>Minimum Reach</h5>
        <div class="text-center mb-2">
            <span class="font-700 font-18" id="campaign-min-followers-display">{{ number_format(max(2000, $campaign->min_followers ?? 2000)) }}</span>
            <span class="opacity-60">followers</span>
        </div>
        <input type="range" class="form-range mb-4" id="campaign-min-followers-slider" min="2000" max="1000000" step="1000" value="{{ max(2000, $campaign->min_followers ?? 2000) }}">

        <h5>Platforms Required</h5>
        <div class="mb-0">
            @foreach($platformIcons as $platform => $icon)
                <div class="form-check interest-check">
                    <input class="form-check-input edit-platform-check" type="checkbox" value="{{ $platform }}" id="edit-platform-{{ $platform }}" @if(in_array($platform, $selectedPlatforms, true)) checked @endif>
                    <label class="form-check-label shadow-xl rounded-xl" for="edit-platform-{{ $platform }}">{{ $platformNames[$platform] }}</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="{{ $icon }}" class="interest-check-default"></ion-icon>
                </div>
            @endforeach
        </div>

        <div class="form-check icon-check mb-3 mt-3">
            <input class="form-check-input" type="checkbox" id="campaign-allow-ineligible" @if($campaign->allow_ineligible_to_apply) checked @endif>
            <label class="form-check-label" for="campaign-allow-ineligible">Allow ineligible influencers to apply anyway</label>
            <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-edit-step-2" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <a href="#" data-menu="menu-edit-step-4" id="edit-to-review" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 4: Capacity & Review (mode locked, slot count editable) --}}
<div id="menu-edit-step-4" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="{{ route('brand.campaigns.index') }}" class="position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <span class="font-600 color-highlight d-block mb-n2">Step 4 / {{ $totalEditSteps }}</span>
        <h1 class="pb-3">Capacity &amp; Review</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditSteps; $i++)
                <a href="#"
                   data-menu="menu-edit-step-{{ $i }}"
                   style="width:35px; line-height:35px;"
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center color-white gradient-highlight">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <div class="pt-4"></div>

        <h5>Slot Availability</h5>
        <div class="d-flex align-items-center p-3 mb-3 rounded-sm" style="background:rgba(120,120,128,.12);">
            <ion-icon name="lock-closed" style="width:18px; height:18px;" class="me-2 opacity-60"></ion-icon>
            <p class="font-11 color-theme opacity-60 mb-0">
                {{ $campaign->capacity_mode === 'campaign' ? 'One shared pool for the whole campaign.' : 'Independent slots per offer.' }}
                Can't be switched here — delete and recreate the campaign to change it.
            </p>
        </div>

        @if($campaign->capacity_mode === 'campaign')
            <h5>Total Slots</h5>
            <div class="stepper rounded-s mb-4">
                <a href="#" class="stepper-sub"><ion-icon name="remove"></ion-icon></a>
                <input type="number" min="1" max="999" value="{{ $campaign->total_slots ?? 1 }}" id="campaign-total-slots">
                <a href="#" class="stepper-add"><ion-icon name="add"></ion-icon></a>
            </div>
        @else
            <p class="font-11 color-theme opacity-60 mb-4">
                Each offer's own slot count is set from the campaign's Offers page.
            </p>
        @endif

        <div class="divider"></div>

        <h5>Review</h5>
        <div id="edit-review-summary" class="font-13 color-theme opacity-70 mb-4"></div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-edit-step-3" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <button type="button" id="campaign-edit-save-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Save Changes</button>
        </div>

    </div>
</div>

{{-- Crop Cover Image — same sheet/behavior as the campaign wizard's own
     step 1 (see that file for the full rationale/history of this flow).
     Duplicated rather than extracted into a shared component: this page's
     steps close back to a fixed known target (step 1) rather than
     whichever step opened the crop sheet, so the reopen plumbing is
     simpler here, not worth generalizing across the two call sites. --}}
<div id="menu-cover-crop" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" id="crop-close-btn" class="position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <h1 class="pb-2">Frame Your Cover Image</h1>
        <p class="font-11 color-theme opacity-60 mb-3">
            Drag to reposition, use the slider to zoom. The photo must fill the frame before you can crop it.
        </p>

        <div id="crop-frame" class="position-relative rounded-sm mb-3" style="aspect-ratio:16/9; background:#000; overflow:hidden; touch-action:none;">
            <img id="crop-image" src="" draggable="false" style="position:absolute; top:0; left:0; max-width:none; cursor:grab;">
        </div>

        <input type="range" class="form-range mb-4" id="crop-zoom-slider" min="0" max="1" step="0.001" value="0">

        <button type="button" id="crop-confirm-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase mb-4">
            <span id="crop-confirm-label">Crop</span>
            <ion-icon name="sync" id="crop-spinner" class="spin-icon ms-2" style="width:18px; height:18px; display:none;"></ion-icon>
        </button>

    </div>
</div>

@endpush

<script>
document.addEventListener('DOMContentLoaded', function () {

    function fieldValue(id) {
        const el = document.getElementById(id);
        return el ? el.value : '';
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

    // This is a dedicated edit page (not a card-grid page with the wizard
    // layered on top, like campaign creation) — step 1 opens automatically
    // rather than waiting for a trigger click.
    openMenu('menu-edit-step-1');

    // ---- Cover image: upload + crop ----
    const coverFileInput = document.getElementById('campaign-cover-file-input');
    const coverUploadLabelText = document.getElementById('campaign-cover-upload-label-text');
    const coverPreviewWrapper = document.getElementById('campaign-cover-preview-wrapper');
    const coverPreviewImage = document.getElementById('campaign-cover-preview');
    const featureImageField = document.getElementById('campaign-feature-image');

    const cropFrame = document.getElementById('crop-frame');
    const cropImage = document.getElementById('crop-image');
    const cropZoomSlider = document.getElementById('crop-zoom-slider');
    const cropConfirmBtn = document.getElementById('crop-confirm-btn');
    const cropConfirmLabel = document.getElementById('crop-confirm-label');
    const cropSpinner = document.getElementById('crop-spinner');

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

    document.getElementById('crop-close-btn').addEventListener('click', function (event) {
        event.preventDefault();
        openMenu('menu-edit-step-1');
    });

    // Currently unreachable: app-theme.css now sets .menu-hider{pointer-
    // events:none !important} app-wide (search "menu-hider disabled" there
    // for why — a click-interception bug that CSS fix trades away backdrop-
    // tap-to-dismiss to solve), so .menu-hider can never be event.target
    // anymore. Left in place rather than deleted since that CSS fix is
    // itself marked provisional ("pending a real live-debugging session")
    // — if pointer-events on .menu-hider ever comes back, this should too,
    // with no rework needed.
    document.addEventListener('click', function (event) {
        if (event.target.classList && event.target.classList.contains('menu-hider')
            && document.getElementById('menu-cover-crop').classList.contains('menu-active')) {
            setTimeout(function () { openMenu('menu-edit-step-1'); }, 0);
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
            openMenu('menu-cover-crop');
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

                    openMenu('menu-edit-step-1');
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

    // ---- Length-range validated fields ----
    function setupRangeField(fieldId, counterId, min, max) {
        const field = document.getElementById(fieldId);
        const validIcon = field.parentElement.querySelector('.valid');
        const invalidIcon = field.parentElement.querySelector('.invalid');
        const requiredTag = field.parentElement.querySelector('em');
        const counter = counterId ? document.getElementById(counterId) : null;

        function length() {
            return field.value.length;
        }

        function inRange() {
            const len = length();
            return len >= min && len <= max;
        }

        function update() {
            const len = length();

            if (counter) {
                counter.textContent = len + ' / ' + max;
                counter.classList.remove('color-red-dark', 'color-green-dark');
            }

            if (len === 0) {
                validIcon.classList.add('disabled');
                invalidIcon.classList.add('disabled');
                if (requiredTag) { requiredTag.classList.remove('disabled'); }
                return;
            }

            const ok = inRange();
            validIcon.classList.toggle('disabled', !ok);
            invalidIcon.classList.toggle('disabled', ok);
            if (requiredTag) { requiredTag.classList.add('disabled'); }
            if (counter) { counter.classList.add(ok ? 'color-green-dark' : 'color-red-dark'); }
        }

        field.addEventListener('input', update);
        update();

        return inRange;
    }

    const nameInRange = setupRangeField('campaign-name', null, 5, 30);
    const descriptionInRange = setupRangeField('campaign-description', 'campaign-description-counter', 30, 200);

    // ---- Step 1 gate ----
    function step1Filled() {
        return nameInRange() && descriptionInRange() && !!fieldValue('campaign-feature-image');
    }

    document.getElementById('edit-step1-next').addEventListener('click', function (event) {
        if (!fieldValue('campaign-name').trim() || !nameInRange()) {
            AppToast.warning('Campaign name must be 5-30 characters.');
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        if (!descriptionInRange()) {
            AppToast.warning('Campaign description must be 30-200 characters.');
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        if (!fieldValue('campaign-feature-image')) {
            AppToast.warning('Please upload a cover image.');
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    // ---- Minimum reach slider ----
    const followersSlider = document.getElementById('campaign-min-followers-slider');
    const followersDisplay = document.getElementById('campaign-min-followers-display');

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

    followersDisplay.textContent = Number(followersSlider.value).toLocaleString();
    updateFollowersFill();

    // ---- Step 3 gate ----
    document.getElementById('edit-to-review').addEventListener('click', function (event) {
        if (document.querySelectorAll('.edit-niche-check:checked').length === 0) {
            AppToast.warning('Please select at least one content niche.');
            event.preventDefault();
            event.stopImmediatePropagation();
            return;
        }

        if (document.querySelectorAll('.edit-platform-check:checked').length === 0) {
            AppToast.warning('Please select at least one required platform.');
            event.preventDefault();
            event.stopImmediatePropagation();
        }
    }, true);

    // ---- Slots stepper (only present when capacity_mode is "campaign") ----
    const slotsInput = document.getElementById('campaign-total-slots');

    if (slotsInput) {
        const stepper = slotsInput.closest('.stepper');

        function clampSlots() {
            let value = parseInt(slotsInput.value, 10);
            if (isNaN(value)) { value = 1; }
            slotsInput.value = Math.max(1, Math.min(999, value));
        }

        stepper.querySelectorAll('.stepper-add, .stepper-sub').forEach(function (btn) {
            btn.addEventListener('click', clampSlots);
        });

        slotsInput.addEventListener('change', clampSlots);
    }

    // ---- Review summary ----
    document.getElementById('edit-to-review').addEventListener('click', function () {
        const nicheNames = Array.from(document.querySelectorAll('.edit-niche-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.closest('.form-check').querySelector('label').textContent.trim(); });

        const platformNames = Array.from(document.querySelectorAll('.edit-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.closest('.form-check').querySelector('label').textContent.trim(); });

        const summary = document.getElementById('edit-review-summary');

        summary.innerHTML = `
            <p class="mb-1"><strong>${fieldValue('campaign-name') || '—'}</strong></p>
            <p class="mb-1">Min. reach: ${Number(followersSlider.value).toLocaleString()}</p>
            <p class="mb-1">Niches: ${nicheNames.length ? nicheNames.join(', ') : '—'}</p>
            <p class="mb-0">Platforms: ${platformNames.length ? platformNames.join(', ') : '—'}</p>
        `;
    });

    // ---- Save ----
    const LOCKED = {
        collaboration_type: @json($campaign->collaboration_type),
        brand_brief: @json($campaign->brand_brief),
        payment_type: @json($campaign->payment_type),
        cash_amount: @json($campaign->cash_amount !== null ? (int) $campaign->cash_amount : null),
        cash_description: @json($campaign->cash_description),
        comped_description: @json($campaign->comped_description),
        capacity_mode: @json($campaign->capacity_mode),
    };

    const saveButton = document.getElementById('campaign-edit-save-btn');

    saveButton.addEventListener('click', function () {

        if (!step1Filled()) {
            AppToast.warning('Please finish Campaign Basics first.');
            openMenu('menu-edit-step-1');
            return;
        }

        if (document.querySelectorAll('.edit-niche-check:checked').length === 0
            || document.querySelectorAll('.edit-platform-check:checked').length === 0) {
            AppToast.warning('Please finish Eligibility first.');
            openMenu('menu-edit-step-3');
            return;
        }

        const nicheIds = Array.from(document.querySelectorAll('.edit-niche-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return parseInt(c.value, 10); });

        const platforms = Array.from(document.querySelectorAll('.edit-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.value; });

        const payload = Object.assign({
            name: fieldValue('campaign-name'),
            description: fieldValue('campaign-description') || null,
            feature_image: fieldValue('campaign-feature-image') || null,
            is_featured: document.getElementById('campaign-featured').checked,
            capacity_mode: LOCKED.capacity_mode,
            total_slots: slotsInput ? parseInt(slotsInput.value, 10) : null,
            min_followers: parseInt(followersSlider.value, 10),
            allow_ineligible_to_apply: document.getElementById('campaign-allow-ineligible').checked,
            niches: nicheIds,
            platforms: platforms,
        }, LOCKED);

        saveButton.disabled = true;

        fetch('{{ route('brand.campaigns.update', $campaign) }}', {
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
                    Turbo.visit(result.body.redirect || '{{ route('brand.campaigns.index') }}');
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
