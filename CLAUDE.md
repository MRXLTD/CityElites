# Influencer — Project Context

Read this fully before doing any work. This file is the persistent memory for
this project across chat sessions — keep it updated as the project evolves
(update it directly whenever a major feature lands, an architectural decision
changes, or a new phase of work begins).

## What this is

A marketplace connecting hospitality/lifestyle **Brands** with verified
**Influencers** for collaborations paid in comped experiences, cash, or both.
Brands post offers across one or more physical locations; influencers who meet
eligibility criteria (follower count, niche, platform) apply; brand
accepts/declines/chats; both sides agree a visit date; brand scans the
influencer's QR code on-site to mark it complete. Two collaboration types:
**Advertisement** (brand-scripted, needs brand approval before posting) and
**Review** (brand may suggest talking points, influencer has full creative
control). Premium/selective positioning — explicitly NOT a coupon app.

The full original product spec (roles, verification flow, qualification
engine, application/chat/QR workflow, payment types) came from ChatGPT
planning conversations, not from code — **none of the campaign/offer/chat/QR
system exists in code yet**. Everything built so far is registration and
onboarding for both account types (influencer and brand). If you need the
full original spec, ask the user — it's not stored anywhere in this repo.

## Stack & environment

- Laravel 13.25, PHP 8.3.33, PostgreSQL 10.23, Plesk-hosted VPS (AlmaLinux 8.10)
- Domain: `influencer.labs.international`; project path on disk:
  `/var/www/vhosts/server.woop.cc/influencer/pwa` (note: this is nested one
  level under `/influencer/`, not directly at the domain's original path)
- Git repo initialized 2026-08-14 (`git init` + baseline commit "Baseline
  before Liquid Glass redesign", squashing in everything that existed
  before that point). Use it normally from here on — real commits, real
  history — this is no longer an uncommitted-working-tree project.
- Auth: Laravel Fortify (registration, login, password reset, 2FA scaffolding
  present but unused). Custom 4-digit email OTP verification on top (own
  tables/service, not Fortify's built-in verification).
- Frontend: **AppKit** — a purchased Bootstrap + vanilla-JS mobile-app HTML
  theme. Assets live under `public/gfx/`. Source reference files (full HTML
  examples of every component/page) live in `theme-source/` at the project
  root — **when building any new screen, check theme-source first and ask the
  user which file to use as the basis** before designing UI from scratch.
- No React/Vue/build step for the frontend — Blade + vanilla JS + `fetch()`,
  matching AppKit's own architecture.

## Hard UI/UX conventions (established by explicit user decisions — do not
deviate without asking)

- **Feedback**: all success/error/warning messages are AppKit **toasts**
  (`AppToast.success/error/warning(...)`, `components/feedback.blade.php` +
  `public/gfx/scripts/app-feedback.js`), always top-positioned. The one
  exception: **OTP entry stays an action-sheet**; only its *errors* become a
  toast.
- **Auth UI**: login/signup happen via **action-sheets** embedded in the main
  layout (`resources/views/components/action-sheets.blade.php`), which POST
  to Fortify's underlying `route('login')` / `route('register')`. There are
  **no standalone `/login` or `/register` pages** — Fortify's `loginView`/
  `registerView` closures just `redirect('/')`, and guests are redirected to
  `/` (not `/login`) app-wide via `redirectGuestsTo('/')` in
  `bootstrap/app.php`. Don't reintroduce dedicated auth pages.
- **Registration is AJAX, not a normal form POST** (login still is a normal
  POST, unchanged) — both registration forms carry a shared
  `ajax-register-form` class, intercepted in `app-theme.js`
  (`setupAjaxRegistration()`) so completing signup opens the OTP sheet
  (`#menu-otp`) directly, client-side, with no page redirect in between.
  This works because Fortify's `RegisteredUserController`, for a
  JSON-accepting request, returns a bare `201` with an **empty body** —
  not a redirect (see
  `vendor/laravel/fortify/src/Http/Responses/RegisterResponse.php`) —
  so don't try to `response.json()`-parse the success path, only the
  error path (standard 422 `{message, errors}`). The OTP sheet's email
  display (`#otp-email`) gets its text from the just-typed email client-
  side, since the sheet was already server-rendered for a guest (blank)
  before the user became authenticated. `layouts/app.blade.php`'s older
  `verification_pending`-session-flag + full-page-load mechanism is still
  there untouched, as the fallback for a user who closes the sheet and
  comes back later still unverified — don't remove it.
- **Text field style**: AppKit "Modern Fields" (`input-style has-borders
  has-icon`) is the standard for ALL text inputs app-wide, including the
  action-sheet auth forms. Every text field should have a leading icon
  (e.g. `person`, `at`, `call`, `star`, `location` — filled Ionicons, see
  the Ionicons convention entry below for why these aren't `-outline`).
  Only apply the `validate-field` class + check/✕ icons when AppKit's
  built-in regex for that input `type` attribute is actually appropriate
  (it validates by HTML `type=`, not by our intent — e.g. its `type="tel"`
  regex is a rigid US 10-digit format and will always show ✕ for
  international `+`-prefixed numbers, so the phone field must NOT use
  `validate-field`).
- Checkboxes/radios use AppKit's `form-check icon-check` pattern with two
  `<ion-icon>` layers (unchecked/checked icon pair). "Round style 4" =
  `ellipse-outline` / `checkmark-circle`. Square outline style =
  `square-outline` / `checkbox`.
- Selection UI (niches, audience segments) stays checkbox-only — no icons
  added there, that's reserved for actual text inputs.
- Social usernames: field shows an `at-outline` icon representing `@`;
  users type the handle WITHOUT `@`; strip any leading `@` client-side if
  they type one anyway. Don't require or validate a leading `@`.
- Phone numbers: must start with `+` — this is enforced live as the user
  types (see below), not just validated on submit; strip whitespace (spaces
  only, not dashes/parens) before saving, both client-side (JS) and
  server-side (controller, as a safety net) so stored numbers are uniform.
- Checkbox/radio rows (AppKit's `.form-check` pattern) must be clickable
  anywhere in the row, not just precisely on the tiny input — this is
  handled **globally**, once, via a delegated `click` listener on
  `document` in `public/gfx/scripts/app-theme.js` (search for "CHECKBOX /
  RADIO ROW CLICK DELEGATION"). It auto-covers any current or future
  `.form-check` element, including ones created dynamically after page
  load — don't re-implement this per-screen, it already applies app-wide.
- Toasts (`components/feedback.blade.php`) have an explicit CSS override
  (in a `<style>` block in that same file) because AppKit's `toast-tiny`
  sizing/border-radius is designed for very short 1-3 word messages and
  distorts into a rounded blob for full-sentence messages. If you add new
  toast variants, make sure they inherit/match that override.
- **Visual design system: Apple "Liquid Glass" (iOS 26-era), light + dark.**
  All of it lives in `public/gfx/styles/app-theme.css` (grown from a small
  file into the app's whole design-system override layer) and
  `public/gfx/scripts/app-theme.js`. **Never edit the vendor
  `bootstrap.css`/`custom.js` directly** — they're huge/minified/vendor-
  owned; every visual decision is an override in `app-theme.css` targeting
  AppKit's existing classes, which is also the project's actual revert
  path (delete the override, vendor look returns). Two-layer model: content
  (cards/backgrounds, AppKit's existing `theme-light`/`theme-dark` colours,
  left alone) vs. glass/chrome (header, `#footer-bar`, `.menu` — which
  covers every action-sheet/side-menu/OTP sheet since they're all `.menu`
  elements underneath — `.tab-controls`, `.modal-content`, toasts,
  snackbars, notifications: translucent `backdrop-filter: blur(20px)
  saturate(180%)`, restoring/adding glass in **both** modes; AppKit's own
  dark-mode CSS had flattened several of these to an opaque `#21252a` and
  never dark-themed `.modal-content` at all). Pill buttons/badges, iOS-style
  `.form-range` sliders (thumb white+shadow, track fill via a `--range-fill`
  custom property the slider's own JS sets — see the pattern in
  `profile/socials.blade.php`), accent-aware pagination/progress bars.
  Respects `prefers-reduced-transparency` and `prefers-contrast: more`.
- **Accent colour + appearance (light/dark/auto) are user preferences,
  persisted per-account**, not just `localStorage`: `theme_mode` (auto/
  light/dark, default `auto`) and `accent_color` (10 iOS system-colour
  swatches — blue/purple/pink/red/orange/yellow/green/teal/indigo/gray,
  default `blue`) columns on `users`. Picker UI is
  `resources/views/components/menu-colors.blade.php` (opened from Menu →
  Theme; the old dead-end `data-menu="menu-colors"` link in
  `menu-main.blade.php` now actually works, and the redundant binary
  dark-mode switch that used to sit next to it was removed — Auto/Light/
  Dark now lives only in that one picker). Changing either swatch fires a
  fire-and-forget `POST /preferences/theme`
  (`ThemePreferenceController@update`) for authenticated users; guests
  still get `localStorage`-only persistence. `layouts/app.blade.php`
  renders the authenticated user's saved `data-theme-mode`/`data-accent`
  server-side on `<body>` so it's correct on first paint on any device —
  don't reintroduce a client-only flash-of-default-theme for logged-in
  users. Accent hex values are Apple's real system colours (verified
  against actual shipped UIKit fallback constants, not guessed) — if you
  ever need to add/change a swatch, don't hand-pick a hex, look it up.
- **Icons are Ionicons, not FontAwesome** (switched this session — every
  `<i class="fa...">` in the app was migrated to `<ion-icon name="...">`;
  zero FontAwesome references remain, `public/gfx/fonts/` was deleted).
  Self-hosted (not CDN — this is a PWA) under
  `public/gfx/scripts/ionicons/`: `ionicons.esm.js`/`ionicons.js` loaded
  from `layouts/app.blade.php`'s `<head>` as `<script type="module">` +
  `<script nomodule>` (both required, that's Ionicons' own no-bundler
  pattern), plus one `.svg` per icon actually used, under
  `public/gfx/scripts/ionicons/svg/`. **When you use a new icon that
  isn't already in that `svg/` folder, you must fetch its SVG file
  yourself** (e.g. `curl https://unpkg.com/ionicons@7.4.0/dist/ionicons/svg/{name}.svg
  -o public/gfx/scripts/ionicons/svg/{name}.svg`) — `<ion-icon>` fetches
  its SVG lazily at runtime relative to the script, so a missing file
  means a silently blank icon, not an error.
  **Icon style: filled/solid by default**, not `-outline` — matches the
  weight of the original FontAwesome icons here (which were almost all
  solid, not FA's "regular" weight). The one exception is the checkbox
  pair (`square-outline`/`ellipse-outline` unchecked, `checkbox`/
  `checkmark-circle` checked), which genuinely was FA's outline "regular"
  weight originally. Don't default to `-outline` names for anything new
  without a specific reason — it reads as visibly thinner/smaller than
  this app's established icon weight.
  **Sizing gotchas that cost several rounds of live-screenshot fixes,
  read this before touching any icon CSS:**
  1. Vendor `bootstrap.css` sizes/positions icons all over the app via
     bare `i` type-selectors (`#footer-bar a i`, `.list-custom-small a
     i:first-child`/`:last-child`, `.icon-check i`, `.input-style.has-icon
     i:first-child`, `.icon-xs i`, dark-mode icon colors, etc.) — none
     match `<ion-icon>`, so switching the tag silently drops all of that
     sizing/positioning unless restated. Every such rule for a component
     this app actually uses is re-declared for `ion-icon` in
     `public/gfx/styles/app-theme.css` (search "Ionicons replacing
     FontAwesome") — if you add a component from `theme-source` using an
     icon in a pattern not already covered there, find the matching
     `i`-selector rule in `bootstrap.css` and replicate it, don't assume
     it'll just work.
  2. **Don't copy a vendor `i`-rule's `width`/`height` value onto
     `ion-icon` assuming it's the icon's visual size.** FontAwesome icons
     are text glyphs — a vendor `width` was very often just a
     text-centering trick (a box wider than the glyph + `text-align:
     center`), with the actual rendered glyph size coming from an
     unrelated `font-size`/inherited value. `<ion-icon>` is a replaced SVG
     element — `width`/`height` directly set what you see, full stop.
     Copying a centering-trick width to `ion-icon` visibly shrinks it
     (this is exactly what happened to the Modern Fields input icons the
     first time). For anything that isn't a real visual size, use
     explicit sizing (~16-22px is the range used throughout this app) +
     `left`/`transform`-based positioning instead of a vendor width.
  3. **`.icon`/`.icon-xs` (menu-footer's social/share buttons) has no
     size of its own** — `display:inline-block`, no width/height — it
     wraps tightly around whatever size its child icon renders at. FA's
     `width:38px` on the *child* glyph was therefore the real size of the
     visible colored circle too (with the actual character rendering
     smaller inside via `font-size`, leaving visible padding). Giving
     `ion-icon` a plain small width/height with no padding collapses the
     whole container down with it. Fix used everywhere this pattern shows
     up (`.icon-xs`, `.list-custom-small`'s sidebar badges): small
     width/height (the actual glyph size) + `padding` so
     `width + padding*2` reproduces the original total visual size
     (Ionicons uses `box-sizing: content-box`, so this adds up exactly).
  4. `ion-icon` needs `vertical-align: middle` (set globally) — without
     it, the standard inline-block "descender gap" browsers reserve below
     inline content pushes icons visibly high/off-center inside anything
     that wraps or centers around them. No effect on `position: absolute`
     icons (input fields, checkboxes).
  5. **The bottom tab bar is `footer-bar-4`, not `footer-bar-6`** (switched
     in a later chat) — icon-only (vendor hides the `<span>` label via
     `.footer-bar-4 span{display:none!important}`), active tab marked by
     a flat accent-coloured circle behind the icon (`.active-nav` + an
     empty `<strong></strong>` child), not a raised center FAB — the old
     `.circle-nav` class/CSS is dead, unused anywhere in the app now,
     don't reintroduce it. Re-centering a now-label-less icon meant
     overriding vendor's `#footer-bar a { padding-top: 12px }`, which
     needs `!important` on the class-based override — `#footer-bar a` is
     an ID selector and always outranks a class selector regardless of
     source order, so a plain `.footer-bar-4 a { padding-top: 0 }`
     silently loses and the icon renders visibly below true-center. Same
     trap as the dark-mode `#footer-bar` specificity issue documented
     further down in `app-theme.css` itself (search "MORE specific than
     the bare selectors") — watch for it whenever overriding anything
     selected by `#footer-bar` (an ID) from a class-based rule.
  6. **`.icon-m`/`.icon-xxl`** (dashboard stat-circle icons, activity-row
     badges, the brand "Your Location" pin badge) have the exact same
     "no size of its own" issue as `.icon-xs` in #3 — vendor's
     `.icon-m i{width:45px}` / `.icon-xxl i{width:60px}` only match `i`,
     never `<ion-icon>`, so these silently fell back to the bare 20x20
     default with no padding: small, and pinned to the container's top
     edge instead of centered in the tile. Same fix, same proportions:
     `.icon-m ion-icon` is 21px + 12px padding (=45), `.icon-xxl ion-icon`
     is 28px + 16px padding (=60). `.icon-s`/`.icon-l`/`.icon-xl` aren't
     covered yet — give them the same treatment if a future screen uses
     them.
  7. **`.list-custom-small a ion-icon:last-child`** (the trailing chevron
     in `menu-main.blade.php`'s Navigation/Settings rows) has no vertical
     position set anywhere — harmless for FA's floated text glyph, whose
     own line-height happened to land close enough, but a bare
     `<ion-icon>` with no such baseline rendered flush against the row's
     top edge instead of centered. Fixed with `margin-top: 20px` to match
     the leading badge icon's own `margin-top: 10px` (on its 30px-tall
     box) — both land on the same y=25px vertical center. If the leading
     badge's size/margin ever changes, recompute this to match it.
- **Pinch-to-zoom is disabled app-wide** (explicit user decision). Three
  layers, meant to stay together — don't remove one assuming the others
  cover it, they each catch different browsers/versions: the `viewport`
  meta carries `user-scalable=no` alongside the existing `maximum-scale=1`/
  `minimum-scale=1` (`layouts/app.blade.php`); `html, body { touch-action:
  pan-x pan-y; }` in `app-theme.css` backs it up, since recent iOS Safari
  ignores the meta-tag approach for accessibility reasons; and
  `app-theme.js` adds a JS fallback (blocks `gesturestart`/`gesturechange`/
  `gestureend` plus any multi-touch `touchmove`) for whatever neither of
  those catches.
- **Headings/body font is configurable via `.env`**: `APP_FONT_HEADING`/
  `APP_FONT_BODY` (`config/app.php`) — set either to a Google Font family
  name and `layouts/app.blade.php`'s `<head>` loads it and exposes
  `--font-heading`/`--font-body` CSS vars; `app-theme.css` applies them via
  `var(--font-x, inherit)` (headings, and separately AppKit's other
  hardcoded `"Inter"` usages — buttons, menu rows, tab controls — as the
  "body" group), so leaving both blank falls back to the default
  `-apple-system`/San Francisco look with zero Google Fonts request.
  **Live default: headings = `Sora`, body = `Inter`.** Don't hardcode a
  font-family anywhere else — route any future "use font X here" request
  through these two variables.

## Data model patterns (important gotcha)

Several models were created with Laravel's *default* table-name convention
(e.g. `InfluencerSocial` → `influencer_socials`) but the actual migrations
used different names (`influencer_social_accounts`,
`influencer_content_niches`, `influencer_audience_segments`). **This has bitten
us repeatedly** — every one of these needed an explicit `protected $table =
'...'` override. If a relation throws "relation does not exist" or a
"BadMethodCallException", check the model's actual table against
`Schema::getColumns('table_name')` before assuming the code is otherwise
correct. Also check `php artisan tinker` in a **fresh session** if a method
that's clearly in the file "doesn't exist" — stale PsySH process state has
caused false alarms before.

Locations are a **shared, provider-agnostic table** (`locations`: name,
country, country_code, admin_area, latitude, longitude, population, provider,
external_id — unique on `provider`+`external_id`). Populated via
`php artisan locations:import <cities-file> <country-file>`
(`app/Console/Commands/ImportLocations.php`), fed from GeoNames'
`cities15000.txt` + `countryInfo.txt` (population ≥ 15,000, ~34k rows,
idempotent re-import via upsert). Influencers attach up to 3 **cities** via
this table — this stays GeoNames-only, deliberately: city search fires on
every keystroke across every influencer, and the local imported table serves
that for free/unlimited/zero-latency, which a live third-party API shouldn't
be asked to do.

**Brand addresses use LocationIQ**, decided and implemented (not just
researched) — `LOCATIONIQ_KEY` is live in `.env`/`.env.example`, exposed via
`config('services.locationiq.key')`. `app/Services/LocationIqService.php`
wraps LocationIQ's `/v1/autocomplete` endpoint server-side only (the key
never reaches the client) and is called from
`BrandOnboardingController@searchLocation`. This is a deliberately separate
path from the influencer city search above: LocationIQ is used only for the
much lower-volume brand case (one geocode per brand location, not per
keystroke per user), where its actual value-add — house number/road/postcode,
which GeoNames doesn't have — matters. Brand addresses live in their own
**`brand_locations`** table (`brand_profile_id`, `formatted_address`,
`address_line1`, `city`, `admin_area`, `country`, `country_code`,
`postal_code`, `latitude`/`longitude` as `decimal:7`, `provider` default
`'locationiq'`, `external_id` = LocationIQ's `place_id`) rather than reusing
the shared `locations` table — kept separate because it holds precise
addresses, not city rows.

**Cross-provider geo-matching (for future campaign/offer search):**
influencer locations (GeoNames city centroids) and brand locations (LocationIQ
precise points) come from different providers, but both are real WGS84
lat/long, which is the actual interchange format — this was discussed
explicitly with the user and is a non-issue as long as future matching is
**distance/radius-based (haversine on lat/long)**, not string/name-equality
based across the two providers' place names. Keep this constraint in mind
when campaign/offer matching gets designed.

`InfluencerProfile` relations use dedicated pivot-like models
(`InfluencerLocation`, `InfluencerSocial`, `InfluencerNiche`,
`InfluencerAudience`) rather than `belongsToMany` — keep this pattern for any
new relations. `account_status` on `users`: 0 = registered, 1 = email+OTP
verified (set by `EmailVerificationService::verify()`, was a real bug where
this never got set — check it still works if you touch that service),
2 = admin-reviewed. `account_level`: 0 = standard, 1 reserved for a future
"1M+ followers" badge (not yet implemented/derived).

## Current build status

**Done & verified working (tested live in browser + via Tinker):**
- Registration (Influencer/Brand choice via `account_type`), 4-digit email
  OTP verification, login/logout — all via action-sheets.
- Influencer onboarding, 3 steps, each with its own route, saves
  progressively, Back preserves data:
  1. **About You** (`/profile/complete`) — a single **Full Name** field
     (pre-filled from registration, editable; the separate Surname field
     was removed this chat — see "Brand onboarding" below for why) +
     known-as/phone, live city search+pills (up to 3, via
     `/locations/search`).
  2. **Your Presence** (`/influencer/onboarding/socials`) — Instagram/TikTok/
     Facebook/X/YouTube checkboxes, follower range slider (2K–1M step 1K,
     "More than 1M" toggle switches to 1M–50M step 50K, value shown live
     above slider, no tooltips), min 1 platform required.
  3. **Your Content** (`/influencer/onboarding/content`) — 15 niches (14
     original + "Arts") round-checkbox max 6 (rest grey out), 5 audience
     segments multi-select, **Complete** sets `profile_completed_at`,
     redirects home with a flashed success toast.
- `EnsureProfileCompleted` middleware gates influencer routes until
  `profile_completed_at` is set; allowlists `profile.complete` and
  `influencer.onboarding.*`. Now also gates brand routes symmetrically —
  see "Brand onboarding" below.
- Home (`/`) is accessible to guests (shows the AppKit welcome/login/signup
  CTA) and to authenticated users.

All three onboarding steps and their UI polish are **fully done** as of this
writing — tested live end-to-end in the browser (real account `hi@marex.co`
completed the whole flow, data verified in the DB) and every field/icon/
validation-behavior request from that test round has been applied:
- Every text field across onboarding + the action-sheet auth forms uses
  AppKit Modern Fields (`has-borders has-icon`) with an appropriate leading
  icon (Name/Surname `person`, Known As `star`, Phone `call`, social
  username `at`, location search `location`, auth email `at`, password
  `lock-closed`) — icon names are filled Ionicons as of this session's
  FontAwesome migration, see the hard UI/UX convention entry above for the
  filled-vs-outline reasoning and the sizing gotchas.
- Phone field has no check/✕ validation icons (AppKit's built-in `type="tel"`
  regex doesn't understand `+`-prefixed international numbers — don't
  re-add `validate-field` to it).
- Social username fields don't require/show `@` in the value — the icon
  conveys it; a leading `@` is stripped both client- and server-side if
  typed anyway.
- Phone whitespace is stripped both client- and server-side before saving.
- Phone field auto-inserts and protects a leading `+` as the user types
  (can't be backspaced away, works with paste/autofill too) — see the
  `input` listener on `#phone` in `profile/complete.blade.php`.
- Checkbox/radio rows are clickable anywhere in the row (see global JS
  convention above), not just on the small input itself.

**Confirmed working live by the user (real browser test), everything in
this section is done — no known open bugs in the influencer onboarding
flow:** registration → OTP → all 3 onboarding steps → completion redirect;
the checkbox/radio row-click fix; the toast shape/sizing fix; the toast
show/hide fix (an earlier version of the shape fix used
`display:flex !important` on bare toast IDs, which bypassed Bootstrap's
`.show`-class toggle and made all four toasts, including the
never-triggered "Information" one, permanently visible — fixed by scoping
to `#id.show` in `components/feedback.blade.php`).

**Liquid Glass redesign + Ionicons migration (this chat) — done, live-
tested extensively by the user via multiple rounds of real browser/
screenshot feedback, not just a code-level check.** Every screen restyled
to Apple's "Liquid Glass" material language, light + dark (see the hard
UI/UX convention entries above for design tokens, which components got
glass, the accent/appearance persistence architecture, and the full
Ionicons icon-system detail). Migration
`2026_08_14_090000_add_theme_preferences_to_users_table` ran successfully
and is confirmed working live (accent/appearance persist correctly across
logout/login). Bugs the user actually found live and that got fixed in
this same chat, in case any regress: dark-mode chrome losing translucency
(specificity bug, AppKit's own dark-mode rule outranked the glass
override), the Sign In button being hardcoded green instead of the
accent color, several button labels typed in literal caps in the markup
(not fixable via a CSS `text-transform` rule, needed the actual text
changed), the sidebar's Dark Mode switch reading "off" regardless of
actual theme (stale `NodeList` captured before the sidebar's
`data-menu-load` AJAX content existed — `app-theme.js` now queries fresh
+ uses a `MutationObserver`), and — the biggest source of back-and-forth —
Ionicons rendering too small/filling their colored tiles/sitting
off-center, root-caused to real mechanical differences between
FontAwesome glyphs and `<ion-icon>`'s replaced-SVG box model (see the
Ionicons convention entry above; don't re-discover these the hard way).
Current button-color state: primary CTAs use `bg-highlight` (follows the
accent swatch); the Brand-flow's "I'm a Brand" choice button is
`border-highlight`/`color-highlight` (outline style, matching Home's
Get Started/Log In filled/outline pairing) while "Create Brand Account"
(the actual submit button) stays `bg-blue-dark`, CSS-overridden in
`app-theme.css` to also follow the accent swatch exactly rather than a
hardcoded blue; semantic success/error/confirm buttons (green/red) were
deliberately left alone as correct as-is.
`resources/views/welcome.blade.php` was found to be **unused Laravel
default scaffold** (Tailwind boilerplate, references `route('login')`/
`/dashboard`) — no route in `routes/web.php` renders it; the actual guest
landing page is `home.blade.php`. It was excluded from the redesign and
left as-is; if a future chat wonders why it looks untouched, that's why.
Also, per later feedback in this same chat: bottom tab-bar labels and the
app's small text links (Forgot Password, Create Account, Sign In links,
footer Privacy/Terms/Contact, Resend Code) were bumped from 10-11px to
13px to match body text and the sidebar menu — scoped to actual `<a>`
tags (+ the one `.btn-link` button), not the underlying `font-10`/
`font-11` utility classes generally, since those also style non-link text
(floating field labels, section headers) that should stay as designed.
Input field text (16px) was deliberately left alone — already bigger than
the 13px reference, so "increase to match" didn't apply there.

**Brand registration + onboarding (built this chat) — code-level/Tinker
verified only, NOT yet a real browser pass by the user; hand back for live
testing before treating this as done the way influencer onboarding is:**
- Brand signup (`menu-signup-brand` in `action-sheets.blade.php`) now
  collects **Full Name** (contact person, maps to `users.name` — mirrors
  the influencer form exactly, so `users.name` means "the person's name"
  consistently across both account types) + **Business Name** (maps to the
  new `brand_profiles.business_name`, not `users.name`) + email + password.
  This was a deliberate schema correction: previously the brand form's only
  name field was the business name itself, stored directly on `users.name`
  — now `CreateNewUser` (`app/Actions/Fortify/CreateNewUser.php`) creates
  the `User` + `BrandProfile` together in one DB transaction.
- New tables/models: `brand_profiles` (`user_id`, `business_name`,
  `profile_completed_at`) and `brand_locations` (see "Data model patterns"
  above) — `BrandProfile`/`BrandLocation` models, `User::brandProfile()`
  hasOne, mirroring the `InfluencerProfile`/`InfluencerLocation` pattern.
- Brand onboarding is a **single step**: Location
  (`/brand/onboarding/location`, `BrandOnboardingController`) — address
  search-as-you-type via LocationIQ (server-side proxied through
  `@searchLocation` so the key stays server-only), select-a-result UX
  mirroring the influencer city-search pattern in `profile/complete.blade.php`
  (no interactive map/pin-drag — out of scope for this pass), confirm card,
  **Complete Setup** saves to `brand_locations` and sets
  `brand_profiles.profile_completed_at`, redirects home with a flashed
  success toast.
- **Single location only, by explicit user decision** — multiple
  locations (chains/multi-branch) are planned as a future **paid pricing
  tier**, not part of this build. `brand_locations` can already hold more
  than one row per `brand_profile_id` (no DB uniqueness constraint); the
  single-location cap today is purely app-level (`updateLocation` deletes
  any existing row before creating the new one) — so unlocking multiple
  locations later should be a controller/UI change, not a schema migration.
- `EnsureProfileCompleted` middleware extended with a brand branch
  symmetric to the influencer one, allowlisting `brand.onboarding.*` +
  `menu.main`, redirecting everything else to
  `brand.onboarding.location` until `brand_profiles.profile_completed_at`
  is set.
- **Deliberately deferred** (explicit user decision, mirrors how influencer
  profile-photo upload was also deferred): business category/industry,
  description/bio, website/social links, logo upload. These become the
  future brand profile-edit page's job, not onboarding's — onboarding is
  intentionally minimal (name/business name/email/password at signup +
  location).

**Three home pages (built this chat) — live-tested once by the user (real
screenshots, not just Tinker), who found several icon-alignment bugs; those
are now fixed at the code level but the FIXES themselves have NOT been
re-confirmed live yet — hand back for one more live pass before treating
this as fully done the way influencer onboarding is:**
- `/` (route `home`, still a single route/name) now renders one of three
  views depending on auth state, decided in the route closure in
  `routes/web.php`: `home.guest` (guests, and anyone authenticated but not
  yet OTP-verified — `account_status !== 1`), `home.influencer`, or
  `home.brand` (both require `account_status === 1`; by the time that's
  true `EnsureProfileCompleted` has already forced onboarding to finish,
  so these two views can assume a fully completed profile). Views live in
  `resources/views/home/` (`guest.blade.php`, `influencer.blade.php`,
  `brand.blade.php`) — the old single `resources/views/home.blade.php` was
  deleted, its guest content moved into `home/guest.blade.php`, including
  the untouched `verification_pending`-OTP-sheet-reopen script block (see
  the AJAX-registration convention entry above — don't drop this again).
- `home/guest.blade.php` is based on `theme-source/index.html`'s pattern
  of stacked full-bleed image cards (hero tagline, "For Influencers", "For
  Brands"), reusing the existing Get Started/Log In CTA card, plus a "How
  It Works" 4-step list (Apply → Chat → Visit → Scan to Complete) and a
  short "premium, not a coupon app" positioning card. Background images
  are `public/gfx/images/travel/*.jpg` (shipped AppKit stock photography,
  picked for hospitality/lifestyle fit) via inline
  `style="background-image:url(...)"` on `.card[data-card-height]` — same
  cover/position mechanics as the vendor `bg-N` classes, just not one of
  the predefined ones.
- `home/influencer.blade.php` and `home/brand.blade.php` are both based on
  `theme-source/page-dashboard.html`'s card layout (hero stats banner, 2x2
  quick-stat grid, progress-bar + circular-stat card pair, notifications
  list, recent-activity list, a recommended/top-applicants list, a
  featured-offer/campaign card). Per this chat's explicit instruction the
  numbers throughout are **placeholder demo content** (applications,
  earnings, reach, approval rate, etc. — none of this is backed by real
  aggregates, since the campaign/offer system doesn't exist yet). The one
  exception is the closing card on each — "Your Profile" (influencer:
  real cities/platforms/niches from `influencerProfile`) and "Your
  Location" (brand: real `brandProfile->locations()->first()`) — which
  render actual DB data, not demo content. No chart library is loaded
  anywhere in this app (`page-dashboard.html`'s `dashboard-chart` canvas
  needs Chart.js, which was never added), so the dashboard chart card from
  the reference template was deliberately left out rather than adding a
  new frontend dependency for it.
- **Bottom tab bar switched from `footer-bar-6` to `footer-bar-4`**
  (explicit user instruction), in `layouts/app.blade.php` + new rules in
  `app-theme.css` (search "footer-bar-4"). This is a real design change,
  not just a class rename: `footer-bar-4` is vendor's icon-only tab bar
  (`.footer-bar-4 span{display:none!important}` hides labels) with the
  active tab marked by a plain flat accent-coloured circle behind the icon
  (`.active-nav` + an empty `<strong></strong>`), not `footer-bar-6`'s
  raised center FAB button — so the old `circle-nav` class/CSS is gone
  entirely (no page uses it anymore; grep clean). Active-tab detection is
  now dynamic (`request()->routeIs('home')`), not a hardcoded class,
  since which tab is "current" now depends on the page. Auth bar order is
  exactly what the user specified: **Dashboard, Offers, Campaigns,
  Messages, Menu** (was Offers/Messages/Campaigns/Profile/Menu — note
  "Profile" was dropped and "Dashboard" added, since the bottom bar's
  first slot is now literally the new dashboard route). Guest bar
  unchanged in content (Log In/Sign Up/Home/About/Pricing), just
  restyled. Two new Ionicons SVGs were fetched for this chat's cards/nav:
  `calendar`, `qr-code` (both filled, matching the app's icon-weight
  convention).
- **Live-test round found four icon-alignment bugs, all fixed in
  `app-theme.css`** (see the Ionicons sizing-gotchas entry above, items
  5-7, for the full technical explanation of each — worth reading before
  touching any of this CSS again): footer-bar-4 icons sitting too low
  (an `!important`-specificity trap, not just a wrong value), the
  Recent-Activity/stat-circle/location-pin icons (`.icon-m`/`.icon-xxl`
  badges) rendering small and top-pinned instead of centered in their
  tile, and the sidebar Navigation/Settings chevrons
  (`.list-custom-small a ion-icon:last-child`) sitting flush against the
  row's top edge instead of centered.

**Pinch-to-zoom disabled app-wide (this chat)** — explicit user request,
unrelated to the home pages work above. Three layers together (see the
Hard UI/UX conventions entry above for the full breakdown): viewport meta
`user-scalable=no`, CSS `touch-action: pan-x pan-y`, and a JS fallback in
`app-theme.js` for iOS Safari's `gesture*` events. Code-level verified
(served correctly, no syntax errors) but not yet live-tested on an actual
touchscreen device — worth a real pinch-gesture check on the next live
pass too.

**Campaign creation (brand-side) — built this chat, code-level/Tinker
verified only, NOT yet a real browser pass by the user; hand back for
live testing before treating this as done the way influencer onboarding
is.** The Campaign/Offer relationship was decided explicitly with the
user at the start of this chat (not assumed): **a Campaign contains
multiple Offers** — Campaign is a lightweight umbrella (name,
description, cover image, featured flag, capacity mode); each Offer
under it carries its own collaboration type, payment terms, eligibility,
and slot count (so one campaign can bundle e.g. an "IG Story" offer and a
"TikTok Video" offer with different terms). This chat's wizard creates a
Campaign together with its **first** Offer in one flow (a campaign with
zero offers isn't useful yet) — adding further offers to an existing
campaign is explicitly deferred to a future chat.
- New tables/models: `campaigns` (`brand_profile_id`, `name`,
  `description`, `feature_image`, `is_featured`, `starts_at`/`ends_at`,
  `capacity_mode` enum `campaign`/`offer`, `total_slots`, `status`) and
  `offers` (`campaign_id`, `name`, `description`, `collaboration_type`
  enum `advertisement`/`review`, `brand_brief`, `payment_type` enum
  `cash`/`comped`/`both`, `cash_amount`, `comped_description`, `slots`,
  `min_followers`, `allow_ineligible_to_apply`, `application_deadline`,
  `visit_window_start`/`visit_window_end`) — plus `offer_niches` and
  `offer_platforms`, both real pivot-as-model tables (not
  `belongsToMany`) following the `InfluencerNiche`/`InfluencerSocial`
  pattern; `offer_niches` reuses the existing `content_niches` lookup
  table, `offer_platforms.platform` is a plain string validated against
  `in:instagram,tiktok,youtube,facebook,x` (same convention as
  `InfluencerSocial`, no DB enum/lookup table). `BrandProfile` gained a
  `campaigns()` hasMany.
- **Capacity is a brand choice made at campaign creation**: either one
  shared slot pool at the Campaign level (`total_slots`) or independent
  slots per Offer (`offers.slots`) — for now, since only one Offer exists
  per Campaign, this mostly matters once multi-offer campaigns are built.
- **Eligibility enforcement is soft, by explicit user decision**: this
  chat only stores the eligibility data (niches, min followers,
  platforms, `allow_ineligible_to_apply`) — the influencer-facing
  greyscale/no-apply/separate-section behavior described by the user is
  entirely deferred to the discovery chat below, not built yet.
- `CampaignController` (`app/Http/Controllers/CampaignController.php`):
  `index()` (brand's own campaigns, grid list) and `store()` (creates
  Campaign + Offer + niche/platform pivot rows in one `DB::transaction`,
  JSON `{success,message,redirect}` response, same convention as
  `BrandOnboardingController`). Routes `brand.campaigns.index` /
  `brand.campaigns.store`, brand-only (guarded via `abort_unless` in the
  controller, not middleware — any authenticated+onboarded user can hit
  the route, but only brands pass the guard).
- `resources/views/brand/campaigns/index.blade.php` — grid list
  (`theme-source/page-store-listing.html`'s grid variant), a "+"
  page-title icon button opens the wizard, empty state uses an `undraw`
  SVG illustration.
- `resources/views/components/campaign-wizard.blade.php` — a 5-step
  full-screen cover-menu wizard, the **first use of AppKit's
  `menu-wizard-step-N` / `data-menu-height="cover"` pattern anywhere in
  this app** (built from scratch off `theme-source/page-form-wizard-1.html`
  — confirmed via research that step-to-step navigation is pure vendor
  `data-menu` click behavior, no custom JS needed for that part). Steps:
  Campaign Basics (name/description/cover image/featured), Offer Basics
  (name/description/collaboration type/brief), Payment & Capacity
  (payment type + conditional cash/comped fields, capacity mode +
  conditional slot count), Eligibility (niches — reusing
  `profile/content.blade.php`'s round-checkbox pattern, min-followers
  slider — reusing `profile/socials.blade.php`'s `--range-fill` pattern,
  platform checkboxes, allow-ineligible checkbox), Dates & Review
  (deadline/visit window + a live summary + Publish). Submits once at the
  end via a manually-built JSON `fetch()` POST (same pattern as
  `brand/onboarding/location.blade.php`), not a native multi-part form —
  there's no file upload involved.
- **No file-upload pipeline exists in this app** (confirmed still true
  this chat — zero `multipart`/`Storage::`/`$request->file()` usage
  anywhere), so campaign cover images are **chosen from a curated set of
  10 bundled stock photos** in `public/gfx/images/pictures/`
  (`CampaignController::STOCK_IMAGES`), not uploaded — same deferred-
  upload precedent as profile photo/brand logo. Swapping this for real
  upload later is a future enhancement, not a blocker.
- Footer tab bar's and the sidebar's "Campaigns" links (both previously
  dead `href="#"` placeholders) now point to `brand.campaigns.index` for
  brand users only (influencers still get `href="#"` — their Campaigns
  destination is the discovery chat below). `home/brand.blade.php`'s
  hardcoded `"2 Campaigns"` stat and static "Your Top Campaign" card now
  show real data (mirroring the existing "Your Location" real-data
  pattern), with an empty state when a brand has no campaigns yet.
- Four new Ionicons fetched this chat: `add` (the "+" wizard-launch
  button), `document-text`, `wallet`, `gift`.
- Verified: `php artisan migrate` ran clean, `php -l` on every new PHP
  file, and a Tinker smoke test created a disposable brand user/profile
  (rolled back after, no data persisted) exercising both `capacity_mode`
  branches end-to-end plus direct `Validator::make()` checks against the
  controller's actual validation ruleset (required_if branching, invalid
  platform, invalid feature_image all correctly rejected). **Not yet
  live-browser-tested** — the 5-step wizard's navigation, conditional
  field show/hide JS, and the grid list page need a real pass across
  light/dark theme and at least one accent color before this is "done"
  the way influencer onboarding is.

**Follow-up fixes/additions to Campaign creation, same feature area,
after the first live pass surfaced issues — still not live-re-tested
after these changes:**
- **Bottom tab bar icons changed** (explicit user instruction, applies
  app-wide not just to Campaigns): Offers → `gift`, Campaigns → `grid`,
  Messages → `chatbox-ellipses`; Home/Menu unchanged. The influencer/brand
  icon branching on the Offers tab was removed since both now use the
  same `gift` icon (no functional difference left to branch on).
- **Bug: wizard steps didn't scroll** — root cause was AppKit's own
  `.card-style{overflow:hidden}` + `.card-top`/`.card-bottom` being
  `position:absolute`-pinned to the card's top/bottom edges: fine for the
  vendor demo's 2-field steps, but silently clips anything taller (all 5
  of our steps). Fixed with a scoped override (`.wizard-step-card
  .card-top{bottom:130px;overflow-y:auto}`, search "scrollable step
  content" in `app-theme.css`) rather than touching `.card-top`/
  `.card-bottom` globally, since those are also used elsewhere
  (`home/brand.blade.php` cards, `menu-main.blade.php`'s close icon) in
  ways that depend on the default absolute-pinned behavior.
- **Bug: the "+" button on the campaigns list page did nothing** — a
  plain naming mismatch, `data-menu="menu-campaign-wizard-step-1"` on the
  trigger vs. the wizard's actual `id="menu-wizard-step-1"`. Fixed by
  correcting the trigger's `data-menu` value. Worth double-checking
  trigger/target `data-menu`/`id` pairs by hand anywhere new AppKit
  `menu`-overlay markup gets added — nothing catches this mismatch at
  build time, it just silently does nothing on click.
- **New `offers.guests_allowed` column** (unsignedInteger, default 0,
  `0` explicitly means "influencer only, no plus-ones" — not a sentinel
  for "unset") — added via a new migration
  (`2026_08_14_140000_add_guests_allowed_to_offers_table.php`) rather
  than editing the already-migrated `create_offers_table` one. UI is
  `theme-source/component-inputs.html`'s stepper widget (step 3, next to
  Slot Availability) rebuilt with Ionicons (`remove`/`add`) instead of
  FontAwesome. **Gotcha if this pattern gets reused elsewhere:** vendor
  `custom.js` wires `.stepper-add`/`.stepper-sub` clicks with a blind
  `value = +value + 1` / `-1` — zero min/max clamping despite the
  `<input>` carrying real `min`/`max` attributes — so every stepper needs
  its own supplementary click listener (see the `clampGuestsInput()`
  pattern in `campaign-wizard.blade.php`) or values can go negative /
  unbounded.
- **Niches/audience/platforms reskinned to `theme-source/page-interests.html`'s
  pill-tag pattern**, explicit user instruction, in all four places that
  use them: influencer onboarding's `profile/content.blade.php` (both
  Content Niches — 6-max cap logic unchanged, still works, only the visual
  changed — and Audience segments) and the campaign wizard's step 4
  (Content Niches, Platforms Required). Vendor's `.interest-check` CSS
  drives its checked/unchecked icon swap off FontAwesome's `.fa`/`.fab`/
  `.fas`/`.far` classes, which `<ion-icon>` never matches, so none of that
  logic applied — reimplemented from scratch against two explicitly-
  classed sibling `ion-icon`s (`interest-check-default`/
  `interest-check-checked`, search "Interest-check pills" in
  `app-theme.css`) instead of relying on vendor's selectors. Also swapped
  vendor's hardcoded checked-state color (`#4a89dc`) for `var(--accent-
  active)`, consistent with every other "follows the accent swatch"
  button/control in this app. Each niche got a specific representative
  icon (`$nicheIcons`/`$wizardNicheIcons` maps in the two Blade files —
  keep these two maps in sync if a niche's icon ever changes, they're
  currently duplicated rather than shared since one lives in an
  onboarding view and the other in a wizard component); platforms use
  each platform's real logo icon (`logo-instagram`/`logo-tiktok`/
  `logo-facebook`/`logo-x`/`logo-youtube` — Ionicons does have a real
  `logo-x`, no `logo-twitter` fallback needed); audience segments (plain
  age brackets, no natural per-item icon) all share one `people` icon,
  differentiated only by label text.
- 21 more Ionicons fetched this round: `grid`, `chatbox-ellipses`,
  `remove`, `shirt`, `musical-notes`, `barbell`, `sparkles`, `cafe`,
  `airplane`, `restaurant`, `compass`, `globe`, `film`, `hardware-chip`,
  `leaf`, `happy`, `color-palette`, `logo-instagram`, `logo-tiktok`,
  `logo-youtube`, `logo-x`.
- Verified: every touched/new PHP file passed `php -l`; both heavily-
  edited Blade views were compiled AND fully **rendered** (not just
  syntax-checked) with real DB data in a rolled-back Tinker transaction
  to catch runtime errors — confirmed exactly 15 niche pills, 5 platform
  pills, and 5 audience pills render in each location, the corrected
  plus-button `data-menu` target is present in the rendered HTML, and
  `guests_allowed` round-trips through `Validator::make()` correctly
  (`0` passes, negative values correctly rejected). **Still not
  live-browser-tested** — scrolling behavior, the pill visuals in both
  themes/accents, and the stepper's actual touch/click feel all need a
  real pass.

**Third follow-up round — a genuine Blade compiler bug this time, plus
two smaller fixes, found from the user's first real live pass:**
- **Bug: the wizard rendered as literally-visible raw Blade syntax**
  (`@for(...)`, `{{ $var }}`, even `{{-- comments --}}` showing up as
  page text) — root cause confirmed by directly inspecting Blade's
  compiled output: **mixing the parenthesized inline form of `@php`
  (`@php($currentStep = 1)`) with the block form (`@php ... @endphp`,
  used elsewhere in the same file for the niche/platform icon maps)
  breaks Blade's compiler for the *entire rest of the file* from that
  point on** — confirmed via a minimal isolated reproduction
  (`@php($x=1)` alone compiles fine; the same line followed later in the
  same string by any `@php...@endphp` block does not: the paren-form's
  own `@php` becomes a broken, unclosed `<?php(...)` with no `?>`, and
  everything after it stops having its directives compiled at all). Fix
  was mechanical: converted all five `@php($currentStep = N)` occurrences
  to the block form (`@php $currentStep = N; @endphp`), verified by
  re-inspecting the compiled output directly (`app('blade.compiler')
  ->compileString(...)`) and by a full HTTP-kernel-level request to
  `/brand/campaigns`, not just `php -l`/`view:cache` compiling silently
  (which is exactly what missed this the first time — `php -l` and
  Blade's `compileString()` never *throw* here, they just silently
  produce broken output, so the only reliable check is inspecting the
  actual compiled string or rendered HTML). **Rule of thumb going
  forward: never mix `@php(...)` (paren form) with `@php ... @endphp`
  (block form) in the same Blade file — pick one style per file. This
  codebase's other multi-`@php`-block files (e.g. this same
  `campaign-wizard.blade.php`, `profile/content.blade.php`) now
  consistently use block form only.**
- **Bug: reopening the wizard after closing it shows it heavily
  blurred** — not independently reproduced/confirmed visually (no
  browser access this session), but root-caused by strong circumstantial
  evidence: every AppKit `.menu` sheet already combines `backdrop-filter:
  blur(20px)` with a `transform`-based show/hide transition (vendor
  CSS), which is a known WebKit/Safari compositing-layer bug class —
  repeated transform-triggered re-composites of a backdrop-filtered
  fixed element can fail to re-rasterize the blur correctly. This app's
  other sheets (login/signup/OTP) apparently don't hit it in practice,
  but the wizard is a much heavier case (five full-viewport `.menu`
  elements alternately transformed on/off-screen, each with its own
  internally-scrolling `.card-top` from the scroll fix above — nested
  scrolling inside a backdrop-filtered ancestor is part of the same known
  bug class). Applied the standard mitigation — forcing each step's
  `.wizard-step-card` onto its own stable GPU compositing layer via
  `transform: translateZ(0)` + `backface-visibility: hidden` (search
  "stuck/compounding blur on reopen" in `app-theme.css`) — scoped to
  `.wizard-step-card` only so it can't touch any other already-working
  sheet. **This one specifically needs the user's live confirmation** —
  unlike the other fixes in this round, there was no way to verify it
  server-side.
- **Removed the "Influencer App / Connect influencers and brands..."
  branding card** (`components/menu-footer.blade.php`) from every page
  except the guest home page, per explicit user request. It used to be
  `@include`d unconditionally in `layouts/app.blade.php` for every page
  extending the layout; now gated behind
  `request()->routeIs('home') && ! (auth()->check() && auth()->user()
  ->account_status === 1)` — deliberately mirroring `routes/web.php`'s
  own `home` closure condition verbatim, since `home.guest`/
  `home.brand`/`home.influencer` all share the single `home` route name
  and there's no other clean signal in the layout for "which of the
  three home views rendered." Verified correct for all three states
  (guest, verified brand, unverified account) via direct condition
  testing — **note for future Tinker testing in this repo:
  `User::create(['account_status' => 1, ...])` silently does nothing,
  `account_status` is deliberately excluded from `User`'s fillable
  attributes (real code lives in `#[Fillable(...)]` on the class, not a
  `$fillable` property) since it must only ever be set through
  `EmailVerificationService::verify()` — set it via `$user->account_status
  = 1; $user->save();` after creation instead, or the account will
  silently behave as unverified in any test.**
- Verified: `php -l` and Blade compile-string checks on both touched
  files, a full HTTP-kernel request to `/brand/campaigns` confirming no
  raw Blade syntax leaks through anymore, and the footer-visibility
  condition tested directly for guest/verified-brand/unverified-account.
  `php artisan view:clear` was run to drop the stale compiled-view cache
  from before the `@php` fix (compiled views live in
  `storage/framework/views/`, owned by whichever OS user last triggered
  compilation — this project's real site runs php-fpm as a Plesk-managed
  site user, not root, so compiled cache files created via root-run
  Tinker sessions and the live site can end up with mismatched
  ownership; if a future chat sees Blade changes not taking effect on
  the live site, `view:clear` run as root is the fix, since root can
  delete any file regardless of owner).

**Fourth follow-up round — Safari-mobile-specific bugs plus more UI-pattern
work, found from the user's second live pass (this time on an actual iOS
device, not just desktop browsers):**
- **Bug: interest-check pill icons rendered huge, overlapping the label
  text.** Root cause: Ionicons' shadow-DOM forces
  `box-sizing: content-box !important` on every `<ion-icon>` — completely
  unoverridable from page CSS — so my `box-sizing: border-box` was a
  total no-op, and `width:40px` (meant as the *total* box) rendered the
  glyph itself at 40px, with `padding:11px` adding another 22px on top
  (content-box adds padding outside the declared size) for a real
  ~62px footprint. Same mechanical mistake the `.icon-xs`/`.icon-m`/
  `.icon-xxl` gotchas already documented above warn about — fixed by
  following that same established formula (`width`/`height` = actual
  glyph size, not total box) but even more simply here: switched to
  `top:50%; transform:translateY(-50%)` centering (matching
  `.input-style.has-icon ion-icon:first-child`'s pattern) instead of a
  padding-box trick at all, with `width:18px;height:18px`.
- **Bug: wizard still fully blurred on reopen, previous fix (this same
  round, above) didn't work.** Root cause, found by tracing the actual
  DOM: `backdrop-filter`/`--glass-blur` and the show/hide `transform`
  both live on the parent `.menu` element (`#menu-wizard-step-N`
  itself), but the earlier fix promoted `.wizard-step-card` — a
  `bg-transparent`, non-transformed child div — to its own GPU layer.
  Added a new `.wizard-menu-step` class directly on each step's `.menu`
  root div (alongside `.menu-box-left`/`.menu-box-right`) — but the
  *first* attempt at the fix there (`transform: translateZ(0)`) caused
  a second, worse bug reported on the very next live pass: **the whole
  wizard broke — opening Campaigns jumped straight to step 5, and
  Close/Back appeared to do nothing.** Root cause: `transform` isn't
  additive across separate CSS rules on the same element — vendor's
  `.menu-box-left`/`.menu-box-right` already use `transform:
  translate3d(...)` on this exact element for its off/on-screen show-
  hide positioning, and since `app-theme.css` loads after
  `bootstrap.css` with equal selector specificity, my later rule was
  silently *replacing* vendor's off-screen transform with `translateZ(0)`
  (= no offset at all) rather than combining with it — pinning all 5
  fixed-position steps permanently on-screen simultaneously regardless
  of `.menu-active`, with step 5 (last in the DOM) painted on top of the
  rest, and Close/Back correctly toggling `.menu-active` but having no
  transform left to actually move anything. **Fixed for real this time**
  by swapping `.wizard-menu-step` to `will-change: transform` instead —
  a hint, not a value, so it can't conflict with vendor's own transform
  while still getting the GPU-layer promotion this was after. Keep this
  distinction in mind for any future "force a GPU layer" fix: it's only
  safe to set `transform: translateZ(0)` directly on an element that
  doesn't already rely on `transform` for something else (`.wizard-
  step-card` is fine, it's just a static card); anywhere the vendor
  theme already uses `transform` for positioning/animation, use
  `will-change: transform` instead. The `.wizard-step-card` rule was
  left in place too (harmless, no conflict there) but the real fix is
  on the parent `.menu` now.
  **Update, next live pass: `will-change: transform` alone turned out
  too weak a hint — the reopen-blur came back.** Switched
  `.wizard-menu-step` to `opacity: .999 !important` instead (needs
  `!important` since vendor's `.menu{opacity:1 !important}` otherwise
  wins outright) — a real non-1 opacity value unconditionally forces
  WebKit to allocate the element its own compositing layer (needed for
  correct alpha blending), a much stronger guarantee than a `will-change`
  hint, and since opacity isn't a property vendor uses for this
  element's positioning (only `transform` is), there's no repeat of the
  "silently overwrites vendor's value" conflict that broke the wizard
  entirely last round. 0.999 vs 1 is not perceptible. **Still not
  confirmed live as of this note** — hand back for one more check.
- **Bug: Next/Back slide direction felt random.** The 5 steps originally
  alternated `menu-box-left`/`menu-box-right` per the theme-source demo's
  own aesthetic choice (just to show off both transition variants), with
  no relationship to "forward" vs "backward" — and since every middle
  step (2-4) is reachable via both a Next click (from the step before)
  AND a Back click (from the step after), no static per-step class
  could ever give direction-aware sliding on its own anyway. Fixed with
  a small JS layer (search "Consistent slide direction" in
  `campaign-wizard.blade.php`): all 5 steps now share one base class
  (`menu-box-right`) in the Blade markup, and a capture-phase click
  listener on every Next/Back/`+`-open trigger swaps the *target* step's
  class to `menu-box-right` (Next) or `menu-box-left` (Back) immediately
  before vendor's own `[data-menu]` handler reads it and starts the
  transition — with the swap done via a momentary `transition:none` +
  forced reflow, so the off-screen repositioning itself doesn't visibly
  animate before the real slide-in does. Capture phase matters here:
  it's what guarantees this runs before vendor's bubble-phase handler
  regardless of script-load order.
- **Per-step required-field validation added**, blocking each step's
  Next button (same capture-phase mechanism as the slide-direction fix,
  combined into one listener per trigger — see `forwardTrigger()`) until
  that step's own required fields are filled, mirroring
  `CampaignController::store()`'s actual server-side rules so a step
  can't be "completed" client-side with data the server would reject
  anyway: step 1 needs a campaign name, step 2 an offer name, step 3
  needs a cash amount and/or comped description depending on which
  Payment Type is selected, step 4 needs at least one niche and one
  platform selected. Step 5 has no required fields of its own (dates are
  all optional) so it isn't gated. Back buttons are never gated — going
  back doesn't "complete" anything.
- Verified: `php -l` on both touched files, a full Tinker render
  confirming all 9 new trigger IDs (`wizard-open-trigger` through
  `step5-back`) and all 7 new JS function names are present in the
  actual rendered HTML, all 5 steps correctly share the
  `menu-box-right` base class in markup (0 leftover `menu-box-left`),
  and a brace/paren balance check on the full extracted `<script>`
  block. No Node.js available in this environment to run a real JS
  parser/linter — this is a real coverage gap for anything JS-only in
  this app (nothing here would catch a genuine runtime logic bug, only
  gross syntax breakage) — worth keeping in mind for any future
  JS-heavy change in this codebase, and worth an actual live browser
  pass on this one especially given how much of it depends on exact
  event-phase/timing behavior.
- **Bug: huge empty space at the bottom of pages, Safari mobile only**
  (both installed-as-PWA and regular Safari tab; not present on Chrome/
  Firefox desktop or mobile). Root cause: `#footer-bar`'s Liquid-Glass
  "floating pill" restyle (`app-theme.css`) adds
  `margin-bottom: calc(10px + env(safe-area-inset-bottom))` on top of
  vendor's own flush-to-edge footer, but vendor's
  `.page-content{padding-bottom: 80px + env(safe-area-inset-bottom)*1.1}`
  was computed against the unmodified flush footer and has no idea about
  that extra pill margin. On Android, `env(safe-area-inset-bottom)` is
  normally `0`, so the mismatch is invisible — it only shows up where
  that value is real (notched/Dynamic-Island iPhones, Safari specifically
  resolves it; other browsers in this testing apparently didn't hit a
  device where it's non-zero). Fixed by recomputing `.page-content`'s
  padding-bottom to match the pill's actual rendered top edge:
  `90px + env(safe-area-inset-bottom)*2.1`.
- **Bug: headings ("Dashboard", "Welcome Back", "Campaign Basics") show
  a white glow/halo, Safari mobile only.** No text-shadow, drop-shadow,
  or blur `filter` rule exists anywhere targeting headings — confirmed by
  grepping both `app-theme.css` and vendor `bootstrap.css` — so this
  isn't an authored style. Best-supported explanation: Safari's subpixel-
  antialiasing/gamma handling for bold light text on very dark
  backgrounds is a well-known WebKit-specific rendering characteristic,
  distinct from Chrome/Firefox's rasterizer. Applied the standard fix —
  `-webkit-font-smoothing: antialiased` on `body` (search "bold light
  text" in `app-theme.css`). **Both this and the space-at-bottom fix are
  best-effort/well-reasoned rather than confirmed root-caused** — neither
  could be directly reproduced or verified without a real Safari
  environment, unlike the other bugs in this round which were root-caused
  with certainty (compiled output, DOM tracing). Hand back for a live
  Safari re-check specifically.
- **Slot-count fields converted from plain number inputs to the same
  stepper widget as Guests Allowed**, both now defaulting to a real
  value of `1` (not empty/placeholder) since a campaign/offer always
  needs at least one slot — `min="1" max="999"`. The three steppers now
  share one `setupStepper(inputId, min, max)` JS helper (replacing the
  bespoke `clampGuestsInput()` from earlier this round) since three
  near-identical 15-line blocks crossed the line into "worth a shared
  helper."
- **Collaboration Type and Payment Type reskinned from round icon-check
  radios to interest-check pills**, per explicit user instruction: pills
  are now the default for any selection UI in this app, with checkbox/
  radio staying only for genuine single yes/no toggles — explicitly
  named exceptions: the influencer follower-slider's "More than 1
  million" toggle, "Allow ineligible influencers to apply", and Slot
  Availability (capacity mode) all stay as-is. Collaboration Type's and
  Payment Type's longer descriptive sentences (e.g. "Advertisement —
  brand-scripted, needs your approval before posting") don't fit a
  short pill label, so they were shortened to just "Advertisement"/
  "Review" and the fuller explanation moved to a paragraph above the
  pill row (Payment Type's own three labels — "Cash"/"Comped
  Experience"/"Both" — were already short enough to use as-is). New
  icons: `megaphone` (Advertisement), `star` (Review, already had it),
  `wallet`/`gift` (Cash/Comped, already had both), `layers` (Both).
- **Live green-checkmark/red-X field validation added**, matching
  onboarding's `validate-field` pattern (`profile/complete.blade.php`'s
  Full Name field is the only prior example in this codebase) — applied
  to Campaign Name and Offer Name specifically (both `type="text"`,
  same as the onboarding precedent). **Deliberately not applied
  elsewhere**: vendor's `type="number"` regex is whole-numbers-only
  (`/^(0|[1-9]\d*)$/`, no decimals), which would incorrectly flag a
  legitimate decimal cash amount like "150.50" as invalid — same
  reasoning CLAUDE.md already documents for why the influencer phone
  field can't use this pattern either; and vendor's validation switch
  has no case for `type="date"`, so it wouldn't do anything for the
  date fields. Found and fixed a real (if minor) pre-existing bug in the
  process: vendor's check/X icon centering (`margin-top:-5px`) assumes a
  ~10px FontAwesome glyph, but this app's `<ion-icon>` defaults to 20px
  — true center is `-10px`. This makes the one existing onboarding use
  of this pattern very slightly better-centered too, not just the two
  new wizard fields.
- **Checkbox/radio rows given an explicit transparent background**
  (`.form-check.icon-check`, e.g. Slot Availability, Allow Ineligible,
  Feature This Campaign) — reported live as a solid dark pill-shaped box
  behind each row that should instead blend into the page. The exact
  source was not found despite grepping every plausible selector in
  both `bootstrap.css` and `app-theme.css` (`.form-check`, `.icon-check`,
  `.form-check-label` — none carry a `background`/`background-color`
  anywhere) — the fix (`background: transparent !important` on the row
  + label) neutralizes the symptom regardless of where it was actually
  coming from, but if it turns out NOT to fully resolve it live, the
  real source is still unidentified and needs fresh investigation (try
  browser devtools "inspect element" directly on a live affected row,
  which this session had no access to).
- Two new Ionicons fetched this round: `megaphone`, `layers`. (`calendar`/
  `qr-code`/`remove`/`remove-circle` were fetched earlier this same
  chat — `remove-circle` ended up unused and was deleted, `remove`
  is the one actually used by the stepper widgets.)
- Verified: `php -l` on every touched file, a full Tinker-rendered
  `brand.campaigns.index` (which includes the wizard) confirming the
  stepper defaults, new pill icons, `validate-field` markup, and all 5
  `wizard-menu-step` classes are present in the actual rendered HTML,
  and a CSS brace-balance sanity check on the full `app-theme.css`.
  **This missed the `.wizard-menu-step` `transform`-conflict regression
  entirely** — rendering confirms the CSS *class* is present in the
  markup, not that the CSS *rule* actually does what's intended once a
  browser applies it against vendor's own rules for the same element/
  property. No amount of `php -l`/Blade-render checking would have
  caught that bug; it needed either a real browser or manually tracing
  which vendor rules already touch the exact same CSS property on the
  exact same selector before adding a new one — worth doing that trace
  explicitly any time a fix targets an element AppKit's own vendor CSS
  already positions/animates via `transform` (`.menu`,
  `.menu-box-left/right/top/bottom`, `.menu-box-modal`, anything
  `data-menu`-driven). **Still needs a live pass** — this round leans
  more on well-reasoned fixes for bugs that couldn't be directly
  reproduced (the two Safari-specific ones, and the checkbox-background
  source) than on fully confirmed root causes, unlike earlier rounds in
  this chat.

**Fifth round — brand-side Offer management (viewing/editing/adding
offers within a campaign), plus a real timing-mode redesign. This pulls
forward part of "Offer management" from the plan below, done now at the
user's explicit direction rather than waiting for its own chat — code-
level/Tinker + HTTP-kernel verified only, NOT yet a real browser pass.**
- **Campaign/Offer split clarified by the user mid-build**: campaign
  list cards show only the campaign name + its own picture — no offer-
  derived caption (type/dates) on that screen, since a campaign can hold
  several offers with different types/dates and summarizing them there
  doesn't make sense. That summary now lives one level down, on each
  offer's own card.
- **New timing model — two modes, on both campaign creation and offer
  editing**: "date range" (any date within a window is bookable — the
  existing `visit_window_start`/`visit_window_end` columns, unchanged)
  or "specific dates" (1-5 individual dates, "+ Add Another Date" up to
  the cap). Key design decision from the user: specific-dates mode does
  **not** need new schema — each date becomes its own independent Offer
  row with `visit_window_start === visit_window_end` (a single-day
  window), created via `Campaign::createOffersFromPayload()`. A campaign
  wizard submission choosing 3 specific dates now creates 3 separate,
  individually-editable Offers, not one Offer with 3 dates. Whether an
  existing Offer is in "specific" or "range" mode is inferred purely
  from its data when editing (`start === end` → specific) — no new
  column needed for that either.
- **New shared component**: `resources/views/components/offer-timing-
  fields.blade.php` — pills for the two modes; range mode is a custom
  calendar month-grid adapted from `theme-source/page-events-cal-
  dates.html` with 2-click start/end range selection added on top
  (vendor's own version there is a static single-day picker, no range
  JS exists anywhere in this app or `custom.js`); specific mode is the
  repeatable date-field group. Exposes `window.readOfferTimingPayload()`/
  `window.validateOfferTimingFields()` so any page including it (wizard
  step 5, the add-offer flow, the edit page) can read/validate its state
  without knowing the calendar's internals. `$maxDates` is 5 for
  creation contexts, 1 for editing (an existing Offer only ever has its
  own single date to edit, no batch-creation there).
- **New `OfferController`** (`index`/`store`/`edit`/`update`, routes
  under `/brand/campaigns/{campaign}/offers`) — `store()` reuses the
  exact same `createOffersFromPayload()` as campaign creation (adding an
  offer can also produce several Offers from one submission), `update()`
  edits a single existing Offer directly (delete-then-recreate its
  niche/platform pivot rows, matching the established pattern elsewhere
  in this codebase). Slots validation reads the campaign's own already-
  decided `capacity_mode` (not re-asked) — required only when it's
  `offer`, matching the wizard's own conditional-slots UI.
- **New pages**: `brand/campaigns/offers/index.blade.php` (grid list of
  an individual campaign's offers, page-store-listing pattern — freed up
  from the campaigns list once it moved to large single-column cards —
  each card shows offer name + collaboration type + date/date-range
  caption; "+" opens the add-offer wizard); `components/add-offer-
  wizard.blade.php` (4 steps — Offer Basics/Payment & Capacity/
  Eligibility/Dates & Review — same content as the campaign wizard's
  steps 2-5 minus Campaign Basics, since the campaign already exists);
  `brand/campaigns/offers/edit.blade.php` (single-page form, not a
  wizard — editing one existing offer doesn't need a guided multi-step
  flow the way first-time creation does).
- **A real, systematic icon-sizing audit happened this round** (the user
  asked whether reverting to FontAwesome would be simpler — verified via
  research that FA Free's "regular" style is only 169 icons, skewed
  toward generic/emotion icons, and wouldn't cover this app's thematic
  icon set anyway; agreed instead to fix Ionicons systematically). Found
  and fixed a real, previously-undiagnosed bug class: **`font-size` does
  nothing on `<ion-icon>`** — sizing is controlled by `width`/`height`
  only (Ionicons' shadow-DOM locks `box-sizing:content-box !important`,
  but width/height pass through fine) — any icon relying on `font-size`
  for a *different* size than the global 20px default was silently
  stuck at 20px. Fixed 9 instances: the 5 wizard close (X) buttons
  (`font-size:24px` → actually rendering 20px), the cover-image
  checkmark badge (`font-size:20px`, numerically harmless but same wrong
  technique), and — the most visibly broken, and **not from this
  session** — 3 hero icons in `components/action-sheets.blade.php`'s
  generic success/error/confirm sheets (`font-size: 3em`, meant to be
  large ~48px prominent icons, silently stuck at tiny 20px since who
  knows how long ago that file was migrated off FontAwesome). **Rule of
  thumb going forward: never set `font-size` on `<ion-icon>` expecting
  it to control size — always `width`/`height` explicitly.** Also added
  calendar-specific icon CSS (`.cal-title-left/.cal-title-right
  ion-icon`, `.cal-selected ion-icon`) since vendor's own calendar-icon
  rule is a bare `i` selector — never matched `<ion-icon>`, same root
  cause as every other icon in this app's FontAwesome migration.
- 4 new Ionicons fetched this round: `arrow-forward`, `today`,
  `chevron-back`, `square`.
- Verified: `php -l` on every touched/new PHP and Blade file; full
  Tinker-level tests of `Campaign::createOffersFromPayload()` for both
  modes (confirmed 3 separate Offers from 3 specific dates, each with
  correctly-copied niches/platforms; confirmed 1 Offer from range mode);
  direct `Validator::make()` checks against `OfferController`'s actual
  rules (missing required slots when `capacity_mode=offer` correctly
  rejected, >5 specific dates correctly rejected); full HTTP-kernel
  requests to both the offers-index and offer-edit routes confirming
  200 responses with real data present in the rendered HTML; and — new
  this round — an actual **Node.js syntax check** (`node --check`) on
  every new/touched inline `<script>` block, extracted from the real
  Blade-rendered HTML (not the raw template, which still has unresolved
  `{{ }}` and reads as invalid JS) after discovering Plesk's Node.js
  Toolkit is already installed on this server at `/opt/plesk/node/{22,
  24}/bin/node`, just not on the default PATH — no install needed, call
  it by full path. This closes a real verification gap flagged at the
  end of the previous round (JS logic was previously only checked via
  brace-counting, which can't catch genuine syntax errors). **Still not
  live-browser-tested** — the calendar range-picker's actual touch/click
  feel, the specific-dates repeater, and the icon fixes all need a real
  pass.

**Sixth round — major rearchitecture: field ownership moved from Offer up
to Campaign, standalone campaign creation, calendar replaced with native
date inputs. All three changes were explicit user requests after the
Fifth round's live pass, not discovered bugs.** The user asked directly
which fields should live on Campaign vs Offer; the split below was
proposed and confirmed ("Yes, agreed on both. Let's gooooo") before
building:
- **Campaign now owns**: `collaboration_type`, `brand_brief`,
  `payment_type`/`cash_amount`/`comped_description`, `min_followers`,
  `allow_ineligible_to_apply`, plus the niche/platform pivots (now
  `campaign_niches`/`campaign_platforms`, replacing `offer_niches`/
  `offer_platforms` which were dropped entirely). **Offer is now purely a
  bookable date-slot**: `campaign_id`, `slots` (conditional on the
  campaign's `capacity_mode`), `guests_allowed`,
  `application_deadline`, `visit_window_start`/`visit_window_end` — no
  more name/description/collaboration_type/payment/eligibility of its
  own. Rationale: name, description, content niches, and audience/
  eligibility requirements are properties of *what's being offered*,
  which doesn't vary per date — only timing and per-date capacity do.
  Five new migrations implement this (`2026_08_14_150000` through
  `150400`): add the shared fields + `allow_ineligible_to_apply` to
  `campaigns`; create `campaign_niches`/`campaign_platforms`; drop the
  same fields from `offers`; drop `offer_niches`/`offer_platforms`
  tables outright. `OfferNiche`/`OfferPlatform` models deleted;
  `CampaignNiche`/`CampaignPlatform` added (same pivot-as-model
  convention). `Campaign::createOffersFromTiming()` replaces the old
  `createOffersFromPayload()` — same specific-dates-become-N-offers
  mechanic as before, just without any niche/platform copying since
  there's nothing left to copy per-offer.
- **Campaign creation is no longer bundled with a first Offer.**
  `campaign-wizard.blade.php` shrank from 5 steps to 4 (Campaign Basics /
  Collaboration & Payment / Eligibility / Capacity & Review — no more
  "Offer Basics" or "Dates & Review" steps) and now POSTs a flat payload
  (no `offer:` nesting) to `CampaignController::store()`, which creates
  only the Campaign (+ niche/platform pivots) and redirects straight to
  `brand.campaigns.offers.index` for the new campaign — offers get added
  from there via the (also rebuilt) `components/add-offer-wizard.blade.php`,
  now a single-step bottom sheet instead of a 4-step wizard, since all
  that's left to ask for a new offer is timing/slots/guests/deadline.
  `brand/campaigns/offers/edit.blade.php` was stripped the same way —
  down to timing + slots + guests_allowed + application_deadline only,
  with an explanatory line noting name/description/eligibility live on
  the campaign now. `brand/campaigns/offers/index.blade.php`'s cards
  changed from showing the (now-nonexistent) offer name to showing a
  formatted date/date-range label instead, and read
  `$campaign->collaboration_type` (not the offer's) for the card icon.
- **The custom calendar date-range picker was removed entirely**, per
  explicit user report ("date range selection doesn't work... It should
  be either or") that couldn't be confidently root-caused from static
  analysis alone — rather than keep guess-patching a component with a
  real interaction bug, replaced it with two plain native
  `<input type="date">` fields for range mode (From/To) alongside the
  existing specific-dates repeater for the other mode, both in a new
  shared partial, `components/offer-timing-fields.blade.php`, included
  by the campaign wizard, add-offer wizard, and offer edit page alike.
  All the old `.cal-*` CSS in `app-theme.css` was deleted (replaced with
  a one-line comment noting it was tried and removed, in case a future
  chat wonders why calendar CSS references vanished). The partial exposes
  two global JS functions, `window.readOfferTimingPayload()` and
  `window.validateOfferTimingFields()`, consumed by all three call sites
  so the read/validate logic isn't duplicated three times.
- `OfferController` simplified in step with the schema:
  `timingRules(Campaign $campaign, string $prefix, int $maxDates)` is now
  the single private validation-rule builder shared by both `store()`
  (add-offer, prefix `offer.`, max 5 dates) and `update()` (offer edit,
  no prefix, max 1 date) — `slots` is `required` only when the campaign's
  `capacity_mode` is `offer`, matching the conditional UI.
  `CampaignController::index()` now loads `ContentNiche::orderBy(...)
  ->get()` for the wizard's Eligibility step (previously loaded by the
  offer controller, now a campaign-level concern).
- `home/brand.blade.php`'s "Your Top Campaign" card had a stale
  `$topCampaignOffer->collaboration_type` reference (a field that no
  longer exists on Offer) — found during this round's verification sweep
  and fixed to read `$topCampaign->collaboration_type` instead.
- Verified: `php artisan migrate --force` ran all 5 new migrations
  clean; `php -l` on every touched/new PHP file; Tinker end-to-end tests
  covering both timing modes (specific-dates correctly producing 3
  independent Offer rows, range mode producing 1) plus direct
  `Validator::make()` checks against the new `timingRules()` output;
  HTTP-kernel-level requests to the campaigns list, offers index, and
  offer edit pages confirming 200 responses, correct field
  presence/absence in the rendered HTML (no more name/description/
  niches/platforms markup on the offer edit page), and no leaked raw
  Blade syntax; `node --check` (via Plesk's `/opt/plesk/node/24/bin/node`)
  against every rendered `<script>` block across all touched views, all
  passing. A targeted grep sweep (`$offer->collaboration_type`,
  `->offers->first()`, etc.) across `resources/views/`, `app/`, and
  `routes/web.php` confirmed no other stale offer-level-field references
  survived the migration. **None of this round's work has been
  live-browser-tested yet** — this is a bigger structural change than
  most prior rounds (schema, controllers, and five view files all moved
  together), so a full pass (campaign creation → offers list → add offer
  in both timing modes → edit an existing offer, in both `capacity_mode`
  settings) matters more than usual here before treating it as done the
  way influencer onboarding is.

**Seventh round — cover image upload/crop pipeline (first real file
upload in this app), wizard redesign to a bottom action-sheet, and deep
validation/UX polish across steps 1-2, done through many rounds of real
live testing (the user was actively uploading real photos, taking real
screenshots, and reporting exact observed behavior throughout — most of
this round is genuinely live-verified, unlike several earlier rounds
that shipped Tinker-verified-only).**

- **Wizard redesigned from full-screen cover sheets to bottom
  action-sheets**, matching theme-source/page-form-wizard-2.html's
  "Action Sheet Wizard" pattern (`menu-box-bottom menu-box-detached
  rounded-m`, a floating rounded card inset from the screen edges)
  instead of page-form-wizard-1.html's full-screen `menu-box-right`
  cover pattern used since the wizard's original build. This eliminated
  two previously-load-bearing hacks outright rather than needing new
  ones: the `.card-top`/`.card-bottom` scroll-fix (a bottom sheet just
  flows and scrolls via `.menu`'s own `overflow`, no absolute-positioned
  split needed) and the `menu-box-left`/`menu-box-right` slide-direction
  JS (bottom sheets only move on the Y axis — no "which side is this
  coming from" question left to answer). What carried over unchanged:
  the `opacity:.999` GPU-layer stabilization fix for Safari's
  stale-blur-on-reopen bug (`.wizard-menu-step`, same backdrop-filter +
  transform risk applies to `menu-box-bottom` too) — and a **new**
  `max-height: calc(100vh - 40px)` cap on that same class, since bottom
  sheets get no `data-menu-height` here (vendor's JS only sets an
  explicit height when that attribute is present) and `.menu-box-bottom`
  has no `top` offset, so unbounded content would grow the sheet up off
  the top of the screen instead of scrolling internally.
- **Cover image upload + crop — genuinely new capability, not a
  refinement of something existing.** Confirmed still true going into
  this round: zero `multipart`/`Storage::`/`$request->file()` usage
  anywhere in the app before this. The 10-stock-photo picker
  (`CampaignController::STOCK_IMAGES`) is gone entirely, replaced by:
  brand picks a photo from their device (styled `<input type="file">`,
  component-file-upload.html's hide-native-text-and-overlay-a-label
  technique, under app-specific classes rather than vendor's own
  `.upload-file` — that class has a **global** change listener
  hardcoded to a specific demo DOM structure that doesn't exist here,
  and would have misfired) → a new crop action-sheet
  (`#menu-cover-crop`) opens automatically: a 16:9 frame, drag-to-pan
  (Pointer Events, single-pointer only — doesn't conflict with the
  app-wide multi-touch pinch-zoom blocker, which only targets
  multi-touch) and a zoom slider (reusing the `--range-fill` pattern),
  with the Crop button gated by `.btn-disabled` until the framed photo
  actually fully covers the 16:9 frame (recomputed live on every
  drag/zoom, not just once) → pressing Crop uploads immediately (button
  shows "Uploading" + a spinning `sync` icon via a new `@keyframes
  spin-icon-rotate` — Bootstrap's `.spinner-border` is a div-spinner,
  not an icon rotation, so needed its own) to a new endpoint,
  `CampaignController::uploadCoverImage()`
  (`POST /brand/campaigns/cover-image`), **before the campaign itself
  exists yet** — deliberately a separate request from `store()`, since
  the wizard uploads as soon as Crop is pressed in step 1. Server-side:
  `imagecreatefromstring()` (auto-detects jpeg/png/webp/gif, one call
  instead of per-type functions) → GD crop + `imagecopyresampled()` to a
  fixed 1200×675 (exactly 16:9) → `imagewebp()` (quality 82) →
  `storage/app/public/campaigns/{uuid}.webp`. Crop rectangle is
  client-computed from natural image dimensions but re-clamped
  server-side against actual decoded image bounds — never trusts
  client-supplied geometry outright. Verified correct with real
  pixel-sampling (not just "didn't error"): uploaded a two-tone test
  image, cropped a known rectangle, decoded the resulting `.webp` and
  sampled pixels to confirm the crop boundary landed exactly where
  requested.
  - **A real, previously-undiagnosed nginx bug was found and fixed as
    part of this**, not a code bug: Plesk's nginx config for this domain
    carries `disable_symlinks if_not_owner
    "from=/var/www/vhosts/server.woop.cc"` — nginx refuses to follow a
    symlink whose *owner* differs from its target's owner. `php artisan
    storage:link` had been run as root this session, so `public/storage`
    was root-owned while `storage/app/public` (and everything under it)
    belongs to the site's actual php-fpm user — nginx silently 403'd
    every request through the symlink. This is why an uploaded image
    could be confirmed present and byte-correct via Tinker/`ls` yet still
    render as a broken image in an actual browser — the bug was only ever
    reachable from a real HTTP request, never from a Tinker-level check.
    Fixed with `chown -h` on the symlink itself (not `-h`-less, which
    would `chown` the *target* instead of the link) to match the site
    user. **Worth remembering for any future chat that touches file
    uploads or runs any `artisan` command as root that creates new
    files/symlinks under `storage/` or `public/`** — re-`chown -h`
    afterward, or the same class of bug reappears silently.
  - `feature_image` now stores either the new upload's path
    (`storage/campaigns/{uuid}.webp`, validated server-side by regex
    against exactly that shape — never trusts an arbitrary client string)
    or, for backward compatibility with campaigns created before this
    round, a legacy stock filename. `Campaign::featureImageUrl()`
    resolves either convention to a full URL; both display call sites
    (`brand/campaigns/index.blade.php`, `home/brand.blade.php`) were
    updated to call it instead of hardcoding the `gfx/images/pictures/`
    path. No data migration needed or done.
  - Cover image is **required** (client- and server-side) — added after
    initially being optional. First successful upload auto-advances
    step 1 → step 2 (only if name/description are *also* already valid,
    checked silently — this fires automatically, not from a Next click,
    so it shouldn't toast about fields the brand hasn't reached yet);
    re-uploading an already-set photo (the "Change Cover Image" button)
    does **not** re-trigger the auto-advance, only the first upload does.
  - **Known gap, not fixed this round**: neither GD nor this server's
    Imagick build (confirmed via `Imagick::queryFormats('HEI*')`,
    returned empty) can decode HEIC — an iPhone user picking a photo in
    its native format gets a clean validation error ("please choose a
    JPEG/PNG/WEBP"), not a crash, but true HEIC support would need a
    conversion step that wasn't built.
- **A cluster of real navigation bugs, all variations on one root cause
  and all found via the user's own live testing**: `openMenu()` (this
  file's own helper, and vendor's identical built-in `[data-menu]`
  click handling) always clears `.menu-active` from *every* open menu
  before activating its target — so opening the crop sheet on top of
  step 1 leaves step 1 with no `.menu-active` of its own. Any code path
  that "closes" the crop sheet without explicitly reopening step 1 —
  vendor's plain `.close-menu` class on the X icon, and separately
  tapping the backdrop (`.menu-hider`, which custom.js binds to the
  *identical* handler as `.close-menu` — `document.querySelectorAll(
  '.close-menu, .menu-hider')`) — closed the entire wizard instead of
  revealing step 1 underneath. Both are now wired to explicitly call
  `openMenu('menu-wizard-step-1')`. The backdrop-tap case needed an
  extra layer: `.menu-hider` is a single shared element every sheet in
  the app uses, so a plain `document.querySelector('.menu-hider')
  .addEventListener(...)` can't just check "was the crop sheet active"
  from inside vendor's own handler (registered first, already cleared
  the state by the time any listener here would check it) — the script
  now tracks a simple `cropSheetOpen` flag itself instead of depending
  on DOM state or listener-registration ordering.
- **Two real crashes, both caught by actually simulating the wizard's
  `DOMContentLoaded` execution in Node with a minimal hand-built DOM
  stub (`getElementById`/`classList`/`addEventListener` etc.), not just
  reading the code** — this is a real gap in this project's existing
  verification toolkit (`php -l`, Blade `compileString()`, `node --check`
  all passed on both bugs) worth reusing for any future JS-heavy change
  in this file: a bare syntax/compile check proves the script *parses*,
  not that it *runs without throwing*. Both bugs took down the entire
  step 1-2 script at once (cover image upload, all field validation, the
  character counters, Next-button gating — everything registered after
  the crash point in the same `DOMContentLoaded` callback), which is why
  a single root cause could look like several unrelated features
  breaking simultaneously:
  1. A JS `//` comment inside the `<script>` block literally contained
     the text "`@for` loop" — Blade compiles `@directive`-shaped text
     *anywhere* in the raw template, including inside what looks like a
     JS comment, with no HTML/JS context awareness. It doesn't throw at
     compile time either (`compileString()` succeeds) — only the
     resulting *executed* PHP breaks, so the only reliable check is
     writing the compiled output to a file and running `php -l` on
     *that*, not on the source template. Never write a literal `@word`
     inside any comment in this file again (JS or Blade) unless it's
     deliberately escaped as `@@word`.
  2. A genuine JS Temporal Dead Zone error: `updatePaymentFields()`'s
     *initial* call (right after being defined) ran before
     `briefField`'s `const` declaration had executed further down the
     same script, once `step2Filled()` grew a dependency on it — `const`
     TDZ violations throw `ReferenceError: Cannot access 'x' before
     initialization`. Fixed by deferring that one initial call to after
     all its transitive dependencies are declared, leaving the function
     definition and its `change`-event registration where they were
     (those don't execute the body immediately). **Rule of thumb**:
     whenever a "refresh"-style function gains a new field dependency in
     this file, double-check every place that calls it *outside* an
     event handler (i.e. any bare initial `functionName();` call) still
     runs after that field's own `const` declaration — the function
     definition being hoisted doesn't save you here, only actual
     execution order matters for `const`/`let`.
- **Floating labels removed app-wide** (the `<label class="color-highlight">`
  that rises above a field's border on focus/fill — confirmed by the user
  to be what they meant by "tooltips"; there's no separate tooltip widget
  anywhere in this app). One global rule, `.input-style label {
  display: none !important; }`, rather than stripping the `<label>`
  markup from all ~9 files that use the Modern Fields pattern — those
  elements are left in place, just invisible. Placeholders became the
  field's own description instead of an example value (e.g. "Summer Menu
  Launch" → "Campaign Name") for every field in the campaign wizard
  that had been using the example-value style; fields elsewhere in the
  app (auth forms, onboarding) were already descriptive without needing
  the label, so those were left untouched except the phone field's
  "+371 20000000", which is a known leftover if a future chat wants it
  swept up too.
  - **A real dark-theme contrast bug was found in the process**: vendor's
    own `.theme-dark input::placeholder, .theme-dark textarea::placeholder
    { color: #fff !important; }` forced every placeholder to solid white
    — with typed text *also* ending up white in most cases, placeholder
    and real content were visually indistinguishable. Separately, vendor's
    own dark-theme text-colour fix for inputs (a long combined selector
    list in bootstrap.css that happens to include bare `input`) was never
    extended to `textarea` — so every textarea's typed text was falling
    back to Bootstrap's base `.form-control{color:#212529}`, near-black
    text on this app's dark, transparent-background fields. Both fixed in
    app-theme.css: placeholders now `rgba(255,255,255,.4)` in dark theme,
    `.theme-dark textarea{color:#fff}` added to match what `<input>`
    already had.
- **Step indicator (the numbered circle row) went through several
  revisions this round, ending on**: current + completed steps show the
  accent-colour `gradient-highlight` treatment (an existing
  `body[data-accent] .gradient-highlight` rule already made this follow
  the user's chosen accent swatch, confirmed still correct), steps not
  yet reached stay grey. Circles for strictly-completed steps
  (`$i < $currentStep`) are statically clickable via server-rendered
  `data-menu` (vendor's own `[data-menu]` click handling covers them).
  The *current* step's own circle is different: it starts grey/unclickable
  in the markup and only picks up the same accent colour — and becomes
  genuinely clickable — once that step's own fields actually validate,
  driven live by the same `refreshStepNGate()` functions that already
  grey out the Next buttons (a circle can't carry a `data-menu` attribute
  added after page load and expect vendor's click handling to pick it
  up — that's wired once, at load, against whatever had the attribute
  *then* — so this circle gets its own permanent click listener that
  checks validity at click time instead).
- **Step 2 field work**: Collaboration Type's description moved from a
  static combined paragraph above the pills to a single line below them
  that swaps per selection. Cash Amount got a real euro icon
  (`logo-euro` — verified by inspecting the actual SVG path, not just
  the name) and whole-numbers-only enforcement (`type="number"
  inputmode="numeric" step="1"`, `integer` server-side, plus a JS digit
  filter as defense-in-depth since `type="number"` alone doesn't reliably
  block `e`/`+`/`-` on every browser). A new **Cash Payment Details**
  field was added (new `cash_description` column,
  `2026_08_15_001519_add_cash_description_to_campaigns_table` migration)
  — min 30/max 200, matching the Comped Experience pattern. Selecting
  "Both" payment types no longer shows two separate 30-200 character
  description fields: Comped Experience's own field is now only shown
  for strictly "Comped" (`required_if:payment_type,comped`, was
  `,comped,both`), and the Cash field doubles as **one combined
  description** when "Both" is selected — its placeholder/label swap
  live between "Cash Payment Details" and "Payment Details" the same way
  Script/Suggested Talking Points already swap based on Collaboration
  Type. The Payment Type pill itself was relabeled "Comped Experience" →
  "Experience" (the field's own label stays "Comped Experience"). All
  four of the wizard's 3-line textareas (Campaign Description, Script,
  Cash Payment Details, Comped Experience) now behave identically: fixed
  106px height (3 × the 32px line-height vendor forces, plus 10px
  padding-top), scrolls instead of growing, `resize:none`, a live "X /
  max" character counter, and min 30 / their own max (200/500/200/200
  respectively) — this app *does* still have genuinely auto-growing
  textareas elsewhere (`offer-timing-fields.blade.php`), so this was a
  deliberate per-field choice, not a blanket rule.
- **App-wide fixes, not scoped to the campaign wizard specifically**:
  - The top header bar (`.header`, `header-auto-show` — only ever
    carried an unused "Influencer" branding link, no hamburger/back
    icons) was removed from `layouts/app.blade.php` entirely, per
    explicit request — since it's the one shared layout, this took it
    off every screen in one change. Vendor's own JS already null-checks
    for a missing `.header` before touching it (confirmed by reading
    custom.js directly), so no JS breakage from removing the element.
  - The page behind an open action-sheet no longer scrolls when the
    sheet itself has nothing to scroll internally — previously, scroll
    gestures over a sheet with no internal overflow "leaked through" to
    the page behind it. Fixed with a body-scroll-lock
    (`position:fixed` + captured/restored `scrollY`, needed for iOS
    Safari specifically since it doesn't reliably respect
    `overflow:hidden` on `body` alone for touch-drag scrolling) driven
    by a `MutationObserver` on `.menu-hider`'s own `class` attribute in
    `app-theme.js`, matching this file's existing observer pattern
    (search "themeSwitchObserver"). Watching the shared hider rather than
    wiring into every individual place that toggles `.menu-active`
    catches every sheet in the app from one place, not just this wizard.
  - Icon-to-text gap on every Modern Fields input widened — vendor's own
    `padding-left:35px` left only ~2px past the leading icon's right
    edge (`left:15px + 18px wide = 33px`), reported live as looking
    cramped. Now `46px`, global (`.input-style.has-icon.has-borders
    input/select/textarea`), so this applies to every such field app-wide,
    not just the campaign wizard.
  - Two-button action-sheet rows (`Cancel/Back` + `Next/Publish/Complete`,
    the `.d-flex.gap-2` + two `.btn.btn-full` pattern already used
    identically in influencer onboarding's own Back/Next rows) now
    actually split the row evenly — `.btn-full` only ever meant
    `display:block` (full width of its own box), and Bootstrap's real
    equal-width flex behavior (`.btn-group>.btn{flex:1 1 auto}`) is
    scoped to `.btn-group`, which none of these rows use, so two buttons
    with different label lengths ("Cancel" vs "Publish Campaign")
    rendered at different widths. Fixed with `.d-flex.gap-2 > .btn{
    flex:1 1 0%; min-width:0}`, general enough to apply everywhere this
    pattern exists.
  - Step 1 gained a `Cancel` button (closes the whole wizard — there's no
    previous step to go "back" to) using this app's established outlined-
    button convention, `border-highlight color-highlight` (transparent
    background, accent-coloured border/text — already used in
    `home/guest.blade.php` and the brand signup sheet). Theme-source's
    own `btn-border` class, which the reference demo uses for its outline
    buttons, turned out to have **no actual CSS backing it at all** in
    this app's vendor stylesheet — confirmed by grep, zero matches — so
    it was skipped in favour of the pattern that's actually proven to
    work here.

**Eighth round — campaign management (edit/activate/deactivate/delete),
Turbo Drive added then fully reverted. This round's own narrative was
never written up in CLAUDE.md at the time (a real gap — the work landed
in commits but this file wasn't updated to match, which is exactly the
kind of drift this file exists to prevent); this entry was added
retroactively by the chat that reverted Turbo Drive, so treat the
campaign-management bullet below as a summary from reading the code
rather than a full round-by-round account.**
- **Campaign management (brand-side) exists**: `brand/campaigns/edit.blade.php`
  (a dedicated page, not a sheet — an edit wizard with locked deal-
  defining fields — payment, collaboration type, capacity mode — vs.
  freely editable ones — name, cover image, eligibility), activate/
  deactivate and delete from the campaigns list's "Manage Campaign"
  sheet (`components/campaign-edit-sheet.blade.php`), and redesigned
  campaign cards (page-store-home.html style, greyscale+blurred for
  inactive campaigns). `CampaignController` gained `edit`/`update`/
  `toggleStatus`/`destroy`. This is real, working, committed code — just
  never had its own CLAUDE.md writeup; if you're picking this area up,
  read the actual files rather than trusting this file for the details.
- **Turbo Drive (self-hosted, persistent-shell SPA-style navigation) was
  added, then fully reverted in the same general era** — worth knowing
  if you're ever tempted to reintroduce it. What happened: moving to
  Turbo required relocating global scripts (bootstrap.min.js/custom.js/
  app-theme.js/app-feedback.js) into `<head>` so they'd only execute
  once per session instead of duplicating on every navigation, plus a
  DOMContentLoaded-redispatch shim (`app-turbo.js`) so page-specific
  inline scripts kept behaving like a fresh load per visit. This
  triggered a real, extended debugging saga: sheets (`.menu` — action-
  sheets, the campaign wizard, the sidebar) started intermittently
  failing to open, and separately `.menu-hider` (the dim/blurred
  backdrop behind an open sheet) started intercepting clicks meant for
  the sheet's own content, confirmed live via the element inspector.
  Multiple rounds of narrower CSS/JS fixes were tried (removing the
  backdrop blur, an oversized z-index gap, various GPU-layer-promotion
  scoping) — some had real, if partial, success, but the backdrop click-
  interception was never conclusively root-caused, and the user
  ultimately asked to revert Turbo Drive entirely rather than keep
  debugging around it, on the reasonable read that Turbo's repeated
  fresh-DOM-node-per-navigation dynamic was what surfaced/amplified the
  bug in the first place. Reverted: `turbo.umd.js`, `app-turbo.js`,
  `app-turbo-once-patch.js` deleted outright; the four global scripts
  moved back to the bottom of `<body>` (their pre-Turbo position, plain
  `<script src>`, no `defer`); every `Turbo.visit(...)` call site (10 of
  them, across onboarding/campaign/offer save-and-redirect flows)
  swapped back to plain `window.location.href = ...` (or `.reload()` for
  same-page refreshes); the Turbo-specific fade-transition CSS
  (`.turbo-fade-out`/`.turbo-fade-in`, `.page-content`'s opacity
  transition) and the sliding footer-tab-indicator animation (tied to
  `app-turbo.js`'s FLIP logic) removed; the `.wizard-menu-step` GPU-
  layer-promotion blur fix — which had been temporarily widened to
  `.menu` app-wide while chasing the Turbo-era version of the blur bug,
  and which itself likely contributed to the backdrop click-interception
  (forcing every sheet onto its own compositing layer, separate from
  `.menu-hider`) — was narrowed back to just `.wizard-menu-step`,
  restoring the original, proven-safe scope. **Net effect: this app is
  back to plain full-page-navigation Blade+Turbo-free, matching how it
  worked before this round.**
- **The actual root cause of the .menu-hider saga was found and fixed,
  live-confirmed working by the user** — turned out to be structural,
  not a CSS value. Vendor's `custom.js` (off-limits to edit) creates
  `.menu-hider` via `document.body.insertAdjacentElement('beforebegin',
  div)`, which makes it a SIBLING of `<body>` (a child of `<html>`,
  positioned before it) — not a descendant of `<body>` at all — while
  every `.menu` sheet lives deep inside `<body> > #page`. Every earlier
  fix attempt across this whole saga (opacity, blur, z-index gaps,
  GPU-layer promotion, the Turbo revert above) was CSS-only or
  navigation-only; none of them touched this. Fixed in `app-theme.js`
  (top of the main `DOMContentLoaded` handler): once custom.js creates
  `.menu-hider` (guaranteed by then — this script's `<script>` tag loads
  after custom.js's, and same-event listener registration order
  determines firing order), it's moved into `#page` as the first child —
  the same immediate parent every `.menu` sheet already shares. Only
  runs once; `.menu-hider` is only ever created once per real page load
  now that Turbo Drive is gone. **If any future chat sees `.menu-hider`
  behaving strangely again, check this relocation is still intact before
  reaching for another CSS-only fix** — the DOM-position mismatch is the
  confirmed cause, not a symptom worth patching around again.

**Ninth round — Edit Campaign converted from a dedicated full page to an
action-sheet wizard, cloned from the campaign creator wizard. Code-level/
Tinker + jsdom verified only, not yet a live browser pass.** Explicit
user request: clicking "Edit Campaign" used to navigate to
`brand/campaigns/{campaign}/edit`; it now opens in place, matching how
campaign creation already works, with the same locked-vs-editable field
split `brand/campaigns/edit.blade.php` (now deleted) already established.
- **New component**: `components/campaign-edit-wizard.blade.php` — a
  structural clone of `components/campaign-wizard.blade.php` (same
  4-step bottom-action-sheet shape, same CSS classes, same step-circle/
  gating/character-counter/crop-sheet patterns). Step 1 (Campaign
  Basics) and step 3 (Eligibility) stay fully editable, same as
  creation. Step 2 (Collaboration & Payment) and capacity_mode within
  step 4 are locked, read-only displays — same "these define the deal
  influencers already applied under" rationale the old edit page used,
  just rendered via JS now instead of server-side Blade conditionals.
- **Single shared sheet, not per-campaign** — same pattern
  `components/campaign-edit-sheet.blade.php` (the "Manage Campaign"
  mini-menu) already uses. Every field starts blank in the markup;
  `window.openEditWizardForCampaign(campaignId)` (defined in the new
  component, called from `campaigns/index.blade.php`'s own script where
  the clicked card's id is already tracked) fetches the campaign's data
  and populates the sheet before opening step 1. Every element id is
  prefixed `edit-`/`menu-edit-wizard-step-N` — this sheet coexists on
  the same page as the creator wizard now, so plain id collisions would
  make `document.getElementById` silently grab the wrong wizard's
  element; verified zero duplicate ids across a real rendered page.
- **`CampaignController::edit()` changed from returning a View to
  returning JSON** (same route, same name, `GET /brand/campaigns/
  {campaign}/edit` — only the response shape changed) — full campaign
  field set plus `niche_ids`/`platforms` arrays. Content niches
  themselves aren't in this payload — the sheet's niche checkboxes are
  already rendered once, server-side, from the same `$niches` variable
  `CampaignController::index()` already passes to the page; populate
  just checks/unchecks them by id.
- **Save reuses the existing `CampaignController::update()` unchanged**
  — same PUT endpoint, same payload shape as before; the locked fields
  (collaboration_type, brand_brief, payment_type, cash_amount,
  cash_description, comped_description, capacity_mode) are carried
  through from the fetched data rather than re-collected from any form
  control, since there's no control for them to be collected from. On
  success, closes with `window.location.reload()` (same convention
  already used for activate/deactivate/delete on this page) rather than
  any Turbo-era navigation.
- `brand/campaigns/edit.blade.php` deleted outright — grepped clean,
  nothing else referenced it by route name or literal URL.
- Verified: `php -l` across every touched/new PHP and Blade file, Blade
  compile-string checks, a full HTTP-kernel render of the campaigns
  index page with a real (disposable) campaign populated across every
  field combination that matters (both/cash/comped payment types,
  campaign/offer capacity modes, with and without a cover image),
  confirming zero leaked Blade syntax and zero duplicate DOM ids between
  the two wizards. A jsdom behavioral test actually called
  `window.openEditWizardForCampaign()` against the real component script
  and asserted every populated field (name, description, cover image,
  locked collaboration/payment display incl. label/icon swaps, checked
  niches/platforms, min-followers slider, capacity-mode-conditional
  slots field) matches the fetched data exactly, confirmed the creator
  wizard's own fields stayed untouched (no cross-contamination), then
  edited a field and clicked Save, capturing the real PUT payload and
  confirming both the edit and every locked field survived intact — that
  exact payload shape was then run through `Validator::make()` with
  `CampaignController::update()`'s actual rules for both payment-type/
  capacity-mode combinations and passed. **None of this is a substitute
  for a live browser pass** — the crop-sheet drag/zoom interaction, the
  step-to-step slide animation, and the visual locked-field presentation
  all still need real eyes on them before this is "done" the way
  earlier rounds' features were. **Update, later the same chat: the
  "Edit Campaign appears to do nothing" bug the user then reported was
  traced to the Tenth round's `.page-content` transform bug below, not
  anything specific to this wizard — see that entry.** Once that fix is
  live-confirmed, this wizard should be re-tested too, since it was
  very likely the same root cause blocking it the whole time.

**Tenth round — the ACTUAL root cause of the reopen/blur/scrollable-page
bug found and fixed, distinct from the Eighth round's click-
interception fix.** Same general symptom family ("sheets misbehave
after being closed and reopened") as Eighth round's `.menu-hider` work,
but a genuinely different bug underneath it — worth reading in full
before touching sheet CSS again, since two more guesses were tried and
failed here before the real cause turned up.
- **First attempt (failed)**: widened the "stuck/compounding blur on
  reopen" GPU-layer-promotion fix from `.wizard-menu-step` to `.menu`
  app-wide, on the theory this was a WebKit compositing bug, same
  family as the Eighth round's fix. Reported live: no change, PLUS a
  new symptom — clicking "Edit Campaign" appeared to do nothing except
  dismiss the Manage Campaign sheet.
- **Second attempt (failed)**: scoped that same fix down to
  `.menu.menu-active` only, reasoning that the campaigns page renders
  ~26 total `.menu` elements at once (vs ~15 elsewhere) and forcing
  every single one onto its own GPU layer regardless of active state
  could be genuine resource exhaustion. Reported live: "still the
  same."
- A jsdom test simulating the actual click chain (3-dot icon → Manage
  Campaign → Edit Campaign → wizard opens → close → reopen) proved the
  underlying JS state transitions were all correct, ruling out a JS
  logic bug for that specific symptom on its own.
- **Critical diagnostic question, asked directly rather than guessing a
  third CSS variant**: which browsers had this been seen on? Answer:
  Firefox, Firefox Mobile, Chrome, AND Safari iOS — all identical. This
  ruled out every WebKit-compositing-based theory outright, including,
  in retrospect, quite possibly the entire "stuck/compounding blur"
  theory this bug family has been chased under since long before this
  chat (see the Seventh/Eighth round entries above) — it may have been
  misdiagnosed as a compositing quirk this whole time.
- **The user found the actual cause themselves, live, via devtools**:
  `.page-content` had `transform: translateX(0px)` applied, and
  disabling it fixed the issue. Confirmed by reading `custom.js`
  directly: vendor's `.close-menu`/`.menu-hider` click handler
  unconditionally resets `.header`/`#footer-bar`/`.page-content`'s
  inline `transform` to `translateX(-0px)` on EVERY sheet close,
  regardless of what (if any) `data-menu-effect` opened it — leftover
  cleanup for the `menu-push`/`menu-parallax` open effects, which
  nothing in this app actually uses (every sheet here uses `menu-over`
  or no effect at all — see action-sheets.blade.php/otp-verification.
  blade.php). `translateX(-0px)` is a real, non-`none` transform value
  — NOT the same as `transform:none` — and per the CSS spec, any
  element with a non-`none` transform becomes the containing block for
  its `position:fixed` descendants. The first time ANY sheet is closed
  via the X icon or a backdrop tap, `.page-content` permanently
  acquires that transform for the rest of the page's lifetime, after
  which every `.menu` sheet nested inside it (the campaign wizard, edit
  wizard, Manage Campaign sheet — everything rendered inside
  `@section('content')`) stops positioning against the viewport and
  starts positioning against `.page-content`'s own box instead. Explains
  every reported symptom exactly: works on first open (no transform
  yet), breaks after any close+reopen, page becomes scrollable with
  sheets visible "stacked" at the bottom, identical across every
  browser (a pure CSS containing-block mechanic, not a rendering-engine
  quirk). Auth sheets and the sidebar are unaffected because they're
  siblings of `.page-content` in `layouts/app.blade.php`, not
  descendants of it — which is exactly why THOSE sheets were reported
  as fixed by the (wrong-theory) first CSS attempt above while campaign
  sheets weren't: that attempt's widening was harmless noise, not
  actually what fixed the auth/sidebar sheets — they were never broken
  by this bug in the first place, only the campaign sheets were.
- **Fix** (`app-theme.css`): `.page-content, .header, #footer-bar {
  transform: none !important; }` — forces it back unconditionally,
  since nothing in this app has a real push effect to preserve. Simpler
  and more reliable than intercepting/patching the vendor click handler
  that sets it.
- **A second, independently real bug found and fixed along the way**:
  `lockBodyScroll()`/`unlockBodyScroll()` (the `MutationObserver`-driven
  body-scroll-lock keyed off `.menu-hider`'s class, in `app-theme.js`)
  weren't idempotent. Every sheet-to-sheet transition (`openMenu()`'s
  own pattern, and vendor's `[data-menu]` handler, both do "clear
  `.menu-active` from everything including `.menu-hider`, then re-add
  it") produces a remove-then-add mutation PAIR on `.menu-hider` even
  when it was never really closed in between — `MutationObserver`
  delivers both records, and since its callback runs in a microtask
  after both synchronous mutations already happened, both records read
  the SAME final "still active" state, so `lockBodyScroll()` fired 2-3
  times per transition instead of once, each time re-reading
  `window.scrollY` while the page was already pinned by the previous
  call (reporting a bogus value) and corrupting the scroll position
  `unlockBodyScroll()` later restores to. Fixed by tracking the logical
  lock state and making both functions no-ops unless it's actually
  changing — confirmed via a synthetic `MutationObserver` test
  reproducing the exact remove-then-add sequence (3 redundant lock
  calls before the fix, correct single-lock behavior after).
- **Live-confirmation status: NOT YET DONE as of this handover note** —
  the `.page-content` fix was applied in direct response to the user's
  own live devtools finding, in the same turn as this update, and
  hasn't been re-tested yet. **This is the single most important thing
  for whoever picks this up next to check first.** If confirmed
  working, the Ninth round's Edit Campaign wizard almost certainly also
  now works correctly (its "does nothing" symptom traced to this exact
  same root cause, since the edit wizard sheets are also nested inside
  `.page-content`) — recheck that too rather than assuming it's still
  broken.
- Verified (code-level only, same caveat as above): `php -l`,
  `node --check`, a full HTTP-kernel render sweep with real disposable
  data, and a jsdom test replaying the exact reported click chain
  end to end with no thrown errors. None of this can verify the actual
  CSS containing-block/layout fix itself — jsdom doesn't implement real
  layout, so this genuinely needed the user's own live devtools
  investigation to root-cause, and needs their live re-test to confirm.

**Small, independent change this chat**: the sidebar's hardcoded
"Influencer App" heading (`components/menu-main.blade.php`) is now
dynamic — the influencer's own name (`users.name`) or the brand's
`business_name`, computed in the `menu.main` route closure (the only
place this view is ever rendered from) and passed to the view. Verified
with real disposable brand/influencer accounts; not yet seen live.

**End-of-chat handover summary.** Read the full "Eighth"/"Ninth"/"Tenth"
round entries above for details — this is just the orientation for
whoever picks this up next, in the order things actually happened:
1. **Turbo Drive was added, then fully reverted, in this same chat.**
   It was bundled into the same commit as campaign management, so the
   revert was two `git revert`s plus a manual removal of Turbo's actual
   core (scripts, `<head>` relocation, fade transition) since campaign
   management in that commit had to stay. **If ever tempted to
   reintroduce Turbo Drive or similar persistent-shell navigation, read
   the "Eighth round" entry first.**
2. **`.menu-hider` was intercepting clicks meant for the sheet on top of
   it** (a DOM-position bug — vendor's `custom.js` creates it outside
   `<body>` entirely) — fixed by relocating it into `#page` in
   `app-theme.js`, **live-confirmed working by the user.**
3. **A SEPARATE bug** — sheets going blurry/the page becoming scrollable/
   sheets appearing "stacked" after being closed and reopened — turned
   out to have nothing to do with `.menu-hider`, compositing, or GPU
   layers at all (two CSS attempts assuming otherwise both failed).
   Real cause: vendor's own close-menu handler poisons `.page-content`'s
   `transform`, which changes the containing block for every
   `position:fixed` sheet nested inside it (the campaign wizard, edit
   wizard, Manage Campaign sheet — not the auth sheets or sidebar, which
   live outside `.page-content`). Fixed by forcing that transform back
   to `none`. **NOT YET LIVE-CONFIRMED — check this first**, before
   anything else in this list.
4. **Edit Campaign was converted from a full page to an action-sheet
   wizard**, cloned from the campaign creator wizard. Its "appears to do
   nothing" symptom was almost certainly caused by item 3 — recheck it
   once item 3 is confirmed fixed, don't assume it needs its own
   separate debugging.
5. **The sidebar title is now dynamic** (small, independent, low-risk
   change) — not yet seen live either, but nothing about it depends on
   items 1-4.

**Before starting a new feature area: (a) confirm the `.page-content`
transform fix live (item 3) — open a campaign sheet, close it, reopen
it without refreshing, on whichever browser is easiest; (b) once that's
confirmed, re-check the Edit Campaign wizard (item 4) works end to end;
(c) a quick glance at the sidebar title (item 5).** Once those are
done, this project has no known-broken or known-unverified UI left
outstanding from this chat, and the next feature area is genuinely open
to start.

**Not started yet — recommended next, per the user's own stated
sequence:** Campaign discovery for influencers, then Offer application
(influencer-side) and Offer management (brand-side, though a meaningful
slice of it — viewing/editing/adding offers — is now done, see above;
what remains is the influencer-facing application flow and reviewing/
accepting applicants). For the discovery
chat specifically, the user already specified the UI basis in detail (so
this doesn't need re-asking): based on `theme-source/page-events-home-1.html`
— top search box (address/business name/campaign name), a large
Featured-campaigns block (staff-set or brand-self-serve via `is_featured`,
already in the schema), an "Events Near You"-style block sorted by
proximity (device location permission, falling back to the influencer's
profile cities if denied — remember the cross-provider geo-matching
constraint in "Data model patterns" above, distance/radius-based not
name-based), and a niche-matched block replacing the template's
"Attended by your Friends" section (matched against the influencer's own
selected niches). The user explicitly said to **drop** the template's
"Recommended By Us" block entirely. This chat's schema already supports
all of this: `Campaign::niches()`/`min_followers`/`platforms` are the
eligibility-matching inputs now (moved up from Offer in the sixth round
above — eligibility is a campaign-level concern, individual Offers are
just bookable dates), `allow_ineligible_to_apply` is the per-campaign
override, and the greyscale/no-apply-button/separate-section soft-
eligibility behavior the user described is real UI work still to be
built, not yet started.
- In-app chat, QR-code completion flow — the remaining core marketplace
  product beyond campaign creation/discovery/application.
- Multi-location brand support behind a future pricing tier (see "Brand
  onboarding" above) — not designed yet beyond the schema already allowing
  it.
- A visual design system now exists (Liquid Glass — see the hard UI/UX
  convention entry above); what's still missing is a from-scratch design
  for screens that don't exist yet (campaigns, chat, profile edit, admin),
  since the redesign only covered screens already built at the time. Those
  should inherit the same system automatically (it's a global override
  layer, not per-screen), but check theme-source + this system together
  when building anything new. The new brand location screen inherited the
  system automatically and reused the influencer city-search UI pattern
  directly rather than pulling a new theme-source basis — nothing in
  `theme-source` matched this specific search-and-confirm interaction
  better than the app's own already-established pattern.

## Working style the user expects

- Confirm/verify actual file and DB state before trusting what a prior
  chat or this file *claims* was done — this project has been burned
  multiple times by fixes that were described but never actually saved to
  disk. Always re-verify with `Read`/`Tinker`/`php -l` before building on
  top of something.
- File edits: this user is fine with direct file edits (unlike the earlier
  ChatGPT-only phase where they had no direct file access and used Plesk's
  file manager) — no need to hand back manual copy-paste instructions.
- Test data lives on real accounts in the `influencer` Postgres DB — when
  testing via Tinker, prefer creating disposable throwaway users and
  cleaning them up rather than mutating the user's real test accounts
  (`hi@marex.co`, `hello@marex.co`) unless asked. The user does the actual
  browser-based live testing themselves — after implementing something,
  hand it back for them to test rather than assuming a Tinker-level check
  is equivalent to a real UI pass.
- **The user works one feature area per chat** (e.g. "influencer onboarding"
  was one chat; "brand onboarding", "campaign creation", "campaign
  discovery/search" etc. will each be their own future chat, all in this
  same project directory). This file is exactly how continuity works across
  those chats — before ending a chat that completed or meaningfully
  advanced a feature area, update the "Current build status" section above
  to reflect reality, so the next chat (on the next feature) starts
  accurate without the user re-explaining anything.
