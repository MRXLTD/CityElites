@extends('layouts.app')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Your Location</h1>
</div>

<div class="page-title-clear"></div>

<div class="card card-style">
    <div class="content mb-0">

        <h3>Where can influencers find you?</h3>

        <p class="color-theme opacity-60">
            Search for your business address. This is where influencers will visit to complete collaborations.
        </p>

        <form id="brand-location-form"
              method="POST"
              action="{{ url('/brand/onboarding/location') }}"
              novalidate>

            @csrf

            {{-- Address search --}}
            <div class="input-style has-borders has-icon mb-1">
                <ion-icon name="location"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="address-search"
                    placeholder="Start typing your address"
                    autocomplete="off"
                >

                <label for="address-search" class="color-highlight">Business Address</label>
            </div>

            <div id="address-results" class="mb-3" style="display:none;"></div>

            {{-- Selected address --}}
            <div id="selected-address" class="mb-4"></div>

            <div id="address-inputs"></div>

            <button
                type="submit"
                id="location-submit"
                class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-4"
                disabled
            >
                Complete Setup
            </button>

        </form>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const form = document.getElementById('brand-location-form');
    const submitButton = document.getElementById('location-submit');

    const addressSearch = document.getElementById('address-search');
    const addressResults = document.getElementById('address-results');
    const selectedAddress = document.getElementById('selected-address');
    const addressInputs = document.getElementById('address-inputs');

    let selected = null;
    let searchTimeout = null;
    let requestId = 0;

    function renderSelected() {

        selectedAddress.innerHTML = '';
        addressInputs.innerHTML = '';
        submitButton.disabled = !selected;

        if (!selected) {
            return;
        }

        const item = document.createElement('div');

        item.className = 'd-flex align-items-center justify-content-between bg-theme rounded-s px-3 py-2';

        item.innerHTML = `
            <div class="d-flex align-items-center">
                <ion-icon name="location" class="color-highlight me-2"></ion-icon>
                <span class="color-theme">${selected.display_name}</span>
            </div>

            <button
                type="button"
                class="btn btn-xxs rounded-s bg-red-dark color-white"
                id="remove-address"
            >
                <ion-icon name="close"></ion-icon>
            </button>
        `;

        selectedAddress.appendChild(item);

        document.getElementById('remove-address').addEventListener('click', function () {
            selected = null;
            addressSearch.value = '';
            renderSelected();
        });

        const fields = {
            formatted_address: selected.display_name,
            address_line1: selected.address_line1,
            city: selected.city,
            admin_area: selected.admin_area,
            country: selected.country,
            country_code: selected.country_code,
            postal_code: selected.postal_code,
            latitude: selected.latitude,
            longitude: selected.longitude,
            place_id: selected.place_id,
        };

        Object.keys(fields).forEach(function (name) {

            const input = document.createElement('input');

            input.type = 'hidden';
            input.name = name;
            input.value = fields[name] ?? '';

            addressInputs.appendChild(input);
        });
    }

    function hideResults() {
        addressResults.innerHTML = '';
        addressResults.style.display = 'none';
    }

    function renderResults(results) {

        addressResults.innerHTML = '';

        if (results.length === 0) {
            hideResults();
            return;
        }

        results.forEach(function (result) {

            const item = document.createElement('a');

            item.href = '#';
            item.className = 'd-flex align-items-center bg-theme rounded-s px-3 py-2 mb-2';
            item.style.textDecoration = 'none';

            item.innerHTML = `
                <ion-icon name="location" class="color-highlight me-2"></ion-icon>
                <span class="color-theme">${result.display_name}</span>
            `;

            item.addEventListener('click', function (event) {

                event.preventDefault();

                selected = result;
                addressSearch.value = '';

                hideResults();
                renderSelected();
            });

            addressResults.appendChild(item);
        });

        addressResults.style.display = 'block';
    }

    addressSearch.addEventListener('input', function () {

        const query = this.value.trim();

        clearTimeout(searchTimeout);

        if (query.length < 3) {
            hideResults();
            return;
        }

        searchTimeout = setTimeout(function () {

            const currentRequest = ++requestId;

            fetch('{{ route('brand.onboarding.location.search') }}?q=' + encodeURIComponent(query), {
                headers: { 'Accept': 'application/json' }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (results) {

                    if (currentRequest !== requestId) {
                        return;
                    }

                    renderResults(results);
                })
                .catch(function () {
                    hideResults();
                });

        }, 350);
    });

    addressSearch.addEventListener('blur', function () {
        setTimeout(hideResults, 150);
    });

    form.addEventListener('submit', function (event) {

        event.preventDefault();

        if (!selected) {
            AppToast.warning('Please select your business address.');
            addressSearch.focus();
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
                formatted_address: selected.display_name,
                address_line1: selected.address_line1,
                city: selected.city,
                admin_area: selected.admin_area,
                country: selected.country,
                country_code: selected.country_code,
                postal_code: selected.postal_code,
                latitude: selected.latitude,
                longitude: selected.longitude,
                place_id: selected.place_id,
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
                        window.location.href = result.body.redirect || '{{ route('home') }}';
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

    renderSelected();
});
</script>

@endsection
