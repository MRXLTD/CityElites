{{-- ============================================================
     Add-offer sheet — now that name/description/collaboration type/
     payment/eligibility all live on the Campaign (see CLAUDE.md), an
     Offer is purely "when is this bookable and how many can redeem
     it" — few enough fields that a single bottom sheet replaces what
     used to be a 4-step wizard. No .card-style wrapper here (unlike
     the campaign wizard's full-screen cover steps), so this relies on
     .menu's own built-in `overflow:scroll` directly — no separate
     scroll fix needed the way the wizard required one.
     ============================================================ --}}

<div id="menu-add-offer-step-1" class="menu menu-box-bottom rounded-m" data-menu-height="560">
    <div class="menu-title">
        <p class="color-highlight">Add an offer to</p>
        <h1 class="font-24">{{ $campaign->name }}</h1>
        <a href="#" class="close-menu"><ion-icon name="close"></ion-icon></a>
    </div>

    <div class="divider divider-margins mt-2 mb-3"></div>

    <div class="content mt-0">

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

        <div class="input-style has-borders has-icon mb-4">
            <ion-icon name="calendar"></ion-icon>
            <input type="date" class="form-control" id="add-offer-application-deadline">
            <label for="add-offer-application-deadline" class="color-highlight">Application Deadline</label>
        </div>

        <button type="button" id="add-offer-submit-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-4">
            Add Offer
        </button>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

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

    setupStepper('add-offer-guests-allowed', 0, 20);
    setupStepper('add-offer-slots', 1, 999);

    function fieldValue(id) {
        const el = document.getElementById(id);
        return el ? el.value : '';
    }

    const submitButton = document.getElementById('add-offer-submit-btn');

    submitButton.addEventListener('click', function () {

        if (!window.validateOfferTimingFields()) {
            return;
        }

        const timing = window.readOfferTimingPayload();

        const payload = {
            offer: {
                slots: fieldValue('add-offer-slots') ? parseInt(fieldValue('add-offer-slots'), 10) : null,
                guests_allowed: parseInt(fieldValue('add-offer-guests-allowed'), 10) || 0,
                application_deadline: fieldValue('add-offer-application-deadline') || null,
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
                        window.location.href = result.body.redirect || '{{ route('brand.campaigns.offers.index', $campaign) }}';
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
