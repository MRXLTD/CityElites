<!DOCTYPE HTML>
<html lang="en">

<head>
    <meta charset="utf-8">

    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="viewport"
          content="width=device-width, initial-scale=1, minimum-scale=1, maximum-scale=1, user-scalable=no, viewport-fit=cover">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- This app has real auth-gated, per-request-fresh server rendering on
         almost every screen (EnsureProfileCompleted, account_status checks,
         brand ownership guards, etc.) — Turbo's default instant-preview-
         from-cache behavior could flash a stale/previously-authenticated
         snapshot on back-navigation (e.g. right after logout). Disabling
         its page cache trades a little perceived snappiness on back/forward
         for correctness here, app-wide. --}}
    <meta name="turbo-cache-control" content="no-cache">

    <title>@yield('title', config('app.name', 'App'))</title>

    @php
        /*
         * Cache-busting for this app's own gfx/ CSS/JS — none of it is
         * served with an explicit Cache-Control header (confirmed via
         * curl against the live server: only Last-Modified/ETag), so
         * without something forcing the URL itself to change, a browser
         * can keep serving an old cached copy indefinitely after an edit
         * here, with no reliable way to tell from this end whether
         * what's being tested live is actually current — confirmed
         * during this project's Turbo Drive work, where a live devtools
         * inspection showed CSS properties from several edits ago still
         * active. Appending the file's own mtime as a query string makes
         * every edit change the URL, which forces a real fetch on next
         * load — no vendor build step needed for this, just filemtime().
         */
        $assetVersion = fn (string $path) => asset($path) . '?v=' . filemtime(public_path($path));
    @endphp

    {{-- Must be the very first script in <head>, before Turbo and before
         every other script — see the file itself for the full reasoning.
         In short: it makes every page-specific inline <script>'s
         DOMContentLoaded registration self-remove after firing once per
         visit, so app-turbo.js's redispatch mechanism (below) doesn't
         re-fire an ever-growing pile of stale listeners from every page
         visited earlier in the session. --}}
    <script defer src="{{ $assetVersion('gfx/scripts/app-turbo-once-patch.js') }}"></script>

    {{-- Unregisters any Service Worker + clears any Cache Storage for this
         origin, every page load — see the file itself for why this exists
         at all: custom.js (vendor) unconditionally tries to register one
         at a path that has never existed in this app, and if one ever DID
         successfully register at any earlier point, it would silently
         keep serving stale cached CSS/JS forever after, completely
         invisible to and independent of any file edit made here. Loaded
         right after the once-patch, before anything that could itself be
         served stale. --}}
    <script defer src="{{ $assetVersion('gfx/scripts/app-sw-cleanup.js') }}"></script>

    {{-- Must load before custom.js — see the file itself. Root-caused a
         real bug this session: custom.js references an Swup page-transition
         library that was never actually loaded anywhere in this app,
         throwing every time its own DOMContentLoaded callback runs and
         silently aborting the rest of that callback, including the
         statement right after it that recreates .menu-hider — which is
         why sheets (most visibly brand/campaigns/edit.blade.php's
         auto-opening wizard) could randomly fail to open depending on
         timing. --}}
    <script defer src="{{ $assetVersion('gfx/scripts/app-swup-stub.js') }}"></script>

    <link rel="stylesheet"
          type="text/css"
          href="{{ $assetVersion('gfx/styles/bootstrap.css') }}">

	<link rel="stylesheet"
      type="text/css"
      href="{{ $assetVersion('gfx/styles/app-theme.css') }}">

    <script type="module"
            src="{{ $assetVersion('gfx/scripts/ionicons/ionicons.esm.js') }}"></script>
    <script nomodule
            src="{{ $assetVersion('gfx/scripts/ionicons/ionicons.js') }}"></script>

    {{-- ============================================================
         TURBO DRIVE — persistent app shell, fade-transition navigation
         ============================================================
         Self-hosted (public/gfx/scripts/turbo/turbo.umd.js, this is a PWA —
         no CDN scripts), loaded here in <head> deliberately, alongside every
         other script this app already treats as "global, run once" (see the
         big comment block below, next to the other script tags, for why
         they all moved here together). `defer` keeps this from blocking
         first paint while still guaranteeing it's active before
         DOMContentLoaded/any possible user click. --}}
    <script defer src="{{ $assetVersion('gfx/scripts/turbo/turbo.umd.js') }}"></script>

    {{-- ============================================================
         Global, run-ONCE app scripts — moved here from the bottom of
         <body> specifically for Turbo Drive compatibility. This is not a
         cosmetic reshuffle: Turbo's PageRenderer swaps <body> wholesale on
         every navigation (document.body.replaceWith(...)) and unconditionally
         re-executes (recreates + re-runs) every <script> found in that new
         body, every single time — by design, so each page's OWN inline
         <script> block (wizard/edit-form logic etc.) keeps behaving exactly
         like a fresh full page load, which is what those already assume.
         <head> scripts behave oppositely: Turbo diffs the new page's <head>
         against the current one by exact outerHTML and only executes
         elements NOT already present — so an identical <script src="...">
         tag, unchanged across every page, runs exactly ONCE for the whole
         browsing session, no matter how many Turbo navigations happen
         after it. That's the behavior these four actually need: vendor
         custom.js and this app's own bootstrap.min.js/app-theme.js/
         app-feedback.js all register their real interactivity via
         `document.addEventListener('DOMContentLoaded', ...)` — if any of
         them re-ran on every navigation (i.e. stayed in <body>), each
         re-run would call `.addEventListener(...)` again on every element
         it touches, STACKING a duplicate listener on top of the previous
         one forever, compounding with every screen change (double-firing
         clicks, double POSTs, etc.) — confirmed by reading Turbo's actual
         renderer source (HeadSnapshot.getScriptElementsNotInSnapshot /
         PageRenderer.activateNewBodyScriptElements) rather than assumed.
         Moving them to <head> makes that duplication structurally
         impossible: the listener-registration code inside them now only
         ever executes once, period.

         That still leaves those four scripts' setup logic needing to
         re-run against each new page's fresh body content (OTP inputs,
         ajax-registration forms, MutationObservers watching document.body
         itself, and — the one entirely off-limits-to-edit vendor file,
         custom.js — its per-element (not delegated) [data-menu]/
         [data-toggle-theme]/etc. click binding, which has to rebind to
         whatever fresh triggers exist on each new page). gfx/scripts/
         app-turbo.js (loaded right after these, same reasoning) handles
         exactly that: it re-dispatches a synthetic DOMContentLoaded event
         on `document` after every Turbo navigation. Since the listener
         REGISTRATION above only ever happens once (head-dedup), redispatching
         the EVENT simply re-invokes that one already-registered callback
         again — never registers a second one — so this is safe by
         construction, not just by care. --}}
    <script defer src="{{ $assetVersion('gfx/scripts/bootstrap.min.js') }}"></script>
    <script defer src="{{ $assetVersion('gfx/scripts/custom.js') }}"></script>
    <script defer src="{{ $assetVersion('gfx/scripts/app-theme.js') }}"></script>
    <script defer src="{{ $assetVersion('gfx/scripts/app-feedback.js') }}"></script>
    <script defer src="{{ $assetVersion('gfx/scripts/app-turbo.js') }}"></script>

    <link rel="manifest"
          href="{{ asset('gfx/_manifest.json') }}">

    <link rel="apple-touch-icon"
          sizes="180x180"
          href="{{ asset('gfx/app/icons/icon-192x192.png') }}">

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
      @auth data-authenticated @endauth>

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

    {{-- Mobile Footer Navigation --}}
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

        <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'active-nav' : '' }}">
            <ion-icon name="home"></ion-icon>
            <span>Dashboard</span>
            @if(request()->routeIs('home'))<strong></strong>@endif
        </a>

        @if(auth()->user()->account_type === 'brand')

            {{-- Brands review applicants, they don't browse offers — see
                 Offer application (influencer-side) / Offer management
                 (brand-side) in CLAUDE.md's "not started yet" list; this
                 tab is a placeholder until that's built, same as Offers
                 below is for influencers. --}}
            <a href="#">
                <ion-icon name="gift"></ion-icon>
                <span>Applications</span>
            </a>

            <a href="{{ route('brand.campaigns.index') }}" class="{{ request()->routeIs('brand.campaigns.*') ? 'active-nav' : '' }}">
                <ion-icon name="grid"></ion-icon>
                <span>Campaigns</span>
                @if(request()->routeIs('brand.campaigns.*'))<strong></strong>@endif
            </a>

        @else

            <a href="#">
                <ion-icon name="gift"></ion-icon>
                <span>Offers</span>
            </a>

            <a href="#">
                <ion-icon name="grid"></ion-icon>
                <span>Campaigns</span>
            </a>

        @endif

        <a href="#">
            <ion-icon name="chatbox-ellipses"></ion-icon>
            <span>Chats</span>
        </a>

        <a href="#" data-menu="menu-main">
            <ion-icon name="menu"></ion-icon>
            <span>Menu</span>
        </a>

    @endguest

	</div>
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
             matches routes/web.php's home closure's own guest-vs-dashboard
             condition exactly, since home.guest/home.brand/home.influencer
             all share the single `home` route name. --}}
        @if(request()->routeIs('home') && ! (auth()->check() && auth()->user()->account_status === 1))
            @include('components.menu-footer')
        @endif

    </div>

    {{-- Page-specific action sheets (campaign wizard, add-offer wizard,
         campaign-edit sheet, etc.) push their markup here via
         @push('sheets')/@endpush instead of being @include'd directly
         inside @section('content') — keeps them OUT of .page-content's
         DOM subtree entirely (siblings of it, same as the footer bar,
         sidebar, and global action-sheets below), rather than nested
         inside it. They're all position:fixed already so this never
         affected their on-screen position, but it matters for stacking:
         .page-content is what Turbo's fade transition toggles opacity on
         (see that rule's own comment further up), and a sheet nested
         inside an opacity-animating ancestor is exactly the kind of setup
         that's caused compositing/z-index grief earlier in this file's
         history — keeping every sheet as a plain sibling of it removes
         that risk structurally instead of patching around it. --}}
    @stack('sheets')

    @auth
    <div id="menu-main"
         class="menu menu-box-right rounded-0"
         data-menu-load="{{ route('menu.main') }}"
         data-menu-width="280">
    </div>

    <div id="menu-colors"
         class="menu menu-box-bottom rounded-m"
         data-menu-load="{{ route('menu.colors') }}"
         data-menu-height="520">
    </div>
	@endauth

</div>

@include('components.action-sheets')

{{-- bootstrap.min.js / custom.js / app-theme.js / app-feedback.js / app-turbo.js
     all moved to <head> — see the big comment up there for why. --}}

@include('components.otp-verification')
@include('components.feedback')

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

@if (session('app_error'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.AppToast) {
                AppToast.error(@json(session('app_error')));
            }
        });
    </script>
@endif

@if (session('app_success'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.AppToast) {
                AppToast.success(@json(session('app_success')));
            }
        });
    </script>
@endif

@if (session('app_warning'))
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (window.AppToast) {
                AppToast.warning(@json(session('app_warning')));
            }
        });
    </script>
@endif

@if (auth()->check() && !auth()->user()->email_verified_at && session('verification_pending'))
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