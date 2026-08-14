@extends('layouts.app')

@section('title', 'Edit Offer')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Edit Offer</h1>
</div>

<div class="page-title-clear"></div>

<div class="card card-style">
    <div class="content mb-0">

        <p class="color-theme opacity-60">
            Part of <strong>{{ $campaign->name }}</strong> — name, description, and eligibility are set on the campaign, not per offer.
        </p>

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

        <div class="input-style has-borders has-icon mb-4">
            <ion-icon name="calendar"></ion-icon>
            <input type="date" class="form-control" id="edit-offer-application-deadline" value="{{ $offer->application_deadline?->format('Y-m-d') }}">
            <label for="edit-offer-application-deadline" class="color-highlight">Application Deadline</label>
        </div>

        <button type="button" id="edit-offer-save-btn" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-4 mt-2">
            Save Changes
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

    setupStepper('edit-offer-guests-allowed', 0, 20);
    setupStepper('edit-offer-slots', 1, 999);

    function fieldValue(id) {
        const el = document.getElementById(id);
        return el ? el.value : '';
    }

    const saveButton = document.getElementById('edit-offer-save-btn');

    saveButton.addEventListener('click', function () {

        if (!window.validateOfferTimingFields()) {
            return;
        }

        const timing = window.readOfferTimingPayload();

        const payload = {
            slots: fieldValue('edit-offer-slots') ? parseInt(fieldValue('edit-offer-slots'), 10) : null,
            guests_allowed: parseInt(fieldValue('edit-offer-guests-allowed'), 10) || 0,
            application_deadline: fieldValue('edit-offer-application-deadline') || null,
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
