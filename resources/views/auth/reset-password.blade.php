@extends('layouts.app')

@section('title', 'Reset Password')

@section('page_title', 'Reset Password')

@section('content')

{{-- Reached from an emailed link, not in-app navigation — the only auth
     screen in this app that's a real standalone page instead of an
     action-sheet (see FortifyServiceProvider::boot()'s own comment on
     resetPasswordView()). Failed-attempt errors surface through the
     layout's own generic $errors->any() toast, same as a failed login. --}}
<div class="card card-style">
    <div class="content mt-3">

        <h1 class="font-24">Choose a New Password</h1>
        <p class="color-theme opacity-60 mb-4">
            Enter a new password for your account below.
        </p>

        <form method="POST" action="{{ route('password.update') }}">
            @csrf

            <input type="hidden" name="token" value="{{ $request->route('token') }}">

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="at"></ion-icon>

                <input type="email"
                       name="email"
                       class="form-control"
                       id="reset-email"
                       value="{{ old('email', $request->email) }}"
                       placeholder="Email"
                       autocomplete="email"
                       required>

                <label for="reset-email" class="color-highlight font-11 font-500">
                    Email
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="lock-closed"></ion-icon>

                <input type="password"
                       name="password"
                       class="form-control"
                       id="reset-password"
                       placeholder="New Password"
                       autocomplete="new-password"
                       required>

                <label for="reset-password" class="color-highlight font-11 font-500">
                    New Password
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="lock-closed"></ion-icon>

                <input type="password"
                       name="password_confirmation"
                       class="form-control"
                       id="reset-password-confirmation"
                       placeholder="Confirm New Password"
                       autocomplete="new-password"
                       required>

                <label for="reset-password-confirmation" class="color-highlight font-11 font-500">
                    Confirm New Password
                </label>
            </div>

            <button type="submit"
                    class="btn btn-full btn-m shadow-l rounded-s bg-highlight font-600 w-100">
                Update Password
            </button>
        </form>

    </div>
</div>

@endsection
