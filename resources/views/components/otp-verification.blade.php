<div id="menu-otp"
     class="menu menu-box-bottom rounded-m"
     data-menu-height="405"
     data-menu-effect="menu-over">

    <div class="menu-title">
        <p class="color-highlight">Check your email</p>

        <h1 class="font-24">
            Verify Email
        </h1>

        {{-- Deliberately no .close-menu icon here — this sheet must not
             be dismissable until the user actually verifies. See
             app-theme.js's OTP click-blocker for the corresponding
             backdrop/Turbo-navigation guards. --}}
    </div>

    <div class="content mt-0">

        <p class="font-13 opacity-70 mb-4">
            We've sent a 4-digit verification code to
            <strong id="otp-email">{{ auth()->user()?->email }}</strong>.
        </p>

        <form method="POST" action="{{ route('verification.verify') }}">
            @csrf

            <div class="row mb-4">

                <div class="col-3">
                    <div class="input-style no-borders has-icon">
                        <input type="text"
							   name="code_1"
							   id="otp-1"
							   class="form-control otp text-center font-24"
							   maxlength="1"
							   inputmode="numeric"
							   autocomplete="one-time-code"
							   required>
                    </div>
                </div>

                <div class="col-3">
                    <div class="input-style no-borders has-icon">
                        <input type="text"
                               name="code_2"
                               id="otp-2"
                               class="form-control otp text-center font-24"
                               maxlength="1"
                               inputmode="numeric"
							   autocomplete="off"
                               required>
                    </div>
                </div>

                <div class="col-3">
                    <div class="input-style no-borders has-icon">
                        <input type="text"
                               name="code_3"
                               id="otp-3"
                               class="form-control otp text-center font-24"
                               maxlength="1"
                               inputmode="numeric"
							   autocomplete="off"
                               required>
                    </div>
                </div>

                <div class="col-3">
                    <div class="input-style no-borders has-icon">
                        <input type="text"
                               name="code_4"
                               id="otp-4"
                               class="form-control otp text-center font-24"
                               maxlength="1"
                               inputmode="numeric"
							   autocomplete="off"
                               required>
                    </div>
                </div>

            </div>

            <input type="hidden" name="code" id="otp-code">

            <button type="submit"
                    class="btn btn-full btn-m shadow-l rounded-s bg-highlight font-600 w-100">
                Verify Email
            </button>
        </form>

        <form method="POST"
              action="{{ route('verification.resend') }}"
              class="text-center mt-3 mb-3">
            @csrf

            <button type="submit"
                    class="btn btn-link font-11 color-gray2-dark">
                Resend Code
            </button>
        </form>

    </div>
</div>