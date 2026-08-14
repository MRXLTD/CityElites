@php
    $maxDates = $maxDates ?? 5;
    $timingMode = $timingMode ?? 'range';
    $prefillStart = $prefillStart ?? null;
    $prefillEnd = $prefillEnd ?? null;
    $prefillDates = $prefillDates ?? [];
@endphp

{{-- ============================================================
     Shared timing-mode fields — reused on the campaign wizard, the
     add-offer flow, and the offer edit page. Two modes:
     - "range": any date within a window is bookable
       (visit_window_start/end), via two plain native date inputs
       (From/To). A custom calendar month-grid with 2-click range
       selection was tried first here and reported live as not working
       reliably — replaced with this instead, since native date inputs
       carry no custom interaction logic of their own to get wrong.
     - "specific": 1-$maxDates individual dates, each becoming its own
       single-day Offer (visit_window_start === visit_window_end) — see
       Campaign::createOffersFromTiming(). $maxDates is 5 for creation
       (a batch can become up to 5 Offers) and 1 for editing an existing
       Offer (only its own single date, no batch creation there).
     Exposes window.readOfferTimingPayload()/window.validateOfferTimingFields()
     so any outer script (wizard publish, add-offer submit, edit save)
     can read/validate the current state without needing to know which
     mode is active or how its fields are laid out.
     ============================================================ --}}

<h5>Timing</h5>
<div class="mb-3">
    <div class="form-check interest-check">
        <input class="form-check-input timing-mode-radio" type="radio" name="timing_mode" value="range" id="timing-range" @checked($timingMode === 'range')>
        <label class="form-check-label shadow-xl rounded-xl" for="timing-range">Date Range</label>
        <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
        <ion-icon name="calendar" class="interest-check-default"></ion-icon>
    </div>
    <div class="form-check interest-check">
        <input class="form-check-input timing-mode-radio" type="radio" name="timing_mode" value="specific" id="timing-specific" @checked($timingMode === 'specific')>
        <label class="form-check-label shadow-xl rounded-xl" for="timing-specific">Specific Dates</label>
        <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
        <ion-icon name="today" class="interest-check-default"></ion-icon>
    </div>
</div>

<div id="timing-range-wrapper" style="display:{{ $timingMode === 'range' ? '' : 'none' }};">
    <div class="input-style has-borders has-icon mb-4">
        <ion-icon name="calendar"></ion-icon>
        <input type="date" class="form-control" id="offer-visit-window-start" value="{{ $prefillStart }}">
        <label for="offer-visit-window-start" class="color-highlight">From</label>
    </div>

    <div class="input-style has-borders has-icon mb-4">
        <ion-icon name="calendar"></ion-icon>
        <input type="date" class="form-control" id="offer-visit-window-end" value="{{ $prefillEnd }}">
        <label for="offer-visit-window-end" class="color-highlight">To</label>
    </div>
</div>

<div id="timing-specific-wrapper" style="display:{{ $timingMode === 'specific' ? '' : 'none' }};">
    <div id="timing-specific-dates-list"></div>
    <a href="#" id="timing-add-date" class="btn btn-full btn-s rounded-s bg-theme color-theme font-600 mb-2">
        <ion-icon name="add"></ion-icon> Add Another Date
    </a>
    <p class="font-11 color-theme opacity-60 mb-3">Up to {{ $maxDates }} date{{ $maxDates === 1 ? '' : 's' }}. Each becomes its own individually-editable offer.</p>
</div>

<script>
(function () {

    // ---- Timing mode toggle ----
    const modeRadios = Array.from(document.querySelectorAll('.timing-mode-radio'));
    const rangeWrapper = document.getElementById('timing-range-wrapper');
    const specificWrapper = document.getElementById('timing-specific-wrapper');

    function updateTimingMode() {
        const checked = modeRadios.find(function (r) { return r.checked; });
        const mode = checked ? checked.value : 'range';
        rangeWrapper.style.display = mode === 'range' ? '' : 'none';
        specificWrapper.style.display = mode === 'specific' ? '' : 'none';
    }

    modeRadios.forEach(function (r) {
        r.addEventListener('change', updateTimingMode);
    });

    updateTimingMode();

    // ---- Specific dates repeater ----
    const maxDates = {{ $maxDates }};
    const datesList = document.getElementById('timing-specific-dates-list');
    const addDateBtn = document.getElementById('timing-add-date');

    function updateAddButtonVisibility() {
        const count = datesList.querySelectorAll('.timing-specific-date-input').length;
        addDateBtn.style.display = count >= maxDates ? 'none' : '';
    }

    function addDateField(value) {

        const count = datesList.querySelectorAll('.timing-specific-date-input').length;

        if (count >= maxDates) {
            return;
        }

        const wrapper = document.createElement('div');
        wrapper.className = 'input-style has-borders has-icon mb-3 timing-specific-date-wrapper';
        wrapper.style.position = 'relative';
        wrapper.innerHTML =
            '<ion-icon name="today"></ion-icon>' +
            '<input type="date" class="form-control timing-specific-date-input" value="' + (value || '') + '">' +
            '<label class="color-highlight">Date</label>';

        if (count > 0) {
            const removeBtn = document.createElement('a');
            removeBtn.href = '#';
            removeBtn.style.cssText = 'position:absolute; right:12px; top:50%; transform:translateY(-50%); z-index:5;';
            removeBtn.innerHTML = '<ion-icon name="close-circle" style="width:18px; height:18px; color:#ff3b30;"></ion-icon>';

            removeBtn.addEventListener('click', function (event) {
                event.preventDefault();
                wrapper.remove();
                updateAddButtonVisibility();
            });

            wrapper.appendChild(removeBtn);
        }

        datesList.appendChild(wrapper);
        updateAddButtonVisibility();
    }

    addDateBtn.addEventListener('click', function (event) {
        event.preventDefault();
        addDateField('');
    });

    const prefillDates = @json($prefillDates);

    if (prefillDates.length) {
        prefillDates.forEach(function (d) { addDateField(d); });
    } else {
        addDateField('');
    }

    // ---- Exposed for outer scripts (wizard publish / add-offer submit / edit save) ----
    window.readOfferTimingPayload = function () {

        const modeChecked = document.querySelector('.timing-mode-radio:checked');
        const mode = modeChecked ? modeChecked.value : 'range';

        if (mode === 'specific') {
            const dates = Array.from(document.querySelectorAll('.timing-specific-date-input'))
                .map(function (input) { return input.value; })
                .filter(function (value) { return value; });

            return { timing_mode: 'specific', visit_window_start: null, visit_window_end: null, dates: dates };
        }

        return {
            timing_mode: 'range',
            visit_window_start: document.getElementById('offer-visit-window-start').value || null,
            visit_window_end: document.getElementById('offer-visit-window-end').value || null,
            dates: [],
        };
    };

    window.validateOfferTimingFields = function () {

        const payload = window.readOfferTimingPayload();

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
            AppToast.warning('Please add at least one date.');
            return false;
        }

        return true;
    };

})();
</script>
