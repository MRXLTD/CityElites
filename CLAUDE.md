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
influencer onboarding. If you need the full original spec, ask the user —
it's not stored anywhere in this repo.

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
- **Text field style**: AppKit "Modern Fields" (`input-style has-borders
  has-icon`) is the standard for ALL text inputs app-wide, including the
  action-sheet auth forms. Every text field should have a leading icon
  (e.g. `person-outline`, `at-outline`, `call-outline`, `star-outline`,
  `location-outline`). Only apply the `validate-field` class + check/✕
  icons when AppKit's built-in regex for that input `type` attribute is
  actually appropriate (it validates by HTML `type=`, not by our intent —
  e.g. its `type="tel"` regex is a rigid US 10-digit format and will
  always show ✕ for international `+`-prefixed numbers, so the phone
  field must NOT use `validate-field`).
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
  means a silently blank icon, not an error. **Gotcha that bit this
  migration**: vendor `bootstrap.css` sizes/positions icons all over the
  app via bare `i` type-selectors (`#footer-bar a i`, `.list-custom-small
  a i:first-child`/`:last-child`, `.icon-check i`, `.input-style.has-icon
  i:first-child`, `.icon-xs i`, dark-mode icon colors, etc.) — none of
  those match `<ion-icon>`, so switching the tag silently drops all of
  that sizing/positioning unless restated. Every such rule that applies
  to a component this app actually uses was re-declared for `ion-icon` in
  `public/gfx/styles/app-theme.css` (search "Ionicons replacing
  FontAwesome") — if you add a new component from `theme-source` that
  uses an icon in a pattern not already covered there, check
  `bootstrap.css` for a matching `i`-selector rule and replicate it the
  same way, don't assume it'll just work.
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
this table. **Brands will need full street addresses**, not just city rows —
GeoNames has no street-level data. **Recommended (not yet implemented):
LocationIQ** for brand address geocoding — built on OpenStreetMap data, one
API/key covers city search, full-address geocoding, AND map tiles (pairs
with Leaflet.js, free/open-source, for the actual interactive Campaigns map
later) — genuinely free tier, no credit card. This unifies onboarding search,
brand geocoding, and the future campaign map under a single vendor, avoiding
stitching together multiple tools. Alternative if LocationIQ's free tier is
ever outgrown: self-host Nominatim/Photon on OSM data (unlimited, but real
infra/ops burden). Precisely-geocoded brand address rows should get
`provider='locationiq'` in the same `locations` table (or a dedicated
`brand_locations` table with its own lat/long) — exact schema not decided,
ask the user when building brand onboarding.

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
  1. **About You** (`/profile/complete`) — name/surname/known-as/phone,
     live city search+pills (up to 3, via `/locations/search`).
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
  `influencer.onboarding.*` (wildcard — remember to extend this pattern,
  not hardcode each route, when brand onboarding routes are added).
- Home (`/`) is accessible to guests (shows the AppKit welcome/login/signup
  CTA) and to authenticated users.

All three onboarding steps and their UI polish are **fully done** as of this
writing — tested live end-to-end in the browser (real account `hi@marex.co`
completed the whole flow, data verified in the DB) and every field/icon/
validation-behavior request from that test round has been applied:
- Every text field across onboarding + the action-sheet auth forms uses
  AppKit Modern Fields (`has-borders has-icon`) with an appropriate leading
  icon (Name/Surname `person-outline`, Known As `star-outline`, Phone
  `call-outline`, social username `at-outline`, location search
  `location-outline`, auth email `at-outline`, password
  `lock-closed-outline`) — icon names are Ionicons as of this session's
  FontAwesome migration, see the hard UI/UX convention entry above.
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

**Liquid Glass redesign (this chat) — done, pending the user's live
browser pass:** Every screen restyled to Apple's "Liquid Glass" material
language, light + dark (see the new hard UI/UX convention entry above for
the technical detail — design tokens, which components got glass, the
accent/appearance persistence architecture). Migration
`2026_08_14_090000_add_theme_preferences_to_users_table` ran successfully;
verified via Tinker (throwaway user, cleaned up) that `theme_mode`/
`accent_color` default, update, and read back correctly, and that
`home`/`menu-main`/`menu-colors` all render without errors both as guest
and authenticated, with the right `data-accent`/`data-theme-mode`/
`data-authenticated` attributes and the `/preferences/theme` sync call
present. **Not yet done: the user's own live browser pass** (light/dark/
auto, every accent swatch, persistence across logout-login and a second
browser, a visual pass over every screen) — per this project's working
style, a Tinker/render-level check is not a substitute for that, so don't
report this as fully verified beyond what's listed above.
`resources/views/welcome.blade.php` was found to be **unused Laravel
default scaffold** (Tailwind boilerplate, references `route('login')`/
`/dashboard`) — no route in `routes/web.php` renders it; the actual guest
landing page is `home.blade.php`. It was excluded from the redesign and
left as-is; if a future chat wonders why it looks untouched, that's why.

**Not started at all:**
- Brand onboarding (only the `account_type` distinction exists). Brand
  address/geocoding direction is researched (see "Data model patterns"
  above — LocationIQ recommended) but not implemented.
- Campaigns/offers, applications, in-app chat, QR-code completion flow,
  payment-type/collaboration-type selection, admin panel — i.e. the entire
  core marketplace product beyond registration/onboarding.
- A visual design system now exists (Liquid Glass — see the hard UI/UX
  convention entry above); what's still missing is a from-scratch design
  for screens that don't exist yet (campaigns, chat, brand onboarding),
  since the redesign only covered screens already built. Those should
  inherit the same system automatically (it's a global override layer,
  not per-screen), but check theme-source + this system together when
  building anything new.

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
