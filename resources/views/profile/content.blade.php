@extends('layouts.app')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Your Content</h1>
</div>

<div class="page-title-clear"></div>

<style>
    .niche-option.niche-disabled {
        opacity: .35;
        pointer-events: none;
    }
</style>

<div class="card card-style">
    <div class="content mb-3">

        <h3>Primary Content Niches</h3>

        <p class="color-theme opacity-60">
            Select up to 6 niches that best describe your content.
        </p>

        <form id="influencer-content-form"
              method="POST"
              action="{{ url('/onboarding/content') }}"
              novalidate>

            @csrf

            @php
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
            @endphp

            <div class="mb-0">
                @foreach($niches as $niche)
                    <div class="form-check interest-check niche-option" data-niche-id="{{ $niche->id }}">
                        <input
                            class="form-check-input niche-check"
                            type="checkbox"
                            value="{{ $niche->id }}"
                            id="niche-{{ $niche->id }}"
                            @checked(in_array($niche->id, $selectedNicheIds))
                        >
                        <label class="form-check-label shadow-xl rounded-xl" for="niche-{{ $niche->id }}">
                            {{ $niche->name }}
                        </label>
                        <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                        <ion-icon name="{{ $nicheIcons[$niche->slug] ?? 'star' }}" class="interest-check-default"></ion-icon>
                    </div>
                @endforeach
            </div>

            <p id="niche-count" class="font-11 color-theme opacity-60 mb-4">
                0 / 6 selected
            </p>

        </form>

    </div>
</div>

<div class="card card-style">
    <div class="content mb-3">

        <h3>Audience</h3>

        <p class="color-theme opacity-60">
            Select the age groups that best describe your audience.
        </p>

        @foreach($audienceSegments as $audience)
            <div class="form-check interest-check">
                <input
                    class="form-check-input audience-check"
                    type="checkbox"
                    value="{{ $audience->id }}"
                    id="audience-{{ $audience->id }}"
                    form="influencer-content-form"
                    @checked(in_array($audience->id, $selectedAudienceIds))
                >
                <label class="form-check-label shadow-xl rounded-xl" for="audience-{{ $audience->id }}">
                    {{ $audience->name }} ({{ $audience->min_age }}{{ $audience->max_age >= 99 ? '+' : '-' . $audience->max_age }})
                </label>
                <ion-icon name="checkmark-circle" class="interest-check-checked color-white"></ion-icon>
                <ion-icon name="people" class="interest-check-default"></ion-icon>
            </div>
        @endforeach

        {{-- Navigation --}}
        <div class="d-flex gap-2 mt-4 mb-4">

            <a
                href="{{ url('/onboarding/socials') }}"
                class="btn btn-full btn-m rounded-s shadow-xl bg-theme color-theme text-uppercase font-700"
            >
                Back
            </a>

            <button
                type="submit"
                id="content-submit"
                form="influencer-content-form"
                class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700"
            >
                Complete
            </button>

        </div>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('influencer-content-form');
    const submitButton = document.getElementById('content-submit');
    const nicheChecks = Array.from(document.querySelectorAll('.niche-check'));
    const nicheCountLabel = document.getElementById('niche-count');
    const audienceChecks = Array.from(document.querySelectorAll('.audience-check'));

    const MAX_NICHES = 6;

    function updateNicheState() {

        const checkedCount = nicheChecks.filter(function (check) {
            return check.checked;
        }).length;

        nicheCountLabel.textContent = checkedCount + ' / ' + MAX_NICHES + ' selected';

        nicheChecks.forEach(function (check) {

            const wrapper = check.closest('.niche-option');

            if (check.checked) {
                check.disabled = false;
                wrapper.classList.remove('niche-disabled');
                return;
            }

            if (checkedCount >= MAX_NICHES) {
                check.disabled = true;
                wrapper.classList.add('niche-disabled');
            } else {
                check.disabled = false;
                wrapper.classList.remove('niche-disabled');
            }
        });
    }

    nicheChecks.forEach(function (check) {
        check.addEventListener('change', updateNicheState);
        check.addEventListener('change', refreshContentGate);
    });

    updateNicheState();

    // ---- Live Next-button gating ----
    // Greys out and disables Complete (.btn-disabled, see app-theme.css)
    // until at least one niche AND at least one audience group are
    // selected, updated live rather than only surfacing a toast after a
    // click — same convention as the campaign wizard's own
    // step*Filled()/refreshStep*Gate() functions.
    function contentFilled() {
        return nicheChecks.some(function (check) { return check.checked; })
            && audienceChecks.some(function (check) { return check.checked; });
    }

    function refreshContentGate() {
        submitButton.classList.toggle('btn-disabled', !contentFilled());
    }

    audienceChecks.forEach(function (check) {
        check.addEventListener('change', refreshContentGate);
    });

    refreshContentGate();

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        const niches = nicheChecks
            .filter(function (check) {
                return check.checked;
            })
            .map(function (check) {
                return { id: parseInt(check.value, 10) };
            });

        const audiences = audienceChecks
            .filter(function (check) {
                return check.checked;
            })
            .map(function (check) {
                return { id: parseInt(check.value, 10) };
            });

        if (niches.length === 0) {
            AppToast.warning('Please select at least one content niche.');
            return;
        }

        if (audiences.length === 0) {
            AppToast.warning('Please select at least one audience group.');
            return;
        }

        submitButton.disabled = true;

        fetch(form.action, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value
            },
            body: JSON.stringify({ niches: niches, audiences: audiences })
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {
                    Turbo.visit(result.body.redirect || '{{ route('dashboard') }}');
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

@endsection
