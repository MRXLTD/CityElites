@php
    $totalWizardSteps = 3;
@endphp

{{-- ============================================================
     Campaign creation wizard — bottom action-sheet steps, structurally
     cloned from theme-source/page-form-wizard-2.html's "Action Sheet
     Wizard" pattern. Plain menu-box-bottom (edge-to-edge, flush drawer,
     same as the login/signup sheets) — menu-box-detached (a floating
     rounded card inset from the screen edges) was dropped app-wide from
     every wizard/detail sheet 2026-08-20, see CLAUDE.md's "Action sheets
     redesigned as action modals / drawer-corner fix" entry.

     Shrunk from 4 steps to 3 in the Twenty-second-round rearchitecture
     (see CLAUDE.md) — collaboration type, payment, and reach/platform
     eligibility all moved DOWN to Offer, since different offers within
     one campaign can now genuinely differ (e.g. a "three-course dinner
     + IG Story" offer vs. a "wine tasting + TikTok Reel" offer under the
     same restaurant campaign). Campaign now only asks for Basics,
     Content Niches (the shared theme across a campaign's offers — this
     stays campaign-level, unlike the reach/platform requirements that
     moved to Offer), and Capacity. Offers (with their own collaboration/
     payment/eligibility/cover image) are added afterward from the
     campaign's own Offers page, so Publish redirects there.
     ============================================================ --}}

{{-- Step 1: Campaign Basics --}}
<div id="menu-wizard-step-1" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $currentStep = 1; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $currentStep }} / {{ $totalWizardSteps }}</span>
        <h1 class="pb-3">Campaign Basics</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalWizardSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $currentStep) data-menu="menu-wizard-step-{{ $i }}" @endif
                   @if($i === $currentStep) id="wizard-circle-current-{{ $currentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $currentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <p class="pt-4">Give your campaign a name and a cover image influencers will see first.</p>

        {{-- No validate-field class here (unlike Campaign Description
             below): campaign-name IS a real <input type="text">, which
             vendor's own .validate-field mechanism (custom.js) DOES
             wire up — but only against a fixed letters-only regex, no
             length awareness. Keeping the class would mean vendor's
             keyup handler and this field's own custom input handler
             both fight over the same check/✕ icons. Validity here is
             driven entirely by nameInRange() below instead. --}}
        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="briefcase"></ion-icon>
            <input type="text" class="form-control" id="campaign-name" placeholder="Campaign Name">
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
            <textarea class="form-control" id="campaign-description" rows="3" placeholder="Campaign description"></textarea>
            <label for="campaign-description" class="color-highlight">Campaign Description</label>
            <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
            <em>(required)</em>
        </div>
        <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
            <span>Minimum {{ config('app.description_min_length') }} characters</span>
            <span id="campaign-description-counter">0 / 200</span>
        </div>

        <h5>Cover Image <em id="campaign-cover-required-tag" class="font-11 opacity-60">(required)</em></h5>
        <p class="font-11 color-theme opacity-60 mb-2">
            This is the photo influencers see first — upload one from your device and frame it to fit.
        </p>

        <div id="campaign-cover-preview-wrapper" class="rounded-sm overflow-hidden mb-3" style="aspect-ratio:16/9; display:none;">
            <img id="campaign-cover-preview" class="w-100 h-100" style="object-fit:cover; display:block;">
        </div>

        {{-- Real, fully clickable <input type="file"> — its own native
             text is hidden (see .cover-upload-input in app-theme.css) and
             a styled label is overlaid on top with pointer-events:none so
             clicks pass through to the input beneath. Deliberately NOT
             vendor's own .upload-file class (theme-source/component-
             file-upload.html) — custom.js auto-wires a global change
             listener to the first .upload-file element on the page,
             hardcoded to that demo's own DOM (#image-data, etc.), which
             doesn't exist here and would misfire alongside our own
             listener below. --}}
        <div class="cover-upload-wrapper mb-4">
            <input type="file" accept="image/*" id="campaign-cover-file-input" class="cover-upload-input btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">
            <p class="cover-upload-label color-white mb-0">
                <ion-icon name="cloud-upload" style="width:18px; height:18px;" class="me-2"></ion-icon>
                <span id="campaign-cover-upload-label-text">Upload Cover Image</span>
            </p>
        </div>

        <input type="hidden" id="campaign-feature-image" value="">

        {{-- Crop sheet — opens automatically once a photo is selected
             above. See the Crop Cover Image sheet further down and its
             script block for the drag/zoom/upload logic. --}}

        <div class="form-check icon-check mb-3">
            <input class="form-check-input" type="checkbox" id="campaign-featured">
            <label class="form-check-label" for="campaign-featured">Feature this campaign</label>
            <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            {{-- Step 1 has nowhere to go "back" to (it's the first step),
                 so this takes Back's usual position/style but closes the
                 whole wizard instead of navigating — same close-menu
                 mechanism as the X icon above, matching every other exit
                 point in this sheet rather than inventing a new one. --}}
            <a href="#" class="close-menu btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Cancel</a>
            <a href="#" data-menu="menu-wizard-step-2" id="step1-next" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 2: Content Niches — the campaign's shared theme, stays
     campaign-level (unlike reach/platform requirements, which moved to
     Offer). --}}
<div id="menu-wizard-step-2" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $currentStep = 2; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $currentStep }} / {{ $totalWizardSteps }}</span>
        <h1 class="pb-3">Content Niches</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalWizardSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $currentStep) data-menu="menu-wizard-step-{{ $i }}" @endif
                   @if($i === $currentStep) id="wizard-circle-current-{{ $currentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $currentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <p class="pt-4">What's this campaign broadly about? Each offer you add afterward will have its own collaboration type, payment, and reach/platform requirements.</p>

        @php
            $wizardNicheIcons = [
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
                    <input class="form-check-input wizard-niche-check" type="checkbox" value="{{ $niche->id }}" id="wizard-niche-{{ $niche->id }}">
                    <label class="form-check-label shadow-xl rounded-xl" for="wizard-niche-{{ $niche->id }}">{{ $niche->name }}</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="{{ $wizardNicheIcons[$niche->slug] ?? 'star' }}" class="interest-check-default"></ion-icon>
                </div>
            @endforeach
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-wizard-step-1" id="step2-back" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <a href="#" data-menu="menu-wizard-step-3" id="wizard-to-review" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 3: Capacity & Review --}}
<div id="menu-wizard-step-3" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $currentStep = 3; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $currentStep }} / {{ $totalWizardSteps }}</span>
        <h1 class="pb-3">Capacity &amp; Review</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalWizardSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $currentStep) data-menu="menu-wizard-step-{{ $i }}" @endif
                   @if($i === $currentStep) id="wizard-circle-current-{{ $currentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $currentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <div class="pt-4"></div>

        <h5>Slot Availability</h5>
        <div class="form-check icon-check mb-2">
            <input class="form-check-input capacity-mode-radio" type="radio" name="capacity_mode" value="campaign" id="capacity-campaign" checked>
            <label class="form-check-label" for="capacity-campaign">One shared pool for the whole campaign</label>
            <ion-icon name="ellipse-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkmark-circle" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>
        <div class="form-check icon-check mb-3">
            <input class="form-check-input capacity-mode-radio" type="radio" name="capacity_mode" value="offer" id="capacity-offer">
            <label class="form-check-label" for="capacity-offer">Independent slots per offer</label>
            <ion-icon name="ellipse-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkmark-circle" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        <div id="campaign-slots-wrapper" class="mb-4">
            <h5>Total Slots</h5>
            <div class="stepper rounded-s">
                <a href="#" class="stepper-sub"><ion-icon name="remove"></ion-icon></a>
                <input type="number" min="1" max="999" value="1" id="campaign-total-slots">
                <a href="#" class="stepper-add"><ion-icon name="add"></ion-icon></a>
            </div>
        </div>

        <div id="offer-slots-note" class="mb-4" style="display:none;">
            <p class="font-11 color-theme opacity-60">
                Each offer's slot count will be set when you add it, from the campaign's Offers page.
            </p>
        </div>

        <div class="divider"></div>

        <h5>Review</h5>
        <div id="wizard-review-summary" class="font-13 color-theme opacity-70 mb-4"></div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-wizard-step-2" id="step3-back" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <button type="button" id="wizard-publish-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Publish Campaign</button>
        </div>

    </div>
</div>

{{-- Crop Cover Image — opens automatically once a photo is picked in
     step 1 (see the "Cover image: upload + crop" script block below).
     Same wizard-menu-step GPU-layer blur-fix treatment as the numbered
     steps — it's the same .menu + backdrop-filter + transform combo, so
     the same Safari compositing risk applies here too. Not part of the
     numbered step progression itself, so no Step X / N kicker or
     numbered-circle row. --}}
<div id="menu-cover-crop" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        {{-- Not vendor's plain close-menu class — that just deactivates
             THIS sheet, and opening the crop sheet already stripped
             .menu-active from step 1 underneath it (openMenu() clears
             every active menu before activating its target), so a bare
             close-menu here closed the whole wizard instead of
             revealing step 1 again. Wired below to openMenu('menu-
             wizard-step-1') instead, same underlying fix as the upload
             success path. (The upload failure/error path deliberately
             does NOT do this — it leaves the crop sheet open so the
             brand can just retry Crop, rather than losing their
             position/crop and having to reopen the file picker.) --}}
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

<script>
document.addEventListener('DOMContentLoaded', function () {

    // This page-specific script's own DOMContentLoaded registration can
    // still be re-invoked by app-turbo.js's redispatch mechanism after a
    // Turbo navigation to a DIFFERENT page (the {once:true} self-removal
    // patch is call-stack-based and can misfire in edge cases — see
    // CLAUDE.md's Turbo Drive gotchas) — bail out entirely rather than
    // assume any of this component's ~30 element lookups below exist.
    // This wizard's own root step-1 menu is present in the DOM if and
    // only if this component actually rendered on the current page, so
    // it alone is a reliable proxy for every other element this script
    // touches (no need to null-guard each of the ~30 individually).
    if (!document.getElementById('menu-wizard-step-1')) {
        return;
    }

    // ---- Cover image: upload + crop ----
    // Selecting a photo opens #menu-cover-crop, a 16:9 frame the brand
    // drags/zooms the photo within. The Crop button (see .btn-disabled
    // reuse below) only enables once the image fully covers the frame —
    // computed live on every drag/zoom rather than clamping the
    // interaction itself, matching how this feature was actually
    // specified. Cropping uploads immediately (before the campaign
    // itself exists yet); the resulting path just rides along in the
    // Publish payload afterward via the hidden #campaign-feature-image
    // field, same as every other step-1 value.
    const coverFileInput = document.getElementById('campaign-cover-file-input');
    const coverUploadLabelText = document.getElementById('campaign-cover-upload-label-text');
    const coverPreviewWrapper = document.getElementById('campaign-cover-preview-wrapper');
    const coverPreviewImage = document.getElementById('campaign-cover-preview');
    const featureImageField = document.getElementById('campaign-feature-image');
    const coverRequiredTag = document.getElementById('campaign-cover-required-tag');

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
    // Tracked independently of #menu-cover-crop's own .menu-active class
    // — see the .menu-hider listener below for why: vendor's own click
    // handler on the shared backdrop clears .menu-active from every open
    // menu (custom.js binds '.close-menu, .menu-hider' to the identical
    // handler), and it's registered before this script runs, so by the
    // time any listener attached here could check the DOM it's already
    // too late. A flag this script alone sets/clears doesn't have that
    // ordering problem.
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

    document.getElementById('crop-close-btn').addEventListener('click', function (event) {
        event.preventDefault();
        cropSheetOpen = false;
        openMenu('menu-wizard-step-1');
    });

    // Tapping the backdrop is the other way to dismiss a sheet, and hits
    // the exact same underlying issue as the close (X) button above —
    // vendor's own handler (custom.js) binds '.close-menu, .menu-hider'
    // to the identical "clear every active menu" logic, so dismissing
    // the crop sheet this way also closed the whole wizard rather than
    // revealing step 1. Deferred via setTimeout so this runs after
    // vendor's own bubble-phase handler has already cleared
    // .menu-active from everything — reopening step 1 here is what
    // actually needs to be the last word, not a race against whichever
    // handler happens to run first.
    //
    // Delegated on document rather than looking up .menu-hider directly
    // and attaching to it — that element is created by vendor's own
    // custom.js at ITS OWN DOMContentLoaded time (only if it isn't
    // already in the markup), which isn't guaranteed to have already run
    // by the time this script's DOMContentLoaded callback executes (both
    // are separate listeners on the same event — ordering between them
    // depends on <script> tag order, not something worth relying on).
    // A direct `document.querySelector('.menu-hider').addEventListener`
    // throws outright if that lookup is null, which — since this sits
    // near the top of the callback — silently aborted everything
    // registered after it: cover image upload, field validation, the
    // character counter, Next-button gating, all of it. document itself
    // always exists, and by the time anyone actually clicks anything the
    // hider certainly exists too, so checking the click target's class
    // here instead sidesteps the ordering question entirely.
    document.addEventListener('click', function (event) {
        if (event.target.classList && event.target.classList.contains('menu-hider') && cropSheetOpen) {
            cropSheetOpen = false;
            setTimeout(function () { openMenu('menu-wizard-step-1'); }, 0);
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

    // A half-pixel tolerance absorbs floating point rounding so a
    // perfectly-filled frame doesn't read as invalid.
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

            // The minimum scale at which the image can't help but cover
            // the frame on both axes — the slider's floor, and this
            // step's own starting position (centered), so the sheet
            // always opens in an already-valid state.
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
            cropSheetOpen = true;
        };
    });

    cropZoomSlider.addEventListener('input', function () {
        const newScale = Number(cropZoomSlider.value);
        const frameWidth = cropFrame.clientWidth;
        const frameHeight = cropFrame.clientHeight;

        // Zoom around the frame's center rather than its top-left corner,
        // so the visibly-framed subject doesn't jump as scale changes.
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

    // Pointer events unify mouse + single-finger touch drag. This is a
    // single active pointer at a time (no pinch-to-zoom gesture here —
    // zoom is the slider above), so it doesn't interact with the
    // app-wide multi-touch pinch-zoom blocker in app-theme.js, which only
    // blocks gesturestart/gesturechange/gestureend and multi-touch
    // touchmove.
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

        // The frame's own visible rectangle, converted into the ORIGINAL
        // image's pixel coordinates: however far the image has been
        // panned/scaled puts its own (0,0) at (cropOffsetX, cropOffsetY)
        // in frame space, so the frame's (0,0) sits at
        // (-cropOffsetX, -cropOffsetY) in image space, scaled back up by
        // 1/cropScale.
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
                    // Captured before overwriting the field below — only
                    // the FIRST upload should auto-advance. Reported live:
                    // using "Change Cover Image" to swap an already-set
                    // photo (e.g. revisiting step 1 later) was also
                    // jumping to step 2, which makes sense for a first
                    // upload but not for someone who just wanted to
                    // update the photo in place.
                    const isFirstUpload = !featureImageField.value;
                    cropSheetOpen = false;

                    featureImageField.value = result.body.path;
                    coverPreviewImage.src = result.body.url + '?v=' + Date.now();
                    coverPreviewWrapper.style.display = '';
                    coverUploadLabelText.textContent = 'Change Cover Image';
                    coverRequiredTag.classList.add('disabled');

                    // The cover image is a required step-1 field (see
                    // step1Filled()/validateStep1()) — refresh the Next
                    // button's greyed-out state now that it's set, same
                    // as every other required field's own input listener
                    // does. This is also the fallback the auto-advance
                    // below exists alongside: if name/description aren't
                    // filled in yet too, step1Filled() is still false and
                    // this is what lets the brand move on manually once
                    // they finish those, rather than the button staying
                    // stuck disabled.
                    refreshStep1Gate();

                    if (isFirstUpload && step1Filled()) {
                        // Skip straight to step 2 rather than landing back
                        // on step 1 — the common case is filling name/
                        // description first, so by the time the cover
                        // photo finishes cropping, step 1 is already
                        // complete. Silent step1Filled() rather than
                        // validateStep1() deliberately — this fires
                        // automatically, not from a Next click, so it
                        // shouldn't toast about fields the brand hasn't
                        // gotten to yet. No success toast here either —
                        // the step transition itself is the confirmation;
                        // stacking a toast on top of it read as redundant.
                        openMenu('menu-wizard-step-2');
                    } else {
                        // Return to step 1, not just close the crop sheet
                        // — opening the crop sheet already stripped
                        // .menu-active from step 1 (openMenu() clears
                        // every active menu before activating its
                        // target), so leaving it at that would strand the
                        // brand with no step visible at all. No auto
                        // transition happens in this branch, so the toast
                        // stays — it's the only confirmation the brand
                        // gets that the upload actually succeeded.
                        openMenu('menu-wizard-step-1');
                        AppToast.success('Cover image uploaded.');
                    }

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

    // ---- Field reader ----
    function fieldValue(id) {
        const el = document.getElementById(id);
        return el ? el.value : '';
    }

    // ---- Campaign name: custom length-range validation ----
    // See the comment on this field's wrapper div above for why it
    // deliberately doesn't carry the `validate-field` class: vendor's own
    // regex-based validation (letters-only, no length awareness) would
    // otherwise fight this custom min/max check over the same icons.
    const nameField = document.getElementById('campaign-name');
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

    // Also drives the "(required)" tag itself, not just the check/✕
    // icons — previously that was vendor's own separate generic
    // "field has any value" keyup handler, which happened to agree with
    // this custom logic in most cases but was never actually the SAME
    // mechanism, so there was no real guarantee the two stayed in sync
    // (reported live as the tag not disappearing at the same moment a
    // check/✕ appeared). One function, one event, for all three now.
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
    updateNameIcons();

    // ---- Campaign description: custom length-range validation ----
    // Vendor's .validate-field mechanism (custom.js) only wires up
    // `.validate-field input` — its textarea counterpart targets a
    // differently-named `.validator-field` class (an apparent vendor typo)
    // that nothing in the app uses, so it never actually fires for any
    // textarea. There's also no vendor regex case for an arbitrary
    // min/max character range regardless. So this field's check/✕ icons
    // are driven entirely by this custom listener rather than the
    // vendor mechanism the `validate-field` class normally hooks into
    // (that class is still on the wrapper for markup consistency with
    // the other validated fields — it's just inert for a textarea).
    // The "(required)" <em> is also driven from here now (see the
    // comment on updateNameIcons() above for why) rather than vendor's
    // separate generic `.input-style textarea` handler.
    const descriptionField = document.getElementById('campaign-description');
    const descriptionValidIcon = descriptionField.parentElement.querySelector('.valid');
    const descriptionInvalidIcon = descriptionField.parentElement.querySelector('.invalid');
    const descriptionRequiredTag = descriptionField.parentElement.querySelector('em');
    const descriptionCounter = document.getElementById('campaign-description-counter');
    const DESCRIPTION_MIN = {{ config('app.description_min_length') }};
    const DESCRIPTION_MAX = {{ config('app.description_max_length') }};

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
    updateDescriptionIcons();

    // ---- Per-step required-field checks (pure booleans, no side effects) ----
    // Shared by the live Next-button gating below and by the click-time
    // validateStepN() fallbacks, so the two can never drift apart.
    function step1Filled() {
        return nameInRange() && descriptionInRange() && !!featureImageField.value;
    }

    function step2Filled() {
        return document.querySelectorAll('.wizard-niche-check:checked').length > 0;
    }

    // ---- Per-step required-field validation (click-time fallback + toast) ----
    function validateStep1() {
        if (!fieldValue('campaign-name').trim()) {
            AppToast.warning('Please give your campaign a name.');
            return false;
        }

        if (nameLength() < NAME_MIN) {
            AppToast.warning('Campaign name must be at least ' + NAME_MIN + ' characters.');
            return false;
        }

        if (nameLength() > NAME_MAX) {
            AppToast.warning('Campaign name must be at most ' + NAME_MAX + ' characters.');
            return false;
        }

        if (descriptionLength() < DESCRIPTION_MIN) {
            AppToast.warning('Campaign description must be at least ' + DESCRIPTION_MIN + ' characters.');
            return false;
        }

        if (descriptionLength() > DESCRIPTION_MAX) {
            AppToast.warning('Campaign description must be at most ' + DESCRIPTION_MAX + ' characters.');
            return false;
        }

        if (!featureImageField.value) {
            AppToast.warning('Please upload a cover image.');
            return false;
        }

        return true;
    }

    function validateStep2() {
        if (document.querySelectorAll('.wizard-niche-check:checked').length === 0) {
            AppToast.warning('Please select at least one content niche.');
            return false;
        }

        return true;
    }

    // ---- Live Next-button gating ----
    // Greys out and disables each step's Next button (.btn-disabled, see
    // app-theme.css) until that step's own required fields are filled,
    // updated as the user types/selects rather than only surfacing a
    // toast after the fact.
    function setTriggerEnabled(triggerId, enabled) {
        const trigger = document.getElementById(triggerId);
        if (!trigger) { return; }
        trigger.classList.toggle('btn-disabled', !enabled);
    }

    // The current step's own circle (id="wizard-circle-current-N", set
    // only on the circle at that step's own position within its own
    // view — see the step-circle loop above) starts grey/unclickable in the
    // markup and only picks up the same gradient-highlight "complete"
    // colour real completed steps use once this step's own fields are
    // actually valid — not just because you've arrived on it. Circles
    // for genuinely past steps stay statically coloured/clickable
    // (server-rendered, $i < $currentStep) since you can't have left one
    // without it already validating.
    function setCurrentCircleComplete(circleId, complete) {
        const circle = document.getElementById(circleId);
        if (!circle) { return; }
        circle.classList.toggle('color-white', complete);
        circle.classList.toggle('gradient-highlight', complete);
        circle.classList.toggle('color-black', !complete);
        circle.classList.toggle('bg-gray-light', !complete);
    }

    function refreshStep1Gate() {
        const filled = step1Filled();
        setTriggerEnabled('step1-next', filled);
        setCurrentCircleComplete('wizard-circle-current-1', filled);
    }

    function refreshStep2Gate() {
        const filled = step2Filled();
        setTriggerEnabled('wizard-to-review', filled);
        setCurrentCircleComplete('wizard-circle-current-2', filled);
    }

    // The circle itself doesn't carry data-menu in markup (vendor's own
    // [data-menu] click handler only ever wires up elements that HAD the
    // attribute at page load — adding it dynamically later wouldn't get
    // picked up), so this is a normal listener checking validity at
    // click time instead, same idea as the Next-button triggers below.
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

    wireCurrentCircle('wizard-circle-current-1', 'menu-wizard-step-1', step1Filled);
    wireCurrentCircle('wizard-circle-current-2', 'menu-wizard-step-2', step2Filled);

    nameField.addEventListener('input', refreshStep1Gate);
    descriptionField.addEventListener('input', refreshStep1Gate);

    document.querySelectorAll('.wizard-niche-check').forEach(function (c) {
        c.addEventListener('change', refreshStep2Gate);
    });

    refreshStep1Gate();
    refreshStep2Gate();

    // Re-check every gate on ANY navigation into a wizard step — not just
    // when a tracked field's own input/change fires. The Next-button
    // triggers above only refresh the step you're actively typing in;
    // landing on a step some other way (Back, the step-circle links,
    // the cover-image upload's auto-advance) never re-ran them, so a
    // stale .btn-disabled state from before you left could persist.
    // Cheap enough to just re-run both gates unconditionally rather than
    // work out which one specifically needs it for a given trigger.
    document.querySelectorAll('[data-menu^="menu-wizard-step-"]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            refreshStep1Gate();
            refreshStep2Gate();
        });
    });

    // ---- Per-step required-field validation, wired to each Next trigger ----
    // Runs in the capture phase so it completes before vendor's own
    // bubble-phase [data-menu] handler (custom.js) opens the next step —
    // blocking navigation outright when a step isn't valid yet, rather
    // than just relying on the greyed-out button (belt and suspenders,
    // same reasoning as the .btn-disabled comment above). Bottom sheets
    // only move on the Y axis, so unlike the old full-screen cover
    // version of this wizard, there's no menu-box-left/right direction
    // to track here — every step just slides up/down the same way
    // regardless of Next vs Back.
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

    forwardTrigger('step1-next', validateStep1);
    forwardTrigger('wizard-to-review', validateStep2);

    // ---- Review summary, populated right before step 3 opens ----
    document.getElementById('wizard-to-review').addEventListener('click', function () {

        const nicheNames = Array.from(document.querySelectorAll('.wizard-niche-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.closest('.form-check').querySelector('label').textContent.trim(); });

        const summary = document.getElementById('wizard-review-summary');

        summary.innerHTML = `
            <p class="mb-1"><strong>${fieldValue('campaign-name') || '—'}</strong></p>
            <p class="mb-0">Niches: ${nicheNames.length ? nicheNames.join(', ') : '—'}</p>
        `;
    });

    // ---- Capacity mode shows/hides the shared-pool slots stepper ----
    const capacityRadios = Array.from(document.querySelectorAll('.capacity-mode-radio'));
    const campaignSlotsWrapper = document.getElementById('campaign-slots-wrapper');
    const offerSlotsNote = document.getElementById('offer-slots-note');

    function updateCapacityFields() {
        const checked = capacityRadios.find(function (r) { return r.checked; });
        const value = checked ? checked.value : 'campaign';
        campaignSlotsWrapper.style.display = value === 'campaign' ? '' : 'none';
        offerSlotsNote.style.display = value === 'offer' ? '' : 'none';
    }

    capacityRadios.forEach(function (r) { r.addEventListener('change', updateCapacityFields); });
    updateCapacityFields();

    // ---- Stepper ----
    // Vendor's own custom.js binds a competing +1/-1 click handler to
    // EVERY .stepper-add/.stepper-sub on the page on each Turbo
    // navigation's DOMContentLoaded redispatch, and can end up bound
    // more than once to the same buttons across certain Turbo
    // navigations (cached/restoration visits reusing DOM nodes rather
    // than fresh ones) — reported live as a click incrementing by more
    // than 1. Cloning the buttons here strips any listener already
    // bound to them (vendor's or a stale copy of our own) so this is
    // the ONLY click handler left; it fully owns the increment/
    // decrement itself rather than relying on vendor's own +1/-1 ever
    // firing.
    function setupStepper(inputId, min, max) {
        const input = document.getElementById(inputId);
        const stepper = input.closest('.stepper');

        function clamp(value) {
            if (isNaN(value)) { value = min; }
            return Math.max(min, Math.min(max, value));
        }

        stepper.querySelectorAll('.stepper-add, .stepper-sub').forEach(function (btn) {
            btn.replaceWith(btn.cloneNode(true));
        });

        stepper.querySelector('.stepper-add').addEventListener('click', function (e) {
            e.preventDefault();
            input.value = clamp(parseInt(input.value, 10) + 1);
        });

        stepper.querySelector('.stepper-sub').addEventListener('click', function (e) {
            e.preventDefault();
            input.value = clamp(parseInt(input.value, 10) - 1);
        });

        input.addEventListener('change', function () {
            input.value = clamp(parseInt(input.value, 10));
        });
    }

    setupStepper('campaign-total-slots', 1, 999);

    // ---- Publish ----
    const publishButton = document.getElementById('wizard-publish-btn');

    publishButton.addEventListener('click', function () {

        const nicheIds = Array.from(document.querySelectorAll('.wizard-niche-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return parseInt(c.value, 10); });

        if (!validateStep1() || !validateStep2()) {
            return;
        }

        const capacity = capacityRadios.find(function (r) { return r.checked; });

        const payload = {
            name: fieldValue('campaign-name'),
            description: fieldValue('campaign-description') || null,
            feature_image: fieldValue('campaign-feature-image') || null,
            is_featured: document.getElementById('campaign-featured').checked,
            capacity_mode: capacity ? capacity.value : 'campaign',
            total_slots: fieldValue('campaign-total-slots') ? parseInt(fieldValue('campaign-total-slots'), 10) : null,
            niches: nicheIds,
        };

        publishButton.disabled = true;

        fetch('{{ route('brand.campaigns.store') }}', {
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
                    Turbo.visit(result.body.redirect || '{{ route('brand.campaigns.index') }}');
                    return;
                }

                const errors = result.body.errors;

                const message = errors
                    ? Object.values(errors)[0][0]
                    : (result.body.message || 'Something went wrong.');

                AppToast.error(message);

                publishButton.disabled = false;
            })
            .catch(function () {
                AppToast.error('Something went wrong. Please try again.');
                publishButton.disabled = false;
            });
    });

});
</script>
