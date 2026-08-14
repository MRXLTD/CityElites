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
  5. The raised tab-bar center button (`.circle-nav`, e.g. "Campaigns"):
     vendor CSS actually ships two tuned variants for its icon — one for
     a font-glyph `i` (`-21px` lift) and a separate one for a raw `svg`
     (`25px` size, `-25px`/`-1px` translate). The `svg` numbers are the
     closer match to `<ion-icon>`'s shadow-DOM svg reality (even though
     that vendor selector itself can't reach through the shadow
     boundary) — use those as the starting point for anything similar,
     not the glyph ones.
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

**Not started at all — recommended next: Campaign creation.** Both account
types can now onboard (minimally), which is the actual unblock for the
core product loop — campaigns/offers couldn't exist until brands existed
as entities, and that's now true. This also matches the feature-area
sequence already anticipated in "Working style the user expects" below:
influencer onboarding → brand onboarding → **campaign creation** →
campaign discovery/search. Scope for that chat: brand-side campaign
creation form (title, description, Advertisement vs. Review collaboration
type, payment type — comped/cash/both, eligibility criteria drawing on
the niches/audience/follower-count data influencers already provide), tied
to the brand's one location. Lighter alternatives if a smaller chat is
preferred first: the **influencer profile-edit page** (post-onboarding
destination for additional details + profile photo — upload doesn't exist
anywhere yet, for either account type) or a symmetric **brand profile-edit
page** for the category/description/website/logo fields deferred above.
Admin dashboard and full i18n (all UI text as lang strings, for a language
switcher) are also in the user's pipeline but were deliberately deferred —
both are bigger investments better justified once there's more real
content/users to administer and localize; a cheap hedge if the user wants
one without a big upfront effort is wrapping strings in Laravel's `__()`
helper on any *new* screen going forward, without retrofitting existing
ones yet.
- Campaigns/offers, applications, in-app chat, QR-code completion flow,
  payment-type/collaboration-type selection — the rest of the core
  marketplace product beyond registration/onboarding. When this gets
  built, remember the cross-provider geo-matching constraint noted in
  "Data model patterns" above (distance-based, not name-based).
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
