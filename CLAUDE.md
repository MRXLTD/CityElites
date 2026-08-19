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

**Eleventh round — cover image upload/crop pipeline (first real file
upload in this app), wizard redesign to a bottom action-sheet, and deep
validation/UX polish across steps 1-2, done through many rounds of real
live testing (the user was actively uploading real photos, taking real
screenshots, and reporting exact observed behavior throughout — most of
this round is genuinely live-verified, unlike several earlier rounds
that shipped Tinker-verified-only). This round is the direct
continuation of Tenth round's own handover note above — it opens by
confirming the `.page-content` transform fix live (it held), then
builds everything below on top of that now-stable foundation.**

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

**Twelfth round — a batch of small, independent Safari/iOS and dark-mode
polish fixes plus a bottom-nav icon reassignment, found from the user's
live pass following Eleventh round. Each fix is small and self-contained
(unlike several earlier rounds, none of these required a rearchitecture
or touched the schema) — live-verified via `php -l`, CSS brace-balance
counts, `node --check`, and full Tinker/HTTP-kernel renders; **not yet
re-confirmed live by the user** as of this note.**
- **Bug: on Safari, the bottom tab bar's active-tab circle badge visibly
  poked out through the top edge of the floating glass pill.** The pill
  itself (`#footer-bar`, restyled to a rounded, inset-margin floating
  bar as part of the Liquid Glass redesign) never had `overflow: hidden`
  — harmless on browsers that clip a `border-radius`'d box's children by
  default in this situation, but Safari doesn't always do so for
  positioned/painted children the way Chromium/Firefox do, so the active
  tab's `<strong></strong>` circle-badge (`.active-nav strong`,
  positioned behind the icon) rendered past the pill's rounded corner
  instead of being clipped to it. Fixed with `overflow: hidden` added
  directly to the existing `#footer-bar` rule in `app-theme.css`.
- **Bug: on Safari, iOS's translucent status bar visually covered the
  top of page content** (page titles/headings rendering partially under
  the notch/status-bar area). Root cause: `apple-mobile-web-app-status-
  bar-style: black-translucent` (already set, see `layouts/app.blade.php`
  head) makes iOS's status bar a real overlay — content is expected to
  supply its own top clearance via `env(safe-area-inset-top)` — and this
  app's `.page-title`/`.page-title-clear` padding/height values were
  tuned back when the in-app `.header` bar still existed (Eleventh round
  removed it) and still supplied part of that clearance; once `.header`
  was gone, nothing was left to reserve real space for the safe area on
  devices where it's non-zero. Fixed in `app-theme.css`: `.page-title`
  now gets `padding-top: env(safe-area-inset-top, 0px) !important`, and
  `.page-title-clear`'s height grew to `calc(90px + env(safe-area-inset-
  top, 0px)) !important` to stay in sync with the taller title bar it's
  reserving space for. `env(..., 0px)` fallback keeps this a no-op on
  any browser/device without a real inset (matching the existing
  `env(safe-area-inset-bottom, 0px)` pattern already used for
  `#footer-bar`'s own bottom margin and `.page-content`'s padding).
- **Bug: the Theme picker's (`components/menu-colors.blade.php`) Auto/
  Light/Dark segmented-control icons weren't centered above their
  labels.** Two independent mistakes stacked: `font-size` on the
  `<ion-icon>` rule was a no-op (same "font-size does nothing on
  ion-icon, only width/height do" gotcha CLAUDE.md's Ionicons convention
  entry already warns about — the icon was silently stuck at its 20px
  default instead of the intended 16px), and separately `display:block`
  alone doesn't horizontally center a block-level child under a
  `text-align:center` parent — that property only affects inline
  content — so the oversized icon sat flush-left instead of stacked
  centered above the label text. Fixed: `width:16px;height:16px;
  margin:0 auto 3px` (explicit size + real auto-margin centering,
  replacing the no-op `font-size:16px`/bare `margin-bottom:3px`).
- **Bug: reopening the Theme picker never showed the currently-active
  Auto/Light/Dark or accent-swatch selection** — every option rendered
  in its default unselected state regardless of the user's actual saved
  preference, every time the sheet was reopened. Same root-cause class
  as an earlier-fixed bug (the sidebar's Dark Mode switch reading "off"
  regardless of actual theme, documented in the Liquid Glass redesign
  entry above): `menu-colors.blade.php` is AJAX-injected on demand via
  `data-menu-load`, so any JS that sets initial active-state classes only
  once, at page load, never runs against this sheet's actual DOM (it
  doesn't exist in the page yet at that point). Fixed by extending the
  same `themeSwitchObserver` `MutationObserver` in `app-theme.js` that
  already handles this exact problem for the sidebar's switch — it now
  also detects newly-added `[data-set-theme-mode]`/`[data-set-accent]`
  elements and calls a new function, `updatePickerActiveStates()`
  (exposed on `window.__appTheme` alongside the existing `setMode`/
  `setAccent`/`resolveTheme`/`getCurrentMode`), which sets `.active` on
  whichever segmented-control option and accent swatch match the user's
  actual current saved state. One shared observer now covers both
  AJAX-injected UIs rather than needing a second bespoke one.
- **Bug: the Manage Campaign / View Offers icon buttons at the top of
  each campaign card stayed black in dark mode**, illegible against the
  card's own dark background. `campaign-card.blade.php` had both icons
  hardcoded `color-black` (a fixed color, not a theme-aware token) —
  swapped to `color-theme` (the same theme-aware class already used
  throughout the app — light in dark mode, dark in light mode) on both
  the offers-link and Manage-Campaign-trigger icons.
- **Bottom nav icons reassigned**, explicit user instruction, split by
  account type: shared Dashboard tab `home` → `grid` (frees up `home`'s
  "literal house" meaning, since Dashboard isn't really "home" in the
  guest-marketing sense); brand-only Campaigns tab `grid` → `megaphone`
  (a campaign is fundamentally an announcement/broadcast); influencer-
  only Campaigns tab (still a `href="#"` placeholder, no route built
  yet) `grid` → `navigate-outline` (discovery/exploring nearby offers —
  matches the "Campaign discovery" feature described under "Not started
  yet" below). Offers/Applications (`gift`), Chats (`chatbox-ellipses`),
  and Menu (`menu`) tabs were left unchanged per the user's own
  instruction. One new icon fetched: `navigate-outline.svg` (`grid`/
  `megaphone` already existed from earlier rounds).
- Verified: `php -l` on every touched PHP/Blade file; CSS brace-balance
  counts on `app-theme.css` after each edit; `node --check` (via Plesk's
  `/opt/plesk/node/24/bin/node`) on the extended `app-theme.js`; full
  Tinker renders of `campaign-card.blade.php` confirming zero remaining
  `color-black` and exactly 2 `color-theme` occurrences; full HTTP-kernel
  requests to a real page for both a brand test account and an existing
  verified influencer account confirming `grid`/`megaphone` render for
  the brand nav and `grid`/`navigate-outline` render for the influencer
  nav, with no cross-contamination between the two branches. **None of
  this has been re-confirmed live by the user yet** — worth a real pass
  on an actual iOS Safari device specifically for the two Safari-
  targeted fixes (footer-bar clipping, safe-area-top spacing), since
  neither could be directly reproduced or screenshotted without one.

**Thirteenth round — Campaign discovery for influencers (new feature area,
not a continuation of the Twelfth round's small-fix batch). Search +
location-based distance sorting, built this chat. Superseded the earlier-
planned UI basis (the "Not started yet" entry used to point at
`theme-source/page-events-home-1.html`'s 3-block layout — Featured/Near
You/niche-matched/Recommended-By-Us-dropped) — the user gave different,
simpler direction this chat instead: `theme-source/page-places.html` for
the page skeleton (search box on top, distance-sorted list below) and,
mid-build, `theme-source/page-store-home.html`'s "Featured Products"
block for the result-loop's own visual design (two-column image+details
grid, divider-separated) in place of page-places.html's plainer single-
row list. Code-level/Tinker + Node-simulation verified only — not yet a
real browser pass, hand back for live testing before treating this as
done the way influencer onboarding is.**
- **No live map, deliberately** — page-places.html's actual template
  embeds a Google Maps iframe with a hardcoded demo API key; this app has
  no Maps API/key configured (LocationIQ is used server-side only, for
  brand address geocoding at onboarding time, never for map display —
  see "Data model patterns" above) and introducing one wasn't part of
  this chat's ask. The hero is a plain decorative photo card instead
  (`gfx/images/pictures/9.jpg`), matching the pattern already established
  on the influencer Dashboard, not page-places.html's `card-fixed`/
  `card-clear` fixed-map mechanic.
- **New `CampaignDiscoveryController`** (`app/Http/Controllers/
  CampaignDiscoveryController.php`), two routes: `GET /campaigns/discover`
  (`campaigns.discover`, full page — SSR's an initial result set, embedded
  as JSON and rendered client-side rather than twice in both Blade and JS)
  and `GET /campaigns/search` (`campaigns.search`, JSON, driven by the
  debounced search box and by geolocation resolving). Both sit in the same
  `auth` + `profile.completed` middleware group as every other influencer
  route, and both `abort_unless` on `account_type === 'influencer'`, same
  convention as the brand-only campaign routes' own guard.
- **Distance is computed in SQL** via the standard haversine formula
  against `brand_locations` (`leftJoin` + `selectRaw`, ordered by the
  computed `distance_km` alias — Postgres allows ordering by a SELECT
  alias). `least()`/`greatest()` clamp `acos()`'s input to `[-1, 1]` since
  floating-point rounding can otherwise push it fractionally past 1 for a
  point at/extremely near the origin itself, which would otherwise make
  `acos()` return `NaN`. **Known limitation, not a bug today**: the join
  assumes one `brand_locations` row per brand (true today — single-
  location is enforced at the app level, see "Brand onboarding" above);
  a future multi-location pricing tier would need this narrowed to one
  row per `brand_profile_id` to avoid duplicate campaign rows in the
  result set.
- **Distance origin, in priority order**: device geolocation (requested
  automatically on page load via `navigator.geolocation.getCurrentPosition`,
  plus a manual retry icon-button next to the results heading, since a
  denied browser permission doesn't re-prompt on its own) → the
  influencer's own primary saved city (`InfluencerLocation`, `sort_order`
  asc — the first of up to 3 they picked in onboarding) → no origin at
  all (sorts by `is_featured` desc then latest instead, so the list is
  never actually empty just because neither location source is
  available). The server-rendered first paint always uses the primary-
  city fallback (never waits on client JS/geolocation for something to
  show), then the client-side geolocation prompt silently upgrades it to
  real device coordinates if granted.
- **Search** matches campaign name, brand business name, or the brand's
  city/formatted address (`ilike`, OR'd together) — debounced as-you-type
  (300ms), same convention as this app's other live-search inputs
  (`LocationController@search`, `BrandOnboardingController@searchLocation`).
  A plain text search with no location origin at all still works (falls
  back the same way as above).
- **Only active campaigns with at least one Offer show up**
  (`whereHas('offers')`) — a campaign with zero bookable date-slots has
  nothing an influencer could act on yet, same reasoning already
  established for the brand-side offers-index page's own empty state.
  Eligibility (niches/min_followers/platforms/`allow_ineligible_to_apply`)
  is still **not** enforced here — that soft-eligibility greyscale/
  no-apply-button UI remains real work for a future chat (unchanged from
  the previous plan, just not built this round either).
- Two new Ionicons fetched: `search`, `locate`.
- One new small CSS rule (`app-theme.css`, `.discover-inline-icon`) for
  the small inline distance-marker icon next to each result — same
  "font-size does nothing on ion-icon, only width/height do" gotcha
  documented at length elsewhere in this file, called out again here
  specifically because an *existing*, never-fixed instance of the same
  mistake was spotted in passing on `home/influencer.blade.php`'s own
  city-badge icon (`class="color-highlight font-11"` on an `ion-icon`) —
  left alone rather than opportunistically fixed, since it's out of this
  round's scope, but worth knowing it's there if a future chat is in that
  file anyway.
- Nav wiring: the influencer bottom-tab and sidebar Campaigns links
  (previously `href="#"` placeholders, see the Twelfth round's icon
  reassignment) now point at `campaigns.discover`; the brand branches of
  both were left untouched.
- **Verification methodology, extended further this round**: beyond the
  usual `php -l` and Blade `compileString()`-then-lint, this round's
  Tinker tests called the controller's `index()`/`search()` methods
  **directly** (`Request::create()` + `setUserResolver()`) rather than
  attempting a full HTTP-kernel dispatch — a full kernel dispatch's
  `auth` middleware doesn't actually authenticate off `setUserResolver()`
  (that only satisfies `$request->user()` when a controller method is
  called directly; the `auth` middleware itself resolves the guard/session
  independently), so earlier attempts at this session got silent 302
  redirects and mistook empty responses for something to debug — calling
  the controller method directly sidesteps that mismatch entirely while
  still exercising the real code path. Route existence and middleware
  stack were checked separately (`Route::has()`,
  `Route::getRoutes()->getByName(...)->middleware()`) rather than via a
  full dispatch. Disposable near/far brands+campaigns (Riga vs. Tokyo
  coordinates) confirmed correct haversine sorting and a realistic
  ~7900-8300km real-world distance value, confirmed `whereHas('offers')`
  and `status='active'` correctly exclude a no-offers campaign and an
  inactive one, and confirmed text search correctly isolates by business
  name. **A genuinely new verification technique for this project**: the
  page's actual rendered `<script>` blocks were extracted from a real
  Tinker-rendered response and executed against a hand-rolled DOM stub
  (as prior rounds' wizard-script simulations already did) — this
  surfaced two real stub-authoring pitfalls worth remembering for any
  future JS simulation in this codebase, neither a bug in the actual page
  script: (1) a stub `<div>.innerHTML` getter must actually derive from
  `textContent` if `escapeHtml()`-style code (create a div, set
  `textContent`, read `innerHTML` back out escaped) is going to be
  exercised — a stub that tracks them as two unrelated properties makes
  every escaped string look empty; (2) **Node 21+ ships its own built-in
  read-only `navigator` global** (Web-compat Fetch API surface) — a plain
  `global.navigator = {...}` silently no-ops against it, so simulating
  `navigator.geolocation` needs `Object.defineProperty(global, 'navigator',
  { value: ..., writable: true, configurable: true })` to actually
  override it, or the geolocation code path silently never fires in the
  simulation despite being completely correct in a real browser.
- **Not yet live-browser-tested** — the search-as-you-type feel, the
  geolocation permission prompt and its fallback/retry behavior, the
  Featured-Products-style two-column result grid across both themes and
  at least one accent color, and the hero photo card all need a real
  pass before this is "done" the way influencer onboarding is.

**Fourteenth round — real interactive map + result-card redesign, same
chat as the Thirteenth round, explicit follow-up request. Supersedes two
pieces of that round's output specifically: the decorative photo hero is
now a real Leaflet map with pins, and the result cards are no longer the
two-column "Featured Products" grid — they're full-bleed hero cards
styled after `theme-source/portfolio-one.html`'s "Project One" card.
Code-level/Tinker + Node-simulation verified only, same as Thirteenth
round — still not live-browser-tested.**
- **Leaflet, self-hosted, free OpenStreetMap raster tiles — a genuinely
  new frontend dependency, added deliberately rather than reusing
  LocationIQ.** This app's LocationIQ key is server-side only by explicit
  earlier design decision (see "Data model patterns" above — "the key
  never reaches the client"); driving client-side map tiles with it would
  either mean exposing that key to every visitor's browser or standing up
  a tile-proxy endpoint, neither of which this round did. Leaflet (MIT,
  1.9.4) plus its default marker icons were fetched from unpkg and are
  served from `public/gfx/scripts/leaflet/` — same "self-hosted, not CDN,
  this is a PWA" convention already established for Ionicons. Tiles come
  from `{s}.tile.openstreetmap.org` with proper attribution — free, no
  key/signup, but **OSM's own usage policy discourages heavy production/
  commercial traffic without a distinct User-Agent and warns of rate-
  limiting or blocking at scale**. Fine for this stage of the product;
  worth revisiting (a paid tile provider, or LocationIQ's own tile
  service via a server-side proxy) if traffic ever grows enough to matter
  — flagged here rather than silently accepted.
- **Map container is a plain `<div id="discover-map">` with an explicit
  inline-CSS pixel height** (`.discover-map`, `app-theme.css`), not
  AppKit's `data-card-height` mechanic — deliberately: Leaflet's `L.map()`
  needs the container to already have real rendered dimensions at init
  time, and vendor `custom.js` only ever applies `data-card-height` once,
  on `DOMContentLoaded`, to whatever matches the selector *at that
  moment* — this container exists at that point (unlike the dynamically-
  created result cards below), so `data-card-height` would actually have
  worked here, but the explicit-height approach avoids any doubt about
  init-order races between custom.js and the Leaflet script tag.
- **Pins mark each currently-listed campaign's brand location** — added
  `lat`/`lng` (from `brand_locations`, nullable) to `searchCampaigns()`'s
  returned array (`CampaignDiscoveryController.php`), and `originLat`/
  `originLng` (the influencer's primary-city coordinates, same source as
  the distance-fallback origin) to `index()`'s view data for the map's
  initial center. Markers re-render every time the result list re-renders
  (`renderMap(results)`, called from inside `renderResults()`) — old
  markers are cleared and new ones added, then `map.fitBounds()` zooms/
  pans to fit whatever's currently showing (all result pins, plus the
  device-location marker if geolocation has resolved) rather than a fixed
  center/zoom, so the map naturally reframes itself as search/geolocation
  narrows the list. Clicking a pin's popup scrolls the matching result
  card into view (`document.getElementById('discover-card-' + item.id)`
  + `scrollIntoView()`). Geolocation success now also drops a distinct
  "You are here" marker — a plain CSS dot (`L.divIcon`, `.discover-you-
  are-here-marker`) in the app's accent color, not Leaflet's default pin,
  so it reads as visually distinct from campaign pins.
  **Known gap, not addressed this round**: Leaflet's own UI (zoom
  buttons, attribution corner) isn't reskinned for dark mode — it renders
  in its own default light chrome regardless of the app's current theme.
  Common enough in real apps (many leave map controls unthemed) and
  deliberately deferred rather than fought this round given everything
  else in scope; worth a CSS pass (or a `filter: invert()` "fake dark
  tiles" hack, a common but visually imperfect trick) in a future round if
  it reads as jarring live.
- **Result cards changed from the two-column "Featured Products" grid
  (Thirteenth round) to full-bleed "Project One" hero cards** — per
  explicit request, following `theme-source/portfolio-one.html`'s first
  project card exactly: full-bleed background photo, a 3-column meta row
  pinned to the card's top (`card-top`, small `color-white opacity-70`
  text), and an eyebrow + big title pinned to the card's bottom
  (`card-bottom`). Mapped the template's calendar/tag/user meta slots
  onto this app's actual data: distance-or-city (location icon) / 
  collaboration type (megaphone or star icon) / payment label (wallet
  icon) — left-to-right, matching the template's 3-column layout exactly.
  The template's own eyebrow+title slot became business name (eyebrow) +
  campaign name (title). `is_featured` campaigns get a star badge in the
  corner, filling the same visual slot the template uses for its share/
  arrow-right action-icon row — **deliberately not clickable, no `<a
  href>` wrapping anywhere on these cards**, same "no fake interactivity"
  decision already made for the Thirteenth round's grid version: there's
  still no campaign detail/application page to send a tap to (see "Not
  started yet" below), so an arrow-right or share icon here would promise
  an action that doesn't exist. Cards without a `feature_image_url` fall
  back to `gradient-highlight` (same convention already used by the
  brand-side `campaign-card.blade.php` for the same no-image case) rather
  than a broken/empty background.
  **A real, previously-latent bug found and fixed while building this**:
  dynamically-created cards with an inline `background-image` need
  `background-size:cover; background-position:center; background-repeat:
  no-repeat` set explicitly — nothing in `bootstrap.css` or
  `app-theme.css` provides this generically for an arbitrary element with
  an inline background-image (confirmed by grepping both files; AppKit's
  own `bg-N` stock-photo utility classes don't carry it either, and
  `.card-style`'s own rule is just `overflow:hidden` + margin/radius/
  shadow, nothing background-related). **This means the brand-side
  `campaign-card.blade.php` — which also sets `background-image` via
  inline style, with no `bg-N` class — very likely has the exact same
  latent bug** (the photo would render at its natural pixel size and
  repeat-tile instead of covering the card), left unfixed since it's a
  different file outside this round's scope; worth checking live and
  fixing the same way (`background-size:cover;background-position:
  center;background-repeat:no-repeat`) if a future pass confirms it.
- Verified the same way as the Thirteenth round, extended for the new
  pieces: Tinker-level checks confirming `lat`/`lng` serialize as real
  floats and `originLat`/`originLng` reach the rendered page; and a
  second DOM-stub Node simulation with a **hand-rolled fake `L` (Leaflet)
  object** standing in for the real library — the goal wasn't testing
  Leaflet itself (a mature, independently-tested library that needs a
  real browser DOM/canvas this project's Node-stub approach was never
  going to provide), only catching bugs in *this app's own* usage of it:
  wrong method/argument shapes, missed null checks, marker-click wiring,
  etc. Confirmed: `L.map()`/`setView()` called with the right origin,
  exactly one marker created for the two-item test fixture (the other
  deliberately has no lat/lng), `fitBounds()` fires after render, a
  simulated marker click correctly calls `scrollIntoView()` on the
  matching card id, and a simulated geolocation success both adds a
  second (device) marker and re-fetches — all without throwing.
- **Not yet live-browser-tested** — same caveat as Thirteenth round, now
  also covering: the map's actual pan/zoom/pin-tap feel on a touchscreen,
  whether OSM tiles load acceptably fast from this server's actual
  network path, the "You are here" marker's visual distinctness, and the
  new hero-card result design across both themes and at least one accent
  color.

**Fifteenth round — demo-data fix + map layout follow-up, same chat as
the Thirteenth/Fourteenth rounds, in response to the user's first live
look ("I can only see the hellow campaign pin" + "the map should take up
the entire top area of the screen, not confined to a card size").**
- **"Missing pins" traced to real demo data, not a code bug**: of the 6
  pre-existing demo/test campaigns in the live DB (all created across
  earlier chats while testing the campaign-creation/management features,
  under test brand accounts "hello", "Live Test Hotel", "LOLLLLL" —
  see "Working style the user expects" below for why these live
  alongside real accounts), 3 (`cg`, `Tinker Test Campaign`, `Yvyvyvy`)
  had **zero Offer rows** — confirmed via `withCount('offers')` in
  Tinker. `searchCampaigns()`'s `whereHas('offers')` filter (Thirteenth
  round, working as designed — a campaign with no bookable date-slots
  has nothing an influencer could act on) correctly excluded them, which
  read as "missing pins" rather than "correctly filtered." Fixed by
  adding one real Offer (a 7-21-days-out visit window, no slots cap
  needed since all 3 are `capacity_mode: campaign`) to each of the 3 —
  a data fix, not a code change. Also updated the same round as this:
  see the prior "change the demo campaign locations to addresses in
  Riga" request — the 3 brands now sit at 3 distinct real Riga addresses
  (Centrāltirgus iela, Herdera laukums, Miera iela), so with all 6
  campaigns now offer-having, the map shows 3 visually distinct pin
  clusters (the 4 "hello"-brand campaigns intentionally overlap at one
  point, since they share one brand location — same real-world meaning
  as a business running multiple simultaneous campaigns from one venue).
- **Map redesigned from a boxed, margined, rounded-corner card
  (`.discover-map` with `margin`/`border-radius`/`box-shadow`) to a true
  full-bleed edge-to-edge hero**, per explicit request and matching both
  referenced templates' actual mechanism exactly: vendor's own
  `.card-fixed{position:fixed;left:0;right:0}` (no rounded corners/
  shadow — deliberately dropped both to match the templates' real look,
  not this app's usual boxed-card treatment) plus an in-flow, invisible
  `.card-clear` spacer of the *same* height reserving equivalent scroll
  space beneath it, so later content isn't pushed under the fixed map.
  Both elements share one `.discover-map` CSS class for height (`42vh`,
  clamped `280px`–`420px` — "entire top area of the screen" scales with
  viewport rather than a fixed px value) — **still not using vendor's
  `data-card-height` JS attribute mechanism**, for the same JS-timing
  reason already documented on this class in `app-theme.css`: this
  page's own inline `<script>` (which needs the container to already
  have real pixel dimensions when it calls `L.map()`) is parsed earlier
  in the document than `custom.js`'s own `<script src>` tag (loaded at
  the bottom of `<body>`, see `layouts/app.blade.php`), so this page's
  `DOMContentLoaded` listener actually *runs before* custom.js's own
  listener that sets `data-card-height` — relying on it here would hand
  Leaflet a zero-height container. The map now sits directly below
  `page-title-clear` (its "static position," per the CSS spec, for a
  fixed element with no explicit `top` — same mechanic every other
  `page-title-fixed` page in this app already relies on) rather than
  inside a margined/padded card, and correctly binds to the true
  viewport rather than any transformed ancestor thanks to the Tenth
  round's `.page-content { transform: none !important; }` fix (which
  this page is a descendant of, same as every other page).
- Verified: re-ran the full Thirteenth/Fourteenth-round verification
  suite (`php -l`, Blade `compileString()`-then-lint, CSS brace-balance,
  a real Tinker render of `index()`/`search()` for a real influencer
  account confirming all 6 demo campaigns — including the 3 newly-
  offer-having ones — now appear with correct `lat`/`lng`, and
  `node --check` on the extracted rendered `<script>` blocks). The
  page's inline JS itself is byte-identical to the Fourteenth round's
  already-DOM-simulated version (only the surrounding HTML/CSS changed
  this round), so the fake-`L` DOM simulation wasn't re-run — nothing
  about `L.map()`'s call site or arguments changed.
- **Not yet live-browser-tested** — same caveat as the two rounds above,
  now specifically including whether the full-bleed fixed map actually
  reads as "the entire top area" as intended, whether the parallax-style
  reveal-as-you-scroll effect (content sliding up over the fixed map,
  the same mechanism `.card-fixed` templates rely on) looks right, and
  whether single-finger map drag/pan conflicts at all with this app's
  own global pinch-zoom-blocking touch handlers (`app-theme.js`) — those
  only intercept *multi*-touch gestures, so single-finger Leaflet
  panning should be unaffected in principle, but this hasn't been
  confirmed on a real touchscreen.

**Sixteenth round — attempted fix for "map not covered while scrolling,"
found from the user's first real live screenshot of the Fifteenth
round's full-bleed map. Best-effort, NOT confirmed root-caused** (unlike
most other bug fixes documented in this file, which were root-caused
with certainty via direct code/DOM tracing) — **this one needed live
devtools access this session didn't have**, so treat it as a strong,
well-reasoned hypothesis fix, not a proven one, and revisit with fresh
eyes (ideally live devtools) if the symptom persists after this.
- **Reported symptom**: scrolling down, the fixed map remained visible in
  a gap between the search card and the first result card, instead of
  being fully covered by scrolling content the way `.card-fixed` /
  `.card-clear` is supposed to work.
- **Ruled out by direct inspection**: exactly one `#discover-map` element
  renders (no duplication); the rendered HTML has the expected `card
  card-fixed discover-map` classes; `.card-fixed{position:fixed;left:0;
  right:0}` is intact in `bootstrap.css`, unshadowed by any more-specific
  rule; Leaflet's own CSS (`leaflet.css`) sets no `position` on
  `.leaflet-container` at all (only `overflow:hidden`), and Leaflet's own
  JS (`_initContainer`) explicitly only forces `position:relative` onto a
  container whose *computed* position is `static` — since ours is
  already `fixed`, Leaflet's own code should leave it alone. None of
  these — the most likely suspects going in — panned out under static
  analysis.
- **Leading hypothesis, not confirmed**: mobile Safari's dynamic address-
  bar/toolbar resizes the *visual* viewport as the page scrolls, and
  plain `vh` units have a long-documented history of computing
  differently for `position:fixed` elements than for in-flow elements
  under that resizing (the literal reason `dvh`/`svh`/`lvh` were added to
  CSS) — since the fixed map and its in-flow `.card-clear` spacer need to
  agree on height exactly (one reserves flow-space for the other), any
  such mismatch would look exactly like what got reported: the map
  ending up taller (or differently sized) than what the spacer reserved,
  leaving it visible past where content assumed it ended.
- **Fix applied** (`app-theme.css`, `.discover-map`): switched from bare
  `42vh` to `42dvh` behind an `@supports (height: 100dvh)` guard (falls
  back to the existing `42vh` untouched in browsers that don't support
  `dvh`) — applies equally to both the fixed map and its clear spacer,
  since they share this one class. Also added `map.invalidateSize()` on
  `window.resize` (`influencer/discover.blade.php`) as a standard,
  independently-good-practice Leaflet safeguard: Leaflet caches its
  container's pixel size once, at `L.map()` init time, and has no way to
  detect a later resize (like the address bar collapsing) on its own —
  without this, even a CSS box that resizes correctly could leave
  Leaflet's internal tile grid stale/undersized.
- **Also made explicit rather than implicit**: added `z-index: 0` to
  `.discover-map`. Per the CSS2.1 stacking spec, a `position:fixed`
  element with the default `z-index:auto` should already paint *behind*
  later same-layer positioned siblings (every `.card`/`.card-style`
  content element is `position:relative` via its base `.card` rule, and
  positioned `z-index:auto` elements paint in DOM/tree order among
  themselves) — meaning the map, first in the DOM, should already have
  been covered by the cards after it, in theory, even before this
  change. Made it explicit anyway, since relying on that implicit
  auto-stacking behavior clearly wasn't producing the expected result
  live, and an explicit value removes that ambiguity going forward
  regardless of which theory above turns out to be the real cause.
- Verified the same way as available without live devtools: CSS brace-
  balance, `php -l`, Blade compile-then-lint, and `node --check` on the
  freshly re-extracted rendered `<script>` block (now including the new
  `resize` listener) — none of which can verify the actual visual/layout
  fix itself, only that nothing was mechanically broken by it.
- **Ask for a fresh screenshot/live check after this lands.** If the
  symptom persists, the next debugging step should be live devtools
  (inspect `#discover-map`'s actual computed `height`/`position` and
  compare against `.card-clear`'s, at the exact scroll position where
  the gap appears) rather than another blind CSS-only guess — this
  project has a documented history (see the Eighth/Ninth/Tenth round
  saga above) of exactly this bug shape needing a live inspection to
  actually resolve, after multiple well-reasoned-but-wrong static fixes.

**Seventeenth round — search filters + sorting, same chat as the four
rounds above. This is the first round to actually build a real slice of
the long-deferred "soft eligibility" feature (see the original Thirteenth-
round plan and every "Not started yet" entry since) rather than just
storing the data for it.** Code-level/Tinker + Node-simulation verified
only — not yet a real browser pass.
- **Sort By**: Near Me (default — existing haversine distance ordering,
  unchanged) / Newest / Oldest (`campaigns.created_at` desc/asc). Distance
  is still computed and returned on every card regardless of which sort
  is active whenever an origin (device or fallback city) is known — only
  the *ordering* changes, not whether "X km away" shows. "Near Me" with
  no origin available at all falls back to the same `is_featured desc,
  latest()` ordering `searchCampaigns()` already used as its no-origin
  default before this round.
- **Show: Eligible (default) / Ineligible / All** — the first real
  eligibility *computation* in this app (`CampaignDiscoveryController::
  isEligible()`), not just storage of the criteria. A campaign is
  eligible for a given influencer when all three of its criteria pass:
  follower count meets `min_followers` (if set), at least one shared
  content niche, and at least one shared platform — "any overlap" on
  niches/platforms, not "influencer must cover every one the campaign
  lists". Follower count reads `influencer_social_accounts.
  following_count` — stored per-platform-row but really one shared value
  copied onto every platform the influencer added (from onboarding's
  single follower-count slider, see `InfluencerOnboardingController::
  updateSocials()`) — `max()` across their own rows is used as a
  defensive aggregate rather than assuming they're all identical.
  `allow_ineligible_to_apply` does **not** factor into this eligible/
  ineligible classification — it's the separate, still-unbuilt "can an
  ineligible influencer apply anyway" concern, not a discovery-filter
  concern.
  - **Computed in PHP, not SQL** — deliberately: expressing "eligible"
    (AND of three relation-overlap checks) and "ineligible" (its De
    Morgan's-law OR-of-negations) correctly as a single query is
    meaningfully more complex than the equivalent PHP, and this app's
    whole discovery catalog is still small enough (see the existing
    "no pagination" precedent) that fetching a wider pre-filter set
    (`FETCH_LIMIT = 300`, comfortably above the real `RESULTS_LIMIT =
    50`) and filtering/truncating in PHP costs nothing that matters yet.
    Worth revisiting if the catalog ever grows enough for that to change.
  - **Ineligible campaigns shown in "Ineligible"/"All" mode get a dimmed/
    desaturated treatment** (`.discover-card-ineligible{filter:
    grayscale(.8);opacity:.75}`) rather than a separate badge — reused
    the exact same visual language already established for inactive
    brand campaigns (`.campaign-card-inactive`), so "not for you" reads
    at a glance without adding markup to an already-dense hero card.
    This is a real, if partial, delivery of the long-planned "soft-
    eligibility greyscale" behavior described in every "Not started yet"
    entry since the Thirteenth round — worth noting there if that section
    gets rewritten again, since "greyscale for ineligible campaigns" is
    now partially done, not entirely unbuilt.
- **UI**: two new segmented-control rows ("Sort By", "Show") in the
  search card, below the search input — same 3-pill visual pattern as
  `menu-colors.blade.php`'s Auto/Light/Dark Appearance control, copied
  under its own `.discover-segmented` class rather than reusing/
  generalizing that existing one (same handful of declarations either
  way; avoids touching an already-tested, unrelated component for a
  change scoped to this one page). Clicking a pill updates the active
  state and immediately re-fetches (no debounce — unlike the search box,
  these are discrete choices, not as-you-type text).
- Verified: `php -l`, Blade compile-then-lint, CSS brace-balance,
  `node --check` on the re-extracted rendered `<script>` block, and a
  disposable-data Tinker test covering all three eligibility failure
  modes independently (wrong niche, insufficient followers, wrong
  platform — each tested as its own campaign so a bug in one check
  couldn't hide behind another), confirming: "Eligible" mode shows only
  the two qualifying campaigns, "Ineligible" shows exactly the three
  disqualified ones, "All" shows all five with correct `is_eligible`
  flags on each, Newest/Oldest sort order correctly (caught a real test-
  authoring mistake along the way, not a code bug: `created_at` isn't
  fillable, so passing it to `create()` is silently ignored and Eloquent
  stamps "now" regardless — needed direct attribute assignment + `save()`
  to actually backdate the test fixture), invalid `sort`/`eligibility`
  values are correctly rejected by validation, and the `search()` HTTP
  endpoint's JSON output matches the direct-call result. A DOM-stub
  Node simulation (extending the same fake-`L`-Leaflet harness from the
  Fourteenth round) confirmed the segmented controls' click handlers run
  without throwing, correctly toggle the `.active` class between pills,
  and correctly include `sort`/`eligibility` in every re-fetch — and
  confirmed the ineligible-card dimming class is applied/omitted
  correctly for the two card types.
- **Not yet live-browser-tested** — same caveat as every discovery-page
  round above, now also covering: how the two segmented-control rows
  actually feel/fit on a real small screen (six pills across two rows
  plus the search box is a fair amount of vertical space in the search
  card — worth a live look at whether it feels cramped), and whether the
  grayscale-ineligible-card treatment reads clearly at a glance the way
  it's intended to.
- **Suggested further filters, discussed but not built this round** (the
  user asked directly what else would help; recommendation given, not
  yet actioned): Collaboration Type (Advertisement/Review) and Payment
  Type (Cash/Comped/Both) as the next candidates — cheap, the data's
  already on every campaign, same pill-toggle pattern as this round's
  Sort/Show controls. A niche multi-select filter was suggested against
  for now, on the reasoning that "Eligible" mode already surfaces niche-
  matched campaigns via the influencer's own profile, so a separate
  niche filter would mostly duplicate that; a distance-radius slider
  (pairing with "Near Me" sort) was also floated as a possible future
  addition once there's enough real campaign density for "within Xkm"
  to matter.

**Eighteenth round — remove the page-title bar, scroll-driven map fade,
heading rename, same chat as the four rounds above.** Code-level/Tinker +
Node-simulation verified only — not yet a real browser pass.
- **No `page-title` bar on the discovery page anymore**, per explicit
  request ("we don't need the top Discover title... fill the top of the
  screen with the map") — `influencer/discover.blade.php` dropped its
  `<div class="page-title page-title-fixed"><h1>Discover</h1></div>` +
  `.page-title-clear` spacer entirely, so `#discover-map` (`.card-fixed`)
  is now the very first element in `@section('content')`. Since a
  `position:fixed` element with no explicit `top` uses its "static
  position" (where it would sit in normal flow) — the same mechanic every
  page-title-fixed page in this app already relies on — the map now
  lands right at the true top of the viewport (y=0) instead of below a
  title bar, intentionally bleeding under iOS's translucent status bar
  (`apple-mobile-web-app-status-bar-style: black-translucent` exists
  specifically to allow this — an immersive full-bleed look, not an
  oversight). This is the first page in the app without a `page-title` at
  all; the "Discover" branding that used to live in that title bar now
  lives in the search card's own heading instead (see below), so nothing
  was lost, just relocated.
- **"Near You" heading renamed to "Discover"** (`influencer/discover.
  blade.php`'s search-card `<h2>`), per explicit request — doubles as the
  page's only remaining "Discover" label now that the title bar is gone.
- **Map now fades out as the page scrolls down and back in as it scrolls
  back up** — a genuinely new interaction, not a bug fix. Driven directly
  by `window.scrollY` on every scroll event (rAF-throttled — a `ticking`
  flag skips redundant `requestAnimationFrame` calls within the same
  frame — but deliberately **no CSS `transition`** on opacity: a
  transition would visibly lag behind the actual scroll position instead
  of tracking it 1:1, which reads as janky for a scroll-linked effect
  where the whole point is that it moves exactly with your finger).
  Opacity is `1 - (scrollY / mapHeight)`, clamped to `[0, 1]` — fades
  fully over exactly the map's own height, so it's fully transparent
  right around where it would have scrolled out of view anyway, and
  because it's a pure function of the CURRENT scroll position rather than
  a one-shot animation, "reappear on scroll back up" falls out for free —
  no separate up/down direction tracking needed. `mapHeight` is cached
  from `mapEl.offsetHeight` and recomputed in the same `resize` listener
  that already calls `map.invalidateSize()` (Fourteenth/Sixteenth
  rounds), since the `dvh`-based height that listener already exists for
  is exactly the same value this fade distance depends on. Added
  `will-change: opacity` to `.discover-map` (`app-theme.css`) as a
  compositing hint, since this writes the property every animation frame
  during a scroll — no known conflict with vendor CSS the way `will-
  change: transform` had elsewhere in this app (see the wizard-blur saga
  above), since nothing else in this app's CSS or vendor's own touches
  `opacity` on this specific element.
- Verified: `php -l`, Blade compile-then-lint, CSS brace-balance,
  `node --check` on the re-extracted rendered `<script>` block, a Tinker
  render confirming zero `page-title`/`page-title-clear` markup remains
  on this page and the map div is the first element after `.page-content`
  opens, and a DOM-stub Node simulation (extending the same fake-`L`
  harness from earlier rounds, this time also faking `window.scrollY`/
  `requestAnimationFrame`/the `scroll`/`resize` listener registries)
  confirming: opacity starts at 1, reaches ~0.5 at exactly half the map's
  height scrolled, clamps to 0 (never negative) well past a full map-
  height of scroll, correctly returns to 1 when scrolled back to the top,
  and recomputes correctly against a new `offsetHeight` after a simulated
  resize.
- **Not yet live-browser-tested** — same caveat as every discovery-page
  round above, now specifically including how the fade actually feels
  during a real touch-scroll (rAF-throttled scroll-linked opacity can
  still feel different on real hardware than in a synthetic test), and
  whether bleeding the map under the status bar reads as intentional/
  polished or just looks like a missing header on a real device.

**Nineteenth round — Offer application (influencer-side), the first real
slice of it. Tap a campaign card on the discovery page → detail action-
sheet → pick a date → "I'm Interested" → optional message → "Send
Application" → a real `applications` row. Same chat as the five rounds
above.** This is genuinely new marketplace functionality, not a
discovery-page tweak — the first place in the app where an influencer
takes an action with lasting consequence (previously, discovery was
pure browse/search, no click-through at all, by earlier rounds'
deliberate "no fake interactivity" decision — that decision is now
superseded, this is what it was waiting for). Code-level/Tinker +
Node-simulation verified only — not yet a real browser pass.
- **New `applications` table/model** (`influencer_profile_id`,
  `campaign_id`, `offer_id`, `message` nullable, `status` default
  `pending`) — `offer_id` because an application is always for one
  specific bookable date (Offer = one date-slot, see the Sixth-round
  rearchitecture), `campaign_id` because **one application per
  influencer per campaign** is enforced via a DB unique constraint on
  `(influencer_profile_id, campaign_id)` — picking a date is part of
  that single application, not grounds for several independent ones to
  the same campaign. `status` (`pending|accepted|declined`) exists from
  day one even though brand-side review/accept/decline isn't built yet
  (see "Not started yet" below) — every application needs a status, and
  retrofitting one onto existing rows later would be more disruptive
  than including it now.
- **New `CampaignEligibilityService`**, extracted from
  `CampaignDiscoveryController` (which now injects and calls it, exactly
  as before, just relocated) rather than duplicated — `ApplicationController`
  needs the *exact* same eligibility definition for its actual apply-time
  gate that discovery's "Show: Eligible/Ineligible/All" filter already
  uses for display, and two independently-maintained copies drifting
  apart (discovery says "eligible", applying then rejects it, or vice
  versa) would be a real, confusing bug class. This is this project's
  first extraction specifically to prevent that kind of drift between
  two controllers, not just a tidiness pass.
- **New `ApplicationController`**: `show(Campaign $campaign)` (GET JSON,
  populates the detail sheet — full campaign info, available dates,
  `is_eligible`/`allow_ineligible_to_apply`, and whether/what this
  influencer already applied) and `store()` (POST, creates the
  Application). `show()` filters the campaign's Offers down to ones
  still actually bookable — `application_deadline` null or not yet
  passed, `visit_window_end` not in the past — a campaign can be active
  with an Offer whose date has already gone by, and that shouldn't be
  presented as choosable. `store()` never trusts the client's `offer_id`
  blindly: it's checked against the resolved `Campaign` to confirm it
  actually belongs to it (422 otherwise) — same "never trust client-
  supplied IDs/geometry outright" discipline already established
  elsewhere in this codebase (e.g. the cover-image crop rectangle).
  Rejects with 422 on a duplicate application, 403 when ineligible and
  `allow_ineligible_to_apply` is false — **this is the first place in
  the app where eligibility is actually *enforced*, not just displayed**;
  every earlier round explicitly deferred this ("soft eligibility... not
  yet enforced").
- **New `components/campaign-detail-sheet.blade.php`** — a single shared
  action-sheet (same "one instance, populated via fetch on demand"
  convention as `campaign-edit-wizard.blade.php`'s
  `window.openEditWizardForCampaign()`; this one exposes
  `window.openCampaignDetail(campaignId)`, called from a click listener
  added to each dynamically-rendered card in `influencer/discover.
  blade.php`). Structurally based on `theme-source/component-action-
  sheets.html`'s "Cart Items List" (`#menu-cart`) pattern per explicit
  request — the same "d-flex list of items → divider → summary block →
  divider → action buttons" shape, with the campaign's available dates
  filling the "items" role and the I'm Interested/message/Send
  Application block filling the "checkout" role. Uses the same
  `.wizard-menu-step` sheet-chrome class as the campaign wizard
  (`menu-box-bottom` + `menu-box-detached` + the established GPU-layer
  Safari-blur-fix + `max-height` treatment from the Eleventh/Twelfth
  rounds) rather than inventing new sheet chrome or risking the same
  bugs those rounds already fixed once.
  - **Available Dates are single-select pills** (`.discover-date-pill`,
    new small CSS rule) — clicking swaps `.active` between them; the
    earliest date (offers arrive sorted by `visit_window_start`) is
    auto-selected on open so a single-date campaign (the common case
    today) needs no extra tap. Deliberately NOT the multi-select
    interest-check pattern used for niches/platforms elsewhere in this
    app — a different, single-select interaction, so it gets its own
    small treatment rather than reusing that one.
  - **Two-stage reveal within one sheet**: campaign details + date
    picker + a single "I'm Interested" button by default; clicking it
    hides that button and reveals a Message to Host textarea (optional,
    max 500, reusing the exact same fixed-106px-height textarea CSS rule
    already established for the campaign wizard's own textareas — just
    added this field's id to that existing selector list rather than
    inventing a new height value) + character counter + "Send
    Application". No separate second sheet — matches the user's own
    framing ("...at which point a message to host field will appear")
    precisely.
  - **Three gated states**, computed from `show()`'s response and
    silently swapping what's offered instead of a generic error: already
    applied (button hidden, a status note shown instead — the first
    place in the UI that surfaces `applications.status`, even though
    nothing can change it from `pending` yet); ineligible with
    `allow_ineligible_to_apply` false (button hidden, a red note
    explaining why); ineligible with the override true (button still
    shown, a muted informational note instead of blocking anything) —
    this is a genuinely real, if partial, delivery of the long-planned
    soft-eligibility UI described in every "Not started yet" entry since
    the Thirteenth round, this time on the actual apply path rather than
    only the discovery list's dimmed-card treatment from the Seventeenth
    round.
- Verified: `php -l` on every new/touched PHP and Blade file, the new
  migration ran clean (`php artisan migrate --force`), CSS brace-balance,
  Blade compile-then-lint, `node --check` on the discovery page's now-3
  extracted `<script>` blocks (page script + map + the new sheet
  component). A disposable-data Tinker test called `ApplicationController`
  directly end to end: `show()` correctly excludes a past-dated Offer and
  includes a future one, correctly reports `is_eligible`/`already_applied`;
  `store()` successfully creates an application with the right offer_id
  and message; a second identical `store()` call is correctly rejected
  422 (duplicate); an ineligible campaign with no override is correctly
  rejected 403 and creates no row; the same campaign with
  `allow_ineligible_to_apply` flipped true correctly succeeds; an
  `offer_id` belonging to a *different* campaign than the one being
  applied to is correctly rejected 422 (caught via `abort_unless`, which
  throws an uncaught `HttpException` when a controller method is called
  directly outside the kernel's exception-handling middleware — expected
  test-harness behavior, not a bug, confirmed by catching the exception
  directly and checking its status code). A DOM-stub Node simulation
  (extending the same fake-`L`-Leaflet harness from earlier rounds, this
  time evaluating and running BOTH the discovery page's own script and
  the detail sheet component's script together, since they now coexist
  on one page) confirmed the full real interaction end to end without
  throwing: card tap → fetch → populate name/business/dates → date pills
  render with the first auto-selected → selecting a different pill moves
  `.active` correctly → "I'm Interested" hides itself and reveals the
  message block → typing updates the live character counter correctly →
  "Send Application" POSTs a payload with the *selected* (not just the
  first) offer_id and the typed message → success toast fires — plus the
  ineligible-hides-button and already-applied-hides-button states
  independently.
- **Not yet live-browser-tested** — same caveat as every discovery-page
  round above, now specifically covering: the sheet's actual scroll/tap
  feel with a longer campaign description, whether the two-stage reveal
  (button → message field) feels natural rather than jarring, and the
  three gated states' actual visual presentation across both themes.

**Twentieth round — the influencer's own "Offers" page: their application
list, with a status filter and a sort control. Same chat as the
Nineteenth round, direct follow-up — this is exactly the gap that
round's own "Not started yet" note flagged (an influencer had no way to
see their own applications anywhere except the single-campaign "already
applied" note inside the detail sheet).** Code-level/Tinker verified
only — not yet a real browser pass.
- **This is the page the bottom-nav's "Offers" tab was always meant to
  point at** — that tab (gift icon) existed since the Twelfth-round icon
  reassignment but was still a `href="#"` placeholder with no real
  destination until now; wired to the new `offers.index` route, with
  `active-nav` highlighting matching every other bottom-tab. No sidebar
  entry added alongside it (unlike Campaigns, which got both) — the
  sidebar never had an Offers placeholder row to begin with, so there
  was nothing existing to wire there.
- **Plain server-rendered, query-string-driven filter/sort — NOT the
  discovery page's live-AJAX approach**, a deliberate difference between
  the two pages rather than an inconsistency: discovery's AJAX exists
  because of the map (markers need to update live) and the as-you-type
  search box; this page has neither, just discrete Status/Sort By pill
  choices on what's normally a short personal list, so plain `<a
  href="?status=...&sort=...">` links + a full page reload per choice is
  simpler, needs zero custom JS, and costs nothing that matters for a
  list this size.
- **"Expired" is the fourth status** (alongside `pending`/`accepted`/
  `rejected`) shown here, but it is **not stored in the database** —
  `applications.status` only ever holds those three real values.
  "Expired" is derived at read time (`ApplicationController::index()`):
  a still-`pending` application whose Offer's `visit_window_end` has
  already passed displays as Expired. This app has no scheduled-job/cron
  infrastructure to flip statuses over time, so computing it live at
  request time is simpler and can't ever drift out of sync with reality
  the way a background job's cached state could. Verified this
  distinction specifically, since it's the one part of this page with
  real logic to get wrong: an application stored as `status='pending'`
  with a past-dated offer correctly shows as Expired and correctly gets
  excluded from `status=pending` filtering (excluded, not double-
  counted), while a genuinely current `pending` application correctly
  stays Pending.
- **Terminology settled as "Rejected", not "Declined"** — the
  Nineteenth round's migration comment had used "declined" (matching the
  original product-spec wording), but since brand-side accept/reject
  isn't built yet, nothing in the codebase had ever actually written
  that value anywhere. This was the first round to need a real display
  label for it, so "Rejected" (matching this round's own explicit
  wording) was adopted as the canonical term going forward and the
  migration's comment updated to match — safe to settle cleanly now,
  would have been a real migration/backfill concern later once real
  brand-set statuses existed.
- **Two small CSS classes renamed from discovery-specific to generic**,
  now that this page reuses them: `.discover-segmented` → `.segmented-
  control`, `.discover-inline-icon` → `.icon-inline-sm` (updated
  everywhere they're used — both discovery's own Sort By/Show controls
  and its inline distance-icon, plus this round's new Status/Sort By
  controls and the calendar icon on each application row). Renamed
  rather than leaving the discovery-branded names on a second, unrelated
  page — `.discover-segmented` on `influencer/offers.blade.php` would
  have been actively misleading to a future reader.
- Application rows reuse the "Cart Items List" `d-flex` pattern already
  established for the Nineteenth round's Available Dates picker and
  matching the campaign's own image/`gradient-highlight` fallback
  convention from `campaign-card.blade.php` — thumbnail (or a themed
  icon badge when the campaign has no cover image), campaign name,
  business name, a calendar-icon date line (reusing
  `ApplicationController::dateLabel()`, already written for the detail
  sheet — no duplication), and a color-coded status badge (`bg-green-
  dark` Accepted, `bg-yellow-dark` Pending, `bg-red-dark` Rejected,
  `bg-gray-dark` Expired).
- Verified: `php -l` on every touched/new file, Blade compile-then-lint,
  CSS brace-balance, and a disposable-data Tinker test covering all of
  it end to end — one influencer with 4 applications (one of each real
  status, plus the derived-Expired case built by leaving an application
  `pending` against a past-dated offer): confirmed each of the 5 status
  filters (`all`/`pending`/`accepted`/`rejected`/`expired`) shows exactly
  the right subset (specifically confirming `pending` correctly excludes
  the expired-in-the-DB-but-not-in-the-DB-literally application), all 3
  sorts order correctly (`newest`/`oldest` by application `created_at`,
  `visit` by the offer's `visit_window_start`), invalid/garbage query
  string values fall back to defaults without erroring, the zero-
  applications empty state renders correctly for a fresh influencer, and
  the bottom-nav tab's href actually resolves to the new route on a real
  rendered page.
- **Not yet live-browser-tested** — same caveat as every round in this
  chat: the 5-pill Status row's actual fit/wrap on a real small screen
  (tighter than discovery's 3-pill rows), the status badge colors across
  both themes and at least one accent color, and the list-row layout
  with a genuinely long campaign name (`text-truncate` is applied, but
  worth confirming it reads right live).

**Twenty-first round — Content Niche filter on Discovery (a real native
`<select>`, the app's first) + bottom-nav labels restored under every
icon app-wide. Two independent, unrelated requests handled in the same
turn.** Code-level/Tinker + Node-simulation verified only — not yet a
real browser pass.
- **Content Niche filter**: a single-select dropdown ("All Niches" +
  each of the 15 `ContentNiche` rows, ordered by `sort_order`) added to
  the discovery page's filter card, below "Show". Explicit user
  preference for a dropdown "to save space" over a pill row (this app's
  usual multi-select convention for niches elsewhere, e.g. onboarding's
  content-niche picker) — deliberately single-select here, campaign
  matches if it has that one niche among its own (a campaign's niches
  are already a many-to-many set from the brand's side; this layers a
  single-value "has at least one niche row equal to this id" filter on
  top, not an overlap check). `CampaignDiscoveryController::
  searchCampaigns()` gained a `$nicheId` parameter (nullable int,
  validated `exists:content_niches,id`), applied as a `whereHas('niches',
  ...)` clause alongside the existing search/sort/eligibility logic;
  `index()` now also passes the ordered niche list to the view.
  - **This app's first real `<select>`** — every other selection UI so
    far uses checkboxes, pills, or radios. Vendor's own
    `.input-style select{-webkit-appearance:none}` strips the native
    arrow and expects a re-added one via `.input-style span{position:
    absolute;top:50%;margin-top:-5px;right:5px}` — the same "vendor's
    centering math assumes a ~10px FontAwesome text glyph, not a sized
    replaced SVG element" gotcha documented at length elsewhere in this
    file for every other icon in the FontAwesome-to-Ionicons migration.
    Skipped that wrapper entirely rather than fighting it again: the
    chevron (`chevron-down`, newly fetched) is a plain sibling
    `<ion-icon class="select-chevron-icon">` with its own explicit
    `top:50%;transform:translateY(-50%)` centering, the same direct-
    positioning pattern already used everywhere else in this app for
    exactly this reason.
- **Bottom-nav tab labels: added under every icon, then fully reverted
  in the same chat, next message** — tried (guest bar and both
  authenticated variants share one `.footer-bar-4` class, so it briefly
  reached every tab app-wide, not just influencer's), reported live as
  "they don't look good," and undone immediately. What it involved,
  since a future chat may see this pattern proposed again: overriding
  vendor's `!important`-hidden `.footer-bar-4 span{display:none}` back
  to visible, switching `.footer-bar-4 a` to `flex-direction:column` to
  stack icon-over-label, and recalculating the active-tab circle
  indicator's position/size to sit behind just the icon rather than the
  icon+label block. All of that was removed again — `.footer-bar-4`
  is back to exactly its prior icon-only state, comment restored to
  match. **Take "reported as not looking good" as a real signal against
  retrying this specific approach** (stacked label under a small flat
  icon in this particular glass-pill bar) rather than assuming a
  different implementation of the same idea would fare better.
- Verified (the Content Niche filter only, the other change was a full
  same-round revert with nothing new to verify): `php -l` on every
  touched file, CSS brace-balance, Blade compile-then-lint,
  `node --check` on the re-extracted rendered `<script>` blocks, and a
  disposable-data Tinker test confirming: no-filter shows all 3 test
  campaigns, filtering by niche A/B correctly includes campaigns
  carrying that niche (including one carrying both) and excludes ones
  that don't, the `search()` HTTP endpoint accepts and applies the
  `niche` param identically to the direct call, an invalid niche id is
  rejected by validation, the rendered dropdown contains correctly-
  HTML-escaped versions of all 15 real niche names (caught a real test-
  authoring mistake, not a code bug, along the way: two niche names
  contain literal `&` — "Health & Wellness", "Food & Drink" — so
  comparing against the raw DB string fails against Blade's correctly-
  escaped `&amp;` output; fixed by comparing against `htmlspecialchars()`
  output instead), and a guest-home-page render confirming the (since-
  reverted) shared `.footer-bar-4` class change didn't break that page.
  A DOM-stub Node simulation (extending the same harness from earlier
  rounds) confirmed selecting a niche fires a re-fetch with the correct
  `niche=` param and resetting to "All Niches" correctly omits it.
- **Not yet live-browser-tested** — same caveat as every round in this
  chat, now specifically covering the native `<select>`'s actual tap/
  open feel and chevron alignment on a real device (no way to preview a
  platform-native select dropdown outside a browser).

**Twenty-second round — major rearchitecture: field ownership moved back
from Campaign DOWN to Offer, partially reversing the Sixth round's own
consolidation, plus a required per-offer cover image and campaign-card
eligible-offer-count on Discovery. Explicit user request, not a
discovered bug**: *"I want to be able to make different types of offer
within a campaign as long as it's within the settings of the campaign
— [collaboration type/payment], as well as minimum reach and social
channels requirements [could be set] on an offer by offer basis."*
Confirmed via a follow-up question: campaign cards stay the discovery
unit (not offer-level cards), showing an eligible-offer-count; a
campaign stays discoverable until the last day of any of its offers.
Confirmed via a mid-turn addition: each Offer now also needs its own
required cover image, since offers within one campaign can look as
different as "three-course dinner + IG Story" vs. "wine tasting + TikTok
Reel." Code-level/Tinker + HTTP-kernel-render + `node --check` verified
only — not yet a real browser pass, hand back for live testing before
treating this as done the way influencer onboarding is.
- **Campaign now owns only**: name, description, cover image, content
  niches (`campaign_niches` — the shared theme across a campaign's
  offers, deliberately NOT moved), capacity mode/total slots, status.
  **Offer now owns**: `collaboration_type`, `brand_brief`, `payment_type`/
  `cash_amount`/`cash_description`/`comped_description`, `min_followers`,
  `allow_ineligible_to_apply`, a required `feature_image`, plus its
  existing timing/slots/guests/deadline fields. `campaign_platforms` was
  dropped entirely and replaced by `offer_platforms` (new `OfferPlatform`
  model, same pivot-as-model convention as everywhere else in this app —
  `CampaignPlatform` deleted). Five new migrations
  (`2026_08_19_000000` through `000400`) implement this: add the 9 fields
  to `offers`; create `offer_platforms`; backfill every existing offer's
  fields from its parent campaign via raw `DB::table()` queries (not
  Eloquent, to avoid coupling to model shape mid-migration-sequence) —
  including copying `campaign_platforms` rows into `offer_platforms` per
  offer; drop the 8 fields from `campaigns`; drop `campaign_platforms`.
  Ran clean against live production data — confirmed via Tinker that a
  few legacy test campaigns had blank collaboration_type/payment/
  min_followers post-backfill (pre-existing messy test data from earlier
  rounds, not a migration bug) and that one offer's `feature_image`
  landed `NULL` post-backfill (its parent campaign had never had one set
  either — a real, if minor, pre-existing data gap, left as-is since it's
  legacy test data, not something requiring a fix).
- **`CampaignEligibilityService::isEligible()` signature changed** to
  `isEligible(Campaign $campaign, Offer $offer, array $inputs)` —
  `min_followers`/platforms now read from the Offer, niches still read
  from the Campaign (the one piece of eligibility that stayed shared).
  Same service, same "prevent drift between discovery's filter and
  apply-time's gate" role it was extracted for in the Nineteenth round —
  now genuinely doing more work per call than before, computed per-offer
  rather than once per campaign.
- **`CampaignDiscoveryController::searchCampaigns()`**: a campaign stays
  discoverable as long as at least one of its offers hasn't reached its
  last bookable day yet (`whereHas('offers', fn($q) => $q->whereDate(
  'visit_window_end', '>=', $today))`, replacing the old unconditional
  "has any offers" check — the exact rule the user confirmed via the
  clarifying question). Eligibility is computed per-offer and then
  AGGREGATED to the campaign card: `is_eligible` is true if the
  influencer qualifies for at least one still-bookable offer, and the
  card payload gained `offers_count`/`eligible_offers_count` so the
  influencer can see at a glance how many of a campaign's offers they
  actually qualify for — the confirmed answer to "how should Discovery
  represent campaigns whose offers differ." `collaboration_type`/
  `payment_type`/`cash_amount` were removed from the campaign card
  payload entirely (no single value would be accurate once offers can
  differ).
- **`ApplicationController::show()`** now returns each bookable offer's
  own full field set (collaboration type, brief, payment, min_followers,
  platforms, cover image, `is_eligible`) instead of a handful of
  campaign-level fields; `store()`'s eligibility gate now checks the
  specific `Offer`'s own `allow_ineligible_to_apply`, not the campaign's
  — this is the actual apply-time enforcement point, so it has to match
  whichever offer the influencer picked, not a campaign-wide value.
- **`CampaignController`** (`store`/`update`/`edit`) simplified back down
  to just the Campaign-level fields — no more `platforms`/eligibility/
  payment validation or pivot-row creation in any of the three.
  `uploadCoverImage()` needed zero changes to become reusable for offer
  cover images too — it already took no Campaign/Offer parameter, a
  purely stateless crop/upload/webp-save utility, confirmed and reused
  as-is by both wizards' crop sheets.
- **`OfferController::offerRules()`** (renamed from `timingRules()`)
  massively expanded to cover all 15 new/existing field groups, shared
  by both `store()` (add-offer, prefix `offer.`, max 5 dates — a
  "specific dates" submission can still become several independent
  Offers, `Campaign::createOffersFromData()`, renamed from
  `createOffersFromTiming()`) and `update()` (offer edit, no prefix, max
  1 date). `slots` stays conditionally required only when the campaign's
  own `capacity_mode` is `offer`, matching the unchanged conditional UI.
- **`campaign-wizard.blade.php` shrank from 4 steps to 3** (Campaign
  Basics / Content Niches / Capacity & Review) — Collaboration & Payment
  and the min_followers/platforms/allow_ineligible portion of Eligibility
  were removed entirely, along with their ~250 lines of associated JS
  (label-swapping, payment-field show/hide, character-counter validation
  for the brief/cash/comped fields). The Publish payload dropped all 9
  now-nonexistent-on-Campaign fields. **`campaign-edit-wizard.blade.php`**
  shrank the same way (4 steps → 3) — its old locked/read-only
  "Collaboration & Payment" step is gone outright (nothing left on
  Campaign to lock-display there), and its Eligibility step shrank to
  niches-only (capacity_mode stays the one remaining locked field, on
  what's now step 3).
- **`add-offer-wizard.blade.php` expanded from a single bottom sheet into
  a 3-step wizard** (Offer Basics + cover image upload/crop / Payment &
  Reach / Timing & Capacity) — essentially the content removed from the
  campaign wizard above, relocated here almost verbatim (same collab-
  type pills, brief textarea with label-swap, payment pills with cash/
  comped conditional fields + character-counter validation, min_followers
  slider, platform checkboxes, allow-ineligible checkbox), PLUS a full
  cover-image upload+crop flow cloned from the campaign wizard's own
  Step 1 (its own crop sheet `#menu-add-offer-cover-crop`, its own hidden
  `feature_image` field, all ids prefixed `add-offer-` to coexist safely
  with the campaign wizard on the same page). **`brand/campaigns/offers/
  edit.blade.php`** gained the identical field set (still a plain page,
  not a wizard — editing one existing offer doesn't need a guided
  multi-step flow), pre-filled from the now-expanded `OfferController::
  edit()` payload, including an editable cover image; its old "name/
  description/eligibility are set on the campaign, not per offer" note
  was removed since that's no longer true.
- **`brand/campaigns/offers/index.blade.php`**: fixed a real stale-
  reference bug this round's own backend changes would otherwise have
  introduced — the offer card's icon read `$campaign->collaboration_type`
  (a field that no longer exists on Campaign at all, not just renamed),
  now reads `$offer->collaboration_type`; cards also now show each
  offer's own cover image as a background (falling back to the existing
  `gradient-highlight` treatment when unset) instead of a bare icon tile,
  so differently-themed offers actually look different in the list, per
  the cover-image request's own stated purpose. **`home/brand.blade.php`**
  had the exact same class of stale reference in its "Your Top Campaign"
  card (`$topCampaign->collaboration_type`, a leftover from the Sixth
  round's opposite-direction move) — fixed to read
  `$topCampaignOffer?->collaboration_type` instead, found during this
  round's own verification sweep rather than live-reported.
- **`influencer/discover.blade.php`**'s result-card meta row swapped its
  middle/right columns from `item.collaboration_type`/`item.payment_type`/
  `item.cash_amount` (fields that no longer exist in the discovery
  payload) to `item.offers_count`/`item.eligible_offers_count` — "3
  offers" / "2 of 3 eligible", matching the controller's new aggregated
  payload.
- **`campaign-detail-sheet.blade.php`** rebuilt: the old flat row of
  plain date-label pills (`.discover-date-pill`) became a list of full
  SELECTABLE OFFER ROWS (`.campaign-detail-offer-row`, new CSS in
  `app-theme.css` — a highlighted border + a checkmark-circle icon shown
  only on the `.active` row, replacing the old background-color pill
  toggle), each showing its own cover image thumbnail (or a themed
  gradient+icon fallback), collaboration type, payment label, and
  min_followers/guests — genuinely different-looking rows for genuinely
  different offers, not just a date. Eligibility display and the "I'm
  Interested" button's gating are now REACTIVE — recomputed every time
  the influencer selects a different offer row
  (`refreshEligibilityDisplay()`), rather than computed once from a
  single campaign-level value the way the sheet worked before this
  round. "Already applied" stays a campaign-level check (unchanged — one
  application per influencer per campaign, however many offers it has).
  The campaign-level 3-column meta row (location/collab/payment) was
  simplified to just a location line, since collab/payment aren't
  campaign-level facts anymore; the campaign-level brief block became
  per-offer, updating to match whichever offer is currently selected.
- **A genuinely new verification technique surfaced a real test-
  authoring gap this round, not a code bug**: an HTTP-kernel-level Tinker
  render of the discovery page initially threw an uncaught
  `HttpException` from `CampaignDiscoveryController::index()`'s own
  `abort_unless($user->account_type === 'influencer')` — looked like a
  real regression at first, but tracing it (temporarily `dump()`-
  instrumenting the controller, confirmed harmless after reverting) showed
  the controller-level check was passing fine; the exception was actually
  thrown during `->render()`, from a DIFFERENT, unrelated check deeper in
  `layouts/app.blade.php` that reads `auth()->user()` (the real
  authenticated-session facade), not `$request->user()` — and the test
  script had only ever set the latter via `setUserResolver()`, never
  called `auth()->login()` for the influencer test user the way it
  already did for the brand one earlier in the same script. **Rule of
  thumb for any future Tinker-level render test in this codebase**: a
  controller method called directly only needs `$request->user()`
  wired (via `setUserResolver()`) to satisfy its own `abort_unless`
  checks, but rendering the FULL page additionally exercises
  `layouts/app.blade.php` and every component it includes, which read
  `auth()->user()` — both need to be set to the same user for a full
  render to succeed, not just one.
- Verified: `php -l` on every touched/new PHP and Blade file; Blade
  `compileString()`-then-lint on every touched Blade file (catches
  `@directive`-in-comment-shaped-text bugs invisible to plain source
  linting, per the standing rule documented in the Third follow-up round
  above); CSS brace-balance check on `app-theme.css` after the new
  `.campaign-detail-offer-row` rules; `node --check` (via Plesk's
  `/opt/plesk/node/24/bin/node`) on all 10 extracted `<script>` blocks
  across the 4 touched pages; a 13-assertion disposable-data Tinker test
  building a real two-offer campaign ("Restaurant A" with a high-reach
  cash/Instagram/advertisement offer and a low-reach comped/TikTok/review
  offer, matching the user's own example) and confirming per-offer
  eligibility correctly differs by follower count, niche, AND platform
  independently, `allow_ineligible_to_apply` correctly blocks/allows per-
  offer, `OfferController::offerRules()`'s `Validator::make()` output
  correctly rejects a missing cash amount / missing slots (capacity_mode
  offer) / a legacy stock-image path, and `CampaignController::update()`'s
  simplified rules correctly accept a payload with no collaboration/
  payment/eligibility fields at all; full HTTP-kernel-level Tinker
  renders of all 4 touched pages (campaigns index, offers index, offer
  edit, discovery) confirming zero leaked Blade syntax, the correct
  (shrunk) step counts on both campaign wizards, the 3-step add-offer
  wizard, correct field pre-fill on the offer edit page, and no leaked
  now-nonexistent field references in the discovery page's own JS; and a
  cross-check confirming every single `getElementById(...)` call across
  all 4 pages' extracted scripts (150 references total) resolves to a
  real id that actually exists in that page's own rendered markup — the
  single most common failure class in this codebase's own JS bug history
  (per the "Ionicons gotchas"/wizard-blur sagas elsewhere in this file).
- **Not yet live-browser-tested** — this is a bigger structural change
  than most prior rounds (schema, 4 controllers, and 6 view files all
  moved together), so a full pass matters more than usual before treating
  this as done: campaign creation (3 steps) → add an offer with its own
  cover image/collaboration/payment/reach (3-step add-offer wizard) →
  add a SECOND, differently-configured offer to the same campaign →
  confirm both show up distinctly on the offers list and on Discovery →
  tap into the campaign detail sheet and confirm the two offer rows show
  different eligibility/payment/cover images → edit an existing offer →
  edit the campaign itself (now-shrunk 3-step edit wizard). The crop-
  sheet drag/zoom interaction on the NEW add-offer wizard's own cover
  image flow (a second, independent instance of that whole interaction,
  cloned rather than shared) especially needs real-device eyes, since
  nothing about a cloned interactive drag/pointer flow can be verified
  without a real touchscreen/mouse.

**Small follow-up, same chat: Application Deadline removed from Offer
entirely.** Explicit user decision after being asked what the field was
for: *"Let's not confuse things and remove application deadline. It's
implied that the offer validity period is the deadline itself."* — an
offer's own `visit_window_end` is now the sole cutoff for whether an
influencer can still apply; a separate deadline field just added a second
date that could contradict the visit window and wasn't worth the
confusion. New migration
(`2026_08_19_000500_drop_application_deadline_from_offers_table.php`)
drops the column outright (rather than editing the already-migrated
`create_offers_table` migration, per this project's established
several-small-migrations convention); `Offer`'s `$fillable`/casts,
`Campaign::createOffersFromData()`, `OfferController::offerRules()`/
`update()`, and `ApplicationController::show()`'s bookable-offers query
(which previously OR'd a null-or-future `application_deadline` alongside
the `visit_window_end >= today` check — now just the latter) all updated
to match. The date input and its payload field were removed from both
`add-offer-wizard.blade.php` and `brand/campaigns/offers/edit.blade.php`
— no replacement UI needed, since the field simply doesn't exist
anymore. Verified: `php artisan migrate --force` ran clean, `php -l` on
every touched file, Blade `compileString()`-then-lint on both touched
views, a grep sweep confirming zero remaining `application_deadline`
references anywhere outside the two migration files (the original
`create` and the new `drop`, both correctly still mentioning it), and a
Tinker check confirming the column is actually gone from the live
`offers` table schema and from `Offer`'s fillable list.

**Small follow-up, same chat: brand-side campaign cards
(`components/campaign-card.blade.php`) show more than just the name
now.** Per explicit request ("populate the campaign cards with more
relevant information"). Each card's `card-bottom` gained a meta row
above the title — offer count (`gift` icon) and applicant count
(`people` icon), plus a `bg-yellow-dark` "N pending" badge when the
campaign has pending applications (the actionable number, since offer
management — accept/reject — still doesn't exist, see "Not started yet"
below) — and a muted content-niches line below the title
(`·`-joined). `CampaignController::index()` now eager-loads
`niches.contentNiche` and uses `withCount()` for `offers`,
`applications`, and a conditional `pending_applications_count` (status
`pending`) so the card partial issues zero extra per-campaign queries in
its loop. Verified: `php -l`, Blade compile-then-lint, and a disposable-
data Tinker render (one campaign, 2 niches, 2 offers, 3 applications —
1 accepted + 2 pending) confirming the rendered HTML shows "2 offers",
"3 applicants", a "2 pending" badge, and both niche names joined
correctly. Not yet live-browser-tested — worth a look at how the new
meta row reads against a real cover photo, and whether the niches line
wraps/truncates acceptably for a campaign with several niches.

**Small follow-up, same chat: the first card in each "Active Campaigns"/
"Inactive Campaigns" section was visually overlapping its own block
title.** Root cause: the block-title wrapper uses vendor's `.mb-n3`
(`margin-bottom:-1rem !important`, i.e. -16px) to pull the section
heading closer to its cards — but vendor's own `.card-style` has zero
top margin (`margin:0px 15px 30px 15px`), so that -16px pull landed
directly on the card with nothing to absorb it. Fixed with a scoped
adjacent-sibling rule in `app-theme.css`, `.content.mb-n3 + .card-style
{ margin-top: 25px; }` — deliberately NOT a blanket `.card-style`
margin-top, which would have doubled up the spacing `.card-style`'s own
30px bottom margin already provides between cards within the same
section; the adjacent-sibling selector only ever matches the card
immediately following a title wrapper, i.e. exactly the first card in
each section. `brand/campaigns/index.blade.php` is the only place in the
app using this `.content.mb-n3` + card-loop pattern, confirmed via grep,
so no other page needed checking. Verified: CSS brace-balance count, and
a regex check against a real Tinker-rendered page confirming the
`.content.mb-n3` title `<div>` is immediately followed by a `.card-style`
`<div>` in the actual markup (i.e. the adjacent-sibling selector really
does match). Not yet live-browser-tested.

**Small follow-up, same chat: Manage Campaign action-sheet
(`components/campaign-edit-sheet.blade.php`) had an asymmetric,
overly-wide gutter around its Edit/Deactivate/Delete rows.** Root cause,
per explicit user diagnosis: vendor's own `.content` already carries a
left/right margin (15px each side), and its `.list-menu` child ALSO
carries its own right margin (25px) on top of that — stacking into 15px
on the left vs. 40px on the right. This sheet's own parent
(`.menu-box-bottom`, used without `menu-box-detached` here, unlike the
wizard sheets) already spans edge to edge with no inset of its own, so
`.content`'s margin wasn't clearing a real parent inset — it was pure
redundant spacing. Fixed by zeroing `.content`'s left/right margin
specifically for this sheet (`#menu-campaign-edit .content
{ margin-left: 0; margin-right: 0; }`), leaving `.list-menu`'s own
margin as the only one left sizing the gutter — scoped to this one
sheet, not a global `.content` change, since `.content`'s margin is
relied on as-is by every other menu/page in the app. Verified: CSS
brace-balance count, and a regex check against a real Tinker-rendered
page confirming `#menu-campaign-edit` actually contains a `.content`
element for the selector to match. Not yet live-browser-tested.

**Small follow-up, same chat: a third "Ended Campaigns" grouping added
to the brand campaigns list**, per explicit request — "campaigns go
[there] after the last date slots of all offers have passed." This is a
DERIVED grouping, not a stored status — same "compute at read time
rather than store/maintain a flag that can drift" philosophy already
established for the influencer Offers page's "Expired" application
status (Twentieth round) — an offer's own `visit_window_end` already
carries this information, so nothing new needed writing to the DB, and a
campaign automatically moves back out of Ended the moment a brand adds a
new future-dated offer to it, with no cleanup/backfill logic required.
- **Ended takes priority over the brand's own Active/Inactive toggle** —
  a campaign with no bookable dates left can't meaningfully be shown as
  "Active" regardless of that flag, so the partition happens BEFORE the
  existing `status` split: `CampaignController::index()` now also
  `withCount`s `offers as future_offers_count` (offers whose
  `visit_window_end` is null or still `>= today` — the exact inverse of
  `CampaignDiscoveryController`'s own "still bookable" test, just
  counted here instead of filtered there), then a campaign is Ended when
  `offers_count > 0 && future_offers_count === 0`. **A campaign with
  zero offers at all is never Ended** — nothing has "passed" yet for a
  campaign that hasn't had any dates set, so it stays wherever its own
  `status` puts it (this was an explicit edge case worth getting right,
  not an oversight — a freshly-created campaign with no offers yet
  shouldn't immediately show as "ended").
- **`campaign-card.blade.php`** gained an `$isEnded` parameter (defaults
  false, passed `true` only from the new Ended loop) and reuses the
  existing grayscale+blur `.campaign-card-inactive` visual treatment for
  BOTH real inactive-status campaigns and ended ones (`$isDimmed =
  $isInactive || $isEnded`) — same "dimmed = not currently live" visual
  language already established for ineligible discovery cards, no new
  CSS needed. An explicit "Ended" text badge (matching the existing
  "Featured" badge's own small-caption style) was added specifically
  because Ended can coincide with either Active or Inactive status
  underneath — a brand-paused campaign that's ALSO past its last offer
  date lands in the Ended section, and without the badge there'd be no
  way to tell that apart from a merely-paused one at a glance.
- `brand/campaigns/index.blade.php`'s "no campaigns yet" empty state now
  also checks `$endedCampaigns->isEmpty()` (previously only checked
  Active/Inactive, which would have incorrectly shown the empty state
  for a brand whose only campaign had already ended). The Twenty-second-
  round-era `.content.mb-n3 + .card-style` CSS fix (first-card-covers-
  title overlap) needed zero changes — it's a generic adjacent-sibling
  selector, not tied to specific section text, so it automatically
  covers the new "Ended Campaigns" heading too.
- Verified: `php -l` + Blade `compileString()`-then-lint on all three
  touched files; a 5-campaign disposable-data Tinker test covering every
  boundary case explicitly — active status with a future offer (stays
  Active), inactive status with a future offer (stays Inactive), active
  status with only a past offer (moves to Ended, confirmed NOT also in
  Active), a campaign with one past AND one future offer (confirmed
  stays Active — ANY future offer keeps a campaign alive, matching "the
  LAST date slot of ALL offers" from the request), and a freshly-created
  campaign with zero offers (confirmed stays Active, not Ended) — all 5
  landed in the correct section; and a regex check against the real
  rendered HTML confirming the new heading, the "Ended" badge text, and
  that the Ended section's own first card is immediately preceded by its
  title wrapper (so the existing overlap-fix CSS selector actually
  matches it too).
- **Not yet live-browser-tested** — worth confirming the "Ended" badge
  reads clearly alongside "Featured" when a campaign is somehow both,
  and that the grayscale+blur treatment doesn't read as confusingly
  identical to a merely-paused Inactive card without noticing the badge/
  section heading.

**Small follow-up, same chat: Inactive and Ended campaign sections
converted from a vertical card stack to a horizontal Splide slider, to
save screen space.** Per explicit request, matching `theme-source/page-
grocery-home-2.html`'s own "single-slider" pattern exactly (`splide
single-slider slider-no-arrows visible-slider slider-no-dots`, one
`.card-style` per `.splide__slide`, `ms-3 mb-1` margin override on the
slide's own card instead of `.card-style`'s default stacked-card margin
— see the "$inSlider" docblock on `campaign-card.blade.php`). **Active
Campaigns stays the existing vertical stack**, per explicit instruction
— only Inactive/Ended changed.
- **Splide.js is a genuinely new frontend dependency — self-hosted, not
  CDN, matching the same "this is a PWA" convention Leaflet was added
  under (Fourteenth round).** Confirmed via direct inspection that this
  app's own `custom.js` ALREADY calls `new Splide(...)` inside its
  DOMContentLoaded handler (it auto-initializes any `.single-slider`/
  `.double-slider`/`.tripple-slider`/`.topic-slider`/`.story-slider`
  element purely by class name, and `bootstrap.css` already bundles the
  FULL static Splide core CSS verbatim — `.splide__track`,
  `.splide__arrow`, `@keyframes splide-loading`, etc.) — but the actual
  Splide.js LIBRARY itself (the JS defining the global `Splide` class)
  was never vendored into this project at all, since nothing had used a
  slider before now. Fetched `@splidejs/splide@4.1.4`'s UMD build from
  unpkg to `public/gfx/scripts/splide/splide.min.js` (confirmed via its
  own trailing UMD wrapper that it assigns `globalThis.Splide` when
  loaded via a plain `<script>` tag, matching what `custom.js` expects)
  — no separate Splide CSS file needed, since `bootstrap.css` already has
  it. **Ordering note for future slider work in this codebase**: the
  script tag only needs to execute — anywhere — before the browser
  actually fires `DOMContentLoaded` (custom.js's Splide-init code runs
  inside that event, not at parse time), so pushing it via `@push
  ('scripts')` (landing after `custom.js`'s own `<script>` tag at the
  bottom of `layouts/app.blade.php`) works correctly despite the
  visually "later" position — `DOMContentLoaded` doesn't fire until every
  synchronous script in the document, including ones later in the body,
  has finished executing. Scoped the push behind `@if($inactiveCampaigns
  ->isNotEmpty() || $endedCampaigns->isNotEmpty())` so pages with only
  Active campaigns don't load an unused ~30KB script.
- **A second, less obvious regression fix was needed**: the earlier
  `.content.mb-n3 + .card-style` CSS rule (first-card-covers-title
  overlap fix, from two rounds ago) stopped matching for Inactive/Ended
  once their cards moved several DOM levels deeper inside `.splide >
  .splide__track > .splide__list > .splide__slide` — the direct sibling
  of the `.content.mb-n3` title wrapper is now the `.splide` container
  itself, not a bare `.card-style`. Added the missing counterpart,
  `.content.mb-n3 + .splide { margin-top: 25px; }`, alongside the
  original rule in `app-theme.css`, rather than assuming the existing fix
  still covered every section — this was caught by actually re-deriving
  the DOM structure for the new markup rather than trusting the old fix
  carried over automatically.
- Verified: `php -l` and Blade `compileString()`-then-lint on both
  touched Blade files, CSS brace-balance count, `node --check` on the
  newly-vendored `splide.min.js` itself (confirms it isn't corrupted/
  truncated from the fetch), and a disposable-data Tinker render (one
  Active campaign with a future offer, two Inactive campaigns, one Ended
  campaign) confirming via direct string/regex checks against the real
  rendered HTML: both sliders get unique ids
  (`inactive-campaigns-slider`/`ended-campaigns-slider`), the
  `splide.min.js` script tag is present, exactly 3 cards carry the
  slider-variant `ms-3 mb-1` margin classes (the 2 inactive + 1 ended)
  while the Active card keeps its original default margin, and — the
  structural check that actually matters for this round's whole premise
  — the Active Campaigns title is directly followed by a plain
  `.card-style` div (unchanged vertical stack) while the Inactive and
  Ended titles are each directly followed by their own `.splide
  single-slider` wrapper.
- **Not yet live-browser-tested** — this is the first real interactive
  JS carousel anywhere in the app, so worth a real pass covering: swipe/
  drag feel on a touchscreen, whether the "next slide peeks in" edge
  effect (`visible-slider`'s `padding-right:70px`) reads well, and
  vendor's own `.single-slider` init config (`type:'loop', autoplay:true,
  interval:4000` — baked into `custom.js`, not configurable without
  editing that off-limits vendor file) — auto-rotating every 4 seconds
  may or may not feel right for a management list rather than a
  marketing carousel; flagged here rather than silently accepted, worth
  a second look/discussion after seeing it live.

**Immediate correction, same chat: the Inactive slider (and by the same
cause, Ended) rendered completely invisible on the very first live
check** — only the "Inactive Campaigns" block title showed, no cards at
all. Root-caused by reading `splide.min.js` directly rather than
guessing: `bootstrap.css` carries Splide's own "hide until initialized"
rule (`.splide{visibility:hidden}` — avoids a flash of unclipped/
unstyled slides before the JS mounts) but is MISSING the matching
"reveal it once mounted" rule that's supposed to pair with it in
Splide's real default stylesheet. Confirmed by grepping the vendored
`splide.min.js` itself: it never touches `visibility` directly, only
adds an `is-initialized` class to the slider's root element once
`mount()` succeeds, and expects CSS to react to that class — nothing in
this app's vendor CSS ever needed to react to it before, since no page
used a Splide slider until this round. This is a genuine gap in the
vendor CSS bundle (not something introduced by this round's own changes)
that simply never surfaced until the app's first real `.splide` usage.
Fixed with one rule in `app-theme.css`, `.splide.is-initialized {
visibility: visible; }` — not an edit to `bootstrap.css` itself, per the
usual "vendor CSS is off-limits, overrides live in app-theme.css"
convention. Verified: CSS brace-balance count and a fresh disposable-
data Tinker render confirming the page still renders correctly end to
end (this fix only adds a rule, doesn't touch any existing selector, so
regression risk was minimal, but re-rendered anyway rather than assuming
it was safe). **Still needs a live re-check** to confirm the slider
actually becomes visible now — this fix addresses the exact mechanism
that matches the reported symptom precisely, but, like every other CSS
fix in this file's history, static analysis alone can't fully substitute
for eyes on a real browser.

**Bug fix, same chat: "Date Range" mode in offer creation/editing always
failed with "The dates field must have at least 1 items."** — reported
live by the user, root-caused with certainty (not a guess) via direct
`Validator::make()` reproduction in Tinker before touching any code.
Two compounding issues in `OfferController::offerRules()`'s `dates`
rule, both fixed:
1. **The actual bug**: `nullable` only bypasses a field's other rules
   when the value is literally `null` — but `offer-timing-fields.blade.
   php`'s `readOfferTimingPayload()` sends `dates: []` (an empty array)
   in "range" mode, never `null`. An empty array still satisfies the
   `array` rule, so the unconditional `min:1` right after it still ran
   and failed, regardless of `required_if:timing_mode,specific` never
   having actually required it — `visit_window_start`/`visit_window_end`
   don't have this problem because "specific" mode's own payload sends
   those as real `null`, which `nullable` does correctly bypass; that
   asymmetry is exactly why only `dates` broke. Fixed by adding
   `exclude_if:timing_mode,range`, which excludes the field from
   validation ENTIRELY (not just relaxing one rule) when in range mode —
   the correct mechanism for "this field doesn't apply in this mode" per
   Laravel's own validation vocabulary.
2. **A second, non-obvious Laravel behavior that silently defeated fix
   #1 on the first attempt**: `exclude_if` only takes effect for rules
   still to come in that field's own rule array — listed after `min:1`
   (its original position), `min:1` had already failed before
   `exclude_if` got a chance to exclude the field. Confirmed via an
   isolated minimal reproduction outside this app's own code (a bare
   `Validator::make()` call with just `mode`/`dates`) showing the exact
   same rule set differing only in `exclude_if`'s position within the
   array — failing when listed last, passing when listed first. Moved
   `exclude_if:timing_mode,range` to the FIRST position in `dates`'s rule
   array to fix for real. **Rule of thumb for any future `exclude_if`/
   `exclude`/`exclude_unless`/`exclude_with`/`exclude_without` use in
   this codebase: it must be the first rule listed for that field, not
   just present somewhere in the array.**
- Verified: `php -l`, and a 6-assertion `Validator::make()` test (no
  HTTP/Tinker-render layer needed — this was a pure validation-rule bug)
  covering both the `store()` (add-offer, `offer.`-prefixed) and
  `update()` (offer edit, unprefixed) rule sets: range mode with
  `dates: []` now passes (was the reported bug); specific mode with
  `dates: []` still correctly rejected (required_if still enforced);
  specific mode with real dates still passes; range mode's `validated()`
  output correctly omits the `dates` key entirely (confirming true
  exclusion, not just a relaxed check); 6 dates still correctly rejected
  against the 5-date max cap (confirming exclude_if didn't accidentally
  neuter validation for the mode where dates DOES matter). No view/JS
  changes were needed — this was purely a backend validation-rule bug,
  the frontend was already sending the right payload shape.

**Turbo Drive reintroduced, same chat, explicit user request** ("Let's
go with TurboDrive now") after discussing it directly first. The
Eighth-round entry above ends with "if ever tempted to reintroduce Turbo
Drive... read this first" — this round is that reintroduction, done
deliberately with that full history in hand, not a relapse. The
reasoning that made it worth retrying: the ACTUAL two root causes of the
bug family that triggered the original revert (`.menu-hider`'s DOM
position, documented in the Eighth round; `.page-content`'s transform
poisoning, documented in the Tenth round) were both found and fixed in
chats that happened *after* the revert, and neither turns out to be
Turbo-specific — both are plain CSS/JS fixes with zero coupling to the
navigation mechanism, confirmed still active and unconditional
(`app-theme.css`'s `.page-content, .header, #footer-bar { transform:
none !important; }`, and `app-theme.js`'s idempotent `.menu-hider`
relocation). That significantly changes the risk calculus from the
original attempt, where those bugs were still unexplained live problems
at the exact same time Turbo was being debugged, making it genuinely
hard to tell which system was at fault for what.
- **Everything restored is a byte-for-byte match of the original working
  implementation**, recovered directly from git history (`git show
  2c79fd5:<path>`) rather than rewritten from scratch — deliberately, to
  avoid subtly reintroducing a bug that was already solved once.
  `public/gfx/scripts/app-turbo-once-patch.js` (82 lines) and
  `public/gfx/scripts/app-turbo.js` (263 lines) are restored verbatim,
  no changes needed to either — both were already written generically
  against `.page-content`/`#footer-bar`/`.menu-hider`, all of which
  still exist with the same roles today. `public/gfx/scripts/turbo/
  turbo.umd.js` is the same version as before (8.0.12), re-fetched from
  unpkg rather than restored from git (self-hosted, not CDN — this is a
  PWA — matching the same convention Leaflet/Splide were added under).
- **`layouts/app.blade.php`**: `bootstrap.min.js`/`custom.js`/
  `app-theme.js`/`app-feedback.js` moved from the bottom of `<body>`
  (plain `<script src>`) up into `<head>` as `<script defer>`, in front
  of/behind the two new Turbo scripts in the same order as the original:
  `app-turbo-once-patch.js` → `turbo.umd.js` → the four globals →
  `app-turbo.js` last. `defer` (not the original's bare load) is what
  lets Turbo's own `<head>`-deduplication execute each of these exactly
  once per session instead of once per full-body-replace navigation.
  Added `<meta name="turbo-cache-control" content="no-cache">` to
  disable Turbo's page cache — every page here is server-rendered and
  auth-gated, so a cached snapshot from before a login/logout/role
  change would be actively wrong, not just stale-looking.
- **CSS** (`app-theme.css`): re-added the two blocks the original revert
  removed — the `.page-content`/`.turbo-fade-out`/`.turbo-fade-in`
  opacity-transition rules (the screen-fade `app-turbo.js` drives via
  its `turbo:before-render` override), and the footer-tab active-circle
  `transition: transform` rule (the FLIP-slide `app-turbo.js` also
  drives). Both placed next to their closest thematically-related
  existing rule rather than appended at the end, so a future reader
  scanning `.page-content`-related CSS or footer-bar CSS finds them
  together with the rules they interact with.
- **10 `window.location.href`/`window.location.reload()` call sites →
  `Turbo.visit(...)`**, across 9 files (re-inventoried fresh via grep
  rather than trusting the old revert diff's file list, since the app
  has grown since then — this caught that `brand/campaigns/edit.blade.php`,
  a site in the original list, no longer exists at all: Edit Campaign
  became an action-sheet in the Ninth round, and its own reload call in
  `campaign-edit-wizard.blade.php` is what replaced it). Plain
  `href = url` redirects became `Turbo.visit(url)`; the three
  reload-self-after-mutation sites (`campaign-edit-wizard.blade.php`,
  and `brand/campaigns/index.blade.php` ×2, for activate/deactivate and
  delete) became `Turbo.visit(window.location.href, { action: 'replace' })`.
- **New surface area since the last Turbo attempt, not present in
  `2c79fd5`** — the Leaflet map and Splide sliders (both added in later
  rounds) are page-specific inline scripts that re-execute fresh on
  every Turbo visit to their own page, same mechanism every other
  page-specific script already relies on (the once-patch generically
  prevents duplicate `document`-level listeners regardless of which
  page/script triggers it) — expected to be fine on the same reasoning
  that already applied to every wizard/sheet that existed last time, but
  genuinely untested under Turbo specifically, since neither existed
  during the original attempt.
- Verified: `php -l` and Blade `compileString()`-then-lint on all 10
  touched Blade files; `node --check` (via Plesk's
  `/opt/plesk/node/24/bin/node`) on the vendored `turbo.umd.js` and both
  restored bridge scripts (confirms the fetch wasn't corrupted/truncated
  and the git-recovered files are intact); CSS brace-balance count on
  `app-theme.css`; a grep sweep confirming zero remaining
  `window.location.href`/`.reload()` sites and exactly 10 `Turbo.visit`
  call sites; a full HTTP-kernel-level Tinker render of `home.brand`
  confirming the exact `<head>` script order (`turbo-cache-control` meta
  → once-patch → turbo.umd.js → the four globals, all carrying `defer`
  → app-turbo.js), and confirming zero leftover global `<script>` tags
  anywhere in `<body>`; a second render of `brand/campaigns/index`
  (which includes both the campaign wizard's and campaign-edit wizard's
  now-converted call sites) confirming no leaked Blade syntax and both
  `Turbo.visit` variants present in the rendered output; `node --check`
  on every inline `<script>` block extracted from both rendered pages.
- **Explicitly NOT yet live-browser-tested, and this genuinely can't be
  skipped this time either** — per this project's own documented
  history, the original backdrop-interception bug specifically evaded
  two rounds of well-reasoned static/CSS-only fixes and was only ever
  root-caused via live devtools. Hand back for a real pass before
  treating this as done: open/close/reopen every sheet-heavy page
  (campaign wizard, add-offer wizard, campaign edit wizard, campaign
  detail sheet, Manage Campaign sheet) across a few real Turbo
  navigations each, the Leaflet map and Splide sliders specifically
  (new since last time), the fade transition and footer-tab slide feel,
  and the toast/OTP flash-message flows. Rollback is simple and
  self-contained if anything comes back broken — two new files, one
  layout diff, two small CSS blocks, 10 call-site swaps, no schema/data
  changes — a plain revert of the resulting commit cleanly restores the
  current working (non-Turbo) state, the same as `323d974` did the first
  time.

**Turbo reintroduction live-confirmed working ("It works beautifully"),
same chat — one follow-up polish request landed right after: the
footer-bar active-tab "bubble" (`.active-nav strong`) should launch its
slide animation the instant a tab is TAPPED, not after the destination
page has already loaded.** The restored implementation (byte-for-byte
from the original, per the round above) drove this from
`turbo:before-render` — i.e. only after the fade-out delay and the
actual body swap had already happened — which is correct Turbo mechanics
but reads as laggy/decoupled from the actual tap, since the earliest the
animation could ever start was after the navigation had already
progressed partway.
- **Rebuilt to trigger on click instead of on render.** `app-turbo.js`'s
  `slideActiveNavCircleToTab(tab)` now runs from a `click` listener on
  `#footer-bar a[href]:not([data-menu])` (excluding the `href="#"`
  placeholder tabs — About/Pricing/Chats/Applications — and `data-menu`
  triggers — Menu, the guest Log In/Sign Up sheets — none of which
  actually navigate anywhere), firing the SAME synchronous instant the
  tap happens, running in parallel with Turbo's own fade-out/fetch/swap
  sequence rather than waiting for it to finish. By the time the new
  page's own circle appears (already correctly positioned, server-
  rendered via `request()->routeIs(...)`), the slide has typically
  already visually landed.
- **This let the old FLIP teleport-then-reset mechanism be deleted
  entirely, not just relocated** — `findActiveNavCircle()`/
  `captureActiveNavRect()`/the old `flipActiveNavCircle()` (which had to
  fake a "coming from" starting position after the fact, since the OLD
  circle no longer existed by the time the NEW one could be measured)
  are gone. The new version is simpler because it's a REAL forward
  transition: the click handler finds the circle that's still live on
  the CURRENT page (`#footer-bar a.active-nav strong`), computes the
  delta to the clicked tab's own center, and sets one transform — the
  permanent CSS `transition: transform` (`app-theme.css`) does the rest.
  No DOM reparenting or `.active-nav` class swapping happens client-side
  either — the whole element is destroyed by Turbo's swap moments later
  regardless, so there's nothing to keep "correct" beyond the transition
  itself.
- **Silently degrades to no animation for any navigation that isn't a
  direct footer-bar tap** — wizard-completion `Turbo.visit()` redirects,
  browser back/forward, etc. — matching how native tab-bar indicators
  typically behave (animate on direct tap, snap instantly on
  programmatic navigation). Not treated as a gap worth covering; this
  was the specific interaction the request was about.
- Verified: `node --check` on the touched file; a dedicated 5-assertion
  Node DOM-stub simulation (`FakeEl`/`FakeClassList`, this project's
  established pattern for exercising a `<script>` file's real logic
  without a browser) built specifically for this, since the real render-
  based verification approach used everywhere else in this file doesn't
  work here — `request()->routeIs(...)` (what actually marks a tab
  `active-nav` server-side) needs a real router-dispatched request, not
  the direct-controller-call/bare-`Request::create()` approach this
  project's Tinker tests normally use, so the stub's DOM was hand-built
  to match the real markup shape (confirmed by directly reading
  `layouts/app.blade.php`'s footer-bar block) rather than extracted from
  a render. Confirmed: clicking a different tab sets the expected
  `translate(-50%, -50%) translate(140px, 0px)` transform (delta math
  independently verified against the test fixture's own coordinates);
  clicking the already-active tab, a `href="#"` placeholder tab, and the
  Menu tab are all correctly no-ops; a click on a nested child element
  (the `<ion-icon>` inside a tab, the actual real click target in
  practice) still resolves to the right tab via `closest()`.
- CSS comment updated at the `.footer-bar-4 .active-nav strong`
  transition rule to describe the new click-triggered mechanism instead
  of the removed FLIP one.
- **Live-confirmed working** ("So amazing! ... this little change feels
  like it supercharged the app") — both the Turbo Drive reintroduction
  itself and the click-triggered bubble slide are now confirmed done,
  not just statically verified.

**Offer editing converted from a full page to an action-sheet, same
chat, immediate follow-up request** — brand/campaigns/offers/
edit.blade.php was the one remaining full-page navigation left anywhere
in campaign/offer management (campaign creation, campaign editing, and
add-offer were all already sheets); tapping an offer card now opens the
same kind of shared, fetch-populated sheet the others already use,
instead of navigating away from the offers list.
- **New `components/offer-edit-sheet.blade.php`** — single shared sheet
  (like `campaign-edit-wizard.blade.php`), populated on demand via
  `window.openOfferEditSheet(campaignId, offerId)`. Deliberately a
  SINGLE PANEL, not a multi-step wizard like `add-offer-wizard.blade.php`
  — preserves the original page's own design decision (editing one
  existing offer doesn't need a guided multi-step flow), only the
  container changed from a full page to a sheet. `$campaign` stays
  known server-side (this only ever renders on that campaign's own
  offers/index page), so the `capacity_mode`-conditional Slots field is
  still rendered the same way `add-offer-wizard.blade.php` already does
  it — no fetch/toggle needed for that part, only the offer-specific
  fields vary per which card was tapped.
- **Timing fields (range/specific date) were cloned locally, NOT pulled
  in via the existing shared `components/offer-timing-fields.blade.php`
  include** — that component assumes exactly one instance per page
  (global element ids, global `window.readOfferTimingPayload()`/
  `window.validateOfferTimingFields()` function names), and this sheet
  now coexists on the SAME page as `add-offer-wizard.blade.php`, which
  already includes that shared component once. A second include would
  have collided on both the ids and the global function names. Cloned
  and simplified instead (this component only ever needs one date, not
  up to 5) — the same "clone rather than generalize a shared component
  for a second same-page instance" call already made for this app's
  cover-image crop sheets, for the identical reason.
- **`OfferController::edit()` changed from returning a View to
  returning JSON** (same route, same name — only the response shape
  changed), same conversion `CampaignController::edit()` went through in
  the Ninth round. Returns the full offer field set plus a derived
  `timing_mode`/`visit_window_start`/`visit_window_end`/`date` (mirrors
  the old page's own prefill-computation logic, just returned as JSON
  instead of passed to a Blade view).
- `brand/campaigns/offers/index.blade.php`'s per-card link changed from
  `<a href="{{ route('...offers.edit...') }}">` to a `data-offer-id`
  trigger wired to `window.openOfferEditSheet`, matching the
  `campaign-edit-trigger` pattern already used for Manage Campaign.
  `brand/campaigns/offers/edit.blade.php` deleted outright — grepped
  clean, nothing else referenced it by route name or literal URL (the
  route itself, `brand.campaigns.offers.edit`, is unchanged and still
  live, just returns JSON now).
- **A real gap in this session's own test methodology was found and
  fixed while verifying this** — not a bug in the app itself, but worth
  recording since it could produce a false failure signal in a future
  session's own Tinker testing: calling `app()->instance('request',
  $request)` on a `Request` object that already has a custom
  `setUserResolver()` closure SILENTLY OVERWRITES that resolver.
  Laravel's own auth service provider registers an `app()->rebinding
  ('request', ...)` callback specifically so that any request bound
  into the container gets the real auth-guard-backed user resolver
  wired onto it — `app()->instance()` triggers that rebind, and the
  guard-backed resolver returns null in a bare Tinker session with no
  real authenticated request, clobbering whatever `setUserResolver()`
  closure was set moments earlier. Symptom looked exactly like the
  DIFFERENT `auth()->user()` vs. `$request->user()` divergence CLAUDE.md
  already documents (Twenty-second round) but had a different
  mechanism and needed `auth()->login($user)` called BEFORE
  `app()->instance('request', ...)`, not after, to actually fix — this
  session's own test scripts had it in the wrong order in one place,
  producing a spurious 403 that briefly looked like a real controller
  bug before being traced to the test harness itself.
- Verified: `php -l` + Blade `compileString()`-then-lint on both touched
  Blade files and the controller; `node --check` on all 5 inline
  `<script>` blocks extracted from a real rendered offers/index page; a
  disposable-data Tinker test covering both timing modes (`edit()`
  correctly returns `timing_mode: 'range'` with real
  `visit_window_start`/`end` for a date-range offer, and `timing_mode:
  'specific'` with a real `date` for a single-day offer) and a full
  `update()` round-trip (fetched data fed back through `update()`,
  confirmed `collaboration_type`/`min_followers`/`payment_type`/
  `guests_allowed` all actually changed in the database afterward); a
  full HTTP-kernel-level render of the offers/index page confirming the
  sheet markup, both cards' `data-offer-id` triggers, and the wiring
  script are all present with no leaked Blade syntax; and a cross-check
  confirming all 72 `getElementById(...)` references across the page's
  extracted scripts resolve to real ids in the rendered markup.
- **Not yet live-browser-tested** — the crop-sheet drag/zoom on this
  THIRD independent instance of that interaction (campaign wizard,
  add-offer wizard, and now offer edit each have their own cloned copy),
  and specifically the interaction between two now-coexisting sheets on
  one page (add-offer-wizard and offer-edit-sheet, each with their own
  crop sub-sheet) both need real-device eyes before this is "done" the
  way the rest of Turbo has already been confirmed.

**Small follow-up, same chat: brand's "Applications" bottom-nav tab
icon changed from `gift` to `hand-left-outline`.** That tab is still an
unwired placeholder (`href="#"` — see "Not started yet" below, Offer
management doesn't exist yet), so this is purely a visual change: a
hand icon reads more clearly as "reviewing who applied" than a gift
icon, which already means something else in this app (comped/reward
payment type, used elsewhere). One new Ionicons SVG fetched
(`hand-left-outline.svg`, filled-vs-outline exception per explicit
request, same as this app's existing checkbox-pair exception). Verified
via `php -l` and a real Tinker render of a brand's home page confirming
the new icon name renders and the "Applications" label/route wiring
(still a placeholder) is otherwise unchanged.

**Bug fix, same chat: Inactive/Ended campaign Splide sliders rendered
stretched full-width with no "next card peek" after navigating away
from Campaigns and back via Turbo — correct after a real page reload.**
Best-effort/well-reasoned rather than confirmed root-caused via live
devtools (this session had none), but the mechanism fits the reported
symptom precisely: confirmed by reading `splide.min.js` directly that
Splide's Layout module measures its container's width once, at
`mount()`, and its ONLY built-in mechanism for re-measuring later is a
listener it binds to `window`'s own `"resize load"` events — it has no
independent re-check on its own. If that initial measurement happens to
land wrong on a Turbo-driven navigation (custom.js's Splide auto-init
runs inside the DOMContentLoaded redispatch, same as everything else —
see `app-turbo.js`) but not on a real page load, Splide has no way to
ever correct itself afterward without an actual `resize`-shaped event —
exactly matching "wrong after Turbo nav, correct after reload, never
fixes itself." This is the same class of bug Leaflet already has its
own dedicated fix for (`window.addEventListener('resize', ...)` in
`influencer/discover.blade.php`, re-invalidating the map's size) — same
underlying "library measured a container once, needs a nudge to
re-measure" shape, different library.
- **Fix**: `app-turbo.js`'s `turbo:load` handler now dispatches a
  synthetic `window` `resize` event (one `requestAnimationFrame` after
  the existing DOMContentLoaded redispatch, matching this file's own
  established double-rAF-for-paint-settling pattern used for the fade-in
  class removal) after every Turbo navigation. Splide's own Layout
  module listens for exactly this event (confirmed above) and will
  re-measure against the container's actual current layout — no
  reference to the Splide instance itself is needed, which matters
  since `custom.js` (vendor, off-limits) is what calls `new Splide(...)`,
  so there's no handle to call `.refresh()` on directly from this file.
- **Side effects checked and confirmed harmless/beneficial, not just
  assumed**: grepped this app's own scripts (`app-theme.js`,
  `app-feedback.js`, every Blade view) and `custom.js` for every other
  `resize` listener that would also fire from this synthetic dispatch.
  Found two, both fine: Leaflet's own listener (re-invalidates the map's
  size — this fix incidentally also covers the exact same "was the map
  stale-sized after a Turbo nav" risk for free, previously flagged as
  untested in the Turbo-reintroduction round above) and vendor's own
  `data-card-height` recalculation loop in `custom.js` (idempotent —
  recomputes already-correct heights, no visible effect). No listener
  anywhere in this app's code does anything disruptive (closing sheets,
  scrolling, etc.) in response to a resize event.
- Verified: `node --check` on the touched file, and the grep sweep
  above. **Not yet live-re-tested** — this is exactly the class of bug
  this project's own history (the `.menu-hider`/`.page-content`
  transform sagas) shows can evade a well-reasoned static fix and only
  get conclusively root-caused via live devtools; this fix addresses the
  most likely mechanism given what's readable in the vendored library's
  own source, but isn't a substitute for confirming live. If the symptom
  persists after this, the next step should be live devtools — inspect
  the stretched card's actual computed width and the inline styles
  Splide set on `.splide__track`/`.splide__list`/`.splide__slide` at the
  exact moment the bug is visible — rather than another blind guess.

**Immediate correction, same chat: the resize-dispatch fix above did
NOT resolve the stretched-Splide-card bug — confirmed live by the user
("Still the same"), and this time actually root-caused (partially) via
real live devtools, connected through the Claude in Chrome browser
extension.** This session had never had real browser access before this
point in the project's history — every prior "needs live devtools"
caveat in this file was written by a session that had none. Live
inspection revealed two things:
- The user's own DevTools check disproved a theory this round almost
  ran with: no `.splide__list` ancestor shows up in the Styles panel
  even on a CORRECTLY-rendering card, so its absence was never a
  meaningful signal — a reminder that a single suggestive-looking clue
  isn't confirmation, and it's worth checking against the WORKING case
  too before treating it as diagnostic.
- **Real, live console errors** — `Uncaught TypeError: ... document.
  getElementById(...) is null` / `editLink is null` — thrown from
  brand/campaigns' own inline script, synchronously inside `app-turbo.
  js`'s `document.dispatchEvent(new Event('DOMContentLoaded'...))`
  call. This exposed a genuine, previously-undiscovered flaw in
  `app-turbo-once-patch.js`'s own logic (present since the ORIGINAL
  `2c79fd5` implementation, not something this round's restoration
  introduced): its "before vs. after the first real DOMContentLoaded
  fires" heuristic, meant to distinguish the four persistent global
  scripts from page-specific ones needing `{once:true}`, has a real
  hole — DOMContentLoaded cannot fire until the ENTIRE document has
  been parsed, meaning whichever page a user happens to land on FIRST
  in a session has ITS OWN body scripts ALSO registering before that
  first firing, exactly like the four true globals — so that page's
  listeners escape being once-patched too, persist for the rest of the
  session, and throw once their originating page's elements no longer
  exist on whatever page is ACTUALLY current.
  - **Fixed by replacing the timing heuristic with a call-stack check**:
    `app-turbo-once-patch.js` now inspects `new Error().stack` (gated
    behind the existing `type === 'DOMContentLoaded' && this ===
    document` check, so this cost is only ever paid for that narrow
    case) and exempts a registration only if the call stack contains
    one of the four global scripts' own filenames
    (`bootstrap.min.js`/`custom.js`/`app-theme.js`/`app-feedback.js`)
    — anything else (any page's own inline `<script>`, which has no
    separate src file and shows the PAGE's own URL in its stack frames
    instead) gets `{once:true}` forced, regardless of WHEN it happens
    to run. This is timing-independent by construction, which is what
    actually matters here — confirmed via a 6-assertion Node
    simulation (mocking `Error.stack` per call site) specifically
    including the exact bug scenario (a "first-ever page load" call
    from `/brand/campaigns` now correctly gets `{once:true}`, where the
    old logic would have missed it) and a regression check (non-
    DOMContentLoaded event types on `document`, e.g. `click`, are
    correctly left untouched).
  - This is a real, independently-worth-fixing bug (uncaught exceptions
    in production, regardless of the Splide question), but turned out
    NOT to be the direct cause of the Splide sizing bug either — Splide
    mounting correctly (confirmed by `is-initialized`/visibility working)
    isn't blocked by OTHER scripts throwing elsewhere in the same
    dispatch, since per the DOM spec `dispatchEvent()` continues calling
    remaining listeners even after one throws.
- **The actual Splide fix, per explicit user direction ("let's just
  force card widths") rather than continuing to chase the exact
  mechanism**: bypass Splide's own JS-computed pixel widths on
  `.splide__list`/`.splide__slide` entirely, for these two sliders
  specifically. Vendor's default CSS gives `.splide__list` a
  deliberately self-referential `width: max-content` (sized to the SUM
  of its own children) and `.splide__slide` no width at all — both
  meant to be resolved by Splide's own JS setting real pixel values at
  mount time, which is exactly the step that's apparently unreliable
  under Turbo. Fixed with plain, non-circular CSS instead: `.splide__list
  { width: 100% !important }` (fills `.splide__track`, itself already
  correctly sized by ordinary block layout — `.splide`'s content box
  minus `.visible-slider`'s own `padding-right: 70px`, no JS involved)
  and `.splide__slide { width: 100% !important; flex: 0 0 100% !important
  }` (each slide fills the now-100%-wide list, matching `perPage: 1`).
  `!important` is required because this has to beat an inline style
  Splide's JS sets directly on the element — same reasoning as the
  `.page-content transform: none !important` fix elsewhere in this file.
  Scoped to `#inactive-campaigns-slider`/`#ended-campaigns-slider`
  specifically, not applied to `.splide` generally, since this
  deliberately overrides vendor's own sizing model on purpose.
  **Known, accepted tradeoff**: this fixes the reported STATIC bug (the
  resting card size), but Splide's own slide-to-slide swipe/autoplay
  transform math is still based on whatever ITS OWN measurement was,
  which may not exactly match these forced widths — if the actual
  swipe/transition MOTION between slides looks off after this, that's
  a separate, follow-up concern, not covered by this fix.
- Verified: `node --check` on both touched JS files, CSS brace-balance
  count, and a grep confirming the CSS selector's ancestor chain
  (`#…-slider` → `.splide__track` → `.splide__list` → `.splide__slide`)
  matches the real markup exactly. **The width fix itself is still
  pending live re-confirmation** from the user — this round's live
  debugging access was real progress (an actual first for this
  project — every earlier "needs live devtools" round in this file had
  none), but ran out of budget before getting a screenshot of the fix
  actually working.

**Small follow-up, same chat: page titles now fade out on scroll down
and back in on scroll up, app-wide** — explicit request to extend the
exact same scroll-linked-opacity technique already proven on
Discovery's fixed map (`influencer/discover.blade.php`'s
`updateMapFade()`) to every page's own `.page-title-fixed` bar
("Campaigns", "Dashboard", "Offers", etc).
- **Built once in `app-theme.js` (a global script), not duplicated per
  page** — every page with a title bar wants identical behavior, and
  `.page-title-fixed` is already a `position:fixed` element with no
  `top` set (same "static position, lands at the true top of the
  viewport" mechanic `.card-fixed`/the map already use), so the same
  `progress = clamp(scrollY / barHeight, 0, 1)` math applies directly.
  `updatePageTitleFade()` queries `.page-title-fixed` **fresh from the
  DOM on every call** rather than caching an element reference or its
  height — required, not just tidy, since Turbo Drive replaces `<body>`
  (and therefore this element) wholesale on every navigation; a page
  with no title bar at all (Discovery, which removed its own per an
  earlier round's explicit request) is a harmless no-op.
- **A real cross-cutting subtlety, worth remembering for any future
  window-level listener added to `app-theme.js`**: this file's
  top-level `DOMContentLoaded` callback re-runs on every Turbo
  navigation (real load + every synthetic redispatch — see the Turbo-
  reintroduction round above), but `window` itself persists across
  those redispatches (only `<body>`'s contents are swapped) — so a
  plain `window.addEventListener('scroll', ...)` placed directly in the
  callback body would register a fresh, ever-accumulating duplicate on
  every single navigation. Followed this file's own established
  pattern for exactly this problem (see the existing
  `__appThemeGlobalsInitialized`-guarded block, and its own long
  comment explaining why): `updatePageTitleFade()` itself is called
  unconditionally on every callback run (so a page landed on already-
  scrolled — e.g. Turbo restoring scroll position on back-navigation —
  paints the correct fade immediately), but the `window` scroll
  listener that drives it on subsequent scrolling is registered exactly
  once, inside the guard block. Safe to keep referencing the
  first-run's closure for the rest of the session specifically because
  `updatePageTitleFade()` captures zero page-specific state of its own
  — it only ever reads `document`/`window` fresh at call time, unlike
  e.g. `setMode`/`setAccent`, which the guard-registered click handler
  deliberately calls via `window.__appTheme.setMode(...)` (a
  freshly-reassigned-every-navigation object) rather than direct
  closure capture, for the same underlying reason.
- **Vendor's own `.page-title{transition:all 300ms ease}`
  (`bootstrap.css`) would otherwise fight the JS-driven opacity every
  scroll frame** — same "a CSS transition would visibly lag behind the
  actual scroll position instead of tracking it 1:1" reasoning already
  documented for the map's own fade. Overridden off entirely,
  `transition: none !important`, scoped to `.page-title-fixed`
  specifically (`app-theme.css`) — nothing in this app relies on that
  vendor transition for anything else on this element. Also added
  `will-change: opacity`, same compositing-layer hint already applied
  to `.discover-map` for the identical reason (opacity rewritten every
  scroll animation frame).
- Verified: `node --check` on `app-theme.js`; CSS brace-balance count on
  `app-theme.css`; a real HTTP-kernel-level Tinker render of
  `brand/campaigns` (a real brand test account, `auth()->login()` called
  before `app()->instance('request', ...)` — see the established gotcha
  documented elsewhere in this file for why that order matters)
  confirming the page renders 200 with `.page-title-fixed` present and
  no leaked Blade syntax; and a small standalone Node simulation of the
  fade math itself (not a full DOM stub, since the function has no
  DOM-stub-worthy branching — just the arithmetic and its edge cases)
  confirming: scrollY=0 is fully opaque, half the bar's height scrolled
  is exactly 50% opacity, scrolling well past the bar's height clamps to
  0 rather than going negative, scrolling back to the top fully restores
  opacity (a pure function of current position, not a one-shot animation
  — direction-agnostic by construction, same as the map), a differently-
  sized title bar on a simulated "next page" computes correctly with no
  stale height carried over, and a page with no title bar at all is a
  safe no-op.
- **Not yet live-browser-tested** — worth a real scroll pass across a
  few different pages (a short list like Dashboard vs. a long scrollable
  one like Campaigns, which also has a `.page-title-icon` "+" button
  riding along inside the fading bar) to confirm the fade feels right
  and that the button, though technically still clickable while faded
  near-invisible per the same accepted tradeoff as the map's own Leaflet
  controls, doesn't read as confusing in practice.

**Small note, same chat: the Fourth follow-up round's "huge empty space
at the bottom of pages" bug is confirmed standalone-PWA-only, not
regular-Safari-tab too** — real new diagnostic finding from the user's
own live testing, worth keeping even though the fix attempted for it
this same chat (`overscroll-behavior-y: none` on `html, body`, theory:
iOS's rubber-band bounce has no browser chrome to constrain it in
standalone mode, briefly revealing native background past the end of
the page) was tried and then explicitly reverted — the user reported it
"looks weirder now" and asked to defer this for later rather than keep
iterating blind. Also worth keeping: `.page-content`'s padding-bottom
and `#footer-bar`'s real rendered top edge were directly worked out from
their CSS formulas and confirmed to differ by a constant 15px for ANY
`safe-area-inset-bottom` value — ruling out a coefficient bug in that
existing fix as the explanation for standalone-only reproduction. Still
genuinely unsolved; next attempt should start from live devtools (Safari
remote Web Inspector) rather than another CSS guess.

**Small follow-up, same chat: tapping ANYWHERE on a brand's campaign
card now opens its offers page** (`brand/campaigns/index.blade.php`),
not just the small `arrow-forward` icon in its top-right corner —
explicit request, requiring a precise tap on that icon was a real UX
cost.
- **Deliberately NOT wrapped in a real `<a>`** (the more obvious-looking
  fix) — each card already contains a real `<a class="campaign-edit-
  trigger">` (the "⋯" Manage Campaign icon), and a nested `<a>` inside
  an `<a>` is invalid HTML with inconsistent browser error-recovery
  behavior (most browsers silently end the outer link the moment they
  hit the inner opening tag). Used a JS-driven whole-element tap target
  instead, matching this app's own already-established pattern for
  exactly this situation — the same delegated-click approach
  `.campaign-edit-trigger` and `.offer-edit-trigger` already use
  elsewhere for "the whole thing is tappable but isn't a plain link."
- `campaign-card.blade.php`'s outer card `<div>` gained a
  `.campaign-card-tap-target` class + `data-offers-url="{{ route(...)
  }}"` attribute; the arrow-forward icon changed from a real `<a
  href="...">` to a plain non-interactive `<div>` — same visual badge,
  now purely decorative (still signals "this card leads somewhere" at a
  glance, just doesn't independently handle the tap anymore).
  `brand/campaigns/index.blade.php` gained one more delegated
  `document`-level click listener (same file already has one for
  `.campaign-edit-trigger`): bails out immediately if the click
  originated inside `.campaign-edit-trigger` (checked FIRST, so the two
  listeners never both act on the same tap), otherwise finds the
  nearest `.campaign-card-tap-target` ancestor and `Turbo.visit()`s its
  `data-offers-url`.
- **Naturally safe against the Inactive/Ended Splide sliders' own
  swipe/drag gestures** without any extra code — Splide already
  suppresses the synthetic `click` event it would otherwise fire at the
  end of a drag that exceeds its own internal threshold (standard
  slider-library behavior), so this only ever fires for a genuine tap,
  not a swipe that happened to end over a card.
- Verified: `php -l` + Blade `compileString()`-then-lint on both touched
  files; a disposable-data Tinker render (a real campaign+offer, brand
  test account) confirming `.campaign-card-tap-target` and the correct
  `data-offers-url` are present in the real rendered HTML, the
  arrow-forward icon is confirmed NOT inside an `<a>` anymore, and
  `.campaign-edit-trigger` is still a real `<a>` (untouched); and a
  DOM-stub Node simulation of the actual click-delegation logic
  confirming: tapping the card's title/background navigates to the
  offers URL, tapping the Manage Campaign trigger `<a>` (or the
  `<ion-icon>` nested inside it) does NOT navigate, and a click entirely
  outside any card is a no-op.
- **Not yet live-browser-tested** — worth a real pass confirming the tap
  feel doesn't conflict with the Inactive/Ended sliders' actual touch-
  drag on a real touchscreen (the Splide click-suppression reasoning
  above is standard library behavior, not something this session could
  directly exercise without a browser), and that the now-decorative
  arrow icon still reads clearly as "tappable" rather than looking like
  a leftover dead button.

**Bug fix, same chat: Turbo's fade transition never played on mobile
Safari or mobile Firefox (both on the same iPhone) — instant flick to
the new page instead, working correctly on every desktop browser.**
Root-caused with real confidence this time (not another best-effort CSS
guess) by reading `turbo.umd.js` itself rather than assuming.
- **Diagnosis, in order**: ruled out `prefers-reduced-motion`/Low Power
  Mode first (the obvious candidate, since the code has an explicit
  branch for exactly this) — the user confirmed both are off. Since
  Firefox on iOS is REQUIRED by Apple to run on WebKit under the hood
  (not real Gecko), "both mobile browsers break identically" pointed at
  one shared iOS/WebKit-specific cause rather than two coincidental
  bugs. The deciding question: does the page go blank for a moment
  during the "flick"? Yes — that's the signature of a REAL full-page
  navigation, not Turbo's own custom render (which never blanks the
  page, fade or not). That ruled out every CSS/RAF-timing theory (a
  broken animation still wouldn't blank the screen) and pointed
  specifically at Turbo abandoning its own XHR-driven visit and falling
  back to a plain navigation.
- **Confirmed in `turbo.umd.js`'s own source**: `BrowserAdapter#reload()`
  (called whenever a visit's `fetch()` comes back with a
  `SystemStatusCode` of `networkFailure`/`timeoutFailure`/
  `contentTypeMismatch`) does exactly `window.location.href = ...` — a
  real navigation, indistinguishable from Turbo never having intercepted
  the click at all, and skipping every fade/DOMContentLoaded-redispatch/
  once-patch mechanism this app depends on.
- **The actual trigger**: this app already has `app-sw-cleanup.js`
  (built in an earlier round, see its own long comment) specifically
  because vendor's `custom.js` unconditionally attempts to register a
  service worker at a path that's never existed in this Laravel app — a
  leftover from testing the raw pre-Laravel AppKit demo template. If
  that ever successfully registered on some device at some earlier
  point in this project's long history (very plausible on the one
  iPhone that's done ALL of this project's live testing across many
  months, in both Safari and Firefox independently — each iOS browser
  app has its own isolated storage/SW registration, so both could have
  picked one up on separate occasions), it stays resident and
  controlling indefinitely. **The bug in the existing cleanup script**:
  `unregister()` does NOT release control of the CURRENTLY-LOADED page —
  per the Service Worker spec, it only stops that worker from
  controlling FUTURE navigations. A page that was already being served
  by a stale worker when it loaded keeps that worker as its
  `.controller` for its own entire lifetime regardless of unregistering
  it moments later — meaning every Turbo `fetch()` for the rest of that
  page's life stays at risk of being intercepted/mangled by a worker
  that has no idea about this app's actual routes or response shapes,
  tripping Turbo's `contentTypeMismatch`/`networkFailure` fallback on
  every single navigation. Desktop was never exposed to that old
  registration attempt, so it never hits this path at all — explaining
  the exact split reported.
- **Fix** (`app-sw-cleanup.js`): after the existing unconditional
  `unregister()` call, check `navigator.serviceWorker.controller` — 
  non-null means precisely "this load was inherited from a stale
  worker." In that specific case, force exactly one real
  `window.location.reload()`, guarded by a `sessionStorage` flag so it
  can only ever fire once per tab even if a controller somehow survives
  the reload — the fresh load that follows is served with the worker
  already unregistered, so nothing controls it, and every later Turbo
  visit in that session should behave normally from then on. Complete
  no-op for the overwhelming majority of devices/browsers that were
  never exposed to the old registration attempt in the first place
  (`navigator.serviceWorker.controller` is already null for them).
- Verified: `node --check` on the touched file, and a standalone Node
  simulation of the guard logic itself (no controller → never reloads;
  a stale controller → reloads exactly once per session; the SAME
  session checked again → does NOT reload a second time, ruling out a
  loop; a genuinely different session with its own stale controller
  still gets its own independent one-time reload). This is a self-
  healing fix, not something requiring a manual step from the user — it
  should resolve itself automatically the next time the affected
  phone/browser loads any page.
- **Not yet live-re-confirmed** — same caveat as every fix in this
  project that couldn't be tested against the real affected device this
  session. If the fade still doesn't play after this (i.e. one visible
  extra reload happens, but transitions STILL don't animate afterward),
  the stale-service-worker theory is wrong and the investigation should
  restart from checking `navigator.serviceWorker.controller`/`caches.keys()`
  directly in that browser's own devtools (Safari's remote Web Inspector
  from a Mac, if available) rather than guessing a third time.

**Small follow-up, same chat: trimmed every page title's own bottom
margin to save vertical space** — vendor's `.page-title{margin-bottom:
30px}` cut to 12px (`app-theme.css`), margin-top left alone per explicit
request (only the bottom spacing). `.page-title-clear`'s reserved height
(the in-flow spacer every page includes right after the fixed title bar
so `.page-content` doesn't start underneath it) shrunk by the same 18px,
`90px` → `72px` — the exact same "two numbers that must be changed
together by hand" trap already documented just above this entry for the
safe-area-inset-top adjustment; if this value moves again, both rules
need to move together or the reserved space and the title's real
rendered height drift apart. Verified: CSS brace-balance count, and
confirmed no later rule in the file re-declares `margin-bottom` on
`.page-title` or `height` on `.page-title-clear` (would silently win the
cascade otherwise). Not yet live-tested.

**Application management (brand-side) — built this chat, code-level/
Tinker + HTTP-kernel-render verified only, NOT yet a real browser pass;
hand back for live testing before treating this as done the way earlier
rounds were.** Fills the exact gap the previous "Not started yet" entry
here used to flag: brands can now see who applied to their campaigns and
accept/reject them, instead of `applications.status` only ever getting
set once at creation. Built from two explicitly-named theme-source
references (`page-tasks-dash.html`'s "Assigned to You" list, and
`component-action-sheets.html`'s "Option Bar" sheet for the action-
button row specifically) with exact field-mapping instructions given up
front, not inferred.
- **New `BrandApplicationController`** (`index`/`show`/`updateStatus`),
  kept separate from the existing (influencer-only) `ApplicationController`
  rather than added to it — mirrors how `CampaignController`/
  `OfferController` are brand-only while `ApplicationController` stayed
  influencer-only; the two "sides" of one `applications` table are
  different enough concerns to warrant separate controllers, same
  reasoning as always. Three new routes under `/brand/applications`,
  all inside the same `auth`+`profile.completed`+brand-guard nesting
  every other brand route already uses.
- **`display_status` is DERIVED at read time, not stored** — same
  "Expired" precedent already established on the influencer Offers page:
  a raw `accepted` status splits into "confirmed" (visit date still
  ahead) vs. "completed" (visit date already passed) purely from the
  offer's own `visit_window_end`, without ever writing either back to
  the database. **Important caveat, stated explicitly since it's an
  interpretation call, not something the user specified in so many
  words**: "completed" here is inferred from the date alone — there's
  no real QR-scan visit-completion flow built yet (still on this same
  "Not started yet" list, below), so this is a best-effort stand-in
  until that exists, not a genuine confirmation the visit happened.
  Icon/colour mapping is exactly as specified: rejected → red
  `close-outline`, confirmed → yellow `checkmark-circle-outline`,
  completed → green `checkmark-circle-outline`, pending → yellow
  `flash-outline` (three new Ionicons fetched for this: `close-outline`,
  `checkmark-circle-outline`, `flash-outline` — `chatbubbles-outline`
  and every other icon used already existed).
- **`brand/applications/index.blade.php`** — the "Assigned to You" card
  pattern applied with the exact field swap requested: h6 = influencer
  name (was project name in the template), h5 = campaign name (was task
  name), the right-hand "Tasks" label swapped to "Status" with a
  status-coloured icon in place of a fraction/value. **No influencer
  profile-photo upload exists anywhere in this app** (deliberately
  deferred since the very first onboarding round, same as brand logo —
  see "Current build status" above) — every row necessarily falls back
  to a themed icon badge (`gradient-highlight` + a `person` icon)
  instead of a real photo; this is a real, known gap this feature
  inherits rather than something new, and the fallback is clearly
  swap-out-able (`InfluencerProfile`/`User` would just need a
  `profile_photo_url`-shaped accessor the day that upload pipeline gets
  built).
- **`components/application-detail-sheet.blade.php`** — single shared
  sheet, populated on demand via `window.openApplicationDetail(id)`,
  same "fetch on open" convention as every other detail sheet in this
  app. Structurally: skips Option Bar's own fixed `.menu-title` (icon +
  eyebrow + h1) header, same call `campaign-detail-sheet.blade.php`
  already made, since an applicant's name/photo/context needs more room
  than that fixed slot allows — but keeps Option Bar's actual 2-button
  `.row > .col-6` action-row shape exactly, per the explicit clarifying
  question asked and answered this round (see below). Shows: applicant
  name + a themed avatar badge (same photo-upload caveat as the list),
  which campaign/offer-date they applied for, their own cities (via
  `InfluencerLocation`), reach (`CampaignEligibilityService::inputsFor()`
  reused directly rather than re-deriving the same max-follower-count
  aggregate a second time), their own content niches (same read-only
  pill style already used in `campaign-detail-sheet.blade.php`), and
  their personal application message (or an explicit "no message"
  note when none was given).
- **Button layout was genuinely ambiguous in the request as worded**
  ("two buttons Accept and Chat, Decline") — asked directly rather than
  guessing, since Option Bar's own template is unambiguously a 2-button
  row and three different readings were all plausible. Resolved to:
  Accept/Decline as the two Option-Bar-style buttons, with Chat as a
  separate small link near the applicant's name — since in-app chat
  doesn't exist anywhere in this app yet (still not started, see below),
  tapping it shows an honest "Chat isn't available yet — coming soon"
  toast rather than doing nothing silently, matching this app's own
  general preference for feedback over silent no-ops.
- **Accept/Decline is a single shared status update** (`PATCH .../status`
  with `status: accepted|rejected`), always available regardless of the
  application's current status — deliberately not gated by current
  state, so a brand can change their mind either direction with the same
  two buttons rather than the UI needing to track a more complex
  state-transition model nothing in the request asked for. On success,
  closes the sheet and `Turbo.visit()`-reloads the list, same convention
  already used for every other status-changing action in this app
  (campaign activate/deactivate/delete).
- Verified: `php -l` on every new/touched PHP and Blade file; Blade
  `compileString()`-then-lint on all three touched Blade files; a
  disposable-data Tinker test building one campaign with a future-dated
  offer and a second campaign with a past-dated offer, then one
  application per real status combination (pending, accepted+future,
  accepted+past, rejected) — confirmed all four `display_status`
  derivations exactly as specified, confirmed `show()`'s JSON payload
  (name/reach/niches/message/campaign/date) all correct, confirmed
  `updateStatus()` actually persists to the database. **A real cross-
  brand authorization check was run TWICE** — the first attempt
  incorrectly reported "not blocked", which turned out to be the test
  script's own mistake (forgetting to call `auth()->login($otherBrand)`
  BEFORE `app()->instance('request', ...)` — the exact `rebinding`
  gotcha already documented elsewhere in this file) rather than a real
  bug in the controller; re-run correctly confirmed a genuinely
  different brand's user gets a 403 from both `show()` and
  `updateStatus()`, and that a blocked `updateStatus()` attempt leaves
  the database untouched. Also: a full HTTP-kernel-level render of the
  index page confirming 200, no leaked Blade syntax, the bottom-nav
  Applications link pointing at the real route, and (with real
  disposable application data present) the expected status icon/row
  markup in the actual rendered HTML; `node --check` on both extracted
  `<script>` blocks; and a cross-check confirming all 13
  `getElementById(...)` references across both scripts resolve to real
  ids in the rendered markup.
- **Not yet live-browser-tested** — same caveat as every UI round in
  this project: the sheet's scroll/tap feel, the status icon colours
  across both themes and at least one accent colour, and the "Chat isn't
  available yet" toast's actual wording/timing all need a real pass
  before this is "done" the way earlier features were confirmed.

**Not started yet:**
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
