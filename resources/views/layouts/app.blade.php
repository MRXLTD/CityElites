<!DOCTYPE HTML>
<html lang="en">

<head>
    <meta charset="utf-8">

    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="viewport"
          content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Turbo Drive's own page cache would otherwise flash a stale,
         possibly wrong-auth-state snapshot on back-navigation — every
         page here is server-rendered and auth-gated, so a cached
         snapshot from before a login/logout/role change is actively
         wrong, not just stale-looking. --}}
    <meta name="turbo-cache-control" content="no-cache">

    <title>@yield('title', config('app.name', 'App'))</title>

    {{-- Unregisters any Service Worker + clears any Cache Storage for this
         origin, every page load — see the file itself for why this exists
         at all: custom.js (vendor) unconditionally tries to register one
         at a path that has never existed in this app, and if one ever DID
         successfully register at any earlier point, it would silently
         keep serving stale cached CSS/JS forever after, completely
         invisible to and independent of any file edit made here. Loaded
         early, before anything that could itself be served stale. --}}
    <script defer src="{{ asset_v('gfx/scripts/app-sw-cleanup.js') }}"></script>

    {{-- Turbo Drive bridge, in the order each piece actually needs:
         app-turbo-once-patch.js first (patches addEventListener before
         anything else registers a DOMContentLoaded listener), then Turbo
         itself, then the four global scripts that used to sit at the
         bottom of <body> — moved up here as `defer` so Turbo's own
         <head>-deduplication only ever executes them once per session
         instead of once per full-body-replace navigation — and finally
         app-turbo.js, which bridges the two (redispatches
         DOMContentLoaded after each Turbo navigation so those four
         scripts' real setup logic re-runs against the fresh body, plus
         the fade transition and footer-tab slide animation). See
         CLAUDE.md for the fuller history — this exact mechanism was
         built, reverted, and is being restored now that the two actual
         root causes of the bugs that triggered the revert (a
         .menu-hider DOM-position issue and a vendor transform-poisoning
         bug, both in app-theme.js/app-theme.css) turned out to be
         unrelated to Turbo itself and are already fixed independent of
         whether Turbo is present. --}}
    <script defer src="{{ asset_v('gfx/scripts/app-turbo-once-patch.js') }}"></script>
    <script defer src="{{ asset_v('gfx/scripts/turbo/turbo.umd.js') }}"></script>

    <link rel="stylesheet"
          type="text/css"
          href="{{ asset_v('gfx/styles/bootstrap.css') }}">

	<link rel="stylesheet"
      type="text/css"
      href="{{ asset_v('gfx/styles/app-theme.css') }}">

    <script type="module"
            src="{{ asset_v('gfx/scripts/ionicons/ionicons.esm.js') }}"></script>
    <script nomodule
            src="{{ asset_v('gfx/scripts/ionicons/ionicons.js') }}"></script>

    {{-- The four global scripts, relocated here from the bottom of
         <body> — see the app-turbo-once-patch.js/turbo.umd.js comment
         above for why. app-turbo.js loads last, after Turbo itself and
         after the four scripts whose DOMContentLoaded redispatch it
         drives. --}}
    <script defer src="{{ asset_v('gfx/scripts/bootstrap.min.js') }}"></script>

    {{-- Neuters AppKit's own bundled Swup AJAX-page-transition engine
         (window.Swup/window.SwupPreloadPlugin, defined by bootstrap.min.js
         above) before custom.js's own DOMContentLoaded handler gets a
         chance to construct one — see app-swup-disable.js's own top
         comment for the full root-cause writeup. Must load after
         bootstrap.min.js (which defines the real classes this overwrites)
         and before custom.js (which constructs one). --}}
    <script defer src="{{ asset_v('gfx/scripts/app-swup-disable.js') }}"></script>

    <script defer src="{{ asset_v('gfx/scripts/custom.js') }}"></script>
    <script defer src="{{ asset_v('gfx/scripts/app-theme.js') }}"></script>
    <script defer src="{{ asset_v('gfx/scripts/app-feedback.js') }}"></script>
    <script defer src="{{ asset_v('gfx/scripts/app-notifications.js') }}"></script>
    <script defer src="{{ asset_v('gfx/scripts/app-push.js') }}"></script>
    <script defer src="{{ asset_v('gfx/scripts/app-turbo.js') }}"></script>

    {{-- Visit-completion QR generate/scan libraries (components/visit-
         complete-sheet.blade.php, on the Offers/Applications/chat-thread
         pages) — loaded once here, same as every other vendor script on
         this page, specifically so Turbo's head-deduplication keeps them
         from being reloaded (and racing that component's own setup
         script) on every navigation to a page that includes that sheet.
         See that component's own comment for the full reasoning. --}}
    <script defer src="{{ asset_v('gfx/scripts/qrcode/qrcode.js') }}"></script>
    <script defer src="{{ asset_v('gfx/scripts/jsqr/jsQR.js') }}"></script>

    <link rel="manifest" href="{{ route('manifest') }}">

    <link rel="apple-touch-icon"
          sizes="180x180"
          href="{{ asset('apple-touch-icon.png') }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">

    @php
        $headingFont = config('app.font_heading');
        $bodyFont = config('app.font_body');
        $googleFonts = collect([$headingFont, $bodyFont])->filter()->unique();
    @endphp

    @if($googleFonts->isNotEmpty())
        <link rel="preconnect" href="https://fonts.googleapis.com">
        <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
        <link rel="stylesheet"
              href="https://fonts.googleapis.com/css2?{{ $googleFonts
                  ->map(fn ($font) => 'family=' . str_replace(' ', '+', $font) . ':wght@300;400;500;600;700;800;900')
                  ->implode('&') }}&display=swap">

        {{-- --font-heading/--font-body only exist when their env var is set —
             app-theme.css falls back to var(..., inherit), i.e. the default
             system font stack, whenever a variable is left undefined here. --}}
        <style>
            :root {
                @if($headingFont) --font-heading: "{{ $headingFont }}", -apple-system, sans-serif; @endif
                @if($bodyFont) --font-body: "{{ $bodyFont }}", -apple-system, sans-serif; @endif
            }
        </style>
    @endif

    @stack('styles')
</head>

@php
    $userThemeMode = auth()->check() ? auth()->user()->theme_mode : null;
    $userAccentColor = auth()->check() ? auth()->user()->accent_color : null;
@endphp

<body class="{{ $userThemeMode && $userThemeMode !== 'auto' ? 'theme-' . $userThemeMode : 'detect-theme' }}"
      data-accent="{{ $userAccentColor ?? config('app.theme_color', 'blue') }}"
      @if($userThemeMode) data-theme-mode="{{ $userThemeMode }}" @endif
      @auth
          data-authenticated
          data-notifications-since="{{ now()->toIso8601String() }}"
          data-notification-sound-enabled="{{ auth()->user()->notification_sound_enabled ? 'true' : 'false' }}"
          data-user-id="{{ auth()->id() }}"
          data-vapid-public-key="{{ config('services.webpush.public_key') }}"
      @endauth>

<div id="preloader">
    <div class="spinner-border color-highlight" role="status"></div>
</div>

<div id="page">

    {{-- Header removed per explicit user decision — it only ever carried
         an "Influencer" branding link (no hamburger/back icons, the
         right-side slot was reserved but never used), fully redundant
         with #footer-bar's own Home tab. header-auto-show made it appear
         as a bar sliding in at the top of the page on scroll, on every
         screen; removing the element here (the single shared layout)
         removes that everywhere in one change. The .header CSS rules in
         app-theme.css (glass/blur treatment, dark-mode fixes, reduced-
         transparency fallback) are left in place — they're combined
         selectors shared with #footer-bar/.menu/etc., so they're harmless
         dead weight for the .header portion specifically rather than
         something worth surgically stripping out of each one. --}}

    {{-- Mobile Footer Navigation — hidden entirely for an authenticated but
         still-onboarding user (profile not yet completed for their account
         type). Every one of the tab links below (Dashboard, Applications/
         Campaigns, Offers/Discover, Chats) sits behind the profile.completed
         middleware, so a still-visible bar during onboarding was both
         confusing (nothing it links to is actually reachable yet) and a
         real bug source: tapping any of those links 302-redirected back to
         the onboarding entry point with a flashed "please complete your
         profile" toast, on top of leaving it there to tap again. --}}
    @php
        $isOnboarding = auth()->check() && (
            (auth()->user()->account_type === 'influencer' && ! auth()->user()->influencerProfile?->profile_completed_at)
            || (auth()->user()->account_type === 'brand' && ! auth()->user()->brandProfile?->profile_completed_at)
        );
    @endphp

    @unless($isOnboarding)
	<div id="footer-bar" class="footer-bar-4">

    @guest

        <a href="#" data-menu="menu-signin">
            <ion-icon name="log-in"></ion-icon>
            <span>Log In</span>
        </a>

        <a href="#" data-menu="menu-signup">
            <ion-icon name="person-add"></ion-icon>
            <span>Sign Up</span>
        </a>

        <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active-nav' : '' }}">
            <ion-icon name="home"></ion-icon>
            <span>Home</span>
            @if(request()->routeIs('home'))<strong></strong>@endif
        </a>

        <a href="#">
            <ion-icon name="information-circle"></ion-icon>
            <span>About</span>
        </a>

        <a href="#">
            <ion-icon name="pricetag"></ion-icon>
            <span>Pricing</span>
        </a>

    @else

        <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active-nav' : '' }}">
            <ion-icon name="grid"></ion-icon>
            <span>Dashboard</span>
            @if(request()->routeIs('dashboard'))<strong></strong>@endif
        </a>

        @if(auth()->user()->account_type === 'brand')

            {{-- Brands review applicants, they don't browse offers. --}}
            <a href="{{ route('brand.applications.index') }}" class="{{ request()->routeIs('brand.applications.*') ? 'active-nav' : '' }}">
                <ion-icon name="flash-outline"></ion-icon>
                <span>Applications</span>
                @if(request()->routeIs('brand.applications.*'))<strong></strong>@endif
            </a>

            <a href="{{ route('brand.campaigns.index') }}" class="{{ request()->routeIs('brand.campaigns.*') ? 'active-nav' : '' }}">
                <ion-icon name="megaphone"></ion-icon>
                <span>Campaigns</span>
                @if(request()->routeIs('brand.campaigns.*'))<strong></strong>@endif
            </a>

        @else

            <a href="{{ route('offers.index') }}" class="{{ request()->routeIs('offers.*') ? 'active-nav' : '' }}">
                <ion-icon name="gift"></ion-icon>
                <span>Offers</span>
                @if(request()->routeIs('offers.*'))<strong></strong>@endif
            </a>

            <a href="{{ route('campaigns.discover') }}" class="{{ request()->routeIs('campaigns.*') ? 'active-nav' : '' }}">
                <ion-icon name="navigate-outline"></ion-icon>
                <span>Campaigns</span>
                @if(request()->routeIs('campaigns.*'))<strong></strong>@endif
            </a>

        @endif

        <a href="{{ route('chats.index') }}" class="{{ request()->routeIs('chats.*') ? 'active-nav' : '' }}">
            <ion-icon id="footer-chats-icon" name="{{ auth()->user()->hasUnreadMessages() ? 'mail-unread-outline' : 'mail-outline' }}"></ion-icon>
            <span>Chats</span>
            @if(request()->routeIs('chats.*'))<strong></strong>@endif
        </a>

        {{-- Hidden at the desktop breakpoint (app-theme.css) — #menu-main
             is permanently visible as the left sidebar there, so this tab
             would be a redundant, dead click target. --}}
        <a href="#" id="footer-menu-tab" data-menu="menu-main">
            <ion-icon name="menu"></ion-icon>
            <span>Menu</span>
        </a>

    @endguest

	</div>
	@endunless

	@hasSection('page_title')
		<div class="page-title page-title-fixed">
			<h1>@yield('page_title')</h1>

			{{-- Guests have no sidebar menu (it's @auth-only), so this is
			     their only appearance control. Logged-in users get it from
			     the sidebar's Dark Mode switch + Theme picker instead. --}}
			@guest
				<span class="theme-toggle-icon-wrap">
					<a href="#"
					   class="page-title-icon shadow-xl bg-theme color-theme show-on-theme-dark"
					   data-toggle-theme>
						<ion-icon name="sunny" class="color-yellow-dark"></ion-icon>
					</a>

					<a href="#"
					   class="page-title-icon shadow-xl bg-theme color-theme show-on-theme-light"
					   data-toggle-theme>
						<ion-icon name="moon"></ion-icon>
					</a>
				</span>
			@endguest
		</div>

		<div class="page-title-clear"></div>
	@endif
    {{-- Page content --}}
    <div class="page-content">

        @yield('content')

        {{-- Footer: "Influencer App" branding card, guest home page only —
             the `home` route now ONLY ever renders home.guest (a fully
             onboarded user hitting '/' is redirected straight to
             /dashboard, which is its own separate route), so this no
             longer needs the extra account_status check the old combined
             '/' route used to need. --}}
        @if(request()->routeIs('home'))
            @include('components.menu-footer')
        @endif

    </div>

    @auth
        @php
            // Rendered directly server-side rather than via the vendor's
            // own [data-menu-load] AJAX-fetch-and-inject mechanism (see
            // components/menu-main.blade.php's docblock for the full
            // reasoning) — a plain @include costs nothing extra (these
            // two values come straight off the already-loaded auth user/
            // profile), and it's always fresh on every real navigation,
            // no separate staleness/invalidation concern.
            $sidebarTitle = auth()->user()->account_type === 'brand'
                ? (auth()->user()->brandProfile?->business_name ?? auth()->user()->name)
                : auth()->user()->name;

            $sidebarImageUrl = auth()->user()->account_type === 'brand'
                ? auth()->user()->brandProfile?->profileImageUrl()
                : auth()->user()->influencerProfile?->profileImageUrl();
        @endphp

        <div id="menu-main"
             class="menu menu-box-bottom menu-box-bottom-full rounded-0"
             data-menu-width="cover"
             data-menu-height="cover">
            @include('components.menu-main', ['sidebarTitle' => $sidebarTitle, 'sidebarImageUrl' => $sidebarImageUrl])
        </div>
	@endauth

</div>

@include('components.action-sheets')

{{-- bootstrap.min.js/custom.js/app-theme.js/app-feedback.js now load as
     `defer` scripts in <head> instead — see the comment there. --}}

@include('components.otp-verification')
@include('components.feedback')
@auth
    @include('components.notifications')
@endauth

@stack('scripts')

@if (isset($errors) && $errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const message = @json($errors->first());

            if (window.AppToast) {
                AppToast.error(message);
            }
        });
    </script>
@endif

{{-- Explicitly forgotten the moment it's read, rather than relying solely
     on Laravel's automatic flash aging (which only guarantees the value
     survives exactly one further request) — makes "shown once, then truly
     gone" hold even if some other request for this same session (a
     background poll, a race between two near-simultaneous requests) also
     touches the session in between and could otherwise extend how long a
     stale message keeps resurfacing. --}}
@if (session('app_error'))
    @php $appErrorMessage = session('app_error'); session()->forget('app_error'); @endphp
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.AppToast) {
                AppToast.error(@json($appErrorMessage));
            }
        });
    </script>
@endif

@if (session('app_success'))
    @php $appSuccessMessage = session('app_success'); session()->forget('app_success'); @endphp
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.AppToast) {
                AppToast.success(@json($appSuccessMessage));
            }
        });
    </script>
@endif

@if (session('app_warning'))
    @php $appWarningMessage = session('app_warning'); session()->forget('app_warning'); @endphp
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.AppToast) {
                AppToast.warning(@json($appWarningMessage));
            }
        });
    </script>
@endif

{{-- account_status is this app's own single source of truth for "has
     this user completed OTP verification" (see CLAUDE.md's Data model
     patterns) — email_verified_at is Fortify's own column, a secondary
     write EmailVerificationService::verify() also makes, not the real
     gate. Deliberately NOT also gated on a "verification_pending"
     session flag (a since-removed earlier version of this check was) —
     that flag was only ever set at registration, never on a plain login,
     so a user who registered, left, and came back later to log in would
     never see this sheet even though account_status alone already
     correctly says they're unverified. account_status is always fetched
     fresh from the DB per request, so there's no stale-session risk in
     dropping the extra flag. EnsureEmailVerified additionally blocks
     every other route server-side for the same account_status < 1
     check, so this script is the thing that actually shows the (now
     non-dismissable) sheet on the page that middleware bounces back to. --}}
@if (auth()->check() && auth()->user()->account_status < 1)
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            setTimeout(function () {
                const menu = document.getElementById('menu-otp');
                const hider = document.querySelector('.menu-hider');

                if (!menu || !hider) {
                    console.error('OTP menu could not be found.');
                    return;
                }

                document.querySelectorAll('.menu-active').forEach(function (element) {
                    element.classList.remove('menu-active');
                });

                menu.classList.add('menu-active');
                hider.classList.add('menu-active');
            }, 500);
        });
    </script>
@endif

</body>
</html>