{{-- =========================================================
     AUTHENTICATION
     ========================================================= --}}

{{-- Forgot Password --}}
<div id="menu-forgot"
     class="menu menu-box-bottom rounded-m"
     data-menu-height="305"
     data-menu-effect="menu-over">

    <div class="menu-title">
        <p class="color-highlight">Let's get you back in</p>
        <h1 class="font-24">Recover Password</h1>

        <a href="#" class="close-menu">
            <ion-icon name="close-circle"></ion-icon>
        </a>
    </div>

    <div class="content mt-0 mb-0">

        {{-- AJAX, same convention as registration (see setupAjaxRegistration()
             in app-theme.js) — Fortify's password.email endpoint already
             returns a clean JSON-friendly response for an
             Accept: application/json request, no separate reset-request
             page needed. --}}
        <form method="POST" action="{{ route('password.email') }}" class="ajax-forgot-form">
            @csrf

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="at"></ion-icon>
                <input type="email"
                       class="form-control"
                       id="forgot-email"
                       name="email"
                       placeholder="Email"
                       autocomplete="email"
                       required>

                <label for="forgot-email"
                       class="color-highlight font-11 font-500">
                    Email
                </label>
            </div>

            <button type="submit"
                    class="btn btn-full btn-m shadow-l rounded-s bg-highlight font-600 w-100 mb-3">
                Send Recovery Email
            </button>
        </form>

    </div>
</div>


{{-- Sign In --}}
<div id="menu-signin"
     class="menu menu-box-bottom rounded-m"
     data-menu-height="400"
     data-menu-effect="menu-over">

    <div class="menu-title">
        <h1 class="font-24">Sign In</h1>

        <a href="#" class="close-menu">
            <ion-icon name="close-circle"></ion-icon>
        </a>
    </div>

    <div class="content mb-0 mt-0">

        <form method="POST" action="{{ route('login') }}">
            @csrf

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="at"></ion-icon>

                <input type="email"
                       name="email"
                       class="form-control"
                       id="signin-email"
                       placeholder="Email"
                       autocomplete="email"
                       required>

                <label for="signin-email"
                       class="color-highlight font-11 font-500">
                    Email
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="lock-closed"></ion-icon>

                <input type="password"
                       name="password"
                       class="form-control"
                       id="signin-password"
                       placeholder="Password"
                       autocomplete="current-password"
                       required>

                <label for="signin-password"
                       class="color-highlight font-11 font-500">
                    Password
                </label>
            </div>

            <div class="row mb-0">

                <div class="col-6">
                    <a href="#"
                       data-menu="menu-forgot"
                       class="font-10">
                        Forgot Password?
                    </a>
                </div>

                <div class="col-6">
                    <a href="#"
                       data-menu="menu-signup"
                       class="float-end font-10">
                        Create Account
                    </a>

                    <div class="clearfix"></div>
                </div>

            </div>

            <button type="submit"
                    class="btn btn-full btn-m shadow-l rounded-s font-600 bg-highlight mt-4 w-100 mb-3">
                Log In
            </button>

        </form>

    </div>
</div>


{{-- Account Type Selection --}}
<div id="menu-signup"
     class="menu menu-box-bottom rounded-m"
     data-menu-height="345"
     data-menu-effect="menu-over">

    <div class="menu-title">
        <p class="color-highlight">Join the platform</p>
        <h1 class="font-24">Create Account</h1>

        <a href="#" class="close-menu">
            <ion-icon name="close-circle"></ion-icon>
        </a>
    </div>

    <div class="content mt-0">

        <p class="font-13 opacity-70 mb-4">
            Tell us how you'll use {{ config('app.name') }}.
        </p>

        <a href="#"
           data-menu="menu-signup-influencer"
           class="btn btn-full btn-m shadow-l rounded-s bg-highlight font-600 mb-3">
            <ion-icon name="camera" class="me-2"></ion-icon>
            I'm an Influencer
        </a>

        <a href="#"
           data-menu="menu-signup-brand"
           class="btn btn-full btn-m shadow-l rounded-s border-highlight color-highlight font-600">
            <ion-icon name="business" class="me-2"></ion-icon>
            I'm a Brand
        </a>

        <p class="text-center pt-3 mb-3">
            <a href="#"
               data-menu="menu-signin"
               class="font-11 color-gray2-dark">
                Already registered? Sign in.
            </a>
        </p>

    </div>
</div>


{{-- Influencer Registration --}}
<div id="menu-signup-influencer"
     class="menu menu-box-bottom rounded-m"
     data-menu-height="535"
     data-menu-effect="menu-over">

    <div class="menu-title">
        <p class="color-highlight">Create your influencer account</p>
        <h1 class="font-24">Influencer Sign Up</h1>

        <a href="#" class="close-menu">
            <ion-icon name="close-circle"></ion-icon>
        </a>
    </div>

    <div class="content mb-0 mt-0">

        <form method="POST" action="{{ route('register') }}" class="ajax-register-form">
            @csrf

            <input type="hidden"
                   name="account_type"
                   value="influencer">

            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="person"></ion-icon>

                <input type="text"
                       name="name"
                       class="form-control"
                       id="influencer-name"
                       placeholder="Full name"
                       autocomplete="name"
                       required>

                <label for="influencer-name"
                       class="color-highlight font-11 font-500">
                    Full Name
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="at"></ion-icon>

                <input type="email"
                       name="email"
                       class="form-control"
                       id="influencer-email"
                       placeholder="Email"
                       autocomplete="email"
                       required>

                <label for="influencer-email"
                       class="color-highlight font-11 font-500">
                    Email
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="lock-closed"></ion-icon>

                <input type="password"
                       name="password"
                       class="form-control"
                       id="influencer-password"
                       placeholder="Password"
                       autocomplete="new-password"
                       required>

                <label for="influencer-password"
                       class="color-highlight font-11 font-500">
                    Password
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="lock-closed"></ion-icon>

                <input type="password"
                       name="password_confirmation"
                       class="form-control"
                       id="influencer-password-confirmation"
                       placeholder="Confirm password"
                       autocomplete="new-password"
                       required>

                <label for="influencer-password-confirmation"
                       class="color-highlight font-11 font-500">
                    Confirm Password
                </label>
            </div>

            <button type="submit"
                    class="btn btn-full btn-m shadow-l rounded-s bg-highlight font-600 w-100">
                Create Influencer Account
            </button>

        </form>

        <p class="text-center pt-3 mb-3">
            <a href="#"
               data-menu="menu-signin"
               class="font-11 color-gray2-dark">
                Already registered? Sign in.
            </a>
        </p>

    </div>
</div>


{{-- Brand Registration --}}
<div id="menu-signup-brand"
     class="menu menu-box-bottom rounded-m"
     data-menu-height="535"
     data-menu-effect="menu-over">

    <div class="menu-title">
        <p class="color-highlight">Create your brand account</p>
        <h1 class="font-24">Brand Sign Up</h1>

        <a href="#" class="close-menu">
            <ion-icon name="close-circle"></ion-icon>
        </a>
    </div>

    <div class="content mb-0 mt-0">

        <form method="POST" action="{{ route('register') }}" class="ajax-register-form">
            @csrf

            <input type="hidden"
                   name="account_type"
                   value="brand">

            {{-- No "Full Name" field here — a brand account's business
                 name IS its identity at registration; the actual contact
                 person's name is entered later, in Account Settings'
                 Contact Person section, not duplicated here. See
                 CLAUDE.md's "Brand identity: business name + contact
                 name, no separate personal name". --}}
            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="business"></ion-icon>

                <input type="text"
                       name="business_name"
                       class="form-control"
                       id="brand-business-name"
                       placeholder="Business name"
                       autocomplete="organization"
                       required>

                <label for="brand-business-name"
                       class="color-highlight font-11 font-500">
                    Business Name
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="at"></ion-icon>

                <input type="email"
                       name="email"
                       class="form-control"
                       id="brand-email"
                       placeholder="Email"
                       autocomplete="email"
                       required>

                <label for="brand-email"
                       class="color-highlight font-11 font-500">
                    Email
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-3">
                <ion-icon name="lock-closed"></ion-icon>

                <input type="password"
                       name="password"
                       class="form-control"
                       id="brand-password"
                       placeholder="Password"
                       autocomplete="new-password"
                       required>

                <label for="brand-password"
                       class="color-highlight font-11 font-500">
                    Password
                </label>
            </div>

            <div class="input-style has-borders has-icon mb-4">
                <ion-icon name="lock-closed"></ion-icon>

                <input type="password"
                       name="password_confirmation"
                       class="form-control"
                       id="brand-password-confirmation"
                       placeholder="Confirm password"
                       autocomplete="new-password"
                       required>

                <label for="brand-password-confirmation"
                       class="color-highlight font-11 font-500">
                    Confirm Password
                </label>
            </div>

            <button type="submit"
                    class="btn btn-full btn-m shadow-l rounded-s bg-blue-dark font-600 w-100">
                Create Brand Account
            </button>

        </form>

        <p class="text-center pt-3 mb-3">
            <a href="#"
               data-menu="menu-signin"
               class="font-11 color-gray2-dark">
                Already registered? Sign in.
            </a>
        </p>

    </div>
</div>


{{-- Generic Success — theme-source's "Success Box" (component-action-sheets.html,
     menu-success-2), adapted to this app's light/dark theme instead of its
     solid bg-green-dark variant. Title/body carry #menu-success-title /
     #menu-success-body ids so any flow that wants this instead of a plain
     app_success toast can set custom text before opening it (see
     brand/campaigns/offers/index.blade.php's campaign_created_offer_prompt
     handling for the first real usage) — otherwise it shows this default
     copy. Not wired to any trigger by default. --}}
<div id="menu-success"
     class="menu menu-box-bottom rounded-m"
     data-menu-height="350"
     data-menu-effect="menu-over">

    <h1 class="text-center mt-4">
        <ion-icon name="checkmark-circle" class="scale-box color-green-dark shadow-xl rounded-circle" style="width: 48px; height: 48px;"></ion-icon>
    </h1>

    <h1 class="text-center mt-3 font-700" id="menu-success-title">
        Success
    </h1>

    <p class="boxed-text-l color-theme opacity-70" id="menu-success-body">
        Your action was completed successfully.
    </p>

    <a href="#"
       class="close-menu btn btn-m btn-center-m button-s shadow-l rounded-s text-uppercase font-600 bg-green-dark color-white mb-3">
        Continue
    </a>
</div>


{{-- Generic Error --}}
<div id="menu-error"
     class="menu menu-box-bottom bg-red-dark rounded-m"
     data-menu-height="350"
     data-menu-effect="menu-over">

    <h1 class="text-center mt-4">
        <ion-icon name="close-circle" class="scale-box color-white shadow-xl rounded-circle" style="width: 48px; height: 48px;"></ion-icon>
    </h1>

    <h1 class="text-center mt-3 text-uppercase color-white font-700">
        Something went wrong
    </h1>

    <p class="boxed-text-l color-white opacity-70">
        We couldn't complete that action. Please check the information and try again.
    </p>

    <a href="#"
       class="close-menu btn btn-m btn-center-m button-s shadow-l rounded-s text-uppercase font-600 bg-white color-black mb-3">
        Try Again
    </a>
</div>


{{-- Generic Confirmation --}}
<div id="menu-confirm"
     class="menu menu-box-bottom rounded-m"
     data-menu-height="305"
     data-menu-effect="menu-over">

    <div class="menu-title">
        <ion-icon name="help-circle" class="scale-box float-start me-3 ms-3 mt-1 color-blue-dark" style="width: 48px; height: 48px;"></ion-icon>

        <p class="color-highlight">Please confirm</p>
        <h1 class="font-20" id="menu-confirm-title">Are you sure?</h1>

        <a href="#" class="close-menu">
            <ion-icon name="close-circle"></ion-icon>
        </a>
    </div>

    <div class="content mt-0">

        <p class="pe-3" id="menu-confirm-body">
            This action cannot be undone.
        </p>

        <div class="row mb-3">

            <div class="col-6">
                <a href="#"
                   class="btn close-menu btn-full btn-m bg-red-dark font-600 rounded-s">
                    No, cancel
                </a>
            </div>

            <div class="col-6">
                <a href="#"
                   id="menu-confirm-proceed-btn"
                   class="btn close-menu btn-full btn-m bg-green-dark font-600 rounded-s">
                    Yes, proceed
                </a>
            </div>

        </div>

    </div>
</div>