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
- No git repo initialized in this project as of writing.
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
  (e.g. `fa-user`, `fa-at`, `fa-phone`, `fa-star`, `fa-map-marker-alt`).
  Only apply the `validate-field` class + check/✕ icons when AppKit's
  built-in regex for that input `type` attribute is actually appropriate
  (it validates by HTML `type=`, not by our intent — e.g. its `type="tel"`
  regex is a rigid US 10-digit format and will always show ✕ for
  international `+`-prefixed numbers, so the phone field must NOT use
  `validate-field`).
- Checkboxes/radios use AppKit's `form-check icon-check` pattern with two
  `<i>` layers (unchecked/checked icon pair). "Round style 4" =
  `far fa-circle` / `far fa-check-circle`. Square outline style =
  `far fa-square` / `far fa-check-square`.
- Selection UI (niches, audience segments) stays checkbox-only — no icons
  added there, that's reserved for actual text inputs.
- Social usernames: field shows an `fa-at` icon representing `@`; users type
  the handle WITHOUT `@`; strip any leading `@` client-side if they type one
  anyway. Don't require or validate a leading `@`.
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
  icon (Name/Surname `fa-user`, Known As `fa-star`, Phone `fa-phone`, social
  username `fa-at`, location search `fa-map-marker-alt`, auth email `fa-at`,
  password `fa-lock`).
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

**Not started at all:**
- Brand onboarding (only the `account_type` distinction exists). Brand
  address/geocoding direction is researched (see "Data model patterns"
  above — LocationIQ recommended) but not implemented.
- Campaigns/offers, applications, in-app chat, QR-code completion flow,
  payment-type/collaboration-type selection, admin panel — i.e. the entire
  core marketplace product beyond registration/onboarding.
- No dedicated design system / style guide beyond "reuse AppKit's Modern
  Fields + icon-check patterns, ask which theme-source file to base a new
  screen on." The next chat's stated focus is **UI design** — likely
  establishing more of a deliberate design system/direction beyond
  ad-hoc reuse of AppKit patterns per-screen; check with the user for
  specifics at the start of that chat rather than assuming scope here.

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
