@php
    $totalEditWizardSteps = 4;
@endphp

{{-- ============================================================
     Campaign edit wizard — a clone of components/campaign-wizard.blade.php
     (same bottom action-sheet pattern, same 4-step shape, same visual
     design), adapted for editing an EXISTING campaign instead of creating
     one. Per explicit user decision: the field split stays exactly what
     brand/campaigns/edit.blade.php (the full-page version this replaces)
     already established — Campaign Basics (step 1) and Eligibility
     (step 3) stay freely editable, Collaboration & Payment (step 2) and
     Slot Availability's mode (step 4) become locked/read-only displays,
     since those define the deal influencers already applied under and
     shouldn't change out from under them after the fact.

     Unlike the creator wizard, this is a SINGLE shared sheet reused for
     whichever campaign's "Edit Campaign" link was clicked (same pattern
     components/campaign-edit-sheet.blade.php already uses for its own,
     smaller manage-menu) — every field starts blank/empty in this
     markup and gets populated by window.openEditWizardForCampaign(id)
     in the script block below, via a fetch to the campaign's edit-data
     endpoint. Every element id is prefixed distinctly from the creator
     wizard's own (menu-edit-wizard-step-N vs menu-wizard-step-N, etc.)
     since both sheets now live on the same page (brand/campaigns/
     index.blade.php) simultaneously — plain id collisions would make
     document.getElementById silently grab the wrong wizard's element.
     ============================================================ --}}

{{-- Step 1: Campaign Basics (editable) --}}
<div id="menu-edit-wizard-step-1" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $currentEditStep = 1; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $currentEditStep }} / {{ $totalEditWizardSteps }}</span>
        <h1 class="pb-3">Campaign Basics</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditWizardSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $currentEditStep) data-menu="menu-edit-wizard-step-{{ $i }}" @endif
                   @if($i === $currentEditStep) id="edit-wizard-circle-current-{{ $currentEditStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $currentEditStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <p class="pt-4">Name, description, and cover image — freely editable.</p>

        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="briefcase"></ion-icon>
            <input type="text" class="form-control" id="edit-campaign-name" placeholder="Campaign Name">
            <label for="edit-campaign-name" class="color-highlight">Campaign Name</label>
            <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
            <em>(required)</em>
        </div>
        <p class="font-11 color-theme opacity-60 mb-4">
            e.g. "Summer Menu Launch" or "Rooftop Sunset Series"
        </p>

        <div class="input-style has-borders has-icon validate-field mb-1">
            <ion-icon name="document-text"></ion-icon>
            <textarea class="form-control" id="edit-campaign-description" rows="3" placeholder="Campaign description"></textarea>
            <label for="edit-campaign-description" class="color-highlight">Campaign Description</label>
            <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
            <em>(required)</em>
        </div>
        <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
            <span>Minimum 30 characters</span>
            <span id="edit-campaign-description-counter">0 / 200</span>
        </div>

        <h5>Cover Image</h5>

        <div id="edit-campaign-cover-preview-wrapper" class="rounded-sm overflow-hidden mb-3" style="aspect-ratio:16/9; display:none;">
            <img id="edit-campaign-cover-preview" class="w-100 h-100" style="object-fit:cover; display:block;">
        </div>

        <div class="cover-upload-wrapper mb-4">
            <input type="file" accept="image/*" id="edit-campaign-cover-file-input" class="cover-upload-input btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">
            <p class="cover-upload-label color-white mb-0">
                <ion-icon name="cloud-upload" style="width:18px; height:18px;" class="me-2"></ion-icon>
                <span id="edit-campaign-cover-upload-label-text">Upload Cover Image</span>
            </p>
        </div>

        <input type="hidden" id="edit-campaign-feature-image" value="">

        <div class="form-check icon-check mb-3">
            <input class="form-check-input" type="checkbox" id="edit-campaign-featured">
            <label class="form-check-label" for="edit-campaign-featured">Feature this campaign</label>
            <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" class="close-menu btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Cancel</a>
            <a href="#" data-menu="menu-edit-wizard-step-2" id="edit-step1-next" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 2: Collaboration & Payment (locked — read-only) --}}
<div id="menu-edit-wizard-step-2" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $currentEditStep = 2; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $currentEditStep }} / {{ $totalEditWizardSteps }}</span>
        <h1 class="pb-3">Collaboration &amp; Payment</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditWizardSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   data-menu="menu-edit-wizard-step-{{ $i }}"
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i <= $currentEditStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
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
            <label class="form-check-label shadow-xl rounded-xl opacity-100" id="edit-collab-type-label" style="pointer-events:none;">&mdash;</label>
            <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
            <ion-icon name="star" id="edit-collab-type-icon" class="interest-check-default"></ion-icon>
        </div>

        <h5 class="mt-4" id="edit-campaign-brief-label">Script</h5>
        <p class="color-theme opacity-70 mb-4" id="edit-campaign-brief-display"></p>

        <h5>Payment Type</h5>
        <div class="form-check interest-check mb-3">
            <input class="form-check-input" type="checkbox" checked disabled>
            <label class="form-check-label shadow-xl rounded-xl opacity-100" id="edit-payment-type-label" style="pointer-events:none;">&mdash;</label>
            <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
            <ion-icon name="wallet" id="edit-payment-type-icon" class="interest-check-default"></ion-icon>
        </div>

        <div id="edit-cash-details-wrapper" style="display:none;">
            <h5 class="mt-4">Cash Amount</h5>
            <p class="color-theme opacity-70 mb-2" id="edit-campaign-cash-amount-display"></p>
            <h5 id="edit-campaign-cash-description-label">Cash Payment Details</h5>
            <p class="color-theme opacity-70 mb-4" id="edit-campaign-cash-description-display"></p>
        </div>

        <div id="edit-comped-details-wrapper" style="display:none;">
            <h5 class="mt-4">Comped Experience</h5>
            <p class="color-theme opacity-70 mb-4" id="edit-campaign-comped-description-display"></p>
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-edit-wizard-step-1" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <a href="#" data-menu="menu-edit-wizard-step-3" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 3: Eligibility (editable) --}}
<div id="menu-edit-wizard-step-3" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $currentEditStep = 3; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $currentEditStep }} / {{ $totalEditWizardSteps }}</span>
        <h1 class="pb-3">Eligibility</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditWizardSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $currentEditStep) data-menu="menu-edit-wizard-step-{{ $i }}" @endif
                   @if($i === $currentEditStep) id="edit-wizard-circle-current-{{ $currentEditStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $currentEditStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <p class="pt-4">Influencers outside these criteria will still see this campaign, greyed out, unless you allow them to apply anyway.</p>

        @php
            $editWizardNicheIcons = [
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
        @endphp

        <h5>Content Niches</h5>
        <div class="mb-0">
            @foreach($niches as $niche)
                <div class="form-check interest-check">
                    <input class="form-check-input edit-wizard-niche-check" type="checkbox" value="{{ $niche->id }}" id="edit-wizard-niche-{{ $niche->id }}">
                    <label class="form-check-label shadow-xl rounded-xl" for="edit-wizard-niche-{{ $niche->id }}">{{ $niche->name }}</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="{{ $editWizardNicheIcons[$niche->slug] ?? 'star' }}" class="interest-check-default"></ion-icon>
                </div>
            @endforeach
        </div>

        <h5>Minimum Reach</h5>
        <div class="text-center mb-2">
            <span class="font-700 font-18" id="edit-campaign-min-followers-display">2,000</span>
            <span class="opacity-60">followers</span>
        </div>
        <input type="range" class="form-range mb-4" id="edit-campaign-min-followers-slider" min="2000" max="1000000" step="1000" value="2000">

        @php
            $editPlatformIcons = [
                'instagram' => 'logo-instagram',
                'tiktok' => 'logo-tiktok',
                'facebook' => 'logo-facebook',
                'x' => 'logo-x',
                'youtube' => 'logo-youtube',
            ];
            $editPlatformNames = [
                'instagram' => 'Instagram',
                'tiktok' => 'TikTok',
                'facebook' => 'Facebook',
                'x' => 'X',
                'youtube' => 'YouTube',
            ];
        @endphp

        <h5>Platforms Required</h5>
        <div class="mb-0">
            @foreach($editPlatformIcons as $platform => $icon)
                <div class="form-check interest-check">
                    <input class="form-check-input edit-wizard-platform-check" type="checkbox" value="{{ $platform }}" id="edit-wizard-platform-{{ $platform }}">
                    <label class="form-check-label shadow-xl rounded-xl" for="edit-wizard-platform-{{ $platform }}">{{ $editPlatformNames[$platform] }}</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="{{ $icon }}" class="interest-check-default"></ion-icon>
                </div>
            @endforeach
        </div>

        <div class="form-check icon-check mb-3 mt-3">
            <input class="form-check-input" type="checkbox" id="edit-campaign-allow-ineligible">
            <label class="form-check-label" for="edit-campaign-allow-ineligible">Allow ineligible influencers to apply anyway</label>
            <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-edit-wizard-step-2" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <a href="#" data-menu="menu-edit-wizard-step-4" id="edit-wizard-to-review" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 4: Capacity & Review (mode locked, slot count editable) --}}
<div id="menu-edit-wizard-step-4" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $currentEditStep = 4; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $currentEditStep }} / {{ $totalEditWizardSteps }}</span>
        <h1 class="pb-3">Capacity &amp; Review</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditWizardSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   data-menu="menu-edit-wizard-step-{{ $i }}"
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center color-white gradient-highlight">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <div class="pt-4"></div>

        <h5>Slot Availability</h5>
        <div class="d-flex align-items-center p-3 mb-3 rounded-sm" style="background:rgba(120,120,128,.12);">
            <ion-icon name="lock-closed" style="width:18px; height:18px;" class="me-2 opacity-60"></ion-icon>
            <p class="font-11 color-theme opacity-60 mb-0" id="edit-capacity-mode-note">
                Can't be switched here — delete and recreate the campaign to change it.
            </p>
        </div>

        <div id="edit-campaign-slots-wrapper" class="mb-4">
            <h5>Total Slots</h5>
            <div class="stepper rounded-s">
                <a href="#" class="stepper-sub"><ion-icon name="remove"></ion-icon></a>
                <input type="number" min="1" max="999" value="1" id="edit-campaign-total-slots">
                <a href="#" class="stepper-add"><ion-icon name="add"></ion-icon></a>
            </div>
        </div>

        <div id="edit-offer-slots-note" class="mb-4" style="display:none;">
            <p class="font-11 color-theme opacity-60">
                Each offer's own slot count is set from the campaign's Offers page.
            </p>
        </div>

        <div class="divider"></div>

        <h5>Review</h5>
        <div id="edit-wizard-review-summary" class="font-13 color-theme opacity-70 mb-4"></div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-edit-wizard-step-3" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <button type="button" id="edit-campaign-save-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Save Changes</button>
        </div>

    </div>
</div>

{{-- Crop Cover Image — same sheet/behavior as the campaign wizard's own
     step 1 (see that file for the full rationale/history of this flow).
     data-menu-return points app-theme.js's app-wide "tap outside to
     dismiss" handler back to step 1 instead of just closing this sheet
     outright — see the creator wizard's own copy of this attribute. --}}
<div id="menu-edit-cover-crop" class="menu menu-box-bottom menu-box-detached wizard-menu-step rounded-m" data-menu-return="menu-edit-wizard-step-1">
    <div class="content">

        <a href="#" id="edit-crop-close-btn" class="position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <h1 class="pb-2">Frame Your Cover Image</h1>
        <p class="font-11 color-theme opacity-60 mb-3">
            Drag to reposition, use the slider to zoom. The photo must fill the frame before you can crop it.
        </p>

        <div id="edit-crop-frame" class="position-relative rounded-sm mb-3" style="aspect-ratio:16/9; background:#000; overflow:hidden; touch-action:none;">
            <img id="edit-crop-image" src="" draggable="false" style="position:absolute; top:0; left:0; max-width:none; cursor:grab;">
        </div>

        <input type="range" class="form-range mb-4" id="edit-crop-zoom-slider" min="0" max="1" step="0.001" value="0">

        <button type="button" id="edit-crop-confirm-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase mb-4">
            <span id="edit-crop-confirm-label">Crop</span>
            <ion-icon name="sync" id="edit-crop-spinner" class="spin-icon ms-2" style="width:18px; height:18px; display:none;"></ion-icon>
        </button>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const COLLAB_LABELS = { advertisement: 'Advertisement', review: 'Review' };
    const COLLAB_ICONS = { advertisement: 'megaphone', review: 'star' };
    const COLLAB_DESCRIPTIONS = {
        advertisement: 'Brand-scripted and needs your approval before posting.',
        review: 'Gives the influencer creative control, though you may suggest talking points.',
    };
    const PAYMENT_LABELS = { cash: 'Cash', comped: 'Experience', both: 'Cash + Experience' };
    const PAYMENT_ICONS = { cash: 'wallet', comped: 'gift', both: 'layers' };

    let activeEditCampaignId = null;
    let lockedCollaborationType = null;
    let lockedBrandBrief = null;
    let lockedPaymentType = null;
    let lockedCashAmount = null;
    let lockedCashDescription = null;
    let lockedCompedDescription = null;
    let lockedCapacityMode = null;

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

    // ---- Cover image: upload + crop (same flow as the creator wizard) ----
    const coverFileInput = document.getElementById('edit-campaign-cover-file-input');
    const coverUploadLabelText = document.getElementById('edit-campaign-cover-upload-label-text');
    const coverPreviewWrapper = document.getElementById('edit-campaign-cover-preview-wrapper');
    const coverPreviewImage = document.getElementById('edit-campaign-cover-preview');
    const featureImageField = document.getElementById('edit-campaign-feature-image');

    const cropFrame = document.getElementById('edit-crop-frame');
    const cropImage = document.getElementById('edit-crop-image');
    const cropZoomSlider = document.getElementById('edit-crop-zoom-slider');
    const cropConfirmBtn = document.getElementById('edit-crop-confirm-btn');
    const cropConfirmLabel = document.getElementById('edit-crop-confirm-label');
    const cropSpinner = document.getElementById('edit-crop-spinner');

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

    document.getElementById('edit-crop-close-btn').addEventListener('click', function (event) {
        event.preventDefault();
        openMenu('menu-edit-wizard-step-1');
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
            openMenu('menu-edit-cover-crop');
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

                    openMenu('menu-edit-wizard-step-1');
                    AppToast.success('Cover image uploaded.');

                    refreshEditStep1Gate();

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

    // ---- Campaign name: custom length-range validation ----
    const nameField = document.getElementById('edit-campaign-name');
    const nameValidIcon = nameField.parentElement.querySelector('.valid');
    const nameInvalidIcon = nameField.parentElement.querySelector('.invalid');
    const nameRequiredTag = nameField.parentElement.querySelector('em');
    const NAME_MIN = 5;
    const NAME_MAX = 30;

    function nameLength() {
        return nameField.value.length;
    }

    function nameInRange() {
        const length = nameLength();
        return length >= NAME_MIN && length <= NAME_MAX;
    }

    function updateNameIcons() {
        const length = nameLength();

        if (length === 0) {
            nameValidIcon.classList.add('disabled');
            nameInvalidIcon.classList.add('disabled');
            nameRequiredTag.classList.remove('disabled');
            return;
        }

        const inRange = nameInRange();
        nameValidIcon.classList.toggle('disabled', !inRange);
        nameInvalidIcon.classList.toggle('disabled', inRange);
        nameRequiredTag.classList.add('disabled');
    }

    nameField.addEventListener('input', updateNameIcons);
    nameField.addEventListener('input', function () { refreshEditStep1Gate(); });

    // ---- Campaign description: custom length-range validation ----
    const descriptionField = document.getElementById('edit-campaign-description');
    const descriptionValidIcon = descriptionField.parentElement.querySelector('.valid');
    const descriptionInvalidIcon = descriptionField.parentElement.querySelector('.invalid');
    const descriptionRequiredTag = descriptionField.parentElement.querySelector('em');
    const descriptionCounter = document.getElementById('edit-campaign-description-counter');
    const DESCRIPTION_MIN = 30;
    const DESCRIPTION_MAX = 200;

    function descriptionLength() {
        return descriptionField.value.length;
    }

    function descriptionInRange() {
        const length = descriptionLength();
        return length >= DESCRIPTION_MIN && length <= DESCRIPTION_MAX;
    }

    function updateDescriptionIcons() {
        const length = descriptionLength();

        descriptionCounter.textContent = length + ' / ' + DESCRIPTION_MAX;
        descriptionCounter.classList.remove('color-red-dark', 'color-green-dark');

        if (length === 0) {
            descriptionValidIcon.classList.add('disabled');
            descriptionInvalidIcon.classList.add('disabled');
            descriptionRequiredTag.classList.remove('disabled');
            return;
        }

        const inRange = descriptionInRange();
        descriptionValidIcon.classList.toggle('disabled', !inRange);
        descriptionInvalidIcon.classList.toggle('disabled', inRange);
        descriptionRequiredTag.classList.add('disabled');
        descriptionCounter.classList.add(inRange ? 'color-green-dark' : 'color-red-dark');
    }

    descriptionField.addEventListener('input', updateDescriptionIcons);
    descriptionField.addEventListener('input', function () { refreshEditStep1Gate(); });

    // ---- Step 1 gate ----
    function step1Filled() {
        return nameInRange() && descriptionInRange() && !!fieldValue('edit-campaign-feature-image');
    }

    function validateStep1() {
        if (!fieldValue('edit-campaign-name').trim() || !nameInRange()) {
            AppToast.warning('Campaign name must be 5-30 characters.');
            return false;
        }

        if (!descriptionInRange()) {
            AppToast.warning('Campaign description must be 30-200 characters.');
            return false;
        }

        if (!fieldValue('edit-campaign-feature-image')) {
            AppToast.warning('Please upload a cover image.');
            return false;
        }

        return true;
    }

    function setTriggerEnabled(triggerId, enabled) {
        const trigger = document.getElementById(triggerId);
        if (!trigger) { return; }
        trigger.classList.toggle('btn-disabled', !enabled);
    }

    function setCurrentCircleComplete(circleId, complete) {
        const circle = document.getElementById(circleId);
        if (!circle) { return; }
        circle.classList.toggle('color-white', complete);
        circle.classList.toggle('gradient-highlight', complete);
        circle.classList.toggle('color-black', !complete);
        circle.classList.toggle('bg-gray-light', !complete);
    }

    function refreshEditStep1Gate() {
        const filled = step1Filled();
        setTriggerEnabled('edit-step1-next', filled);
        setCurrentCircleComplete('edit-wizard-circle-current-1', filled);
    }

    function refreshEditStep3Gate() {
        const filled = step3Filled();
        setTriggerEnabled('edit-wizard-to-review', filled);
        setCurrentCircleComplete('edit-wizard-circle-current-3', filled);
    }

    function wireCurrentCircle(circleId, stepId, filledFn) {
        const circle = document.getElementById(circleId);
        if (!circle) { return; }
        circle.addEventListener('click', function (event) {
            event.preventDefault();
            if (filledFn()) {
                openMenu(stepId);
            }
        });
    }

    wireCurrentCircle('edit-wizard-circle-current-1', 'menu-edit-wizard-step-1', step1Filled);
    wireCurrentCircle('edit-wizard-circle-current-3', 'menu-edit-wizard-step-3', function () { return step3Filled(); });

    function forwardTrigger(triggerId, validateFn) {
        const trigger = document.getElementById(triggerId);

        if (!trigger) {
            return;
        }

        trigger.addEventListener('click', function (event) {

            if (validateFn && !validateFn()) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);
    }

    forwardTrigger('edit-step1-next', validateStep1);

    document.querySelectorAll('[data-menu^="menu-edit-wizard-step-"]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            refreshEditStep1Gate();
            refreshEditStep3Gate();
        });
    });

    // ---- Minimum followers slider ----
    const followersSlider = document.getElementById('edit-campaign-min-followers-slider');
    const followersDisplay = document.getElementById('edit-campaign-min-followers-display');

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

    // ---- Step 3 gate (Eligibility) ----
    function step3Filled() {
        return document.querySelectorAll('.edit-wizard-niche-check:checked').length > 0
            && document.querySelectorAll('.edit-wizard-platform-check:checked').length > 0;
    }

    function validateStep3() {
        if (document.querySelectorAll('.edit-wizard-niche-check:checked').length === 0) {
            AppToast.warning('Please select at least one content niche.');
            return false;
        }

        if (document.querySelectorAll('.edit-wizard-platform-check:checked').length === 0) {
            AppToast.warning('Please select at least one required platform.');
            return false;
        }

        return true;
    }

    forwardTrigger('edit-wizard-to-review', validateStep3);

    document.querySelectorAll('.edit-wizard-niche-check, .edit-wizard-platform-check').forEach(function (c) {
        c.addEventListener('change', refreshEditStep3Gate);
    });

    // ---- Slots stepper (only relevant when capacity_mode is "campaign") ----
    function setupStepper(inputId, min, max) {
        const input = document.getElementById(inputId);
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

    setupStepper('edit-campaign-total-slots', 1, 999);

    // ---- Review summary, populated right before step 4 opens ----
    document.getElementById('edit-wizard-to-review').addEventListener('click', function () {

        const nicheNames = Array.from(document.querySelectorAll('.edit-wizard-niche-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.closest('.form-check').querySelector('label').textContent.trim(); });

        const platformNames = Array.from(document.querySelectorAll('.edit-wizard-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.closest('.form-check').querySelector('label').textContent.trim(); });

        const summary = document.getElementById('edit-wizard-review-summary');

        summary.innerHTML = `
            <p class="mb-1"><strong>${fieldValue('edit-campaign-name') || '—'}</strong></p>
            <p class="mb-1">Min. reach: ${Number(followersSlider.value).toLocaleString()}</p>
            <p class="mb-1">Niches: ${nicheNames.length ? nicheNames.join(', ') : '—'}</p>
            <p class="mb-0">Platforms: ${platformNames.length ? platformNames.join(', ') : '—'}</p>
        `;
    });

    // ---- Populate the sheet with a campaign's current data, then open it ----
    function populateEditWizard(data) {
        activeEditCampaignId = data.id;

        lockedCollaborationType = data.collaboration_type;
        lockedBrandBrief = data.brand_brief;
        lockedPaymentType = data.payment_type;
        lockedCashAmount = data.cash_amount;
        lockedCashDescription = data.cash_description;
        lockedCompedDescription = data.comped_description;
        lockedCapacityMode = data.capacity_mode;

        nameField.value = data.name || '';
        descriptionField.value = data.description || '';
        featureImageField.value = data.feature_image || '';

        if (data.feature_image) {
            coverPreviewImage.src = data.feature_image_url + '?v=' + Date.now();
            coverPreviewWrapper.style.display = '';
            coverUploadLabelText.textContent = 'Change Cover Image';
        } else {
            coverPreviewWrapper.style.display = 'none';
            coverUploadLabelText.textContent = 'Upload Cover Image';
        }

        document.getElementById('edit-campaign-featured').checked = !!data.is_featured;

        // Step 2 — locked display
        document.getElementById('edit-collab-type-label').textContent = COLLAB_LABELS[data.collaboration_type] || data.collaboration_type;
        document.getElementById('edit-collab-type-icon').setAttribute('name', COLLAB_ICONS[data.collaboration_type] || 'star');
        document.getElementById('edit-campaign-brief-label').textContent = data.collaboration_type === 'review' ? 'Suggested Talking Points' : 'Script';
        document.getElementById('edit-campaign-brief-display').textContent = data.brand_brief || '';

        document.getElementById('edit-payment-type-label').textContent = PAYMENT_LABELS[data.payment_type] || data.payment_type;
        document.getElementById('edit-payment-type-icon').setAttribute('name', PAYMENT_ICONS[data.payment_type] || 'wallet');

        const showCash = data.payment_type === 'cash' || data.payment_type === 'both';
        const showComped = data.payment_type === 'comped';

        document.getElementById('edit-cash-details-wrapper').style.display = showCash ? '' : 'none';
        document.getElementById('edit-comped-details-wrapper').style.display = showComped ? '' : 'none';

        if (showCash) {
            document.getElementById('edit-campaign-cash-amount-display').textContent = '€' + Number(data.cash_amount || 0).toLocaleString();
            document.getElementById('edit-campaign-cash-description-label').textContent = data.payment_type === 'both' ? 'Payment Details' : 'Cash Payment Details';
            document.getElementById('edit-campaign-cash-description-display').textContent = data.cash_description || '';
        }

        if (showComped) {
            document.getElementById('edit-campaign-comped-description-display').textContent = data.comped_description || '';
        }

        // Step 3 — editable
        const nicheIds = (data.niche_ids || []).map(function (id) { return String(id); });
        document.querySelectorAll('.edit-wizard-niche-check').forEach(function (cb) {
            cb.checked = nicheIds.indexOf(cb.value) !== -1;
        });

        const platforms = data.platforms || [];
        document.querySelectorAll('.edit-wizard-platform-check').forEach(function (cb) {
            cb.checked = platforms.indexOf(cb.value) !== -1;
        });

        const minFollowers = Math.max(2000, data.min_followers || 2000);
        followersSlider.value = minFollowers;
        followersDisplay.textContent = Number(minFollowers).toLocaleString();
        updateFollowersFill();

        document.getElementById('edit-campaign-allow-ineligible').checked = !!data.allow_ineligible_to_apply;

        // Step 4 — capacity mode locked, slots editable
        const isCampaignCapacity = data.capacity_mode === 'campaign';
        document.getElementById('edit-capacity-mode-note').textContent =
            (isCampaignCapacity ? 'One shared pool for the whole campaign.' : 'Independent slots per offer.')
            + " Can't be switched here — delete and recreate the campaign to change it.";
        document.getElementById('edit-campaign-slots-wrapper').style.display = isCampaignCapacity ? '' : 'none';
        document.getElementById('edit-offer-slots-note').style.display = isCampaignCapacity ? 'none' : '';

        if (isCampaignCapacity) {
            document.getElementById('edit-campaign-total-slots').value = data.total_slots || 1;
        }

        updateNameIcons();
        updateDescriptionIcons();
        refreshEditStep1Gate();
        refreshEditStep3Gate();

        openMenu('menu-edit-wizard-step-1');
    }

    // Exposed globally — called from brand/campaigns/index.blade.php's own
    // script, where the clicked card's campaign id is already tracked
    // (same place components/campaign-edit-sheet.blade.php's Manage
    // Campaign actions read it from).
    window.openEditWizardForCampaign = function (campaignId) {
        fetch('/brand/campaigns/' + campaignId + '/edit', {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Failed to load campaign');
                }
                return response.json();
            })
            .then(function (data) {
                populateEditWizard(data);
            })
            .catch(function () {
                AppToast.error('Could not load that campaign. Please try again.');
            });
    };

    // ---- Save ----
    const saveButton = document.getElementById('edit-campaign-save-btn');

    saveButton.addEventListener('click', function () {

        if (!activeEditCampaignId) {
            return;
        }

        if (!step1Filled()) {
            AppToast.warning('Please finish Campaign Basics first.');
            openMenu('menu-edit-wizard-step-1');
            return;
        }

        if (!step3Filled()) {
            AppToast.warning('Please finish Eligibility first.');
            openMenu('menu-edit-wizard-step-3');
            return;
        }

        const nicheIds = Array.from(document.querySelectorAll('.edit-wizard-niche-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return parseInt(c.value, 10); });

        const platforms = Array.from(document.querySelectorAll('.edit-wizard-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.value; });

        const slotsInput = document.getElementById('edit-campaign-total-slots');

        const payload = {
            name: fieldValue('edit-campaign-name'),
            description: fieldValue('edit-campaign-description'),
            feature_image: fieldValue('edit-campaign-feature-image') || null,
            is_featured: document.getElementById('edit-campaign-featured').checked,
            collaboration_type: lockedCollaborationType,
            brand_brief: lockedBrandBrief,
            payment_type: lockedPaymentType,
            cash_amount: lockedCashAmount,
            cash_description: lockedCashDescription,
            comped_description: lockedCompedDescription,
            capacity_mode: lockedCapacityMode,
            total_slots: lockedCapacityMode === 'campaign' ? parseInt(slotsInput.value, 10) : null,
            min_followers: parseInt(followersSlider.value, 10),
            allow_ineligible_to_apply: document.getElementById('edit-campaign-allow-ineligible').checked,
            niches: nicheIds,
            platforms: platforms,
        };

        saveButton.disabled = true;

        fetch('/brand/campaigns/' + activeEditCampaignId, {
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
                    AppToast.success(result.body.message || 'Campaign updated!');

                    setTimeout(function () {
                        window.location.reload();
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
