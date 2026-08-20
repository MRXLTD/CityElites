{{-- The literal first step of onboarding for both account types — see
     UsernameOnboardingController and EnsureProfileCompleted's
     username_selected_at gate. Leading at-outline icon conveys "@" per
     this app's standing convention (users type the handle without "@";
     "@" itself is reserved for a future mentions/tagging feature). --}}
@extends('layouts.app')

@section('content')

<div class="page-title page-title-fixed">
    <h1>Choose a Username</h1>
</div>

<div class="page-title-clear"></div>

<div class="card card-style">
    <div class="content mb-3">

        <h3>Pick your handle</h3>

        <p class="color-theme opacity-60">
            This is how brands and influencers will find and mention you across the app. You can't change it later, so choose carefully.
        </p>

        <form id="username-form" method="POST" action="{{ route('onboarding.username.update') }}" novalidate>

            @csrf

            <div class="input-style has-borders has-icon validate-field mb-1">
                <ion-icon name="at-outline"></ion-icon>

                <input
                    type="text"
                    class="form-control"
                    id="username"
                    name="username"
                    placeholder="Username"
                    value="{{ old('username') }}"
                    autocomplete="off"
                    autocapitalize="off"
                    spellcheck="false"
                >

                <label for="username" class="color-highlight">Username</label>

                <ion-icon name="close" id="username-invalid-icon" class="disabled invalid color-red-dark"></ion-icon>
                <ion-icon name="checkmark" id="username-valid-icon" class="disabled valid color-green-dark"></ion-icon>

                <em>(required)</em>
            </div>

            <p class="font-11 opacity-60 mb-4" id="username-hint">Lowercase letters, numbers, and hyphens only.</p>

            @error('username')
                <p class="font-11 color-red-dark mb-4">{{ $message }}</p>
            @enderror

            <button type="submit" id="username-submit" class="btn btn-full btn-m rounded-s shadow-xl bg-highlight text-uppercase font-700 mb-4 btn-disabled">
                Next
            </button>

        </form>

    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const usernameField = document.getElementById('username');
    const invalidIcon = document.getElementById('username-invalid-icon');
    const validIcon = document.getElementById('username-valid-icon');
    const hint = document.getElementById('username-hint');
    const submitButton = document.getElementById('username-submit');

    if (!usernameField || !invalidIcon || !validIcon || !hint || !submitButton) {
        return;
    }

    let searchTimeout = null;
    let requestId = 0;
    let isAvailable = false;

    function setChecking() {
        invalidIcon.classList.add('disabled');
        validIcon.classList.add('disabled');
        hint.textContent = 'Lowercase letters, numbers, and hyphens only.';
    }

    function setValid() {
        invalidIcon.classList.add('disabled');
        validIcon.classList.remove('disabled');
        hint.textContent = 'This username is available.';
    }

    function setInvalid(message) {
        invalidIcon.classList.remove('disabled');
        validIcon.classList.add('disabled');
        hint.textContent = message || 'This username is already taken.';
    }

    function refreshGate() {
        submitButton.classList.toggle('btn-disabled', !isAvailable);
    }

    usernameField.addEventListener('input', function () {

        const cleaned = this.value.toLowerCase().replace(/[^a-z0-9-]/g, '');

        if (cleaned !== this.value) {
            this.value = cleaned;
        }

        clearTimeout(searchTimeout);
        isAvailable = false;
        refreshGate();

        const value = this.value.trim();

        if (value.length < 2) {
            setChecking();
            return;
        }

        searchTimeout = setTimeout(function () {

            const currentRequest = ++requestId;

            fetch('{{ route('onboarding.username.check') }}?username=' + encodeURIComponent(value), {
                headers: { 'Accept': 'application/json' }
            })
                .then(function (response) {
                    return response.json();
                })
                .then(function (data) {

                    if (currentRequest !== requestId) {
                        return;
                    }

                    isAvailable = !!data.available;

                    isAvailable ? setValid() : setInvalid();
                    refreshGate();
                })
                .catch(function () {
                    if (currentRequest !== requestId) {
                        return;
                    }

                    isAvailable = false;
                    setInvalid('Could not check availability. Please try again.');
                    refreshGate();
                });

        }, 300);
    });

    document.getElementById('username-form').addEventListener('submit', function (event) {
        if (submitButton.classList.contains('btn-disabled')) {
            event.preventDefault();
        }
    });

});
</script>

@endsection
