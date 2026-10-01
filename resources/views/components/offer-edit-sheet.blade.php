@php
    $totalEditOfferSteps = 3;
@endphp

{{-- Edit Offer — converted from a full page (brand/campaigns/offers/
     edit.blade.php, deleted) to an action-sheet, per explicit request:
     everywhere else in campaign/offer management already opens as a
     sheet (the campaign creator/editor wizards, the add-offer wizard,
     Manage Campaign), and Edit Offer navigating away to a whole new page
     was the one remaining inconsistency.

     Split into a 3-step wizard 2026-08-20, mirroring add-offer-wizard.
     blade.php's own 3 steps exactly (same field grouping, same
     numbered-circle step chrome, same data-menu Next/Back navigation —
     vendor's own [data-menu] click delegation handles the actual
     switching, no custom setStep() JS needed) — explicit request,
     reversing this component's own original "deliberately single panel"
     design note. Every field id is unchanged from the single-panel
     version (still `edit-offer-*`, distinct from `add-offer-*`, so both
     wizards can coexist on the same page without collision) — only the
     wrapping chrome and which step a field lives in changed, so the
     validation/payload-building JS at the bottom needed almost no
     changes (see its own comments for the small number of openMenu()
     targets that did). No new "disabled until this step's required
     fields are filled" gating was added (unlike add-offer-wizard's own
     addOfferStep1Filled()/refreshAddOfferStep1Gate() — deliberately
     skipped: editing starts from an already-fully-populated offer, so
     that gating matters far less here, and adding it wasn't part of
     what was asked) — Next/Back are plain unconditional data-menu
     navigation; every field is still fully validated only once, on
     Save, exactly as before this split.

     Single shared sheet, populated on demand via fetch — same
     convention as components/campaign-edit-wizard.blade.php's
     window.openEditWizardForCampaign().

     $campaign is known server-side (this is only ever included on one
     campaign's own offers/index.blade.php), so capacity_mode's
     conditional Slots field is rendered the same way add-offer-wizard
     already does it — no need to fetch/toggle that part via JS, only
     the offer-specific fields below vary per which offer was clicked.

     Timing fields are NOT the shared components/offer-timing-fields.
     blade.php include — that component assumes one instance per page,
     and this page already has its own instance via add-offer-wizard
     (shared global function names/element ids would collide with two
     instances on the same page). Cloned locally instead, simplified for
     the one thing editing actually needs (a single date, not up to 5) —
     same "clone rather than generalize a shared component for a second
     same-page instance" call already made for the crop sheets. --}}

{{-- Step 1: Offer Basics --}}
<div id="menu-edit-offer-step-1" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $editOfferCurrentStep = 1; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $editOfferCurrentStep }} / {{ $totalEditOfferSteps }}</span>
        <h1 class="pb-1">Edit Offer</h1>
        <p class="font-11 color-theme opacity-60 mb-3">Part of {{ $campaign->name }}</p>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditOfferSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $editOfferCurrentStep) data-menu="menu-edit-offer-step-{{ $i }}" @endif
                   @if($i === $editOfferCurrentStep) id="edit-offer-circle-current-{{ $editOfferCurrentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditOfferSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $editOfferCurrentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <div class="pt-4"></div>

        <h5>Collaboration Type</h5>
        <div class="mb-2">
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-collaboration-type-radio" type="radio" name="edit_offer_collaboration_type" value="advertisement" id="edit-offer-collab-advertisement">
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-collab-advertisement">Advertisement</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="megaphone" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-collaboration-type-radio" type="radio" name="edit_offer_collaboration_type" value="review" id="edit-offer-collab-review">
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-collab-review">Review</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="star" class="interest-check-default"></ion-icon>
            </div>
        </div>
        <p class="font-11 color-theme opacity-60 mb-3" id="edit-offer-collab-type-description"></p>

        <div class="input-style has-borders mb-1">
            <input type="text" class="form-control" id="edit-offer-name" placeholder="Offer Name" maxlength="255">
            <label for="edit-offer-name" class="color-highlight">Offer Name</label>
        </div>
        <p class="font-11 color-theme opacity-60 mb-4">(optional — defaults to the campaign name)</p>

        <div class="input-style has-borders has-icon mb-1">
            <ion-icon name="chatbubbles"></ion-icon>
            <textarea class="form-control" id="edit-offer-brief" rows="3" placeholder="Script or suggested talking points"></textarea>
            <label for="edit-offer-brief" id="edit-offer-brief-label" class="color-highlight">Script</label>
            <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
            <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
            <em>(required)</em>
        </div>
        <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
            <span>Minimum {{ config('app.description_min_length') }} characters</span>
            <span id="edit-offer-brief-counter">0 / 500</span>
        </div>

        <h5>Cover Image <em id="edit-offer-cover-required-tag" class="font-11 opacity-60 disabled">(required)</em></h5>

        <div id="edit-offer-cover-preview-wrapper" class="rounded-sm overflow-hidden mb-3" style="aspect-ratio:16/9; display:none;">
            <img id="edit-offer-cover-preview" class="w-100 h-100" style="object-fit:cover; display:block;">
        </div>

        <div class="cover-upload-wrapper mb-4">
            <input type="file" accept="image/*" id="edit-offer-cover-file-input" class="cover-upload-input btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">
            <p class="cover-upload-label color-white mb-0">
                <ion-icon name="cloud-upload" style="width:18px; height:18px;" class="me-2"></ion-icon>
                <span id="edit-offer-cover-upload-label-text">Upload Cover Image</span>
            </p>
        </div>

        <input type="hidden" id="edit-offer-feature-image" value="">

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" class="close-menu btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Cancel</a>
            <a href="#" data-menu="menu-edit-offer-step-2" id="edit-offer-step1-next" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 2: Payment & Reach --}}
<div id="menu-edit-offer-step-2" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $editOfferCurrentStep = 2; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $editOfferCurrentStep }} / {{ $totalEditOfferSteps }}</span>
        <h1 class="pb-3">Payment &amp; Reach</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditOfferSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $editOfferCurrentStep) data-menu="menu-edit-offer-step-{{ $i }}" @endif
                   @if($i === $editOfferCurrentStep) id="edit-offer-circle-current-{{ $editOfferCurrentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditOfferSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $editOfferCurrentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <p class="pt-4">Influencers outside these criteria will still see this offer, greyed out, unless you allow them to apply anyway.</p>

        <h5>Payment Type</h5>
        <div class="mb-3">
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-payment-type-radio" type="radio" name="edit_offer_payment_type" value="cash" id="edit-offer-payment-cash">
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-payment-cash">Cash</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="wallet" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-payment-type-radio" type="radio" name="edit_offer_payment_type" value="comped" id="edit-offer-payment-comped">
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-payment-comped">Experience</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="gift" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-payment-type-radio" type="radio" name="edit_offer_payment_type" value="both" id="edit-offer-payment-both">
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-payment-both">Both</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="layers" class="interest-check-default"></ion-icon>
            </div>
        </div>

        <div id="edit-offer-cash-amount-wrapper">
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="logo-euro"></ion-icon>
                <input type="number" inputmode="numeric" min="0" step="1" class="form-control" id="edit-offer-cash-amount" placeholder="Cash Amount">
                <label for="edit-offer-cash-amount" class="color-highlight">Cash Amount</label>
            </div>

            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="document-text"></ion-icon>
                <textarea class="form-control" id="edit-offer-cash-description" rows="3" placeholder="Cash Payment Details"></textarea>
                <label for="edit-offer-cash-description" id="edit-offer-cash-description-label" class="color-highlight">Cash Payment Details</label>
                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
                <em>(required)</em>
            </div>
            <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
                <span>Minimum {{ config('app.description_min_length') }} characters</span>
                <span id="edit-offer-cash-description-counter">0 / 200</span>
            </div>
        </div>

        <div id="edit-offer-comped-description-wrapper" style="display:none;">
            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="gift"></ion-icon>
                <textarea class="form-control" id="edit-offer-comped-description" rows="3" placeholder="Comped Experience"></textarea>
                <label for="edit-offer-comped-description" class="color-highlight">Comped Experience</label>
                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>
                <em>(required)</em>
            </div>
            <div class="d-flex justify-content-between font-11 color-theme opacity-60 mb-4">
                <span>Minimum {{ config('app.description_min_length') }} characters</span>
                <span id="edit-offer-comped-description-counter">0 / 200</span>
            </div>
        </div>

        <h5>Minimum Reach</h5>
        <div class="text-center mb-2">
            <span class="font-700 font-18" id="edit-offer-min-followers-display">{{ number_format(config('app.min_followers_threshold')) }}</span>
            <span class="opacity-60">followers</span>
        </div>
        <input type="range" class="form-range mb-4" id="edit-offer-min-followers-slider" min="{{ config('app.min_followers_threshold') }}" max="1000000" step="1000" value="{{ config('app.min_followers_threshold') }}">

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
                    <input class="form-check-input edit-offer-platform-check" type="checkbox" value="{{ $platform }}" id="edit-offer-platform-{{ $platform }}">
                    <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-platform-{{ $platform }}">{{ $editOfferPlatformNames[$platform] }}</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="{{ $icon }}" class="interest-check-default"></ion-icon>
                </div>
            @endforeach
        </div>

        <div class="form-check icon-check mb-3 mt-3">
            <input class="form-check-input" type="checkbox" id="edit-offer-allow-ineligible">
            <label class="form-check-label" for="edit-offer-allow-ineligible">Allow ineligible influencers to apply anyway</label>
            <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
            <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
        </div>

        {{-- See add-offer-wizard.blade.php's identical section for why
             this only renders once the brand actually has more than one
             location to choose between. --}}
        @if(($locations ?? collect())->count() > 1)
            <h5>Locations</h5>
            <p class="font-11 color-theme opacity-60 mb-2">
                Where can influencers book this offer?
            </p>
            <div class="mb-0">
                <div class="form-check interest-check">
                    <input class="form-check-input edit-offer-location-check" type="checkbox" value="all" id="edit-offer-location-all" checked>
                    <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-location-all">All Locations</label>
                    <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                    <ion-icon name="planet" class="interest-check-default"></ion-icon>
                </div>
                @foreach($locations as $location)
                    <div class="form-check interest-check">
                        <input class="form-check-input edit-offer-location-check" type="checkbox" value="{{ $location->id }}" id="edit-offer-location-{{ $location->id }}">
                        <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-location-{{ $location->id }}">{{ $location->displayLabel() }}</label>
                        <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                        <ion-icon name="location" class="interest-check-default"></ion-icon>
                    </div>
                @endforeach
            </div>
        @endif

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-edit-offer-step-1" id="edit-offer-step2-back" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <a href="#" data-menu="menu-edit-offer-step-3" id="edit-offer-step2-next" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
        </div>

    </div>
</div>

{{-- Step 3: Timing & Capacity --}}
<div id="menu-edit-offer-step-3" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
            <ion-icon name="close" style="width:24px; height:24px;"></ion-icon>
        </a>

        @php $editOfferCurrentStep = 3; @endphp
        <span class="font-600 color-highlight d-block mb-n2">Step {{ $editOfferCurrentStep }} / {{ $totalEditOfferSteps }}</span>
        <h1 class="pb-3">Timing &amp; Capacity</h1>
        <div class="d-flex pb-3 mb-n4">
            @for($i = 1; $i <= $totalEditOfferSteps; $i++)
                <a href="#" style="width:35px; line-height:35px;"
                   @if($i < $editOfferCurrentStep) data-menu="menu-edit-offer-step-{{ $i }}" @endif
                   @if($i === $editOfferCurrentStep) id="edit-offer-circle-current-{{ $editOfferCurrentStep }}" @endif
                   class="{{ $i === 1 ? 'me-auto' : ($i === $totalEditOfferSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i < $editOfferCurrentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
            @endfor
        </div>
        <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

        <div class="pt-4"></div>

        <h5>Timing</h5>
        <div class="mb-3">
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-timing-mode-radio" type="radio" name="edit_offer_timing_mode" value="range" id="edit-offer-timing-range" checked>
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-timing-range">Date Range</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="calendar" class="interest-check-default"></ion-icon>
            </div>
            <div class="form-check interest-check">
                <input class="form-check-input edit-offer-timing-mode-radio" type="radio" name="edit_offer_timing_mode" value="specific" id="edit-offer-timing-specific">
                <label class="form-check-label shadow-xl rounded-xl" for="edit-offer-timing-specific">Specific Date</label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="today" class="interest-check-default"></ion-icon>
            </div>
        </div>

        <div id="edit-offer-timing-range-wrapper">
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="calendar"></ion-icon>
                <input type="date" class="form-control" id="edit-offer-visit-window-start">
                <label for="edit-offer-visit-window-start" class="color-highlight">From</label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="calendar"></ion-icon>
                <input type="date" class="form-control" id="edit-offer-visit-window-end">
                <label for="edit-offer-visit-window-end" class="color-highlight">To</label>
            </div>
        </div>

        <div id="edit-offer-timing-specific-wrapper" style="display:none;">
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="today"></ion-icon>
                <input type="date" class="form-control" id="edit-offer-specific-date">
                <label for="edit-offer-specific-date" class="color-highlight">Date</label>
            </div>
        </div>

        @if($campaign->capacity_mode === 'offer')
            <h5>Slots For This Offer</h5>
            <div class="stepper rounded-s mb-4">
                <a href="#" class="stepper-sub"><ion-icon name="remove"></ion-icon></a>
                <input type="number" min="1" max="999" value="1" id="edit-offer-slots">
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
            <input type="number" min="0" max="20" value="0" id="edit-offer-guests-allowed">
            <a href="#" class="stepper-add"><ion-icon name="add"></ion-icon></a>
        </div>

        <div class="d-flex gap-2 mt-4 mb-4">
            <a href="#" data-menu="menu-edit-offer-step-2" id="edit-offer-step3-back" class="btn btn-full btn-m rounded-m border-highlight color-highlight font-700 text-uppercase">Back</a>
            <button type="button" id="edit-offer-save-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Save Changes</button>
        </div>

    </div>
</div>

{{-- Crop Cover Image — same pattern as every other wizard's own crop
     sheet in this app; closes back to #menu-edit-offer-step-1 (Cover
     Image lives on Step 1), not "the page underneath" (there's no page
     underneath anymore, this is a sheet now too). --}}
<div id="menu-edit-offer-cover-crop" class="menu menu-box-bottom wizard-menu-step rounded-m">
    <div class="content">

        <a href="#" id="edit-offer-crop-close-btn" class="position-absolute" style="top:20px; right:20px; z-index:10;">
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

    // Same guard as campaign-wizard.blade.php's own — see its comment for
    // why. Step 1's root menu is a reliable proxy for every other element
    // this script touches (all three steps + the crop sheet render
    // together from this same component include).
    if (!document.getElementById('menu-edit-offer-step-1')) {
        return;
    }

    let activeOfferId = null;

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

    // ---- Timing: mode toggle + read/validate (cloned/simplified from
    // components/offer-timing-fields.blade.php — see this file's own
    // top-of-file comment for why it's cloned rather than shared) ----
    const timingModeRadios = Array.from(document.querySelectorAll('.edit-offer-timing-mode-radio'));
    const timingRangeWrapper = document.getElementById('edit-offer-timing-range-wrapper');
    const timingSpecificWrapper = document.getElementById('edit-offer-timing-specific-wrapper');

    function updateTimingMode() {
        const checked = timingModeRadios.find(function (r) { return r.checked; });
        const mode = checked ? checked.value : 'range';
        timingRangeWrapper.style.display = mode === 'range' ? '' : 'none';
        timingSpecificWrapper.style.display = mode === 'specific' ? '' : 'none';
    }

    timingModeRadios.forEach(function (r) { r.addEventListener('change', updateTimingMode); });

    function readTimingPayload() {
        const checked = timingModeRadios.find(function (r) { return r.checked; });
        const mode = checked ? checked.value : 'range';

        if (mode === 'specific') {
            const date = fieldValue('edit-offer-specific-date');
            return { timing_mode: 'specific', visit_window_start: null, visit_window_end: null, dates: date ? [date] : [] };
        }

        return {
            timing_mode: 'range',
            visit_window_start: fieldValue('edit-offer-visit-window-start') || null,
            visit_window_end: fieldValue('edit-offer-visit-window-end') || null,
            dates: [],
        };
    }

    function validateTimingFields() {
        const payload = readTimingPayload();

        if (payload.timing_mode === 'range') {
            if (!payload.visit_window_start || !payload.visit_window_end) {
                AppToast.warning('Please select both a start and end date.');
                return false;
            }

            if (payload.visit_window_start > payload.visit_window_end) {
                AppToast.warning('The end date must be on or after the start date.');
                return false;
            }
        } else if (payload.dates.length === 0) {
            AppToast.warning('Please select a date.');
            return false;
        }

        return true;
    }

    // ---- Cover image: upload + crop — same flow as every other wizard's
    // own crop sheet in this app ----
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

    document.getElementById('edit-offer-crop-close-btn').addEventListener('click', function (event) {
        event.preventDefault();
        openMenu('menu-edit-offer-step-1');
    });

    document.addEventListener('click', function (event) {
        if (event.target.classList && event.target.classList.contains('menu-hider')
            && document.getElementById('menu-edit-offer-cover-crop').classList.contains('menu-active')) {
            setTimeout(function () { openMenu('menu-edit-offer-step-1'); }, 0);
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

                    openMenu('menu-edit-offer-step-1');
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

    // ---- Locations: "All Locations" is kept in sync with the specific
    // pills as a master/"select all" checkbox — see add-offer-wizard.
    // blade.php's identical block for the full reasoning.
    const editLocationAllCheck = document.getElementById('edit-offer-location-all');
    const editLocationSpecificChecks = Array.from(document.querySelectorAll('.edit-offer-location-check'))
        .filter(function (c) { return c !== editLocationAllCheck; });

    if (editLocationAllCheck) {
        editLocationAllCheck.addEventListener('change', function () {
            editLocationSpecificChecks.forEach(function (c) { c.checked = editLocationAllCheck.checked; });
        });

        editLocationSpecificChecks.forEach(function (c) {
            c.addEventListener('change', function () {
                editLocationAllCheck.checked = editLocationSpecificChecks.every(function (other) { return other.checked; });
            });
        });
    }

    const cashDescField = document.getElementById('edit-offer-cash-description');
    const cashDescLabel = document.getElementById('edit-offer-cash-description-label');
    const cashDescValidIcon = cashDescField.parentElement.querySelector('.valid');
    const cashDescInvalidIcon = cashDescField.parentElement.querySelector('.invalid');
    const cashDescRequiredTag = cashDescField.parentElement.querySelector('em');
    const cashDescCounter = document.getElementById('edit-offer-cash-description-counter');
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

    const compedField = document.getElementById('edit-offer-comped-description');
    const compedValidIcon = compedField.parentElement.querySelector('.valid');
    const compedInvalidIcon = compedField.parentElement.querySelector('.invalid');
    const compedRequiredTag = compedField.parentElement.querySelector('em');
    const compedCounter = document.getElementById('edit-offer-comped-description-counter');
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

    const briefField = document.getElementById('edit-offer-brief');
    const briefValidIcon = briefField.parentElement.querySelector('.valid');
    const briefInvalidIcon = briefField.parentElement.querySelector('.invalid');
    const briefRequiredTag = briefField.parentElement.querySelector('em');
    const briefCounter = document.getElementById('edit-offer-brief-counter');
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

    const followersSlider = document.getElementById('edit-offer-min-followers-slider');
    const followersDisplay = document.getElementById('edit-offer-min-followers-display');
    const MIN_FOLLOWERS_FLOOR = {{ config('app.min_followers_threshold') }};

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

    setupStepper('edit-offer-guests-allowed', 0, 20);
    setupStepper('edit-offer-slots', 1, 999);

    // ---- Populate the sheet with an offer's current data, then open it ----
    function populateEditOfferSheet(data) {
        activeOfferId = data.id;

        collabRadios.forEach(function (r) { r.checked = r.value === (data.collaboration_type || 'advertisement'); });
        updateBriefLabel();
        updateCollabDescription();

        document.getElementById('edit-offer-name').value = data.name || '';

        briefField.value = data.brand_brief || '';
        updateBriefIcons();

        featureImageField.value = data.feature_image || '';

        if (data.feature_image) {
            coverPreviewImage.src = data.feature_image_url + '?v=' + Date.now();
            coverPreviewWrapper.style.display = '';
            coverUploadLabelText.textContent = 'Change Cover Image';
            coverRequiredTag.classList.add('disabled');
        } else {
            coverPreviewWrapper.style.display = 'none';
            coverUploadLabelText.textContent = 'Upload Cover Image';
            coverRequiredTag.classList.remove('disabled');
        }

        paymentRadios.forEach(function (r) { r.checked = r.value === (data.payment_type || 'cash'); });
        cashAmountField.value = data.cash_amount !== null && data.cash_amount !== undefined ? data.cash_amount : '';
        cashDescField.value = data.cash_description || '';
        compedField.value = data.comped_description || '';
        updateCashDescIcons();
        updateCompedIcons();
        updatePaymentFields();

        const minFollowers = Math.max(MIN_FOLLOWERS_FLOOR, data.min_followers || MIN_FOLLOWERS_FLOOR);
        followersSlider.value = minFollowers;
        followersDisplay.textContent = Number(minFollowers).toLocaleString();
        updateFollowersFill();

        const platforms = data.platforms || [];
        document.querySelectorAll('.edit-offer-platform-check').forEach(function (cb) {
            cb.checked = platforms.indexOf(cb.value) !== -1;
        });

        document.getElementById('edit-offer-allow-ineligible').checked = !!data.allow_ineligible_to_apply;

        if (editLocationAllCheck) {
            const locationIds = (data.location_ids || []).map(String);
            const isSpecific = data.location_mode === 'specific';

            editLocationAllCheck.checked = !isSpecific;
            editLocationSpecificChecks.forEach(function (cb) {
                cb.checked = isSpecific && locationIds.indexOf(cb.value) !== -1;
            });
        }

        const mode = data.timing_mode === 'specific' ? 'specific' : 'range';
        timingModeRadios.forEach(function (r) { r.checked = r.value === mode; });
        document.getElementById('edit-offer-visit-window-start').value = data.visit_window_start || '';
        document.getElementById('edit-offer-visit-window-end').value = data.visit_window_end || '';
        document.getElementById('edit-offer-specific-date').value = data.date || '';
        updateTimingMode();

        const slotsInput = document.getElementById('edit-offer-slots');
        if (slotsInput) {
            slotsInput.value = data.slots || 1;
        }

        document.getElementById('edit-offer-guests-allowed').value = data.guests_allowed || 0;

        // Always reset to Step 1 — a fresh, predictable starting point
        // every time this sheet opens, regardless of which step a
        // previous edit session (possibly for a different offer) was
        // left on.
        openMenu('menu-edit-offer-step-1');
    }

    // Exposed globally — called from brand/campaigns/offers/index.blade.php's
    // own script, where the clicked card's offer id is already tracked
    // (same pattern components/campaign-edit-wizard.blade.php's own
    // window.openEditWizardForCampaign uses).
    window.openOfferEditSheet = function (campaignId, offerId) {
        fetch('/campaigns/' + campaignId + '/offers/' + offerId + '/edit', {
            headers: { 'Accept': 'application/json' },
        })
            .then(function (response) {
                if (!response.ok) {
                    throw new Error('Failed to load offer');
                }
                return response.json();
            })
            .then(function (data) {
                populateEditOfferSheet(data);
            })
            .catch(function () {
                AppToast.error('Could not load that offer. Please try again.');
            });
    };

    // ---- Save ----
    const saveButton = document.getElementById('edit-offer-save-btn');

    saveButton.addEventListener('click', function () {

        if (!activeOfferId) {
            return;
        }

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

        if (editLocationAllCheck && !editLocationAllCheck.checked && document.querySelectorAll('.edit-offer-location-check:checked').length === 0) {
            AppToast.warning('Please select at least one location, or All Locations.');
            return;
        }

        if (!validateTimingFields()) {
            return;
        }

        const timing = readTimingPayload();
        const collabChecked = collabRadios.find(function (r) { return r.checked; });

        const platforms = Array.from(document.querySelectorAll('.edit-offer-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.value; });

        const editSpecificLocationIds = editLocationSpecificChecks
            .filter(function (c) { return c.checked; })
            .map(function (c) { return parseInt(c.value, 10); });
        const editLocationMode = (editLocationAllCheck && !editLocationAllCheck.checked && editSpecificLocationIds.length > 0)
            ? 'specific'
            : 'all';

        const payload = {
            name: fieldValue('edit-offer-name') || null,
            location_mode: editLocationMode,
            location_ids: editLocationMode === 'specific' ? editSpecificLocationIds : [],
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

        fetch('/campaigns/{{ $campaign->id }}/offers/' + activeOfferId, {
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
                        Turbo.visit(window.location.href, { action: 'replace' });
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
