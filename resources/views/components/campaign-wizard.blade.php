@php
    $totalWizardSteps = 5;
@endphp

{{-- ============================================================
     Campaign creation wizard — full-screen cover-menu steps,
     structurally cloned from theme-source/page-form-wizard-1.html.
     Step-to-step navigation is pure vendor data-menu click behavior
     (see custom.js) — no custom JS needed for that part. The final
     Publish button on step 5 does a single AJAX POST of every field
     collected from all 5 steps, following the same fetch()+JSON+
     X-CSRF-TOKEN+AppToast pattern as brand/onboarding/location.blade.php.
     ============================================================ --}}

{{-- Step 1: Campaign Basics --}}
<div id="menu-wizard-step-1" class="menu menu-box-left" data-menu-height="cover" data-menu-width="cover">
    <div class="card card-style bg-transparent shadow-0 mb-0 mx-3 wizard-step-card" style="height:100%;">
        <div class="card-top mt-4">

            <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
                <ion-icon name="close" style="font-size:24px;"></ion-icon>
            </a>

            @php($currentStep = 1)
            <div class="d-flex pb-3 mb-n4">
                @for($i = 1; $i <= $totalWizardSteps; $i++)
                    <a href="#" style="width:35px; line-height:35px;"
                       class="{{ $i === 1 ? 'me-auto' : ($i === $totalWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i <= $currentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
                @endfor
            </div>
            <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

            <h1 class="pt-4 mt-3">Campaign Basics</h1>
            <p>Give your campaign a name and a cover image influencers will see first.</p>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="briefcase"></ion-icon>
                <input type="text" class="form-control" id="campaign-name" placeholder="Summer Menu Launch">
                <label for="campaign-name" class="color-highlight">Campaign Name</label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="document-text"></ion-icon>
                <textarea class="form-control" id="campaign-description" rows="3" placeholder="What is this campaign about?" style="height:auto; padding-top:28px;"></textarea>
                <label for="campaign-description" class="color-highlight">Description</label>
            </div>

            <h5>Cover Image</h5>
            <div class="row mb-2">
                @foreach($stockImages as $image)
                    <div class="col-4 mb-3">
                        <label class="d-block position-relative mb-0" style="cursor:pointer;">
                            <input type="radio" name="feature_image" value="{{ $image }}" class="d-none cover-image-radio">
                            <img src="{{ asset('gfx/images/pictures/' . $image) }}" class="rounded-sm img-fluid cover-image-thumb" style="border:2px solid transparent;">
                            <ion-icon name="checkmark-circle" class="cover-image-check color-highlight position-absolute" style="top:4px; right:4px; font-size:20px; background:#fff; border-radius:50%; display:none;"></ion-icon>
                        </label>
                    </div>
                @endforeach
            </div>

            <div class="form-check icon-check mb-3">
                <input class="form-check-input" type="checkbox" id="campaign-featured">
                <label class="form-check-label" for="campaign-featured">Feature this campaign</label>
                <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

        </div>
        <div class="card-bottom mb-4 pb-3">
            <a href="#" data-menu="menu-wizard-step-2" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
            <span class="d-block text-center pt-3 opacity-50">You're at step 1/{{ $totalWizardSteps }}</span>
        </div>
    </div>
</div>

{{-- Step 2: Offer Basics --}}
<div id="menu-wizard-step-2" class="menu menu-box-right" data-menu-height="cover" data-menu-width="cover">
    <div class="card card-style bg-transparent shadow-0 mb-0 mx-3 wizard-step-card" style="height:100%;">
        <div class="card-top mt-4">

            <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
                <ion-icon name="close" style="font-size:24px;"></ion-icon>
            </a>

            @php($currentStep = 2)
            <div class="d-flex pb-3 mb-n4">
                @for($i = 1; $i <= $totalWizardSteps; $i++)
                    <a href="#" style="width:35px; line-height:35px;"
                       class="{{ $i === 1 ? 'me-auto' : ($i === $totalWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i <= $currentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
                @endfor
            </div>
            <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

            <h1 class="pt-4 mt-3">Offer Basics</h1>
            <p>Every campaign starts with one offer — you'll be able to add more from the campaign page later.</p>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="pricetag"></ion-icon>
                <input type="text" class="form-control" id="offer-name" placeholder="Instagram Story Package">
                <label for="offer-name" class="color-highlight">Offer Name</label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="document-text"></ion-icon>
                <textarea class="form-control" id="offer-description" rows="3" placeholder="What does this offer include?" style="height:auto; padding-top:28px;"></textarea>
                <label for="offer-description" class="color-highlight">Description</label>
            </div>

            <h5>Collaboration Type</h5>
            <div class="form-check icon-check mb-2">
                <input class="form-check-input collaboration-type-radio" type="radio" name="collaboration_type" value="advertisement" id="collab-advertisement" checked>
                <label class="form-check-label" for="collab-advertisement">Advertisement — brand-scripted, needs your approval before posting</label>
                <ion-icon name="ellipse-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkmark-circle" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>
            <div class="form-check icon-check mb-3">
                <input class="form-check-input collaboration-type-radio" type="radio" name="collaboration_type" value="review" id="collab-review">
                <label class="form-check-label" for="collab-review">Review — you may suggest talking points, influencer has creative control</label>
                <ion-icon name="ellipse-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkmark-circle" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="chatbubbles"></ion-icon>
                <textarea class="form-control" id="offer-brief" rows="3" placeholder="Script or suggested talking points" style="height:auto; padding-top:28px;"></textarea>
                <label for="offer-brief" id="offer-brief-label" class="color-highlight">Script</label>
            </div>

        </div>
        <div class="card-bottom mb-4 pb-3">
            <div class="d-flex gap-2">
                <a href="#" data-menu="menu-wizard-step-1" class="btn btn-full btn-m rounded-m bg-theme color-theme font-700 text-uppercase">Back</a>
                <a href="#" data-menu="menu-wizard-step-3" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
            </div>
            <span class="d-block text-center pt-3 opacity-50">You're at step 2/{{ $totalWizardSteps }}</span>
        </div>
    </div>
</div>

{{-- Step 3: Payment & Capacity --}}
<div id="menu-wizard-step-3" class="menu menu-box-left" data-menu-height="cover" data-menu-width="cover">
    <div class="card card-style bg-transparent shadow-0 mb-0 mx-3 wizard-step-card" style="height:100%;">
        <div class="card-top mt-4">

            <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
                <ion-icon name="close" style="font-size:24px;"></ion-icon>
            </a>

            @php($currentStep = 3)
            <div class="d-flex pb-3 mb-n4">
                @for($i = 1; $i <= $totalWizardSteps; $i++)
                    <a href="#" style="width:35px; line-height:35px;"
                       class="{{ $i === 1 ? 'me-auto' : ($i === $totalWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i <= $currentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
                @endfor
            </div>
            <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

            <h1 class="pt-4 mt-3">Payment & Capacity</h1>

            <h5>Payment Type</h5>
            <div class="form-check icon-check mb-2">
                <input class="form-check-input payment-type-radio" type="radio" name="payment_type" value="cash" id="payment-cash" checked>
                <label class="form-check-label" for="payment-cash">Cash</label>
                <ion-icon name="ellipse-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkmark-circle" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>
            <div class="form-check icon-check mb-2">
                <input class="form-check-input payment-type-radio" type="radio" name="payment_type" value="comped" id="payment-comped">
                <label class="form-check-label" for="payment-comped">Comped Experience</label>
                <ion-icon name="ellipse-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkmark-circle" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>
            <div class="form-check icon-check mb-3">
                <input class="form-check-input payment-type-radio" type="radio" name="payment_type" value="both" id="payment-both">
                <label class="form-check-label" for="payment-both">Both</label>
                <ion-icon name="ellipse-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkmark-circle" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

            <div id="cash-amount-wrapper" class="input-style has-borders has-icon mb-4">
                <ion-icon name="wallet"></ion-icon>
                <input type="number" min="0" step="0.01" class="form-control" id="offer-cash-amount" placeholder="200">
                <label for="offer-cash-amount" class="color-highlight">Cash Amount</label>
            </div>

            <div id="comped-description-wrapper" class="input-style has-borders has-icon mb-4" style="display:none;">
                <ion-icon name="gift"></ion-icon>
                <textarea class="form-control" id="offer-comped-description" rows="2" placeholder="e.g. Dinner for two" style="height:auto; padding-top:28px;"></textarea>
                <label for="offer-comped-description" class="color-highlight">Comped Experience</label>
            </div>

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

            <div id="campaign-slots-wrapper" class="input-style has-borders has-icon mb-4">
                <ion-icon name="people"></ion-icon>
                <input type="number" min="1" class="form-control" id="campaign-total-slots" placeholder="5">
                <label for="campaign-total-slots" class="color-highlight">Total Slots</label>
            </div>

            <div id="offer-slots-wrapper" class="input-style has-borders has-icon mb-4" style="display:none;">
                <ion-icon name="people"></ion-icon>
                <input type="number" min="1" class="form-control" id="offer-slots" placeholder="5">
                <label for="offer-slots" class="color-highlight">Slots For This Offer</label>
            </div>

            <h5>Guests Allowed</h5>
            <p class="font-11 color-theme opacity-60 mb-2">
                How many guests can each influencer bring along? 0 means the influencer only.
            </p>
            <div class="stepper rounded-s mb-4">
                <a href="#" class="stepper-sub"><ion-icon name="remove"></ion-icon></a>
                <input type="number" min="0" max="20" value="0" id="offer-guests-allowed">
                <a href="#" class="stepper-add"><ion-icon name="add"></ion-icon></a>
            </div>

        </div>
        <div class="card-bottom mb-4 pb-3">
            <div class="d-flex gap-2">
                <a href="#" data-menu="menu-wizard-step-2" class="btn btn-full btn-m rounded-m bg-theme color-theme font-700 text-uppercase">Back</a>
                <a href="#" data-menu="menu-wizard-step-4" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
            </div>
            <span class="d-block text-center pt-3 opacity-50">You're at step 3/{{ $totalWizardSteps }}</span>
        </div>
    </div>
</div>

{{-- Step 4: Eligibility --}}
<div id="menu-wizard-step-4" class="menu menu-box-right" data-menu-height="cover" data-menu-width="cover">
    <div class="card card-style bg-transparent shadow-0 mb-0 mx-3 wizard-step-card" style="height:100%;">
        <div class="card-top mt-4">

            <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
                <ion-icon name="close" style="font-size:24px;"></ion-icon>
            </a>

            @php($currentStep = 4)
            <div class="d-flex pb-3 mb-n4">
                @for($i = 1; $i <= $totalWizardSteps; $i++)
                    <a href="#" style="width:35px; line-height:35px;"
                       class="{{ $i === 1 ? 'me-auto' : ($i === $totalWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i <= $currentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
                @endfor
            </div>
            <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

            <h1 class="pt-4 mt-3">Eligibility</h1>
            <p>Influencers outside these criteria will still see this offer, greyed out, unless you allow them to apply anyway.</p>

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

            <h5>Minimum Followers</h5>
            <div class="text-center mb-2">
                <span class="font-700 font-18" id="offer-min-followers-display">0</span>
                <span class="opacity-60">followers</span>
            </div>
            <input type="range" class="form-range mb-4" id="offer-min-followers-slider" min="0" max="1000000" step="1000" value="0">

            @php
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
            @endphp

            <h5>Platforms Required</h5>
            <div class="mb-0">
                @foreach($platformIcons as $platform => $icon)
                    <div class="form-check interest-check">
                        <input class="form-check-input wizard-platform-check" type="checkbox" value="{{ $platform }}" id="wizard-platform-{{ $platform }}">
                        <label class="form-check-label shadow-xl rounded-xl" for="wizard-platform-{{ $platform }}">{{ $platformNames[$platform] }}</label>
                        <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                        <ion-icon name="{{ $icon }}" class="interest-check-default"></ion-icon>
                    </div>
                @endforeach
            </div>

            <div class="form-check icon-check mb-3">
                <input class="form-check-input" type="checkbox" id="offer-allow-ineligible">
                <label class="form-check-label" for="offer-allow-ineligible">Allow ineligible influencers to apply anyway</label>
                <ion-icon name="square-outline" class="icon-check-1 color-gray-dark font-16"></ion-icon>
                <ion-icon name="checkbox" class="icon-check-2 font-16 color-highlight"></ion-icon>
            </div>

        </div>
        <div class="card-bottom mb-4 pb-3">
            <div class="d-flex gap-2">
                <a href="#" data-menu="menu-wizard-step-3" class="btn btn-full btn-m rounded-m bg-theme color-theme font-700 text-uppercase">Back</a>
                <a href="#" data-menu="menu-wizard-step-5" id="wizard-to-review" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Next Step</a>
            </div>
            <span class="d-block text-center pt-3 opacity-50">You're at step 4/{{ $totalWizardSteps }}</span>
        </div>
    </div>
</div>

{{-- Step 5: Dates & Review --}}
<div id="menu-wizard-step-5" class="menu menu-box-left" data-menu-height="cover" data-menu-width="cover">
    <div class="card card-style bg-transparent shadow-0 mb-0 mx-3 wizard-step-card" style="height:100%;">
        <div class="card-top mt-4">

            <a href="#" class="close-menu position-absolute" style="top:20px; right:20px; z-index:10;">
                <ion-icon name="close" style="font-size:24px;"></ion-icon>
            </a>

            @php($currentStep = 5)
            <div class="d-flex pb-3 mb-n4">
                @for($i = 1; $i <= $totalWizardSteps; $i++)
                    <a href="#" style="width:35px; line-height:35px;"
                       class="{{ $i === 1 ? 'me-auto' : ($i === $totalWizardSteps ? 'ms-auto' : 'm-auto') }} font-700 rounded-sm text-center {{ $i <= $currentStep ? 'color-white gradient-highlight' : 'color-black bg-gray-light' }}">{{ $i }}</a>
                @endfor
            </div>
            <div class="divider position-absolute start-0 end-0 mt-n2" style="z-index:-1;"></div>

            <h1 class="pt-4 mt-3">Dates & Review</h1>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="calendar"></ion-icon>
                <input type="date" class="form-control" id="offer-application-deadline">
                <label for="offer-application-deadline" class="color-highlight">Application Deadline</label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="calendar"></ion-icon>
                <input type="date" class="form-control" id="offer-visit-start">
                <label for="offer-visit-start" class="color-highlight">Visit Window Start</label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="calendar"></ion-icon>
                <input type="date" class="form-control" id="offer-visit-end">
                <label for="offer-visit-end" class="color-highlight">Visit Window End</label>
            </div>

            <div class="divider"></div>

            <h5>Review</h5>
            <div id="wizard-review-summary" class="font-13 color-theme opacity-70 mb-4"></div>

        </div>
        <div class="card-bottom mb-4 pb-3">
            <div class="d-flex gap-2">
                <a href="#" data-menu="menu-wizard-step-4" class="btn btn-full btn-m rounded-m bg-theme color-theme font-700 text-uppercase">Back</a>
                <button type="button" id="wizard-publish-btn" class="btn btn-full btn-m rounded-m bg-highlight font-700 text-uppercase">Publish Campaign</button>
            </div>
            <span class="d-block text-center pt-3 opacity-50">You're at step 5/{{ $totalWizardSteps }}</span>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // ---- Cover image picker ----
    const coverRadios = Array.from(document.querySelectorAll('.cover-image-radio'));

    coverRadios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            coverRadios.forEach(function (r) {
                const thumb = r.closest('label').querySelector('.cover-image-thumb');
                const check = r.closest('label').querySelector('.cover-image-check');
                thumb.style.borderColor = r.checked ? 'var(--accent-active, #007AFF)' : 'transparent';
                check.style.display = r.checked ? 'block' : 'none';
            });
        });
    });

    // ---- Collaboration type toggles the brief field's label ----
    const collabRadios = Array.from(document.querySelectorAll('.collaboration-type-radio'));
    const briefLabel = document.getElementById('offer-brief-label');

    function updateBriefLabel() {
        const checked = collabRadios.find(function (r) { return r.checked; });
        briefLabel.textContent = checked && checked.value === 'review' ? 'Suggested Talking Points' : 'Script';
    }

    collabRadios.forEach(function (r) { r.addEventListener('change', updateBriefLabel); });
    updateBriefLabel();

    // ---- Payment type shows/hides cash amount & comped description ----
    const paymentRadios = Array.from(document.querySelectorAll('.payment-type-radio'));
    const cashWrapper = document.getElementById('cash-amount-wrapper');
    const compedWrapper = document.getElementById('comped-description-wrapper');

    function updatePaymentFields() {
        const checked = paymentRadios.find(function (r) { return r.checked; });
        const value = checked ? checked.value : 'cash';
        cashWrapper.style.display = (value === 'cash' || value === 'both') ? '' : 'none';
        compedWrapper.style.display = (value === 'comped' || value === 'both') ? '' : 'none';
    }

    paymentRadios.forEach(function (r) { r.addEventListener('change', updatePaymentFields); });
    updatePaymentFields();

    // ---- Capacity mode shows/hides campaign-wide vs per-offer slots ----
    const capacityRadios = Array.from(document.querySelectorAll('.capacity-mode-radio'));
    const campaignSlotsWrapper = document.getElementById('campaign-slots-wrapper');
    const offerSlotsWrapper = document.getElementById('offer-slots-wrapper');

    function updateCapacityFields() {
        const checked = capacityRadios.find(function (r) { return r.checked; });
        const value = checked ? checked.value : 'campaign';
        campaignSlotsWrapper.style.display = value === 'campaign' ? '' : 'none';
        offerSlotsWrapper.style.display = value === 'offer' ? '' : 'none';
    }

    capacityRadios.forEach(function (r) { r.addEventListener('change', updateCapacityFields); });
    updateCapacityFields();

    // ---- Minimum followers slider ----
    const followersSlider = document.getElementById('offer-min-followers-slider');
    const followersDisplay = document.getElementById('offer-min-followers-display');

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

    // ---- Guests allowed stepper ----
    // The vendor .stepper-add/.stepper-sub click handlers (custom.js) just
    // blindly do value +1/-1 with no bounds checking at all, so this clamps
    // to [0, 20] after every click (and after direct typing) — 0 must stay
    // reachable and selectable, meaning influencer-only.
    const guestsInput = document.getElementById('offer-guests-allowed');
    const guestsStepper = guestsInput.closest('.stepper');

    function clampGuestsInput() {
        let value = parseInt(guestsInput.value, 10);
        if (isNaN(value)) { value = 0; }
        guestsInput.value = Math.max(0, Math.min(20, value));
    }

    guestsStepper.querySelectorAll('.stepper-add, .stepper-sub').forEach(function (btn) {
        btn.addEventListener('click', clampGuestsInput);
    });

    guestsInput.addEventListener('change', clampGuestsInput);

    // ---- Review summary, populated right before step 5 opens ----
    function fieldValue(id) {
        const el = document.getElementById(id);
        return el ? el.value : '';
    }

    document.getElementById('wizard-to-review').addEventListener('click', function () {

        const collab = collabRadios.find(function (r) { return r.checked; });
        const payment = paymentRadios.find(function (r) { return r.checked; });
        const capacity = capacityRadios.find(function (r) { return r.checked; });

        const nicheNames = Array.from(document.querySelectorAll('.wizard-niche-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.closest('.form-check').querySelector('label').textContent.trim(); });

        const platformNames = Array.from(document.querySelectorAll('.wizard-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.closest('.form-check').querySelector('label').textContent.trim(); });

        const slots = capacity && capacity.value === 'campaign'
            ? fieldValue('campaign-total-slots')
            : fieldValue('offer-slots');

        const summary = document.getElementById('wizard-review-summary');

        summary.innerHTML = `
            <p class="mb-1"><strong>${fieldValue('campaign-name') || '—'}</strong></p>
            <p class="mb-1">Offer: ${fieldValue('offer-name') || '—'} (${collab ? collab.value : '—'})</p>
            <p class="mb-1">Payment: ${payment ? payment.value : '—'}</p>
            <p class="mb-1">Slots: ${slots || '—'}</p>
            <p class="mb-1">Guests allowed: ${fieldValue('offer-guests-allowed') || '0'}</p>
            <p class="mb-1">Min. followers: ${Number(followersSlider.value).toLocaleString()}</p>
            <p class="mb-1">Niches: ${nicheNames.length ? nicheNames.join(', ') : '—'}</p>
            <p class="mb-0">Platforms: ${platformNames.length ? platformNames.join(', ') : '—'}</p>
        `;
    });

    // ---- Publish ----
    const publishButton = document.getElementById('wizard-publish-btn');

    publishButton.addEventListener('click', function () {

        const nicheIds = Array.from(document.querySelectorAll('.wizard-niche-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return parseInt(c.value, 10); });

        const platforms = Array.from(document.querySelectorAll('.wizard-platform-check'))
            .filter(function (c) { return c.checked; })
            .map(function (c) { return c.value; });

        if (!fieldValue('campaign-name').trim()) {
            AppToast.warning('Please give your campaign a name.');
            return;
        }

        if (!fieldValue('offer-name').trim()) {
            AppToast.warning('Please give your offer a name.');
            return;
        }

        if (nicheIds.length === 0) {
            AppToast.warning('Please select at least one content niche.');
            return;
        }

        if (platforms.length === 0) {
            AppToast.warning('Please select at least one required platform.');
            return;
        }

        const collab = collabRadios.find(function (r) { return r.checked; });
        const payment = paymentRadios.find(function (r) { return r.checked; });
        const capacity = capacityRadios.find(function (r) { return r.checked; });
        const selectedImage = coverRadios.find(function (r) { return r.checked; });

        const payload = {
            name: fieldValue('campaign-name'),
            description: fieldValue('campaign-description') || null,
            feature_image: selectedImage ? selectedImage.value : null,
            is_featured: document.getElementById('campaign-featured').checked,
            capacity_mode: capacity ? capacity.value : 'campaign',
            total_slots: fieldValue('campaign-total-slots') ? parseInt(fieldValue('campaign-total-slots'), 10) : null,
            offer: {
                name: fieldValue('offer-name'),
                description: fieldValue('offer-description') || null,
                collaboration_type: collab ? collab.value : 'advertisement',
                brand_brief: fieldValue('offer-brief') || null,
                payment_type: payment ? payment.value : 'cash',
                cash_amount: fieldValue('offer-cash-amount') ? parseFloat(fieldValue('offer-cash-amount')) : null,
                comped_description: fieldValue('offer-comped-description') || null,
                slots: fieldValue('offer-slots') ? parseInt(fieldValue('offer-slots'), 10) : null,
                guests_allowed: parseInt(fieldValue('offer-guests-allowed'), 10) || 0,
                min_followers: parseInt(followersSlider.value, 10),
                allow_ineligible_to_apply: document.getElementById('offer-allow-ineligible').checked,
                application_deadline: fieldValue('offer-application-deadline') || null,
                visit_window_start: fieldValue('offer-visit-start') || null,
                visit_window_end: fieldValue('offer-visit-end') || null,
                niches: nicheIds,
                platforms: platforms,
            },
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
                    AppToast.success(result.body.message || 'Campaign published!');

                    setTimeout(function () {
                        window.location.href = result.body.redirect || '{{ route('brand.campaigns.index') }}';
                    }, 600);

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
