@extends('layouts.app')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Complete Profile</h1>
</div>

<div class="page-title-clear"></div>

<div class="card card-style">
    <div class="content mb-0">

        <h3>About You</h3>

        <p class="color-theme opacity-60">
            Tell us a little about yourself so we can build your influencer profile.
        </p>

        <form id="influencer-about-you-form"
              method="POST"
              action="{{ url('/influencer/onboarding/about-you') }}"
              novalidate>

            @csrf

            {{-- Name --}}
            <div class="input-style has-borders has-icon validate-field mb-4">
                <ion-icon name="person-outline"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="name"
                    name="name"
                    placeholder="Name"
                    value="{{ old('name', auth()->user()->name) }}"
                    autocomplete="given-name"
                >

                <label for="name" class="color-highlight">Name</label>

                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>

                <em>(required)</em>
            </div>

            {{-- Surname --}}
            <div class="input-style has-borders has-icon validate-field mb-4">
                <ion-icon name="person-outline"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="surname"
                    name="surname"
                    placeholder="Surname"
                    value="{{ old('surname') }}"
                    autocomplete="family-name"
                >

                <label for="surname" class="color-highlight">Surname</label>

                <ion-icon name="close" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" class="disabled valid color-green-dark"></ion-icon>

                <em>(required)</em>
            </div>

            {{-- Known As --}}
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="star-outline"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="known_as"
                    name="known_as"
                    placeholder="Known As"
                    value="{{ old('known_as') }}"
                    autocomplete="nickname"
                >

                <label for="known_as" class="color-highlight">Known As</label>

                <em>(optional)</em>
            </div>

            {{-- Phone --}}
            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="call-outline"></ion-icon>

                <input
                    type="tel"
                    class="form-control"
                    id="phone"
                    name="phone"
                    placeholder="+371 20000000"
                    value="{{ old('phone') }}"
                    autocomplete="tel"
                >

                <label for="phone" class="color-highlight">Phone</label>

                <em>(required)</em>
            </div>

            {{-- Locations --}}
            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="location-outline"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="location-search"
                    placeholder="Start typing a city"
                    autocomplete="off"
                >

                <label for="location-search" class="color-highlight">Based in</label>
            </div>

            <div id="location-results" class="mb-3" style="display:none;"></div>

            <p class="font-11 color-theme opacity-60 mb-3">
                Select up to 3 locations where you are based or work.
            </p>

            {{-- Selected locations --}}
            <div id="selected-locations" class="mb-4"></div>

            <div id="location-inputs"></div>

            {{-- Next --}}
            <button
                type="submit"
                id="about-you-submit"
                class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-4"
            >
                Next
            </button>

        </form>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('influencer-about-you-form');
    const submitButton = document.getElementById('about-you-submit');

    const locationSearch = document.getElementById('location-search');
    const locationResults = document.getElementById('location-results');
    const selectedLocations = document.getElementById('selected-locations');
    const locationInputs = document.getElementById('location-inputs');

    const selected = [];

    let searchTimeout = null;
    let requestId = 0;

    /*
     * Phone number always starts with "+" and it can't be removed: any
     * edit that would strip the leading "+" (backspacing it, pasting a
     * number without it, selecting-all and retyping) gets it re-added
     * on the very next input event.
     */
    const phoneInput = document.getElementById('phone');

    phoneInput.addEventListener('input', function () {

        const cursorPos = this.selectionStart;
        const before = this.value;
        const after = '+' + before.replace(/\+/g, '');

        if (after === before) {
            return;
        }

        const newPos = Math.max(1, cursorPos + (after.length - before.length));

        this.value = after;
        this.setSelectionRange(newPos, newPos);
    });

    function renderLocations() {

        selectedLocations.innerHTML = '';
        locationInputs.innerHTML = '';

        selected.forEach(function (location, index) {

            const item = document.createElement('div');

            item.className = 'd-flex align-items-center justify-content-between bg-theme rounded-s px-3 py-2 mb-2';

            item.innerHTML = `
                <div>
                    <span class="font-600">${location.name}</span>
                    <span class="font-11 opacity-60 d-block">${location.country}</span>
                </div>

                <button
                    type="button"
                    class="btn btn-xxs rounded-s bg-red-dark color-white remove-location"
                    data-index="${index}"
                >
                    <ion-icon name="close"></ion-icon>
                </button>
            `;

            selectedLocations.appendChild(item);

            const input = document.createElement('input');

            input.type = 'hidden';
            input.name = `locations[${index}][id]`;
            input.value = location.id;

            locationInputs.appendChild(input);
        });

        document.querySelectorAll('.remove-location').forEach(function (button) {

            button.addEventListener('click', function () {

                const index = parseInt(this.dataset.index, 10);

                selected.splice(index, 1);

                renderLocations();
            });
        });

        locationSearch.disabled = selected.length >= 3;
        locationSearch.placeholder = selected.length >= 3
            ? 'Maximum of 3 locations selected'
            : 'Start typing a city';
    }

    function hideResults() {
        locationResults.innerHTML = '';
        locationResults.style.display = 'none';
    }

    function renderResults(locations) {

        locationResults.innerHTML = '';

        if (locations.length === 0) {
            hideResults();
            return;
        }

        locations.forEach(function (location) {

            if (selected.some(function (item) { return item.id === location.id; })) {
                return;
            }

            const result = document.createElement('a');

            result.href = '#';
            result.className = 'd-flex align-items-center bg-theme rounded-s px-3 py-2 mb-2';
            result.style.textDecoration = 'none';

            result.innerHTML = `
                <ion-icon name="location-outline" class="color-highlight me-2"></ion-icon>
                <span class="color-theme">${location.name}, ${location.country}</span>
            `;

            result.addEventListener('click', function (event) {

                event.preventDefault();

                if (selected.length >= 3) {
                    AppToast.warning('You can select a maximum of 3 locations.');
                    return;
                }

                selected.push(location);

                locationSearch.value = '';

                hideResults();
                renderLocations();
            });

            locationResults.appendChild(result);
        });

        locationResults.style.display = locationResults.children.length > 0 ? 'block' : 'none';
    }

    locationSearch.addEventListener('input', function () {

        const query = this.value.trim();

        clearTimeout(searchTimeout);

        if (query.length < 2) {
            hideResults();
            return;
        }

        searchTimeout = setTimeout(function () {

            const currentRequest = ++requestId;

            fetch('{{ route('locations.search') }}?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (locations) {

                    if (currentRequest !== requestId) {
                        return;
                    }

                    renderResults(locations);
                })
                .catch(function () {
                    hideResults();
                });

        }, 250);
    });

    locationSearch.addEventListener('blur', function () {
        setTimeout(hideResults, 150);
    });

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        const name = document.getElementById('name').value.trim();
        const surname = document.getElementById('surname').value.trim();
        const knownAs = document.getElementById('known_as').value.trim();
        const phone = document.getElementById('phone').value.trim();

        if (!name) {
            AppToast.warning('Please enter your name.');
            document.getElementById('name').focus();
            return;
        }

        if (!surname) {
            AppToast.warning('Please enter your surname.');
            document.getElementById('surname').focus();
            return;
        }

        if (!phone) {
            AppToast.warning('Please enter your phone number.');
            document.getElementById('phone').focus();
            return;
        }

        if (!/^\+[1-9][0-9\s().-]{6,28}$/.test(phone)) {
            AppToast.warning('Please enter a valid phone number.');
            document.getElementById('phone').focus();
            return;
        }

        const normalizedPhone = phone.replace(/\s+/g, '');

        if (selected.length === 0) {
            AppToast.warning('Please select at least one location.');
            locationSearch.focus();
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
            body: JSON.stringify({
                name: name,
                surname: surname,
                known_as: knownAs,
                phone: normalizedPhone,
                locations: selected.map(function (location) {
                    return { id: location.id };
                })
            })
        })
            .then(function (response) {
                return response.json().then(function (data) {
                    return { status: response.status, body: data };
                });
            })
            .then(function (result) {

                if (result.status >= 200 && result.status < 300) {

                    AppToast.success(result.body.message || 'Saved.');

                    setTimeout(function () {
                        window.location.href = '{{ route('influencer.onboarding.socials') }}';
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

    renderLocations();
});
</script>

@endsection
