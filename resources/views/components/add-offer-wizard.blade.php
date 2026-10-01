@php
    $totalAddOfferSteps = 3;
@endphp

{{-- ============================================================
     Add-offer wizard — expanded from a single bottom sheet into a
     3-step wizard in the Twenty-second-round rearchitecture (see
     CLAUDE.md): collaboration type, brand brief, payment, reach/
     platform eligibility, and a REQUIRED cover image all moved DOWN
     from Campaign to Offer, since different offers within one campaign
     can genuinely differ (e.g. a restaurant's "three-course dinner +
     IG Story" offer vs. its "wine tasting + TikTok Reel" offer).
     Structurally a clone of components/campaign-wizard.blade.php's own
     step shape (plain menu-box-bottom drawer, wizard-menu-step GPU-layer
     blur fix — see CLAUDE.md's "Action sheets redesigned as action
     modals / drawer-corner fix" entry for why menu-box-detached was
     dropped) — every id is prefixed `add-offer-` (fields)
     or `menu-add-offer-step-N` (sheets) since this component and
     campaign-wizard both ultimately get included on brand pages and
     must never collide on a bare id.
     ============================================================ --}}

{{-- Step 1: Offer Basics --}}
<div id="menu-add-offer-step-1" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $addOfferCurrentStep = 1; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $addOfferCurrentStep }} / {{ $totalAddOfferSteps }}</span>
        <h1 class="pb-1">Add an Offer</h1>
        <p class="font-11 color-theme opacity-60 mb-3">to {{ $campaign->name }}</p>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalAddOfferSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $addOfferCurrentStep) data-menu="menu-add-offer-step-{{ $i }}" @endif
                   @if($i === $addOfferCurrentStep) id="add-offer-circle-current-{{ $addOfferCurrentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalAddOfferSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $addOfferCurrentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <div class="pt-4"></div>

        <h5>Collaboration Type</h5>
        <div class="mb-2">
            <div class="form-check interest-check">
                <input class="form-check-input add-offer-collaboration-type-radio" type="radio" name="add_offer_collaboration_type" value="advertisement" id="add-offer-collab-advertisement" checked>
                <label class="form-check-label shadow-xl rounded-xl" for="add-offer-collab-advertisement">Advertisement</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="megaphone" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input add-offer-collaboration-type-radio" type="radio" name="add_offer_collaboration_type" value="review" id="add-offer-collab-review">
                <label class="form-check-label shadow-xl rounded-xl" for="add-offer-collab-review">Review</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="star" class="interest-check-default"></ion-icon>
            </div>
        </div>
        <p class="font-11 color-theme opacity-60 mb-3" id="add-offer-collab-type-description">
            Brand-scripted and needs your approval before posting.
        </p>

        <div class="input-style has-borders mb-1">
            <input type="text" class="form-control" id="add-offer-name" placeholder="Offer Name" maxlength="255">
            <label for="add-offer-name" class="color-highlight">Offer Name</label>
        </div>
        <p class="font-11 color-theme opacity-60 mb-4">(optional — defaults to the campaign name)</p>

        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="chatbubbles"></ion-icon>
            <textarea class="form-control" id="add-offer-brief" rows="3" placeholder="Script or suggested talking points"></textarea>
            <label for="add-offer-brief" id="add-offer-brief-label" class="color-highlight">Script</label>
            <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
            <em>(required)</em>
        </div>
        <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
            <span>Minimum {{ config('app.description_min_length') }} characters</span>
            <span id="add-offer-brief-counter">0 / 500</span>
        </div>

        @php
            // Only offer the campaign's own cover as a default when it's
            // actually one of OUR uploaded images (storage/campaigns/
            // {uuid}.webp — the same path shape uploadCoverImage()
            // always produces, shared by campaign AND offer covers). A
            // campaign predating that pipeline could in theory still
            // carry an old "legacy stock" filename that doesn't match —
            // falls back to requiring a fresh upload exactly like before
            // in that rare case, rather than pre-filling a value the
            // offer's own regex-based validation would reject.
            $campaignCoverUsable = $campaign->feature_image
                && preg_match('/^storage\/campaigns\/[0-9a-f-]{36}\.webp$/', $campaign->feature_image);
        @endphp

        <h5>Cover Image <em id="add-offer-cover-required-tag" class="font-11 opacity-60 {{ $campaignCoverUsable ? 'disabled' : '' }}">(required)</em></h5>
        <p class="font-11 color-theme opacity-60 mb-2">
            Offers can look different from each other — defaults to the campaign's own cover, upload a new one to use something specific to THIS offer instead.
        </p>

        <div id="add-offer-cover-preview-wrapper" class="rounded-sm overflow-hidden mb-3" style="aspect-ratio:16/9; {{ $campaignCoverUsable ? '' : 'display:none;' }}">
            <img id="add-offer-cover-preview" class="w-100 h-100" style="object-fit:cover; display:block;" @if($campaignCoverUsable) src="{{ $campaign->featureImageUrl() }}" @endif>
        </div>

        <div class="cover-upload-wrapper mb-4">
            <input type="file" accept="image/*" id="add-offer-cover-file-input" class="cover-upload-input btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">
            <p class="cover-upload-label color-white mb-0">
                <ion-icon name="cloud-upload" style="width:18px; height:18px;" class="me-2"></ion-icon>
                <span id="add-offer-cover-upload-label-text">{{ $campaignCoverUsable ? 'Change Cover Image' : 'Upload Cover Image' }}</span>
            </p>
        </div>

        <input type="hidden" id="add-offer-feature-image" value="{{ $campaignCoverUsable ? $campaign->feature_image : '' }}">

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" class="close-menu btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Cancel</a>
            <a href="#" data-menu="menu-add-offer-step-2" id="add-offer-step1-next" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 2: Payment & Reach --}}
<div id="menu-add-offer-step-2" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $addOfferCurrentStep = 2; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $addOfferCurrentStep }} / {{ $totalAddOfferSteps }}</span>
        <h1 class="pb-3">Payment &amp; Reach</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalAddOfferSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $addOfferCurrentStep) data-menu="menu-add-offer-step-{{ $i }}" @endif
                   @if($i === $addOfferCurrentStep) id="add-offer-circle-current-{{ $addOfferCurrentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalAddOfferSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $addOfferCurrentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <p class="pt-4">Influencers outside these criteria will still see this offer, greyed out, unless you allow them to apply anyway.</p>

        <h5>Payment Type</h5>
        <div class="mb-3">
            <div class="form-check interest-check">
                <input class="form-check-input add-offer-payment-type-radio" type="radio" name="add_offer_payment_type" value="cash" id="add-offer-payment-cash" checked>
                <label class="form-check-label shadow-xl rounded-xl" for="add-offer-payment-cash">Cash</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="wallet" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input add-offer-payment-type-radio" type="radio" name="add_offer_payment_type" value="comped" id="add-offer-payment-comped">
                <label class="form-check-label shadow-xl rounded-xl" for="add-offer-payment-comped">Experience</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="gift" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input add-offer-payment-type-radio" type="radio" name="add_offer_payment_type" value="both" id="add-offer-payment-both">
                <label class="form-check-label shadow-xl rounded-xl" for="add-offer-payment-both">Both</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="layers" class="interest-check-default"></ion-icon>
            </div>
        </div>

        <div id="add-offer-cash-amount-wrapper">
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="logo-euro"></ion-icon>
                <input type="number" inputmode="numeric" min="0" step="1" class="form-control" id="add-offer-cash-amount" placeholder="Cash Amount">
                <label for="add-offer-cash-amount" class="color-highlight">Cash Amount</label>
            </div>

            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="document-text"></ion-icon>
                <textarea class="form-control" id="add-offer-cash-description" rows="3" placeholder="Cash Payment Details"></textarea>
                <label for="add-offer-cash-description" id="add-offer-cash-description-label" class="color-highlight">Cash Payment Details</label>
                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
                <em>(required)</em>
            </div>
            <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
                <span>Minimum {{ config('app.description_min_length') }} characters</span>
                <span id="add-offer-cash-description-counter">0 / 200</span>
            </div>
        </div>

        <div id="add-offer-comped-description-wrapper" style="display:none;">
            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="gift"></ion-icon>
                <textarea class="form-control" id="add-offer-comped-description" rows="3" placeholder="Comped Experience"></textarea>
                <label for="add-offer-comped-description" class="color-highlight">Comped Experience</label>
                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
                <em>(required)</em>
            </div>
            <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
                <span>Minimum {{ config('app.description_min_length') }} characters</span>
                <span id="add-offer-comped-description-counter">0 / 200</span>
            </div>
        </div>

        <h5>Minimum Reach</h5>
        <div class="text-center mb-2">
            <span class="font-700 font-18" id="add-offer-min-followers-display">{{ number_format(config('app.min_followers_threshold')) }}</span>
            <span class="opacity-60">followers</span>
        </div>
        <input type="range" class="form-range mb-4" id="add-offer-min-followers-slider" min="{{ config('app.min_followers_threshold') }}" max="1000000" step="1000" value="{{ config('app.min_followers_threshold') }}">

        @php
            $addOfferPlatformIcons = [
                'instagram' => 'logo-instagram',
                'tiktok' => 'logo-tiktok',
                'facebook' => 'logo-facebook',
                'x' => 'logo-x',
                'youtube' => 'logo-youtube',
            ];
            $addOfferPlatformNames = [
                'instagram' => 'Instagram',
                'tiktok' => 'TikTok',
                'facebook' => 'Facebook',
                'x' => 'X',
                'youtube' => 'YouTube',
            ];
        @endphp

        <h5>Platforms Required</h5>
        <div class="mb-0">
            @foreach($addOfferPlatformIcons as $platform => $icon)
                <div class="form-check interest-check">
                    <input class="form-check-input add-offer-platform-check" type="checkbox" value="{{ $platform }}" id="add-offer-platform-{{ $platform }}">
                    <label class="form-check-label shadow-xl rounded-xl" for="add-offer-platform-{{ $platform }}">{{ $addOfferPlatformNames[$platform] }}</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="{{ $icon }}" class="interest-check-default"></ion-icon>
                </div>
            @endforeach
        </div>

        <div class="form-check icon-check mb-3 mt-3">
            <input class="form-check-input" type="checkbox" id="add-offer-allow-ineligible">
            <label class="form-check-label" for="add-offer-allow-ineligible">Allow ineligible influencers to apply anyway</label>
            <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        {{-- Only shown once there's an actual choice to make — a brand
             with a single location has nothing to pick between, so this
             offer just silently resolves to location_mode "all" (see the
             submit payload below) without ever showing this section. --}}
        @if(($locations ?? collect())->count() > 1)
            <h5>Locations</h5>
            <p class="font-11 color-theme opacity-60 mb-2">
                Where can influencers book this offer?
            </p>
            <div class="mb-0">
                <div class="form-check interest-check">
                    <input class="form-check-input add-offer-location-check" type="checkbox" value="all" id="add-offer-location-all" checked>
                    <label class="form-check-label shadow-xl rounded-xl" for="add-offer-location-all">All Locations</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="planet" class="interest-check-default"></ion-icon>
                </div>
                @foreach($locations as $location)
                    <div class="form-check interest-check">
                        <input class="form-check-input add-offer-location-check" type="checkbox" value="{{ $location->id }}" id="add-offer-location-{{ $location->id }}">
                        <label class="form-check-label shadow-xl rounded-xl" for="add-offer-location-{{ $location->id }}">{{ $location->displayLabel() }}</label>
                        <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                        <ion-icon name="location" class="interest-check-default"></ion-icon>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-add-offer-step-1" id="add-offer-step2-back" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <a href="#" data-menu="menu-add-offer-step-3" id="add-offer-step2-next" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 3: Timing & Capacity --}}
<div id="menu-add-offer-step-3" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $addOfferCurrentStep = 3; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $addOfferCurrentStep }} / {{ $totalAddOfferSteps }}</span>
        <h1 class="pb-3">Timing &amp; Capacity</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalAddOfferSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $addOfferCurrentStep) data-menu="menu-add-offer-step-{{ $i }}" @endif
                   @if($i === $addOfferCurrentStep) id="add-offer-circle-current-{{ $addOfferCurrentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalAddOfferSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $addOfferCurrentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <div class="pt-4"></div>

        @include('components.offer-timing-fields', ['maxDates' => 5])

        @if($campaign->capacity_mode === 'offer')
            <h5>Slots For This Offer</h5>
            <div class="stepper rounded-s mb-4">
                <a href="#" class="stepper-sub"><ion-icon name="remove"></ion-icon></a>
                <input type="number" min="1" max="999" value="1" id="add-offer-slots">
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
            <input type="number" min="0" max="20" value="0" id="add-offer-guests-allowed">
            <a href="#" class="stepper-add"><ion-icon name="add"></ion-icon></a>
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-add-offer-step-2" id="add-offer-step3-back" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <button type="button" id="add-offer-submit-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Add Offer</button>
        </div>

    </div>
</div>

{{-- Crop Cover Image — same drag/zoom/upload-and-crop pattern as
     campaign-wizard.blade.php's own #menu-cover-crop, duplicated here
     (not shared/included) since the two wizards can't safely share a
     single crop sheet instance mid-flow — each wizard needs its own
     hidden feature_image field and its own "which step to return to"
     target. Uploads through the exact same stateless endpoint
     (CampaignController::uploadCoverImage() takes no Campaign/Offer
     parameter). --}}
<div id="menu-add-offer-cover-crop" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" id="add-offer-crop-close-btn" class="position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        <h1 class="pb-2">Frame Your Cover Image</h1>
        <p class="font-11 color-theme opacity-60 mb-3">
            Drag to reposition, use the slider to zoom. The photo must fill the frame before you can crop it.
        </p>

        <div id="add-offer-crop-frame" class="position-relative rounded-sm mb-3" style="aspect-ratio:16/9; background:#000; overflow:hidden; touch-action:none;">
            <img id="add-offer-crop-image" src="" draggable="false" style="position:absolute; top:0; left:0; max-width:none; cursor:grab;">
        </div>

        <input type="range" class="form-range mb-4" id="add-offer-crop-zoom-slider" min="0" max="1" step="0.001" value="0">

        <button type="button" id="add-offer-crop-confirm-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase mb-4">
            <span id="add-offer-crop-confirm-label">Crop</span>
            <ion-icon name="sync" id="add-offer-crop-spinner" class="spin-icon ms-2" style="width:18px; height:18px; display:none;"></ion-icon>
        </button>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Same guard as campaign-wizard.blade.php's own — see its comment for
    // why. This component's own root step-1 menu is a reliable proxy for
    // every other element this script touches.
    if (!document.getElementById('menu-add-offer-step-1')) {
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

    function fieldValue(id) {
        const el = document.getElementById(id);
        return el ? el.value : '';
    }

    // ---- Cover image: upload + crop — same mechanics as campaign-wizard's own,
    // see the comments there for the "why" behind each piece (crop-fills-frame
    // gating, backdrop-tap/close-button both needing to return to step 1
    // explicitly, the deferred-first-upload auto-advance, etc.) ----
    const coverFileInput = document.getElementById('add-offer-cover-file-input');
    const coverUploadLabelText = document.getElementById('add-offer-cover-upload-label-text');
    const coverPreviewWrapper = document.getElementById('add-offer-cover-preview-wrapper');
    const coverPreviewImage = document.getElementById('add-offer-cover-preview');
    const featureImageField = document.getElementById('add-offer-feature-image');
    const coverRequiredTag = document.getElementById('add-offer-cover-required-tag');

    const cropFrame = document.getElementById('add-offer-crop-frame');
    const cropImage = document.getElementById('add-offer-crop-image');
    const cropZoomSlider = document.getElementById('add-offer-crop-zoom-slider');
    const cropConfirmBtn = document.getElementById('add-offer-crop-confirm-btn');
    const cropConfirmLabel = document.getElementById('add-offer-crop-confirm-label');
    const cropSpinner = document.getElementById('add-offer-crop-spinner');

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

    document.getElementById('add-offer-crop-close-btn').addEventListener('click', function (event) {
        event.preventDefault();
        cropSheetOpen = false;
        openMenu('menu-add-offer-step-1');
    });

    document.addEventListener('click', function (event) {
        if (event.target.classList && event.target.classList.contains('menu-hider') && cropSheetOpen) {
            cropSheetOpen = false;
            setTimeout(function () { openMenu('menu-add-offer-step-1'); }, 0);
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
            openMenu('menu-add-offer-cover-crop');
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
                    const isFirstUpload = !featureImageField.value;
                    cropSheetOpen = false;

                    featureImageField.value = result.body.path;
                    coverPreviewImage.src = result.body.url + '?v=' + Date.now();
                    coverPreviewWrapper.style.display = '';
                    coverUploadLabelText.textContent = 'Change Cover Image';
                    coverRequiredTag.classList.add('disabled');

                    refreshAddOfferStep1Gate();

                    if (isFirstUpload && addOfferStep1Filled()) {
                        openMenu('menu-add-offer-step-2');
                    } else {
                        openMenu('menu-add-offer-step-1');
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

    // ---- Collaboration type toggles the brief field's label/description ----
    const collabRadios = Array.from(document.querySelectorAll('.add-offer-collaboration-type-radio'));
    const briefLabel = document.getElementById('add-offer-brief-label');
    const collabDescription = document.getElementById('add-offer-collab-type-description');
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
    const paymentRadios = Array.from(document.querySelectorAll('.add-offer-payment-type-radio'));
    const cashWrapper = document.getElementById('add-offer-cash-amount-wrapper');
    const compedWrapper = document.getElementById('add-offer-comped-description-wrapper');

    function updatePaymentFields() {
        const checked = paymentRadios.find(function (r) { return r.checked; });
        const value = checked ? checked.value : 'cash';
        cashWrapper.style.display = (value === 'cash' || value === 'both') ? '' : 'none';
        compedWrapper.style.display = (value === 'comped') ? '' : 'none';
        updateCashDescriptionLabel(value);
        refreshAddOfferStep2Gate();
    }

    function updateCashDescriptionLabel(paymentValue) {
        const isCombined = paymentValue === 'both';
        const text = isCombined ? 'Payment Details' : 'Cash Payment Details';
        cashDescField.placeholder = text;
        cashDescLabel.textContent = text;
    }

    const cashAmountField = document.getElementById('add-offer-cash-amount');
    cashAmountField.addEventListener('input', function () {
        const digitsOnly = cashAmountField.value.replace(/[^0-9]/g, '');
        if (digitsOnly !== cashAmountField.value) {
            cashAmountField.value = digitsOnly;
        }
    });

    paymentRadios.forEach(function (r) { r.addEventListener('change', updatePaymentFields); });

    // ---- Locations: "All Locations" is kept in sync with the specific
    // pills as a master/"select all" checkbox — checking it highlights
    // every specific pill too (not a snapshot of individual ids; the
    // submit payload below still sends location_mode "all" with no
    // location_ids whenever locationAllCheck.checked is true, so this is
    // purely a visual/UX sync, not a change to what gets saved), and
    // unchecking it clears every specific pill. Manually checking every
    // specific pill one by one auto-checks "All Locations" to match
    // (without un-checking them — they stay highlighted); unchecking any
    // one of them while "All Locations" was checked auto-unchecks it,
    // since it's no longer literally "all". Only present at all once the
    // brand has more than one location (see the conditional block above
    // the Locations pills); on a single-location brand this whole block
    // is a no-op (querySelectorAll finds nothing) and the submit payload
    // below just always sends "all".
    const locationAllCheck = document.getElementById('add-offer-location-all');
    const locationSpecificChecks = Array.from(document.querySelectorAll('.add-offer-location-check'))
        .filter(function (c) { return c !== locationAllCheck; });

    if (locationAllCheck) {
        locationAllCheck.addEventListener('change', function () {
            locationSpecificChecks.forEach(function (c) { c.checked = locationAllCheck.checked; });
        });

        locationSpecificChecks.forEach(function (c) {
            c.addEventListener('change', function () {
                locationAllCheck.checked = locationSpecificChecks.every(function (other) { return other.checked; });
            });
        });
    }

    // ---- Script: custom length-range validation ----
    const briefField = document.getElementById('add-offer-brief');
    const briefValidIcon = briefField.parentElement.querySelector('.valid');
    const briefInvalidIcon = briefField.parentElement.querySelector('.invalid');
    const briefRequiredTag = briefField.parentElement.querySelector('em');
    const briefCounter = document.getElementById('add-offer-brief-counter');
    const BRIEF_MIN = {{ config('app.description_min_length') }};
    const BRIEF_MAX = {{ config('app.description_max_length') }};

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

    // ---- Comped Experience: custom length-range validation ----
    const compedField = document.getElementById('add-offer-comped-description');
    const compedValidIcon = compedField.parentElement.querySelector('.valid');
    const compedInvalidIcon = compedField.parentElement.querySelector('.invalid');
    const compedRequiredTag = compedField.parentElement.querySelector('em');
    const compedCounter = document.getElementById('add-offer-comped-description-counter');
    const COMPED_MIN = {{ config('app.description_min_length') }};
    const COMPED_MAX = {{ config('app.description_max_length') }};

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

    // ---- Cash Payment Details: custom length-range validation ----
    const cashDescField = document.getElementById('add-offer-cash-description');
    const cashDescLabel = document.getElementById('add-offer-cash-description-label');
    const cashDescValidIcon = cashDescField.parentElement.querySelector('.valid');
    const cashDescInvalidIcon = cashDescField.parentElement.querySelector('.invalid');
    const cashDescRequiredTag = cashDescField.parentElement.querySelector('em');
    const cashDescCounter = document.getElementById('add-offer-cash-description-counter');
    const CASH_DESC_MIN = {{ config('app.description_min_length') }};
    const CASH_DESC_MAX = {{ config('app.description_max_length') }};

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

    // Deferred until here — see the identical TDZ note in campaign-wizard.blade.php.
    updatePaymentFields();

    // ---- Minimum followers slider ----
    const followersSlider = document.getElementById('add-offer-min-followers-slider');
    const followersDisplay = document.getElementById('add-offer-min-followers-display');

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

    // ---- Steppers ----
    // Vendor's own custom.js binds a competing +1/-1 click handler to
    // every stepper button on each Turbo navigation and can end up bound
    // more than once to the same buttons across certain Turbo navigations
    // — reported live as a click incrementing by more than 1. Cloning
    // the buttons here strips any listener already bound to them (vendor's
    // or a stale copy of our own) so ours is the only one left and fully
    // owns the increment/decrement itself.
    function setupStepper(inputId, min, max) {
        const input = document.getElementById(inputId);
        if (!input) { return; }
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

    setupStepper('add-offer-guests-allowed', 0, 20);
    setupStepper('add-offer-slots', 1, 999);

    // ---- Per-step required-field checks ----
    function addOfferStep1Filled() {
        return briefInRange() && !!featureImageField.value;
    }

    function addOfferStep2Filled() {
        const checked = paymentRadios.find(function (r) { return r.checked; });
        const value = checked ? checked.value : 'cash';
        const cashOk = (value !== 'cash' && value !== 'both') || (!!fieldValue('add-offer-cash-amount').trim() && cashDescInRange());
        const compedOk = (value !== 'comped') || compedInRange();
        const platformsOk = document.querySelectorAll('.add-offer-platform-check:checked').length > 0;
        return cashOk && compedOk && platformsOk;
    }

    // ---- Per-step required-field validation (click-time fallback + toast) ----
    function validateAddOfferStep1() {
        if (briefLength() < BRIEF_MIN) {
            AppToast.warning('Script must be at least ' + BRIEF_MIN + ' characters.');
            return false;
        }

        if (briefLength() > BRIEF_MAX) {
            AppToast.warning('Script must be at most ' + BRIEF_MAX + ' characters.');
            return false;
        }

        if (!featureImageField.value) {
            AppToast.warning('Please upload a cover image.');
            return false;
        }

        return true;
    }

    function validateAddOfferStep2() {
        const checked = paymentRadios.find(function (r) { return r.checked; });
        const value = checked ? checked.value : 'cash';

        if (value === 'cash' || value === 'both') {
            if (!fieldValue('add-offer-cash-amount').trim()) {
                AppToast.warning('Please enter a cash amount.');
                return false;
            }

            if (cashDescLength() < CASH_DESC_MIN) {
                AppToast.warning('Cash payment details must be at least ' + CASH_DESC_MIN + ' characters.');
                return false;
            }

            if (cashDescLength() > CASH_DESC_MAX) {
                AppToast.warning('Cash payment details must be at most ' + CASH_DESC_MAX + ' characters.');
                return false;
            }
        }

        if (value === 'comped') {
            if (compedLength() < COMPED_MIN) {
                AppToast.warning('Comped experience must be at least ' + COMPED_MIN + ' characters.');
                return false;
            }

            if (compedLength() > COMPED_MAX) {
                AppToast.warning('Comped experience must be at most ' + COMPED_MAX + ' characters.');
                return false;
            }
        }

        if (document.querySelectorAll('.add-offer-platform-check:checked').length === 0) {
            AppToast.warning('Please select at least one required platform.');
            return false;
        }

        if (locationAllCheck && !locationAllCheck.checked && document.querySelectorAll('.add-offer-location-check:checked').length === 0) {
            AppToast.warning('Please select at least one location, or All Locations.');
            return false;
        }

        return true;
    }

    // ---- Live Next-button gating ----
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

    function refreshAddOfferStep1Gate() {
        const filled = addOfferStep1Filled();
        setTriggerEnabled('add-offer-step1-next', filled);
        setCurrentCircleComplete('add-offer-circle-current-1', filled);
    }

    function refreshAddOfferStep2Gate() {
        const filled = addOfferStep2Filled();
        setTriggerEnabled('add-offer-step2-next', filled);
        setCurrentCircleComplete('add-offer-circle-current-2', filled);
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

    wireCurrentCircle('add-offer-circle-current-1', 'menu-add-offer-step-1', addOfferStep1Filled);
    wireCurrentCircle('add-offer-circle-current-2', 'menu-add-offer-step-2', addOfferStep2Filled);

    briefField.addEventListener('input', refreshAddOfferStep1Gate);
    cashAmountField.addEventListener('input', refreshAddOfferStep2Gate);
    cashDescField.addEventListener('input', refreshAddOfferStep2Gate);
    compedField.addEventListener('input', refreshAddOfferStep2Gate);

    document.querySelectorAll('.add-offer-platform-check').forEach(function (c) {
        c.addEventListener('change', refreshAddOfferStep2Gate);
    });

    refreshAddOfferStep1Gate();
    refreshAddOfferStep2Gate();

    document.querySelectorAll('[data-menu^="menu-add-offer-step-"]').forEach(function (trigger) {
        trigger.addEventListener('click', function () {
            refreshAddOfferStep1Gate();
            refreshAddOfferStep2Gate();
        });
    });

    function forwardTrigger(triggerId, validateFn) {
        const trigger = document.getElementById(triggerId);
        if (!trigger) { return; }

        trigger.addEventListener('click', function (event) {
            if (validateFn && !validateFn()) {
                event.preventDefault();
                event.stopImmediatePropagation();
            }
        }, true);
    }

    forwardTrigger('add-offer-step1-next', validateAddOfferStep1);
    forwardTrigger('add-offer-step2-next', validateAddOfferStep2);

    // ---- Submit ----
    const submitButton = document.getElementById('add-offer-submit-btn');

    submitButton.addEventListener('click', function () {

        if (!validateAddOfferStep1() || !validateAddOfferStep2()) {
            return;
        }

        if (!window.validateOfferTimingFields()) {
            return;
        }

        const timing = window.readOfferTimingPayload();
        const collabChecked = collabRadios.find(function (r) { return r.checked; });
        const paymentChecked = paymentRadios.find(function (r) { return r.checked; });
        const paymentValue = paymentChecked ? paymentChecked.value : 'cash';

        const platforms = Array.from(document.querySelectorAll('.add-offer-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.value; });

        // No picker at all (single-location brand) or "All Locations"
        // checked both mean the same thing server-side: location_mode
        // "all", no location_ids needed.
        const specificLocationIds = locationSpecificChecks
            .filter(function (c) { return c.checked; })
            .map(function (c) { return parseInt(c.value, 10); });
        const locationMode = (locationAllCheck && !locationAllCheck.checked && specificLocationIds.length > 0)
            ? 'specific'
            : 'all';

        const payload = {
            offer: {
                name: fieldValue('add-offer-name') || null,
                location_mode: locationMode,
                location_ids: locationMode === 'specific' ? specificLocationIds : [],
                collaboration_type: collabChecked ? collabChecked.value : 'advertisement',
                brand_brief: fieldValue('add-offer-brief'),
                feature_image: fieldValue('add-offer-feature-image') || null,
                payment_type: paymentValue,
                cash_amount: (paymentValue === 'cash' || paymentValue === 'both') && fieldValue('add-offer-cash-amount')
                    ? parseInt(fieldValue('add-offer-cash-amount'), 10)
                    : null,
                cash_description: (paymentValue === 'cash' || paymentValue === 'both')
                    ? fieldValue('add-offer-cash-description')
                    : null,
                comped_description: paymentValue === 'comped' ? fieldValue('add-offer-comped-description') : null,
                min_followers: parseInt(fieldValue('add-offer-min-followers-slider'), 10),
                platforms: platforms,
                allow_ineligible_to_apply: document.getElementById('add-offer-allow-ineligible').checked,
                slots: fieldValue('add-offer-slots') ? parseInt(fieldValue('add-offer-slots'), 10) : null,
                guests_allowed: parseInt(fieldValue('add-offer-guests-allowed'), 10) || 0,
                timing_mode: timing.timing_mode,
                visit_window_start: timing.visit_window_start,
                visit_window_end: timing.visit_window_end,
                dates: timing.dates,
            },
        };

        submitButton.disabled = true;

        fetch('{{ route('brand.campaigns.offers.store', $campaign) }}', {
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
                    AppToast.success(result.body.message || 'Offer added!');

                    setTimeout(function () {
                        Turbo.visit(result.body.redirect || '{{ route('brand.campaigns.offers.index', $campaign) }}');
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
