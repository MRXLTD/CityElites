# Influencer — Project Context

Read this fully before doing any work. This file is the persistent memory for
this project across chat sessions — keep it updated as the project evolves
(update it directly whenever a major feature lands, an architectural decision
changes, or a new phase of work begins).

**Maintenance convention (read before editing this file):** keep this file as
*current state + standing rules*, not a chronological build log. When a
feature lands, update its entry in "Current build status" to reflect reality
(don't append a new dated round). When a bug gets root-caused, fold the
durable lesson into "Standing gotchas" as one terse rule, then delete the
debugging narrative — the fix being correct matters going forward, the story
of how it was found doesn't. This file was consolidated from a much longer
round-by-round history on 2026-08-19 for exactly this reason: it had grown to
~4,350 lines and was being read in full on every single turn. If you find
yourself about to append a "Nth round" narrative section, stop and instead
edit the relevant standing entry in place.

## What this is

A marketplace connecting hospitality/lifestyle **Brands** with verified
**Influencers** for collaborations paid in comped experiences, cash, or both.
Brands post campaigns (each holding one or more bookable **Offers** — a
specific date/collaboration-type/payment/reach-requirement combination);
influencers who meet eligibility criteria apply; brand accepts/declines/chats;
both sides agree a visit date; brand scans the influencer's QR code on-site to
mark it complete (QR flow not built yet — see "Not started yet"). Two
collaboration types: **Advertisement** (brand-scripted, needs approval before
posting) and **Review** (brand may suggest talking points, influencer has
creative control). Premium/selective positioning — explicitly NOT a coupon
app.

The original product spec (roles, verification flow, qualification engine,
full application/chat/QR workflow) came from ChatGPT planning conversations,
not from code. If you need the full original spec, ask the user — it isn't
stored in this repo.

## Stack & environment

- Laravel 13.25, PHP 8.3.33, PostgreSQL 10.23, Plesk-hosted VPS (AlmaLinux
  8.10). Domain `influencer.labs.international`; project path on disk
  `/var/www/vhosts/server.woop.cc/influencer/pwa`.
- Git repo initialized 2026-08-14, real commit history from that point on —
  use it normally (real commits, no more uncommitted-working-tree habits).
- Auth: Laravel Fortify (registration, login, password reset). Custom 4-digit
  email OTP verification on top (own tables/service, not Fortify's).
- Frontend: **AppKit** — a purchased Bootstrap + vanilla-JS mobile-app HTML
  theme. Assets under `public/gfx/`. Full reference HTML for every component/
  page lives in `theme-source/` at the project root — **check theme-source
  first and ask the user which file to use as the basis** before designing
  any new screen from scratch.
- No React/Vue/build step — Blade + vanilla JS + `fetch()`, matching AppKit's
  own architecture. **Turbo Drive is active** (persistent-shell navigation —
  see "Turbo Drive" under Standing gotchas below before touching any
  navigation/script-lifecycle code).
- Node is available for verification (not for the app itself) at
  `/opt/plesk/node/24/bin/node` — not on default PATH, call by full path.
  Used for `node --check` on extracted `<script>` blocks and for small DOM-
  stub simulations of page-specific JS logic.

## Hard UI/UX conventions (established by explicit user decisions — do not
deviate without asking)

- **Feedback**: all success/error/warning messages are AppKit **toasts**
  (`AppToast.success/error/warning(...)`, `components/feedback.blade.php` +
  `public/gfx/scripts/app-feedback.js`), top-positioned. Exception: OTP entry
  stays an action-sheet; only its *errors* become a toast.
- **Auth UI**: login/signup happen via **action-sheets** embedded in the main
  layout (`resources/views/components/action-sheets.blade.php`), POSTing to
  Fortify's own `login`/`register` routes. No standalone `/login`/`/register`
  pages exist — guests are redirected to `/` app-wide
  (`redirectGuestsTo('/')` in `bootstrap/app.php`).
- **Registration is AJAX** (login stays a normal POST) — both registration
  forms carry `ajax-register-form`, intercepted in `app-theme.js`
  (`setupAjaxRegistration()`) so completing signup opens the OTP sheet
  directly, client-side. Fortify's `RegisteredUserController` returns a bare
  `201` with an empty body for a JSON-accepting request (not a redirect) —
  don't try to `response.json()`-parse the success path, only the error path
  (standard 422 `{message, errors}`).
- **Text fields**: AppKit "Modern Fields" (`input-style has-borders
  has-icon`) everywhere, every field gets a leading filled Ionicon. Only add
  `validate-field` (live check/✕ icons) when AppKit's built-in regex for that
  `type=` attribute is actually correct for the data — e.g. never on the
  phone field (`type="tel"`'s regex is rigid US-10-digit, breaks on `+`-
  prefixed international numbers) or on `type="number"` fields expecting
  decimals.
- Checkboxes/radios: AppKit's `form-check icon-check` two-icon pattern.
  Selection UI for niches/audience/platforms is **interest-check pills**
  (`theme-source/page-interests.html`'s pattern), not checkboxes — pills are
  the default for any multi/single-select UI in this app now; checkbox/radio
  is reserved for genuine binary toggles (the follower-slider's "More than 1
  million" switch, "Allow ineligible to apply", capacity-mode).
- Social usernames: leading `at-outline` icon conveys `@`; users type the
  handle without `@`; strip a leading `@` client- and server-side if typed
  anyway. Same convention now extends to the app's own `users.username` (see
  "Username system" below) — stored without `@`, `@` is reserved for a
  future mentions/tagging feature, not used as URL/display styling.
- Phone numbers: must start with `+`, enforced live as typed; whitespace
  stripped both client- and server-side before saving.
- Checkbox/radio rows are clickable anywhere in the row — handled **once,
  globally** via delegated click listener in `app-theme.js` (search
  "CHECKBOX / RADIO ROW CLICK DELEGATION"). Don't re-implement per-screen.
- **Visual design: Apple "Liquid Glass" (iOS 26-era), light + dark.** Lives
  in `public/gfx/styles/app-theme.css` + `public/gfx/scripts/app-theme.js`.
  **Never edit vendor `bootstrap.css`/`custom.js` directly** — every visual
  decision is an override in `app-theme.css` targeting AppKit's existing
  classes (also the revert path: delete the override, vendor look returns).
  Two-layer model: content (cards, AppKit's own light/dark colours, left
  alone) vs. glass/chrome (header — since removed, see below —, `#footer-
  bar`, `.menu` sheets, `.tab-controls`, `.modal-content`, toasts:
  translucent `backdrop-filter: blur(20px) saturate(180%)` in both modes).
  Pill buttons/badges, iOS-style `.form-range` sliders. Respects
  `prefers-reduced-transparency`/`prefers-contrast: more`.
- **No in-app header bar** — removed entirely from `layouts/app.blade.php`
  (it only ever carried unused branding). The map/hero on pages like
  Discover deliberately bleeds under the translucent iOS status bar as a
  result (`apple-mobile-web-app-status-bar-style: black-translucent`).
- **Accent colour + light/dark/auto appearance are persisted per-account**
  (`theme_mode`, `accent_color` on `users`, defaults `auto`/`blue`), not just
  `localStorage`. Picker: `components/menu-colors.blade.php` (Menu → Theme).
  `POST /preferences/theme` for authenticated users; guests get
  `localStorage`-only. `layouts/app.blade.php` renders the saved mode/accent
  server-side on `<body>` so first paint is correct — don't reintroduce a
  client-only flash-of-default-theme for logged-in users.
- **Icons are Ionicons**, self-hosted under `public/gfx/scripts/ionicons/`
  (never CDN — this is a PWA), loaded as `<script type="module">` +
  `<script nomodule>` from `layouts/app.blade.php`'s `<head>`. **Filled/solid
  by default, not `-outline`** — the one deliberate exception is the
  checkbox pair (`square-outline`/`ellipse-outline` unchecked,
  `checkbox`/`checkmark-circle` checked) plus a couple of explicitly-
  requested outline icons (e.g. `hand-left-outline`, the mail icons below).
  **When using a new icon not already in `public/gfx/scripts/ionicons/svg/`,
  fetch it yourself**: `curl https://unpkg.com/ionicons@7.4.0/dist/ionicons/svg/{name}.svg
  -o public/gfx/scripts/ionicons/svg/{name}.svg` — a missing file means a
  silently blank icon, not an error, since `<ion-icon>` fetches lazily.
  Icon sizing gotchas — read before touching any icon CSS, these cost many
  rounds of live-screenshot debugging to nail down:
  1. Vendor `bootstrap.css` sizes/positions icons via bare `i` selectors
     (`#footer-bar a i`, `.icon-check i`, etc.) — none match `<ion-icon>`.
     Every pattern this app actually uses has its own `ion-icon` restatement
     in `app-theme.css` (search "Ionicons replacing FontAwesome"); a new
     component using an uncovered pattern needs its own.
  2. **`font-size` does nothing on `<ion-icon>`** — sizing is `width`/
     `height` only (Ionicons' shadow DOM locks `box-sizing: content-box
     !important`, unoverridable). Never set `font-size` expecting it to
     control size.
  3. Never copy a vendor `i`-rule's `width` onto `ion-icon` assuming it's
     the visual size — FontAwesome glyphs used `width` as a text-centering
     trick with the real size coming from `font-size`; `ion-icon` is a real
     SVG where `width`/`height` directly set what you see.
  4. Containers with no size of their own (`.icon-xs`, `.icon-m`,
     `.icon-xxl`) need explicit `ion-icon` width/height + padding so
     `width + padding*2` reproduces the original visual footprint
     (content-box adds padding outside the declared size).
  5. `ion-icon` needs `vertical-align: middle` (set globally) to avoid the
     inline "descender gap" pushing it visibly off-center.
  6. Bottom tab bar is `footer-bar-4` (icon-only, flat accent circle behind
     the active icon via `.active-nav` + empty `<strong>`) — `footer-bar-6`/
     `.circle-nav` (raised center FAB) is dead, don't reintroduce. A tab-
     label-under-icon layout was tried once and reported as not looking
     good — don't retry that specific approach without a strong reason.
- **Pinch-to-zoom disabled app-wide** — three layers, keep together: viewport
  meta `user-scalable=no`, `touch-action: pan-x pan-y` in CSS, and a JS
  `gesturestart`/multi-touch `touchmove` blocker in `app-theme.js`.
- **Action sheets are drawers; `menu-box-detached` is retired app-wide
  (2026-08-20).** Every bottom `.menu` sheet in this app is plain
  `menu menu-box-bottom rounded-m` (+ `wizard-menu-step` where that
  max-height/GPU-layer treatment applies) — the SAME class shape the
  login/signup/OTP sheets always used, the reference/"correct" example
  by explicit request. **Never add `menu-box-detached` to a new bottom
  sheet.** The two look meaningfully different, not just cosmetically:
  vendor's shared active-state transform (`translate3d(0%, 20px, 0)`)
  pushes a PLAIN `bottom:0` sheet 20px past the viewport's bottom edge
  when open, clipping its bottom edge (and `rounded-m`'s bottom corners)
  off-screen — the flush "drawer" look. `menu-box-detached` instead
  rests at `bottom:20px; left:10px; right:10px`, and that same +20px
  transform lands it exactly flush with 0 net offset — meaning ALL FOUR
  rounded corners stay on-screen, plus the persistent 10px side insets,
  reading as a floating rounded card instead. This was previously the
  case for every wizard/detail sheet in the app (campaign/offer
  creation/edit wizards, campaign/offer/application detail sheets, the
  profile-picture crop sheets, the offer-invite accordion, Account
  Settings) — reported live as inconsistent with login/signup and fixed
  by dropping `menu-box-detached` from all of them (kept `wizard-menu-
  step` itself; its `min-height:220px` half is now vestigial — see that
  class's own CSS comment in `app-theme.css` for the full geometry
  derivation, verified by independently re-deriving the exact 200px
  threshold this file had already documented for the OLD detached-sheet
  peeking bug). **A true centered dialog still exists as its own,
  separate thing** — `menu-box-modal` (`theme-source/component-action-
  modals.html`'s `#menu-maps` pattern, e.g. `chat/show.blade.php`'s
  `#menu-chat-location`/`#menu-chat-image`, and now also every in-chat
  visit sheet — see "Visit scheduling" below) — fully rounded on all
  sides is CORRECT there, since it's a floating dialog by design, not a
  bottom-anchored drawer; don't confuse the two component types or apply
  this drawer rule to a modal.
- **Desktop shell (2026-08-20)** — this app had ZERO desktop/tablet
  breakpoints before this round; it's now a real, standing system, all in
  `app-theme.css`, explicit request:
  - **Breakpoints**: below 768px unchanged (today's exact mobile
    behavior). 768px tablet, 1024px desktop, 1440px large desktop. Any
    NEW responsive work should reuse these exact three numbers, not
    invent different ones.
  - **`.card-grid`**: the shared responsive card-grid class — 1/2/3/4
    columns at the tiers above. Apply to any NEW list-of-cards screen
    the same way the 5 existing ones use it (Discover, Campaigns,
    both Offers lists, Applications — see "Campaign creation/management"
    below for the pattern) rather than inventing a bespoke grid. Cards
    directly inside it get their own `.card-style` margin zeroed (the
    grid's own margin/gap fully replaces it) — don't add a card to this
    grid that isn't a bare `.card-style` div/anchor, the margin-zeroing
    rule assumes that.
  - **Persistent left sidebar at 1024px+**: `#menu-main` (today, below
    1024px, a full-screen mobile "Menu" overlay toggled by the footer's
    own Menu tab) becomes a permanent 260px-wide fixed left column at
    this breakpoint — same markup, same content, CSS-only repositioning
    (no duplication). The footer's "Menu" tab (`#footer-menu-tab`) is
    hidden at the same breakpoint, since its content is now always on
    screen. **Both the sidebar and the bottom bar stay active
    simultaneously on desktop** — explicit decision, the sidebar does
    NOT replace/absorb the bottom bar's own primary navigation.
  - **Sticky, non-floating footer at 1024px+**: the mobile "floating
    pill" look (`#footer-bar`'s own margin/border-radius/border/shadow —
    this app's own CSS, not vendor's, see that rule's comment) reverts
    toward vendor's naturally flush/edge-to-edge shape at this
    breakpoint, inset to start after the sidebar (`left: 260px`).
  - **Action-sheet (drawer) width capped at 1024px+**: every plain
    `.menu-box-bottom` sheet (i.e. every drawer app-wide — login/signup/
    OTP, every wizard, every detail sheet) gets `width: 600px;
    max-width: calc(100vw - 40px); margin-left/right: auto;` at this
    breakpoint instead of staying vendor's full-bleed `left:0; right:0`
    — explicit request/reference point: 600px looks right on a
    1536×774 screen, kept flat across the whole 1024px+ range (a
    readability cap, not a density one — no reason to widen it further
    at 1440px the way `.card-grid` does). **Centered via `left/right +
    width + margin:auto`, deliberately NOT `transform: translateX(-50%)`**
    — every sheet already uses `transform` for its own vendor-driven
    Y-axis show/hide slide; a second `transform` value would REPLACE
    that one, not combine with it (the exact same class of bug already
    documented under Turbo Drive's own gotchas, there for a different
    property) — breaking every sheet's ability to open/close. Excludes
    `.menu-box-bottom-full` (`#menu-main` only), which is the persistent
    sidebar at this same breakpoint, not a content sheet — confirmed via
    a direct search of every `data-menu-width` usage in the app that
    nothing else sets an inline width this rule would need to fight.
  - **Known gap, not yet handled**: none of this reacts to a live
    browser resize crossing a breakpoint mid-session (e.g. a desktop
    browser window narrowed below 1024px while `#menu-main` happens to
    be `.menu-active` from the mobile-toggle path, or `.menu-hider` left
    dimming) — this app has never had any resize-reactive behavior
    before this round either, so this isn't a regression, just an
    untested edge case worth a live check.
- **Fonts configurable via `.env`**: `APP_FONT_HEADING`/`APP_FONT_BODY`
  (`config/app.php`) → `--font-heading`/`--font-body` CSS vars, applied via
  `var(--font-x, inherit)`. Live default: headings `Sora`, body `Inter`.
  Route any "use font X" request through these vars, never hardcode.

## Data model patterns (important gotchas)

- Several models don't follow Laravel's default table-name convention
  (`InfluencerSocial` → `influencer_social_accounts`, not
  `influencer_socials`; similar for niches/audience) — each has an explicit
  `protected $table = '...'`. If a relation throws "relation does not
  exist"/`BadMethodCallException`, check the model's actual table against
  `Schema::getColumns('table_name')` before assuming the code is wrong. Also
  try a **fresh** `php artisan tinker` session if a clearly-present method
  "doesn't exist" — stale PsySH state has caused false alarms before.
- Locations: **influencer** city search uses a shared, provider-agnostic
  `locations` table (GeoNames import, `php artisan locations:import`) —
  deliberately local/unlimited since city search fires on every keystroke.
  **Brand** addresses use **LocationIQ** (`LocationIqService`, server-side
  only — key never reaches the client) into their own `brand_locations`
  table (precise address, not a city centroid) — lower volume (one geocode
  per brand), needs house-number/road precision GeoNames doesn't have. Both
  are real WGS84 lat/long, so cross-provider distance matching (haversine)
  is safe; string/name matching across the two providers is not.
- `InfluencerProfile` relations use dedicated pivot-like models
  (`InfluencerLocation`, `InfluencerSocial`, `InfluencerNiche`,
  `InfluencerAudience`) rather than `belongsToMany` — keep this pattern for
  any new relations. Same pattern for `CampaignNiche`, `OfferPlatform`.
- `users.account_status`: 0 registered, 1 email+OTP verified (set only by
  `EmailVerificationService::verify()` — never set directly, see the
  Tinker-testing note below), 2 admin-reviewed. `account_level`: 0 standard,
  1 reserved for a future "1M+ followers" badge (not yet implemented).
- **Campaign vs Offer field ownership** (settled architecture, was moved
  twice before landing here): **Campaign** owns name, description, cover
  image, content niches, capacity mode/total slots, status. **Offer** owns
  collaboration_type, brand_brief, payment_type/cash_amount/cash_description/
  comped_description, min_followers, allow_ineligible_to_apply, its own
  required cover image, platforms, plus timing (visit_window_start/end,
  slots, guests_allowed). Rationale: name/description/niches don't vary by
  which date an influencer picks, but collaboration type/payment/reach
  legitimately differ between offers under the same campaign (e.g. a
  restaurant's "three-course dinner + IG Story" vs. "wine tasting + TikTok
  Reel"). "Specific dates" timing mode creates N independent Offer rows (not
  one Offer with N dates) — each individually editable, no batch/grouping
  concept tracked. `CampaignEligibilityService` is the single shared
  eligibility definition (niches from Campaign, min_followers/platforms from
  Offer) — used identically by Discovery's filter and the apply-time gate,
  specifically so the two can't drift.
- **Minimum-followers floor is app-wide and admin-configurable** (added
  2026-08-20, fixing a real bug — see the system-sweep Artifact for the
  original finding): `config('app.min_followers_threshold')` (`env('
  MIN_FOLLOWER_THRESHOLD', 2000)`, editable live at `/admin/settings`,
  no deploy needed) is the floor every offer's `min_followers` must be
  **at or above** — `min_followers` is `required` (not nullable) in both
  `OfferController::offerRules()` (brand) and `Admin\OfferController::
  offerRules()`, deliberately no "no minimum" option: this marketplace's
  premium/selective positioning means every offer sets a real bar, only
  admin controls where that bar starts. The brand Edit Offer sheet's
  slider (`min`/initial `value`) and the admin offer-edit form's number
  input both read this same config value rather than a hardcoded 2000 —
  previously hardcoded `2000` in three places (`add-offer-wizard.blade.
  php`, `offer-edit-sheet.blade.php`'s HTML AND its JS `Math.max(2000,
  ...)` floor) meant saving an offer in the normal Edit Offer sheet
  silently overwrote an admin-set value back to 2,000 with no warning —
  fixed by having all of them read `config('app.min_followers_
  threshold')` instead. Existing offers created before this change were
  NOT backfilled/bumped — the new floor only applies going forward, on
  next save, so no real brand's existing offer data was silently
  rewritten.
- **Offer locations**: `Offer.location_mode` is `'all'` or `'specific'` —
  `'all'` resolves DYNAMICALLY against the brand's current `brand_locations`
  (so an offer created before a new location existed automatically covers
  it too, no backfill needed); `'specific'` pins it to exactly the rows in
  `offer_locations` (pivot-as-model, same convention as `OfferPlatform`).
  `Offer::eligibleLocations()` is the single place this resolution
  happens — always call it rather than reading `location_mode`/
  `locations()` directly. `Application.offer_location_id` (nullable FK to
  `brand_locations`) is resolved server-side, never trusted from the
  client: auto-set when an offer has exactly one eligible location,
  required-and-validated-against-the-set when it has more than one (both
  `ApplicationController::store()` and `InfluencerProfileController::
  invite()` do this same resolution — both now show the same
  location-pill picker (`offer-invite-sheet.blade.php`'s Step 2 mirrors
  `campaign-detail-sheet.blade.php`'s `renderLocationSection()` exactly)
  when there's a genuine choice, still 422ing with a clear message if a
  client ever submits without one. This is why
  `BrandLocation::isInUse()` blocks deleting a location still referenced
  by either table — orphaning a live offer's availability or an
  application's stated visit site would be silently wrong, not just
  stale-looking.
- **File uploads**: all go through the same GD crop-to-webp shape —
  `CampaignController::uploadCoverImage()` (1200×675 → `storage/app/
  public/campaigns/{uuid}.webp`, shared by campaign AND offer cover
  images) and `BrandOnboardingController::uploadProfileImage()` (square
  500×500 → `storage/app/public/brands/{uuid}.webp`, brand profile
  picture). Both re-clamp the client-supplied crop rectangle against the
  actual decoded image dimensions server-side, never trusting client
  geometry outright. No influencer profile-photo upload yet — still
  deliberately deferred, falls back to a themed `gradient-highlight` +
  icon tile.
  **Ops gotcha, recurring — not just the symlink**: ANY root-run
  `artisan`/Tinker command that creates a file OR directory under
  `storage/`/`public/` (the `storage:link` symlink itself, but also e.g.
  a fresh `chat-attachments/` directory made by a root-run test) leaves
  it root-owned while the actual site runs as the Plesk site user —
  nginx's `disable_symlinks if_not_owner` then silently 403s/permission-
  denies every real request that touches it (a Tinker/`ls` check won't
  catch this, only a real HTTP request will; for a write path, the
  symptom is a clean-looking "Permission denied" in `storage/logs/
  laravel.log`, not a crash). Fix: `chown -h` the affected path to the
  site user after any root-run command that touches `storage/`/`public/`
  — check this FIRST, before assuming a "server error" toast means a
  logic bug.

## Brand identity: business name + contact name, no separate personal
name (2026-08-20)

A brand account has **no generic "Name" field anywhere** — registration,
Account Settings, and the admin edit page all used to collect/show one
alongside `brand_profiles.business_name` and `.contact_name`, which was
reported as double work (two name-shaped inputs meaning the same thing
for a brand). Removed from all three surfaces
(`resources/views/components/action-sheets.blade.php`'s brand signup
form, `account/settings.blade.php`'s Personal details card, `admin/
users/edit.blade.php`'s top field). An influencer account is unaffected
— it still has just the one personal `name`.

- `users.name` stays NOT NULL at the DB level (Fortify's own default
  migration) and still exists for a brand row, but it's now purely an
  **internal placeholder no UI collects or displays directly** — kept in
  sync as `contact_name ?: business_name` everywhere it can change:
  `CreateNewUser::create()` (registration — `contact_name` doesn't exist
  yet at this point, so it's just `business_name`),
  `AccountSettingsController::updateProfile()`, and
  `Admin\UserController::update()`, all three doing the exact same
  `$validated['contact_name'] ?: $validated['business_name']`
  computation independently (small enough not to warrant extracting a
  shared helper). Every real DISPLAY of a brand's identity elsewhere in
  the app already read `business_name` directly (`Conversation::
  otherPartyName()`, the sidebar title, campaign/offer cards, chat) —
  none of that needed touching, since `users.name` for a brand was
  already never the thing actually shown to another party.
- **Data migration** (`2026_08_20_120000_move_brand_names_into_contact_
  name`, irreversible `down()` on purpose, same precedent as the
  username-selection backfill migration) — for every EXISTING brand row,
  moves whatever `users.name` held (originally typed in as "Full Name"
  at registration, which was always really a contact person's name, not
  the business's) into `contact_name`, but only where `contact_name` was
  still null — never overwrites a real value someone already entered
  there a different way. Then re-syncs `users.name` for every brand row
  to match, so the two conventions agree immediately rather than only
  going forward. Written as raw Postgres `UPDATE ... FROM` (`DB::
  statement()`), not the query builder's join-update support — that
  translates a joined update into a `ctid IN (subquery)` form on
  Postgres, which leaves the joined table out of scope for the SET
  clause entirely (hit this as a real `QueryException` while writing the
  migration, verified the raw-SQL fix in a rolled-back transaction
  before trusting it against the real data). This app is Postgres-only
  (see Stack & environment above), so there's no portability concern in
  reaching for Postgres-specific SQL here.
- `CreateNewUser::create()`'s validation for `name` changed from
  unconditionally required to `required_if:account_type,influencer` —
  the brand branch derives it from `business_name` instead, same
  fallback the pre-existing username-generation logic already used.

## Username system (added for the URL restructure, 2026-08-19; user-chosen
since 2026-08-20)

- `users.username` — one shared namespace across both account types, NOT
  NULL, unique. **User-chosen**, as the literal first step of onboarding
  for both account types (`UsernameOnboardingController`, route
  `onboarding.username.edit`/`.update`/`.check`) — a new nullable
  `users.username_selected_at` timestamp marks whether this has actually
  happened yet. `CreateNewUser::create()` still calls
  `User::generateUsernameFrom()` at registration exactly as before, but
  purely to satisfy the NOT NULL/unique DB constraint in the interim —
  that value is a throwaway placeholder, never shown to the user, always
  overwritten the moment they submit the username step.
  `User::generateUsernameFrom()` itself is unchanged and still used
  directly by `Admin\UserController` (admin-created accounts) and
  `database/factories/UserFactory.php` (test/seeded users) — don't delete
  or alter it on the assumption real users no longer need it.
- **`EnsureProfileCompleted` gates on `username_selected_at` FIRST**, before
  either its influencer or brand `profile_completed_at` branch — redirects
  to `onboarding.username.edit` when null. Scoped to
  `account_type in ('influencer','brand')` only; admin accounts (which
  never get this field set, created directly with a real username via
  `Admin\UserController::store()`) are explicitly excluded from the check
  or they'd redirect-loop.
- Validation (`UsernameOnboardingController::update()`/`check()`): exact
  same rule set as `Admin\UserController`'s own username edit/create
  validation, reused verbatim — `regex:/^[a-z0-9-]+$/` + unique + not a
  reserved word, lowercased before save. Live availability check follows
  `LocationController::search()`'s bare-JSON convention, same debounce/
  stale-response-guard JS pattern as the existing city/address search
  fields.
- `User::generateUsernameFrom()` also guards against colliding with a
  **reserved word** (`User::RESERVED_USERNAMES` — every top-level single-
  segment route path: `dashboard`, `discover`, `campaigns`, `applications`,
  `offers`, `chats`, `visits`, `admin`, etc.) — keep that list in sync
  with `routes/web.php`'s own top-level single-segment paths whenever one is
  added or removed.
- Profile URLs are the bare `/{username}` — **no `/u/` prefix, no `@`**
  (`@` is deliberately reserved for a future mentions/tagging feature, not
  used as URL styling). Chat URLs are now `/chats/{conversation}` (by id,
  not username — see "Chat" under Current build status for why).
  `/{username}` resolves the OTHER party by username, not by internal id.
- **Backfill migration** (`2026_08_20_090001_backfill_username_selected_
  at_for_onboarded_users`) — grandfathers `username_selected_at = now()`
  onto every brand/influencer account that had ALREADY finished onboarding
  (`profile_completed_at` set) before this feature existed; without it,
  every real already-onboarded account would be retroactively redirected
  to "choose a username" on their next login. A still-mid-onboarding
  account is deliberately left null — routing it through the new step
  first is intended, not a bug. Irreversible `down()` on purpose (see the
  migration's own comment).
- Editing an already-chosen username later is now built too — see
  `AccountSettingsController::updateUsername()` under "Account Settings"
  below.
- **`/{username}` (`profiles.show`, `PublicProfileController`) must stay
  the LAST route registered in `routes/web.php`** — it's a bare single-
  segment catch-all shape, and Laravel matches in registration order. This
  was verified empirically (real kernel dispatches to `/login`, `/discover`,
  `/dashboard` etc. confirmed to still hit their real handlers, not the
  profile controller) — re-verify the same way if you ever reorder routes.
  `PublicProfileController` is deliberately outside the auth/
  profile.completed middleware group: profile pages are public
  (LinkedIn/Instagram-style), viewable by a guest — it dispatches to
  `BrandProfileController`/`InfluencerProfileController::show()`, both of
  which are guest-safe (`$user = $request->user()` may be null; every
  brand/influencer-only affordance is gated behind an explicit
  `$user && $user->account_type === '...'` check, never a bare `abort_unless`
  on account type).

## Current build status

Everything below is **built and code-verified**; anything not explicitly
marked "confirmed live" has not had a real browser pass since its most
recent change — treat those as needing a look before relying on them
working pixel-perfect, even though the underlying logic is tested.

- **Registration, OTP verification, login/logout** — action-sheets, as
  described above. Confirmed live.
- **Onboarding routes are shared, account-type-agnostic paths**:
  `/onboarding/*` for BOTH brand and influencer (no `/brand`/`/influencer`
  segment — deliberately dropped so `/onboarding`, `/account`, `/chats`,
  etc. stay reusable, single, clean paths rather than duplicated per
  account type). No collision: brand's sub-paths (`location`, `location/
  search`, `profile-image`, `complete`) and influencer's
  (`about-you`, `photo`, `socials`, `content`) never overlap — route
  NAMES kept their old `brand.onboarding.*`/`influencer.onboarding.*`
  prefixes throughout, only the PATHS changed, so `route()` call sites
  needed no edits (same convention as the earlier `/brand` URL
  restructure elsewhere in this file).
- **Influencer onboarding** (About You, Your Presence — socials +
  follower range, Your Content — niches + audience) — About You now ALSO
  requires a square profile picture (same GD upload+crop pipeline as the
  brand side — see "File uploads" below), checked at the top of
  `InfluencerOnboardingController::updateAboutYou()` before any other
  field validates, so the error lands right next to the widget that
  causes it. `CreateNewUser::create()` now creates an empty
  `InfluencerProfile` row at registration (mirroring `BrandProfile`) so
  the upload endpoint has something to attach to before "About You" is
  ever submitted — `influencer_profiles.phone` had to become nullable at
  the DB level for that window (still required at the application level
  by that same step's validation). Confirmed live before this round;
  the profile-picture addition is code-verified only.
- **Brand onboarding** (`/onboarding/location`) — two mandatory pieces,
  both required before `profile_completed_at` is set
  (`BrandOnboardingController::complete()`): a square profile picture
  (upload+crop, same GD pipeline as campaign covers — see "File uploads"
  below) and 1–10 business locations (`BrandProfile::MAX_LOCATIONS`), added
  one at a time via the same LocationIQ address search as before, each
  independently removable. A location can't be removed if it's the
  brand's last one, or if any offer/application still references it
  (`BrandLocation::isInUse()`) — see "Offer locations" below for why that
  matters now. Code-verified (controller/model logic + Tinker-driven
  request tests), not yet given a live browser pass.
- **Account Settings** (`/account`, linked from the sidebar for both
  account types) — the ongoing, post-onboarding counterpart to both
  onboarding flows, in `AccountSettingsController`. Brand: profile
  picture + locations (reuses the SAME `BrandOnboardingController`
  endpoints directly, not duplicated — neither checks
  `profile_completed_at`, so they work identically before or after
  onboarding), business name, Contact Person (name/phone — see "Brand
  identity: business name + contact name, no separate personal name"
  below for why a brand account has no separate generic "Name" field at
  all). Influencer: profile picture, name, social accounts + follower
  counts (reuses `InfluencerOnboardingController::updateSocials()`'s
  exact validation shape via its own `AccountSettingsController::
  updateSocials()`). Both: username (`AccountSettingsController::
  updateUsername()` — reuses `UsernameOnboardingController::update()`'s
  exact rule set verbatim, and its live-availability check calls that
  SAME `onboarding.username.check` route directly rather than
  duplicating it, since that endpoint already excludes the current
  user's own row; onboarding's own copy now says "You can change it
  later in Account Settings" instead of the old "can't change it later"
  claim), email address — see `EmailChangeService` — and a Danger Zone
  (delete account, re-enter password required,
  `AccountSettingsController::destroy()`; every child row cascades via
  its own FK's `cascadeOnDelete()`, verified live via Tinker against a
  fully-populated account of each type before shipping, not assumed).
  Username editing added 2026-08-20, code-verified only (Tinker pass
  covering reserved-word rejection, duplicate rejection, self-resave).
  No live browser pass yet on anything in this section. A self-service
  influencer bio-editing UI was prototyped this round and then scrapped
  by explicit request before shipping — `influencer_profiles.bio` still
  exists, is still admin-editable (`Admin\UserController`), and still
  renders read-only on the public profile
  (`brand/influencers/show.blade.php`), same as before this round;
  only the brief Account-Settings self-edit attempt was removed.
- **Liquid Glass redesign + Ionicons migration** — confirmed live across
  every screen that existed at the time; new screens since then inherit it
  automatically (it's a global override layer) but should still be checked
  against `theme-source` for screen-specific patterns.
- **Home / Dashboard** — `/` is guest-only (redirects a fully onboarded user
  to `/dashboard`); `/dashboard` is `DashboardController::index()`, which
  branches on account type and renders `home.brand`/`home.influencer`.
  Every stat card on both is now real data — no fabricated numbers left.
  Reuses existing shared definitions rather than re-deriving them
  (`Application::scopeCompleted()`, `CampaignEligibilityService`,
  `HasReplyTimeStat`, `InfluencerProfile::collaborationScorePercent()`) so a
  dashboard number can't drift from the same stat shown on Discover/Offers/
  Applications/a public profile. Cards with no real backing data were
  dropped rather than faked (engagement %, budget-used %, a fabricated
  notifications feed) — reviving any of them needs its own tracked data
  source first (page-view analytics, a budget field, a notifications
  table), none of which exist yet.
  - **Influencer**: hero (applications total / completed visits /
    collaboration score), quick stats (pending / upcoming visits — accepted
    with the visit still ahead / avg. reply time / eligible offers
    available now), a "new this week" highlight (eligible+bookable offers
    on campaigns created in the last 7 days), Recent Activity, Recommended
    For You (up to 3 eligible campaigns, featured-first then newest —
    tapping one opens the shared `campaign-detail-sheet` apply flow, same
    as Discover), and the pre-existing real "Your Profile" card.
  - **Brand**: hero (campaign count / applications total / Total Reach —
    sum of each ACCEPTED applicant's own follower count, one MAX-across-
    platforms per distinct influencer so multiple accepted applications
    from the same influencer aren't double-counted), quick stats (pending /
    completed / approval rate — accepted ÷ (accepted+rejected) / avg.
    response), an "applications this week" highlight, Recent Activity,
    Recent Applicants (most recent applicants with real follower counts,
    linking to their public profile), Your Top Campaign (redefined from
    "most recently created" to "most applications received", tie-broken by
    newest for determinism), and the pre-existing real "Your Location"
    card.
  - **Recent Activity** (both sides) is the existing offer-lifecycle event
    log (`Conversation::logEvent()`/`Message::event_type`, see Chat below)
    filtered to this profile's own conversations — no new schema, reuses
    `Message::eventIcon()`/`eventGradientClass()` for the icon/gradient.
  - Code-verified via a full Tinker fixture (throwaway brand + influencer,
    multiple campaigns/offers/applications across every status, a
    conversation with event messages) rendering both dashboards end-to-end
    and checking every computed number by hand — not yet given a live
    browser pass.
  - **Responsive grid (2026-08-20)** — both dashboards were a strict
    single-column stack regardless of viewport width. The larger content
    cards (New This Week/Applications This Week, Recent Activity,
    Recommended/Recent Applicants, and — moved INTO this grid, previously
    a separate full-width card after the page's own script block — Your
    Profile / Your Top Campaign + Your Location) sit in a `.card-grid`
    (same class/breakpoints as every other screen — see "Desktop shell"
    under Hard UI/UX conventions), so more of them can sit side by side
    on a wide screen instead of always stacking full-width. These cards
    genuinely differ in height (Recent Activity can run long, a stat
    highlight never does), which is exactly why `.card-grid` gained
    `align-items: start` the same day (see that class's own comment in
    `app-theme.css`) — without it, a short card in the same row as a tall
    one would stretch to match, leaving visible dead space inside it.
    **The hero photo card + the 4 quick-stat tiles are a SEPARATE,
    different pattern** (refined same day, superseding an initial
    `.card-grid`-for-stats-too attempt) — explicit request: at the
    desktop breakpoint the two become a 2-column split
    (`.dashboard-hero-row`, `app-theme.css`), photo on the left, the 4
    stats stacked in a SINGLE column on the right (not spread into
    `.card-grid`'s own wider 2/3/4-column layout at that width) — below
    the desktop breakpoint the stats still use plain `.card-grid`
    (1/2-per-row at mobile/tablet) sitting below the hero card, unchanged
    from the very first responsive-grid pass. The hero card's own
    `data-card-height="170"` (a vendor-JS-set inline style) is overridden
    to stretch and match whatever height the stat column needs via CSS
    Grid's own `align-items: stretch` — vendor's `.card{background-size:
    cover}` means the photo still displays correctly at the taller size,
    not tiled/distorted.
- **Campaign creation/management (brand)** — `/campaigns`: 3-step creation
  wizard (Basics/Content Niches/Capacity), 3-step edit wizard, add-offer
  wizard (3 steps incl. its own cover-image crop), **offer edit sheet — now
  ALSO a 3-step wizard** (2026-08-20, mirroring add-offer-wizard's own
  Basics/Payment & Reach/Timing & Capacity split exactly, explicit
  request — was a single flat panel before; every field id/JS handler
  unchanged, only the step-chrome wrapper and which step a field lives in
  changed, see `offer-edit-sheet.blade.php`'s own top comment). Active/
  Inactive/Ended grouping (Ended = derived, no offer with a future
  `visit_window_end` left — takes priority over the Active/Inactive status
  flag). Cover image upload+crop (see Data model patterns above). Confirmed
  live extensively across many rounds of real screenshots (**except** the
  new 3-step offer-edit wizard and the card/grid changes below — those are
  code-verified only as of 2026-08-20, see "Not started yet").
  **Cards shrunk from 300px to 220px** (`campaign-card.blade.php`,
  matching Discover's own card height, explicit request) and **now render
  in a responsive grid** (`.card-grid`, `app-theme.css` — 1 column below
  768px unchanged from before, 2 at 768px+, 3 at 1024px+, 4 at 1440px+ —
  this app's first-ever desktop/tablet breakpoints, see "Desktop shell"
  under Hard UI/UX conventions above). The brand's own per-campaign Offers
  list (`brand/campaigns/offers/index.blade.php`) was rebuilt from small
  100px image strips onto the same big-card design via a new shared
  `components/offer-card.blade.php` (same 220px campaign-card shell,
  parameterized — see its own top comment) in the same `.card-grid`.
- **Turbo Drive** — active, confirmed working live including the click-
  triggered footer-bar active-tab slide. See "Turbo Drive" under Standing
  gotchas before touching navigation/script-lifecycle code — this app hit
  several real, subtle bugs here and the fixes are load-bearing.
- **Campaign discovery (influencer)** — `/discover`: search, Sort By
  (Near Me/Newest/Oldest), Show (Eligible/Ineligible/All, dimmed-card
  treatment for ineligible), Content Niche dropdown filter, self-hosted
  Leaflet map (OSM tiles) with scroll-linked fade. "Near Me"/distance now
  computed in PHP against whichever of a brand's (possibly several)
  locations is nearest the origin, not a SQL join — see
  `CampaignDiscoveryController::searchCampaigns()`'s own docblock for why
  a join would double-count campaigns once multi-location existed.
  Confirmed built and live-tested across several rounds; the multi-
  location distance change and last round's full-bleed map layout changes
  not yet re-confirmed live.
  **The map only rendered blank on the very FIRST real page load of a
  session** (working fine after navigating away and back) — leaflet.css
  is loaded via the `styles` push stack into `<head>`, a non-blocking
  `<link>` that Turbo-driven navigations correctly await (its own
  `mergeHead()` explicitly waits for new stylesheets before the body
  swap/script execution) but a genuine first/hard page load never goes
  through Turbo's mechanism at all — the browser's native
  `DOMContentLoaded` doesn't wait for stylesheets, so Leaflet could
  initialize against still-incomplete CSS. Fixed by self-healing via
  `map.invalidateSize()` (the same API already used for the mobile-
  Safari viewport-resize case) once the stylesheet's own `load` event
  actually fires, rather than restructuring startup to block on it.
  **Result cards now render in a responsive grid** (2026-08-20,
  `#discover-results` gained `.card-grid` — cards are still built/
  appended entirely in JS, only the container's class changed; see
  "Campaign creation/management" above for the grid breakpoints, which
  this page's own 220px card height was the original reference size
  for).
- **Offer application (influencer)** — `campaign-detail-sheet.blade.php`
  (shared component, fetches `/campaigns/{id}/details`, posts to
  `/applications`) — **restructured 2026-08-20 into 2 steps**: Step 1
  (unchanged) is selectable offer rows (each with its own eligibility,
  computed reactively per offer) + brand brief + eligibility note, all
  read-only browsing. Tapping "I'm Interested" reveals Step 2 — date
  choice, location choice (moved here from Step 1, where it used to
  render eagerly on offer selection — see "Offer locations" above for
  the single-vs-multi-location branch itself, unchanged), and the
  personal message — with a "Back" link returning to Step 1. **Date
  choice, new this round**: nothing to pick for a specific-date offer
  (`Offer::isSpecificDate()` — just stated as a fact); a required native
  `<input type="date">` bounded by `min`/`max` to the offer's own window
  for a range offer. Now also included on the brand public-profile page
  (see below), not just Discover — identical mechanics both places. Not
  yet given a live browser pass.
  **Proactive invite** (`offer-invite-sheet.blade.php`, opened from the
  influencer public-profile "Offer" button, posts to `/influencers/{id}/
  invite`) — same 2-step restructure: Step 1 is the campaign/offer
  accordion (browsing only, unchanged); tapping a specific offer row
  reveals Step 2 — a visit-date picker (moved here from a personal-note
  field that used to sit once above the accordion, now living in Step 2
  alongside that same note) **that's always shown and always required,
  regardless of whether the offer itself is specific-date or a range** —
  pre-filled with the offer's own date as a convenience default when
  specific, but freely editable, since the brand may want a different
  date for this particular influencer. Not constrained to the offer's
  own window at all — same established precedent as
  `VisitController::propose()` having zero window validation.
  **Backing data model, shared by both flows**: new nullable
  `applications.proposed_visit_date` — the date picked (range-offer
  self-apply) or suggested (any proactive invite) at application/invite
  time, null only for a self-apply to a specific-date offer (nothing to
  pick there). `Visit::autoScheduleIfSpecificDate()` was renamed
  `autoScheduleIfDateKnown()` and extended: on Accept, it now
  auto-confirms straight to a `scheduled` Visit using
  `$application->proposed_visit_date` first, falling back to the offer's
  own exact date only when the application has none — no separate
  post-accept `VisitController::propose()`/`accept()` step for this
  FIRST date in either case; that flow remains available only for
  RE-negotiating a date afterward. `Offer::isSpecificDate()` is a new
  shared helper (`visit_window_start->equalTo(visit_window_end)`),
  consolidating what used to be several separately-duplicated inline
  copies of that same check across `ApplicationController`/
  `BrandApplicationController`/`InfluencerProfileController`'s own
  `dateLabel()` methods and `OfferController::edit()`.
  **Wizard-style step chrome added 2026-08-20** — both this sheet and
  its mirrored proactive-invite counterpart (`offer-invite-sheet.blade.
  php`) now show the same numbered-circle "Step N / 2" header the
  campaign creation/edit wizards use (`campaign-edit-wizard.blade.php`),
  adapted for a single sheet with two JS-toggled sections instead of
  that wizard's separate per-step `.menu` elements — a shared
  `setStep(n)` function (one copy per file, not extracted into a shared
  script, small enough not to warrant it) restyles the two circles and
  the step label, called from the same places the sheet already
  transitions steps (interested/offer-tap → 2, Back → 1, sheet-open
  reset → 1). Circle 1 is clickable back to Step 1 once Step 2 is
  showing (same "only a completed step is clickable, not a future one"
  convention as the wizard); circle 2 is never clickable forward.
  **`campaign-detail-sheet.blade.php`'s Step 1 content wasn't actually
  hiding on advance** — reported live right after the step-chrome
  landed: the circles/label were correct, but Step 1's offer list/
  description/eligibility note stayed visible, stacked above Step 2's
  own fields, instead of Step 2 replacing it the way the wizard's
  separate `.menu` elements naturally do. `offer-invite-sheet.blade.php`
  already wrapped its own Step 1 in `#offer-invite-step1` and hid it on
  advance — `campaign-detail-sheet.blade.php` never had for one at all,
  just the "I'm Interested" button itself hiding. Fixed by wrapping
  Step 1 in `#campaign-detail-step1` and toggling it opposite Step 2,
  plus a small "Applying To" recap line in Step 2 (mirroring offer-
  invite-sheet's own "Sending Offer For" recap) so the campaign name
  isn't lost once Step 1 is hidden.
- **Offers page (influencer)** — `/offers`: Status (incl. derived
  "Expired" — a still-pending application whose offer's visit date has
  passed, never written back to the DB) + Sort filters. Its detail sheet
  (`offer-detail-sheet.blade.php`) shows the chosen visit location.
  Changing a filter fetches and swaps only `#offers-results` via the
  SAME route with an `X-Requested-With: XMLHttpRequest` header
  (`ApplicationController::index()` returns the `influencer.offers-list`
  partial for that header, the full page otherwise) — a plain query-
  string link used to be a full Turbo navigation, which faded the WHOLE
  page including the static filter controls for what's really just a
  content update. Same convention on the brand side (`brand.applications.
  index`/`.list` partials, `#applications-results`). **Rows rebuilt as
  big campaign-card-style cards in a responsive grid** (2026-08-20,
  `influencer/offers-list.blade.php` — was a compact thumbnail+text row
  list before, now `@include('components.offer-card', ...)` per
  application inside `.card-grid` — see "Campaign creation/management"
  above for the shared card component and grid breakpoints). The
  "Invited You" and status badges both moved from the old row's own
  markup onto the card's `$badges` array — same data, same badge_class/
  status_label accessors, new shell only.
- **Application management (brand)** — `/applications`: a **Type**
  segmented control (`Applications`/`My Offers`/`All`, default
  `Applications`) splits influencer-initiated applications from this
  brand's own proactive invites — the two used to render mixed together
  with no way to tell them apart; `initiated_by` drives the filter
  (`BrandApplicationController::index()`'s `type` query param, same
  XHR-partial-swap convention as Status/Sort). `application-detail-
  sheet.blade.php` shows applicant details incl. the influencer's chosen
  visit location, Accept/Decline (accept finds-or-creates the
  conversation and jumps straight into it — hidden entirely when
  `initiated_by === 'brand'`: accepting a brand's OWN proactive offer is
  the invited influencer's decision alone, never the brand's — enforced
  server-side too, `BrandApplicationController::updateStatus()` 403s an
  accept attempt on the brand's own offer), one-time Recommend call once
  an application is "completed" (accepted + visit date passed — feeds
  the influencer profile's collaboration score). A brand-initiated
  proactive offer (`InfluencerProfileController::invite()`) resolves the
  same way when the offer has one location, but has no location-picker
  UI yet for the several-locations case — see "Not started yet".
  **Rows rebuilt as big campaign-card-style cards in a responsive grid**
  (2026-08-20, `brand/applications/list.blade.php` — was a theme-source
  "Assigned to You" row-list before; the influencer's name/campaign name/
  status icon that used to be the row's own h6/h5/icon columns now live
  as the shared `components/offer-card.blade.php`'s subtitle/headline/
  metaText — see "Campaign creation/management" above for that component
  and the grid breakpoints). The "Your Offer" badge (mixed "All" view
  only) moved onto the card's `$badges` array, same `$type`/
  `initiated_by` condition as before.
- **Chat** — restructured 2026-08-20 to be scoped **per Application**
  instead of one persistent thread per brand+influencer pair. `/chats`
  (list, unread dot + live-updating preview, polled every 3s) and
  `/chats/{conversation}` (thread, by numeric id — **not** by username
  anymore, see below — plain send + poll, no websockets). Footer-bar
  Chats icon (`mail-outline`/`mail-unread-outline`) polled globally every
  3s from every page. Both the list rows and the thread header show the
  OTHER party's own uploaded profile picture (`Conversation::
  otherPartyImageUrl(User $viewer)`) when they have one, falling back to
  a themed icon badge otherwise — works symmetrically for brand and
  influencer viewers now that both sides can upload a photo.
  **Conversation creation moved to apply/invite time, 2026-08-20**
  (reversing the paragraph below, kept for the parts that still hold) —
  explicit request: "navigate automatically to the conversation where
  the applying party can type 1 message." `ApplicationController::
  store()`/`InfluencerProfileController::invite()` both call
  `Conversation::findOrCreateForApplication()` themselves now and
  return `conversation_url` in their JSON response;
  `campaign-detail-sheet.blade.php`/`offer-invite-sheet.blade.php`'s
  Step 2 lost their free-text personal-message field entirely and
  `Turbo.visit()` there instead of toasting-and-closing. The old "one
  side waiting, cold" window this was deliberately designed to avoid
  is back, but now BOUNDED instead of unbounded: `Conversation::
  canUserSendMessage()` allows exactly one real message while
  `latestEventType()` is still null (from EITHER party — the gate is
  symmetric, not tied to who initiated), and `hasRealMessage()` (a real,
  live check again, not the removed permanent-unlock shortcut a
  same-day-earlier round tried and reverted) locks it for BOTH parties
  the instant that one message exists, until the receiving party
  Accepts or chooses Chat. `messagingLockReason()` now returns a
  different string for this pending-decision lock ("Waiting for a
  response...") than for a genuine decline/cancel. The brand
  public-profile "Message" button (the original contextless entry
  point, from even before the per-Application restructure) stays
  **removed** — this new flow is still always reached through a real
  apply/invite action, never a bare "Message" button.
  `conversations.application_id` is
  a unique FK (nullable **permanently**, not just transiently — see
  below), 1:1 with `Application` (`Application::conversation(): HasOne`).
  A brand+influencer pair collaborating on a second campaign later gets a
  **second, separate thread**, not a continuation of the first.
  `Conversation::findOrCreateForApplication(Application $application)` is
  the single creation path — replaced the old `findOrCreateFor(int
  $brandProfileId, int $influencerProfileId)`, which no longer exists.
  **Accept / Decline / Chat**, symmetric on both sides — whichever party
  is reviewing a pending Application/offer (brand reviewing a
  self-applied application via `BrandApplicationController::
  updateStatus()`, or influencer reviewing a brand's proactive offer via
  `ApplicationController::updateStatus()`) gets all three, via a shared
  `status: 'accepted'|'rejected'|'chat'` PATCH. **Accept and Chat both
  unlock messaging identically** (`Conversation::canUserSendMessage()`) —
  Chat does NOT touch the application's status, it's purely "let's talk
  before deciding"; the application stays `pending` until a real
  Accept/Decline. Choosing Chat a second time is a no-op
  (`$conversation->latestEventType() === null` gates the `chat_opened`
  event log so a repeat tap never double-logs — was
  `$conversation->wasRecentlyCreated` before conversations existed from
  apply time onward, which stopped meaning anything once the
  conversation ISN'T ever "recently created" by the time this runs).
  Cancelling (existing
  `ApplicationController::cancel()`/decline paths, no new UI) always logs
  `offer_cancelled`/`offer_declined` and re-locks messaging regardless of
  whether the thread was unlocked via Accept or Chat — one shared set of
  match arms handles both, see `canUserSendMessage()` below.
  `ApplicationController::cancel()` **hard-deletes the Application row**
  as before, but the Conversation now survives it: `application_id` is
  `nullOnDelete()`, not cascading — a cancelled/withdrawn thread's event
  history stays intact and readable, just detached from the (now-gone)
  Application. **Existing conversations/messages were wiped**, not
  migrated, when this shipped (`2026_08_20_100000_restructure_
  conversations_for_applications` migration) — this app's chat data was
  entirely disposable demo/test data, so a clean start was chosen over a
  legacy-compatibility path; don't expect any pre-2026-08-20 chat history
  to exist.
  **Offer display name**: `offers.name` (nullable) — optional, set at
  offer creation/edit (`add-offer-wizard.blade.php`/`offer-edit-sheet
  .blade.php`'s new "Offer Name" field, `OfferController::offerRules()`),
  falls back to the campaign name via `Offer::displayName()` when blank.
  Surfaces on the Chats list (`chat/index.blade.php` shows the other
  party's name + this offer's name under it) and in every event-card
  subtitle going forward. `ChatController::index()` reads it from the
  conversation's OWN earliest event card
  (`Conversation::firstEventMessage()`, a `HasMany` limited to the
  oldest `event_type IS NOT NULL` row) rather than a live `Conversation
  -> Application -> Offer` join — deliberately, since that join would
  break the moment `application_id` gets nulled by a cancel, and
  deliberately NOT `latestMessage()` either, since the latest message
  stops being an event card the instant real chat messages start
  flowing.
  **Message pagination**: `ChatController::show()` only loads the most
  recent `MESSAGES_PAGE_SIZE` (50) messages — a "Show older messages"
  button (hidden when there's nothing older) fetches earlier pages via
  `olderMessages()`'s own `before_id` cursor (mirrors `poll()`'s
  `after_id`, walking the other direction). The actual bubble markup
  (text/attachment/event-card) lives in ONE partial
  (`chat/messages-list.blade.php`), shared by the initial page render
  and the older-messages fragment — `appendBubble()`'s JS mirror (for
  poll()/send-response messages) is the only other copy, unavoidable
  since those arrive as JSON, not server-rendered HTML. Read receipts
  still mark the FULL history read on open, not just the loaded page.
  **Attachments**: File (document types only via a `mimes:` allowlist —
  bin/exe/php/etc. were never reachable; stored filename's extension comes
  from `$file->extension()`, never the client-claimed one — polyglot-
  upload guard)/Photo/Camera (GD resize-and-webp, capped 1600px longest
  edge, keeps aspect ratio, unlike the campaign-cover pipeline's fixed
  crop)/Location (lat/lng only), all capped 10MB. Tapping a Photo bubble
  opens a full-size viewer modal; a Location bubble ("Open to view") opens
  an OpenStreetMap embed modal (`theme-source/component-action-modals
  .html`'s `#menu-maps` pattern, adapted from Google Maps); a File bubble
  triggers a real download (`download` attribute), not a new tab.
  **Offer-lifecycle event cards** divide the thread — a Message with
  `event_type`/`event_subtitle` set (body null) renders as a full-width
  `card-style` divider instead of a speech bubble. Written through the
  single `Conversation::logEvent(eventType, subtitle, actorUserId, note =
  null, visitId = null)` call path. Under the per-application model,
  `offer_sent`/`application_sent` **no longer exist as event types at
  all** (removed from `Message::eventIcon()`/`eventGradientClass()`/
  `eventTitleFor()`'s match arms — no code path can produce them anymore,
  since a Conversation can't exist before accept/Chat) — the applicant's
  personal message that used to ride an `offer_sent`/`application_sent`
  card's `event_note` is still preserved (on `applications.message`
  itself, read directly by the detail sheets), it just isn't echoed into
  chat until a conversation actually exists. The real transitions now
  logged: **`chat_opened`** (new — either side choosing Chat before
  deciding, only on the conversation's first creation via
  `wasRecentlyCreated`), `offer_accepted` (Accept, from either
  `ApplicationController`/`BrandApplicationController::updateStatus()` —
  always logged on accept regardless of whether the conversation already
  existed from a prior Chat), `offer_declined`/`offer_cancelled` (decline
  or withdraw — `initiated_by === 'brand'` on the brand's own still-
  pending proactive offer renders as `offer_cancelled` not
  `offer_declined`, same distinguishing check as before), plus the four
  `visit_*` types from the visit-scheduling feature (unchanged, still
  logged via `VisitController`/`Visit::autoScheduleIfSpecificDate()`,
  both of which now resolve their conversation via
  `Conversation::findOrCreateForApplication($application)` — defensive
  only, since a Visit action requires the application to already be
  accepted, so the conversation should always already exist by then).
  Subtitles now always read `$offer?->displayName() ?? $campaign->name`
  (the new offer-name feature above), not the old
  `"{campaign} · {dateLabel}"` format.

  **Perspective-aware titles**: `event_title` is no longer written
  meaningfully (column kept, unused going forward — dropping it would
  destroy real historical data for no benefit) — the card's displayed
  title is computed fresh at render/serialize time by
  `Message::eventTitleFor(Conversation, viewerUserId)`, entirely from
  `event_type` + whether `sender_user_id === viewer` + the conversation's
  own (never-deleted) `brandProfile`/`influencerProfile` names — e.g.
  "You started chatting" vs. "Brand started chatting" for the exact same
  `chat_opened` row, depending who's looking. Every render path calls it
  with the current viewer: `chat/messages-list.blade.php`,
  `ChatController::formatMessage()`/`previewText()` (JSON, so
  `chat/show.blade.php`'s `appendEventCard()` JS just prints the
  already-computed `event_title` field verbatim), and both dashboards'
  Recent Activity feed (needs `conversation.brandProfile`/
  `conversation.influencerProfile.user` eager-loaded or this N+1s).

  **Messaging gate (anti-spam)**: the composer is locked — real messages
  blocked both client-side (composer hidden, replaced by a
  `messagingLockReason()` strip) and server-side (`ChatController::
  store()`/`attach()` 403 regardless of what the client shows) — until
  either side has actually engaged. `Conversation::canUserSendMessage(User)`
  is the single source of truth, **re-derived from scratch** for the
  per-application model (the old `offer_sent`/`application_sent`-gated
  "cold, one side waiting" states can no longer occur at all — there's
  no conversation to gate during that window anymore): unlocked forever
  once ANY real message has ever been sent by either party; otherwise
  `null` (defensive, shouldn't occur)/`chat_opened`/`offer_accepted` all
  unlock both sides (Chat and Accept have identical unlock effect, by
  design); `offer_declined`/`offer_cancelled` re-locks — this single arm
  covers BOTH a plain decline of a never-chatted application AND a
  cancel of one that was Chat-unlocked but still pending, since
  `latestEventType()` is `offer_cancelled`/`offer_declined` either way
  and there's no need to distinguish the two cases; any `visit_*` event
  is only ever reachable post-accept, covered by the default arm (true).
  `latestEventType()` still reads the conversation's own permanent event
  log, NOT a live query against `applications` — `cancel()` hard-deletes
  that row, which would otherwise make a withdrawn-but-undecided offer
  silently look like "no application ever existed" and wrongly unlock
  messaging.
  `poll()` carries live `can_send`/`lock_reason` so an already-open
  thread updates without a reload if the other party acts elsewhere.
  **Read receipts** (`checkmark-outline`/`checkmark-done-outline` on own
  bubbles only) ride the existing 4s poll response rather than adding an
  endpoint/interval of its own — `read_up_to` (max id of my own messages
  the other party has read) is just one more field on the same JSON. A
  **typing indicator** was built the same way (a short-TTL Cache key)
  and then removed — never worked reliably live, not worth re-attempting
  without knowing why.
  **Edit/unsend**: both participants, own messages only, 15-minute window
  from send time (`Message::isEditable()`/`isUnsendable()`), enforced
  server-side regardless of what the client shows. Unsend is a real
  `SoftDeletes` delete on `Message` — deliberately no tombstone bubble,
  no separate "unsent" flag: the row just drops out of every existing
  query (`messages()`, `latestMessage()`, unread checks,
  `HasReplyTimeStat`'s own query) for free. Live sync to the OTHER
  participant's already-open thread rides the same poll too
  (`updated_messages` for edits, `deleted_message_ids` for unsends, both
  filtered by a `since` cursor seeded from the SERVER's own clock at page
  load — never the browser's, to avoid clock-skew).
  **Every page-specific polling `setInterval` in this app MUST clear
  itself on `turbo:before-render`** — `chat/show.blade.php`'s own message
  poll didn't for a while and leaked, scrolling whatever page the user
  had since navigated to; both it and `chat/index.blade.php`'s list-poll
  now do this correctly. The global footer-icon poll is a deliberate
  exception — it's registered exactly once per session (inside
  `app-theme.js`'s one-time-setup guard), not per-page, so it's correct
  for it to keep running across every navigation.
- **Visit scheduling + QR/PIN on-site completion + mutual rating** — the
  QR-scan completion step from the original spec, finally built. New
  `App\Models\Visit`, 1:1 with `Application` (`visits` table,
  `application_id` unique FK cascade). Lifecycle: `proposed` (a date is
  pending a response — either side can propose, via `VisitController::
  propose()`, `Visit::updateOrCreate()` under the hood so a fresh proposal
  from either party always supersedes whatever was pending) ->
  `scheduled` (the OTHER party accepted via `VisitController::accept()` —
  proposing your own date and then "accepting" it yourself is blocked) ->
  `completed` (the brand matched the influencer's QR/PIN on-site) —
  or `cancelled` at any point before `completed`
  (`VisitController::cancel()`, either party — a real withdrawal, not
  just "pick a different date": it ALSO rejects the underlying
  Application, so `propose()` can't be called again afterward). **No
  negotiation step at all** when the Offer already pins one exact date
  (not a range) — `Visit::autoScheduleIfSpecificDate()`, called right
  after acceptance from both `BrandApplicationController::updateStatus()`
  and `ApplicationController::updateStatus()`, auto-creates the Visit
  straight into `scheduled` using the offer's own date, since there's
  nothing to negotiate (the influencer already agreed to that exact day
  by applying to/accepting that specific-dated offer). A real date RANGE
  still needs the normal propose/accept flow.
  **"Completed" is now a real stored fact, not a guess** —
  `Application::scopeCompleted()`/`isCompleted()` now check
  `visit.completed_at` instead of the old "accepted + offer's
  visit_window_end has passed" date inference; every existing consumer
  (`InfluencerProfile::completedApplicationsCount()`,
  `BrandProfile::completedCollaborationsCount()`, both `displayStatus()`
  copies) inherited the fix for free since they all already routed
  through that one shared scope. `applications.recommended`/
  `recommended_at` were dropped entirely — recommend is now bidirectional
  and Visit-gated (below), not brand-only.
  **QR/PIN**: `VisitController::generateCode()` (influencer only, only
  once `Visit::isVisitDateReached()` — date-string comparison, so the
  scheduled day itself counts from midnight on, same reasoning as
  `Application::isCompleted()`'s own comparison) generates a random
  `qr_token` + 4-digit `pin_code`, both sharing one `code_expires_at`
  (10 minutes, regenerated wholesale on every call). QR is generated AND
  scanned entirely client-side, no server round-trip for either — two
  vendored JS libraries (`public/gfx/scripts/qrcode/qrcode.js`,
  kazuhikoarase/qrcode-generator; `public/gfx/scripts/jsqr/jsQR.js`,
  cozmo/jsQR), same "fetch once via curl, commit, no CDN at runtime"
  convention as Ionicons/Tabler — **loaded once from `layouts/app.blade.
  php`'s own `<head>`, not from `visit-complete-sheet.blade.php` itself**
  (a real bug this round: originally loaded via a body `<script src>`
  inside that component, which is `@include`d on three different pages —
  Turbo recreates and reloads a body `<script src>` on every navigation
  to any page containing it, and a freshly-(re)inserted external script
  loads asynchronously, so the component's own setup script could run
  its `typeof qrcode === 'undefined'` guard before that reload had
  actually finished, silently leaving `window.openVisitCompleteSheet`
  undefined for the rest of that page visit — reported live as the sheet
  "not working"/"off screen" specifically on Offers/Applications/chat-
  thread, the only three pages that include it. Moved to `<head>`,
  matching every other vendor script in this app, so Turbo's head-
  deduplication loads it exactly once per session and the race can't
  happen). **Camera scan frame fixed 2026-08-20** — live-reported as two
  symptoms: the frame's size varied by device, and it rendered
  completely black despite scanning still working. Root cause of the
  first: the wrapping `<div>` had no height of its own (`width:100%`
  only) and relied on the `<video>` element's own natural size, which
  follows the active camera's native stream resolution/aspect ratio —
  genuinely device-dependent, not a bug in the usual sense. Fixed with a
  real `aspect-ratio:1/1` on the wrapper (not a padding-bottom-percent
  trick — this app's other modern-CSS usage, e.g. `backdrop-filter`,
  already assumes a browser baseline that supports `aspect-ratio` fine)
  plus `object-fit:cover` on the video to crop rather than stretch a
  non-square stream. Root cause of the second (the black paint): a real
  WebKit/iOS bug where a `<video>` nested inside a `border-radius` +
  `overflow:hidden` ancestor can composite as solid black while still
  decoding real frames underneath — explains "black but works," since
  jsQR reads frames off a `<canvas>` fed directly from the video element,
  entirely independent of what actually got painted on screen. Fixed by
  forcing the video onto its own GPU compositing layer via
  `-webkit-transform:translateZ(0)` directly on the `<video>` element
  itself — this is the one place in this app that hack is actually
  correct to reach for; contrast the *sheet* elements
  (`.menu`/`.menu-box-left/right`) under the Turbo Drive gotchas below,
  where the exact same `translateZ(0)` trick is explicitly wrong because
  it silently replaces a transform vendor CSS already uses for
  positioning — a plain `<video>` has no such competing transform, so
  there's no conflict here.
  `VisitController::complete()` (brand
  only) accepts either `token` or `pin` in the body, `hash_equals()`
  against the visit's current values, rejects if `code_expires_at` has
  passed.
  **Mutual rating**: `visits.brand_rated_influencer`/
  `influencer_rated_brand` (+ their own `_at` timestamps) — simple yes/no
  ("Do you recommend working with this influencer/brand?"), only
  reachable once `status === 'completed'`, one submission per side ever.
  **Blind until both have rated** — explicit anti-retaliation decision:
  neither side's rating is shown to the other, or counted toward either
  collaboration score, until BOTH `_at` timestamps are set
  (`Visit::isMutuallyRated()`, the single shared gate used by both
  `VisitController::show()`'s reveal logic and
  `InfluencerProfile`/`BrandProfile::collaborationScorePercent()`'s
  scoring query — a rating that never gets reciprocated never counts for
  either party). `BrandProfile::collaborationScorePercent()` is new,
  mirrors the influencer's existing method exactly, roles reversed.
  **Chat integration** — four new `event_type` values (`visit_proposed`,
  `visit_scheduled`, `visit_cancelled`, `visit_completed`) through the
  existing `Conversation::logEvent()` (now takes an optional trailing
  `$visitId`, stored on a new `messages.visit_id` nullable FK — a
  conversation can span more than one collaboration over time, so an
  event card needs to know exactly which Visit it's about). **These are
  the first tappable/interactive messages in this app's chat** — every
  other event type stays a static divider; these render with a click
  handler (`Message::isClickableEventCard()`) that opens the same sheet
  the Applications-page cards open, via a shared
  `window.openVisitSheetForId()` router (defined once, in
  `visit-schedule-sheet.blade.php`, fetches `GET /visits/{id}` and
  dispatches to whichever of the three sheets below applies). Deliberately
  scoped narrowly (tap opens a sheet, nothing renders inline in the
  message stream itself) rather than building real interactive bubbles.
  **Contextual action pill, added later (2026-08-20)** — a bare chevron
  wasn't obvious enough as an affordance, per explicit request. Every
  clickable card now shows a small labeled pill (e.g. "Respond to
  Proposal", "Complete Offer", "Rate This Visit", "Review Content",
  "Propose New Date") instead, computed by `Message::eventAction
  (Conversation, viewerUserId): ?array` (`['label' => string, 'primary'
  => bool]`) — a direct mirror of `window.openVisitSheetForId()`'s own
  branching (status → sheet dispatch, plus the same `requiresContentApproval()`/
  content-status gate `visit-complete-sheet.blade.php`'s post-completion
  handoff and the router both already use), kept in sync by comment on
  both sides since the same decision now lives in two places. Reflects
  the visit's CURRENT live state, not anything specific to that
  historical card — every clickable card sharing a `visit_id` already
  opens the exact same fresh sheet regardless of which one is tapped, so
  an old "proposed" card on an since-scheduled visit correctly now shows
  "Complete Offer"/"View Visit", not a stale "Respond to Proposal".
  `primary: true` (something this viewer can actually do right now) gets
  the accent pill (`color-white bg-highlight`); `primary: false`
  (informational/waiting/nothing left to do) gets a neutral one
  (`bg-theme color-theme`) — same visual language as the pre-existing
  "Complete Offer" (accent) vs. "Scheduled" (neutral) badges on
  `influencer/offers.blade.php`'s own Upcoming Visits card, deliberately
  reused rather than inventing a second convention. Rendered in exactly
  two places, both fed by the SAME model method (never re-derived in
  JS): `chat/messages-list.blade.php`'s Blade loop (initial page render
  + "Show older messages") and `chat/show.blade.php`'s `appendEventCard()`
  (poll-delivered cards on an already-open thread) — `ChatController`
  now eager-loads `visit.application.offer` on every message query
  feeding either path and returns `event_action` in `formatMessage()`'s
  JSON, so the JS side only ever prints an already-computed label,
  mirroring how `event_title`/`event_icon` already work. Tinker-verified
  against all 12 status/role combinations (cancelled, no_show, proposed
  ×2 roles, scheduled ×2 (future/reached), completed × review vs.
  advertisement × every content_status × both roles) plus a real
  full-page chat-thread render confirming the pill actually appears with
  the right class. Not yet given a live browser pass.
  **In-chat sheets redesigned as action modals (2026-08-20)** — explicit
  request: chat's own action sheets (`visit-schedule/complete/content/
  rate-sheet.blade.php`, all reachable from a clickable event card) should
  be modals, matching this app's existing `#menu-chat-location`/
  `#menu-chat-image` pattern in the same file rather than the bottom-
  drawer pattern used elsewhere. All four converted from `menu menu-box-
  bottom menu-box-detached wizard-menu-step rounded-m` to `menu menu-box-
  modal rounded-m visit-action-modal`, and their markup restructured from
  the drawer convention (an absolute-positioned close icon + inline
  eyebrow/heading inside `.content`) to the modal convention (a real
  `.menu-title` block: eyebrow `<p>` + `<h1>` + `.close-menu`, same as
  `#menu-chat-location`) — every element id these sheets' own JS depends
  on (`visit-schedule-context`, `visit-complete-title`, etc., plus every
  internal state-block id) is unchanged, only the wrapping chrome moved,
  so no JS logic needed touching. Deliberately `data-menu-width="350"`
  (matching the two existing chat modals) but NO `data-menu-height` —
  unlike those two, which have fixed/near-static content, each of these
  four swaps between several very-differently-sized JS-toggled blocks
  depending on live visit state, so a single fixed height would either
  clip a taller state or leave dead space in a shorter one; vendor's own
  JS only applies `data-menu-height`/`-width` when the attribute is
  actually present (confirmed by reading `custom.js` directly, not
  assumed), so omitting it is a real supported "auto height" mode. New
  `.visit-action-modal` CSS class (`app-theme.css`, right after
  `.wizard-menu-step`'s own rules) adds a defensive `max-height:
  calc(100vh - 80px)` + `overflow-y:auto` in case any future state's
  content ever grows taller than the viewport — these four sheets do NOT
  get `.wizard-menu-step` (that class's `min-height:220px` half was
  always specific to the OLD `.menu-box-detached` peeking bug, which a
  `.menu-box-modal`'s entirely different opacity/scale show-hide
  mechanism was never subject to in the first place). Since these same
  four components are also `@include`d on `/offers` and `/applications`
  (not just chat), they now render as modals everywhere they appear, not
  only in a chat thread — there's no page-conditional styling for a
  single shared Blade partial, so "in-chat" scoped this by which
  components were in question, not by which page renders them. Tinker-
  verified: `menu-box-detached` confirmed absent and the new modal
  classes confirmed present across a real render of every page that
  includes any of these fifteen files (`/campaigns`, `/applications`,
  `/account` ×2 account types, `/discover`, `/offers`, a chat thread),
  Blade-compile-lint clean on all of them, `getElementById` cross-check
  clean on the four restructured sheets. Not yet given a live browser
  pass — modal centering/sizing across real content states and real
  viewport sizes specifically still needs one.
  **Three new shared sheets** (same "single sheet, populated via fetch,
  opened from multiple places" convention as every other detail sheet):
  `visit-schedule-sheet.blade.php` (propose/counter-propose/accept/cancel,
  role-conditional), `visit-complete-sheet.blade.php` (QR+PIN display for
  the influencer / camera scan+PIN-entry for the brand),
  `visit-rate-sheet.blade.php` (the rating prompt + blind/revealed
  result). `application-detail-sheet.blade.php`/`offer-detail-sheet.
  blade.php` each gained a visit-status-aware block replacing their old
  always-shown Accept/Decline (now hidden once `status !== 'pending'`) —
  the brand's own former Recommend block is gone, superseded by the new
  Rate sheet.
  **Influencer's `/offers` page** gained an "Upcoming Visits" block, first
  thing below the Status/Sort controls, independent of whatever filter is
  selected — every `status === 'scheduled'` visit, soonest first, with a
  "Complete Offer" affordance once its date is reached. No equivalent
  block was added to the brand's `/applications` page (not requested) —
  the brand reaches Complete through the existing accepted-application
  row/sheet instead.
  **Demo data**: `php artisan demo:seed-visits` (one-off, not a
  re-runnable seeder, same convention as the admin-bootstrap command) —
  assigns every accepted `Application` with no `Visit` yet a randomized
  realistic state (none/proposed/scheduled/completed, varied one-sided/
  mutual/no-rating combinations on completed ones), run once by hand for
  UI variety on demo data.
  **Admin**: `Admin\ApplicationController::updateVisit()` — a straight
  override, never routed through the real QR/PIN matching — admin can set
  `status` to any value directly, force any date, and set/clear either
  side's rating regardless of the mutual-reveal gate.
  Code-verified via a full Tinker-driven lifecycle pass in a rolled-back
  transaction (propose/counter-propose/accept, wrong-code rejection,
  correct-code completion, one-sided-then-mutual rating revealing/scoring
  correctly, cancel rejecting the application, admin override, the
  specific-date auto-schedule path vs. a real range still requiring
  propose/accept) — not yet given a live browser pass, and the camera/QR
  scanning specifically can only ever be verified on a real device, never
  from code review alone.
- **Public profile pages** — bare `/{username}` (see "Username system"
  above), viewable by anyone including guests. Both hero cards use the
  account's own uploaded profile picture as the background once one
  exists (falls back to the themed gradient otherwise — see
  `BrandProfile`/`InfluencerProfile::profileImageUrl()`). Influencer
  profile: bio, cities, social accounts + follower counts (entered once
  in Account Settings/onboarding, reflected here automatically — no
  separate "feature on profile" step, see `InfluencerProfileController::
  show()`), stats (completed campaigns across every brand / collaboration
  score from mutual visit ratings / avg reply time), paginated grid of
  completed campaigns. Brand profile: business name, location, stats
  (active campaigns / completed collaborations / avg reply time — brand's
  own reply-time stat mirrors the influencer one via a shared
  `Concerns\HasReplyTimeStat` trait), grid of active campaigns — tappable
  by an authenticated (non-self) influencer to open the same
  `campaign-detail-sheet` apply flow as Discover. Self-view (via the
  sidebar's "My Profile" link) is read-only for both types — no Offer
  button on an influencer's own profile (the Message button was removed
  entirely app-wide, see "Chat" above — not just hidden on self-view), no
  apply-tap on a brand's own campaign cards.
- **URL scheme** — restructured 2026-08-19, dropping the `/brand` prefix
  app-wide; the single-chat row changed again 2026-08-20 (username →
  conversation id, see "Chat" above):

  | Page | URL |
  |---|---|
  | Dashboard (both types) | `/dashboard` |
  | Influencer offers | `/offers` |
  | Brand applications | `/applications` |
  | Discover | `/discover` |
  | Brand campaigns | `/campaigns` |
  | Campaign offers | `/campaigns/{id}/offers` |
  | Chats list | `/chats` |
  | Single chat | `/chats/{conversation}` |
  | Public profile | `/{username}` |

  Route *names* mostly kept their old `brand.*` prefixes even where paths
  changed (e.g. `brand.campaigns.index` → path `/campaigns`) — deliberate,
  since most `route()` helper call sites then needed zero edits. None of
  this has had a live browser pass yet.

## Standing gotchas (read before touching the relevant area)

- **Ionicons sizing** — see the dedicated numbered list under "Hard UI/UX
  conventions" above.
- **Every action sheet needs its OWN trailing bottom margin — vendor
  zeroes it by default.** `.menu .content { margin-bottom: 0px !important; }`
  (bootstrap.css) strips the generic `.content` class's own 20px bottom
  margin specifically when it's inside a sheet, on the assumption that
  each sheet supplies its own spacing below its last real element. Most
  of this app's sheets already do (`mb-3`/`mb-4` on the final button or
  button-row), but a 2026-08-20 audit found ~15 sheets across 7 files
  where the last visible element had NO bottom margin at all (or an
  explicit `mb-0`) — login/forgot/signup/signup-influencer/signup-brand/
  OTP (`action-sheets.blade.php`/`otp-verification.blade.php`), the
  generic success/error/confirm mini-dialogs, both influencer- and
  brand-side application/offer detail sheets (multiple state blocks
  each, since only one shows at a time and EACH needed its own margin),
  the Manage Campaign / chat-upload / chat-message-actions list-menu
  sheets, and Account Settings' Delete Account confirmation — all fixed
  to `mb-3` (or the button-row's existing `mb-4` convention, left
  alone). **Any NEW sheet needs this checked at authoring time, not
  discovered later** — if the sheet has `data-menu-height` (a fixed
  pixel height, not `wizard-menu-step`'s auto/content-driven height),
  adding bottom margin without also bumping that height clips the added
  space (or the content itself) rather than revealing it, since the box
  no longer has room to grow — every fix above that touched a
  fixed-height sheet bumped `data-menu-height` by roughly the same
  amount as the margin added (usually +15px for a new `mb-3`, since
  Bootstrap's `mb-3` is 1rem/16px).
- **A `.menu.menu-box-bottom.menu-box-detached` sheet needs to be at least
  ~200px tall to actually hide itself when inactive.** The "off-screen
  until opened" trick is a pure CSS transform: vendor's base
  `.menu-box-bottom` sets `transform: translate3d(0, 110%, 0)` — 110% of
  the ELEMENT'S OWN height, pushing an already bottom-anchored box down by
  that much. `.menu-box-detached` (every sheet in this app carries both
  classes) overrides that base rule's `bottom: 0` to `bottom: 20px` — a
  20px inset — without adjusting the 110% to compensate. Work the geometry
  through and the inactive sheet's top edge only actually clears the
  viewport once `0.10 * height >= 20px`, i.e. height >= 200px; anything
  shorter visibly peeks into view — even fully "inactive" — by up to
  `20px - 0.10 * height`. Every sheet in this app happened to be
  content-rich enough to clear that by accident until the visit-scheduling
  round's `visit-rate-sheet.blade.php`/`visit-schedule-sheet.blade.php`/
  `visit-complete-sheet.blade.php` — genuinely short in their DEFAULT,
  server-rendered, not-yet-populated state (just a close icon + one
  context line + one title line, every real content block starting
  `display:none` until a fetch resolves) — exposed it: reported live as a
  previous sheet's top edge visibly overlapping/blocking whichever sheet
  was actually meant to be open, on every page load, not just after some
  interaction (the short/inactive state IS the sheet's initial server-
  rendered state, sitting there from first paint until actually opened).
  Fixed with `min-height: 220px` (200px minimum + a small margin) on the
  shared `.wizard-menu-step` class every sheet in this app already
  carries (`app-theme.css`, right next to that class's existing
  `max-height` rule) — any NEW short sheet added later is automatically
  protected by the same rule; don't remove it, and don't assume a sheet
  is "hidden" just because it isn't `.menu-active` without checking its
  actual rendered height against this math first.
- **Turbo Drive**:
  - `.menu-hider` (vendor's sheet backdrop) is created as a SIBLING of
    `<body>` by `custom.js` (`insertAdjacentElement('beforebegin', ...)`),
    not a descendant — `app-theme.js` relocates it into `#page` on first
    load so it shares a stacking/click context with every `.menu` sheet.
    Don't remove this relocation.
  - Vendor's own close-sheet handler leaves `.page-content`/`.header`/
    `#footer-bar` with a real (non-`none`) `transform: translateX(-0px)`
    after ANY sheet close, which makes `.page-content` the containing
    block for its `position:fixed` descendants — breaking every sheet
    nested inside it on the very next open. Fixed with
    `.page-content, .header, #footer-bar { transform: none !important; }`
    in `app-theme.css` — don't remove.
  - **Page-specific inline `<script>` blocks get re-executed by Turbo on
    every visit to their page** (`PageRenderer.activateNewBodyScriptElements()`).
    Their `document.addEventListener('DOMContentLoaded', ...)` registration
    goes through `app-turbo-once-patch.js`, which force-adds `{once: true}`
    based on a call-stack check (not a global script filename) so it fires
    once and self-removes — but a misfire can still land on the wrong page
    in edge cases. **Always null-guard every `getElementById` result before
    calling `.addEventListener` on it** in a page-specific script, and bail
    out early if the component's own root elements aren't present — this
    exact crash ("X is null") has happened more than once.
  - **Any `setInterval` started in a page-specific script must clear
    itself on `turbo:before-render`** (`document.addEventListener
    ('turbo:before-render', () => clearInterval(id), { once: true })`) — a
    plain interval has nothing to do with the page that started it and
    will keep firing (accumulating one more leaked copy per future visit
    to that page) for the rest of the session otherwise.
  - Never set `transform: translateZ(0)` on an element vendor CSS already
    positions/animates via `transform` (`.menu`, `.menu-box-left/right`,
    anything `data-menu`-driven) — it silently REPLACES vendor's transform
    rather than combining with it. Use `opacity: .999 !important` instead
    for the "force a GPU compositing layer" trick on such elements (needs
    `!important` since vendor sets `opacity: 1 !important` on `.menu`).
  - **Never explicitly close one `.menu` sheet and immediately open a
    different one in the same tick** (e.g. `document.querySelector(
    '#menu-x .close-menu').click()` followed straight by a different
    sheet's own open call). Every working multi-sheet transition in this
    app either navigates away entirely via `Turbo.visit(...)` (tearing
    the whole page down, always safe) or just calls the NEXT sheet's own
    open function directly with no explicit close first — every sheet's
    open function already deactivates whatever else is currently
    `.menu-active` as part of activating itself, so an explicit close
    first is redundant, and racing it against vendor's own close-
    transition handling produced a real, reported bug (the newly-opened
    sheet rendering mispositioned/"off screen"). Fixed across the visit-
    scheduling sheets by removing the explicit close call in every
    close-then-open-a-different-sheet call site.
  - **A `.menu` sheet left `.menu-active` at the exact moment Turbo
    snapshots the page (`turbo:before-cache`, fired right before
    navigating away) gets that open state baked into the cached
    snapshot** — Turbo flashes a cached snapshot instantly on revisiting
    a page, before the fresh fetch finishes, so a sheet left open on a
    previous visit can reappear (and render wrong, since it's a stale
    snapshot's leftover state, not a fresh one) on a LATER visit to that
    same page. `app-turbo.js` now has a global `turbo:before-cache`
    listener that strips `.menu-active` from every `.menu` and
    `.menu-hider` before every navigation, specifically so a cached page
    can never represent anything other than "nothing open" — don't
    remove it.
  - **A vendor `<script src>` belongs in `layouts/app.blade.php`'s
    `<head>`, never inside a component `@include`d into a page body** —
    every page-body script (inline or external) gets recreated and
    re-executed by Turbo's own script-reactivation on every visit to any
    page containing it (see the setInterval/DOMContentLoaded points
    above), and a freshly-(re)inserted EXTERNAL `<script src>` loads
    asynchronously, unlike a parser-blocking one on a genuine first page
    load — code elsewhere in the same reactivation batch that assumes
    the library already finished loading (e.g. a `typeof X === 'undefined'`
    guard) can run before it actually has, especially on repeat visits.
    Real bug this cost: `qrcode.js`/`jsQR.js` originally lived inside
    `visit-complete-sheet.blade.php` (`@include`d on three different
    pages) and intermittently failed to be ready in time, silently
    leaving that sheet's own `window.openVisitCompleteSheet` never
    defined. Moved to `<head>`, deferred, alongside every other vendor
    script (Ionicons/Leaflet/Splide/Tabler-equivalent) — Turbo's
    head-deduplication then loads it exactly once per session, before
    any page body ever runs, and the race can't happen. Leaflet/Splide
    are the one legitimate exception to "always head-load" — they're
    genuinely single-page libraries (Discover, Campaigns respectively),
    so page-local loading avoids the weight everywhere else; a library
    needed on more than one page type doesn't get that exemption.
  - **Every page-specific inline `<script>`'s top-level
    `document.addEventListener('DOMContentLoaded', ...)` callback MUST
    null-guard every element it looks up and bail out before using any
    of them** — not just the ones inside nested click handlers. Two real
    pages (`brand/applications/index.blade.php`,
    `brand/campaigns/index.blade.php`) had gone this whole project
    without the guard every OTHER page-specific script already has (see
    `chat/show.blade.php`'s own for the pattern), and the missing guard
    only surfaced as a live, reported bug once enough page-specific
    scripts existed for `app-turbo-once-patch.js`'s `{once:true}`
    self-removal (call-stack-based, can misfire — see its own file
    comment) to actually misfire and re-invoke one of them on an
    unrelated page: `Uncaught TypeError: can't access property
    "addEventListener", typeControl is null`, thrown from
    `/applications`'s OWN script while the CURRENT page was something
    else entirely. Both are fixed (`influencer/offers.blade.php` already
    had the guard). If a NEW page-specific script goes in without one and
    something on a completely different page starts throwing a null
    reference, check for this exact pattern first.
- **Blade**: never mix the paren form `@php(...)` with the block form
  `@php ... @endphp` in the same file — Blade's compiler silently breaks
  for the rest of the file from that point on (no error at compile time,
  the resulting PHP is just malformed). Pick one form per file. Also:
  never write a literal `@word`-shaped string inside ANY comment (JS or
  Blade) in a `.blade.php` file — Blade compiles `@directive`-shaped text
  anywhere in the raw template, comments included.
- **`EnsureProfileCompleted` redirects an incomplete profile SILENTLY —
  no flash toast.** It used to flash `app_error` ("Please complete your
  profile before continuing.") on every redirect to Complete Profile.
  Root-caused through several rounds live: the global unread-message poll
  (`app-theme.js`, every 3s, running on every page including onboarding)
  hit `/chats/unread-status`, which wasn't allowlisted, so every tick
  during onboarding re-flashed the message — now allowlisted (along with
  the footer bar being hidden entirely during onboarding, both still in
  place, both still worth keeping to avoid pointless background 302s).
  But the toast kept resurfacing anyway even after those fixes (still
  reported live), most likely a session-flash race under concurrent
  requests (this app's `SESSION_DRIVER=database` has no row-locking, so
  two near-simultaneous requests for the same session can each
  independently "age" flash data and stomp on each other's clearing).
  Rather than keep chasing every possible concurrent trigger, the toast
  itself was removed by explicit request — the redirect alone (staying
  confined to onboarding) is enough; it doesn't need an accompanying
  error message every time it fires. Don't reintroduce `->with('app_error', ...)`
  on either redirect in `app/Http/Middleware/EnsureProfileCompleted.php`.
- **Email verification is a hard, non-dismissable gate**, not just a
  reminder sheet. Two layers, both keyed on `account_status < 1` alone —
  there used to also be a `verification_pending` session flag co-
  requirement (set only by `CreateNewUser::create()` at registration);
  it was removed because it was never set on a plain *login*, which let
  an unverified user who registered, left, and came back later to log in
  slip past the check entirely (account_status alone is always fetched
  fresh from the DB per request, so there's no stale-session risk in
  relying on it exclusively — never reintroduce a session-flag co-
  requirement here):
  1. **`EnsureEmailVerified` middleware** (`email.verified` alias,
     `routes/web.php`) wraps every route that needs a verified email
     (onboarding, `profile.completed`, and everything nested under it) —
     an unverified user hitting any of them is redirected to `/`. This is
     what actually makes other pages unreachable; `verification.verify`/
     `verification.resend` (and `/menu/main`, so logout stays reachable)
     are deliberately left outside it, same allowlist precedent as
     `EnsureProfileCompleted`.
  2. **The sheet itself** (`components/otp-verification.blade.php`) ships
     with no `.close-menu` icon, and `app-theme.js`'s one-time global
     click delegation has a capture-phase listener that blocks
     `.close-menu`/`.menu-hider` clicks while `#menu-otp` is active
     (vendor's `custom.js` wires those unconditionally and can't be
     edited directly) — needed since middleware alone can't stop a
     client-side dismiss. Auto-open script lives once, unconditionally,
     in `layouts/app.blade.php` (`home/guest.blade.php` no longer has its
     own copy) — every page using the layout gets it, though in practice
     the middleware means an unverified user only ever lands on `/`.
- **Laravel validation**: `exclude_if`/`exclude_unless`/`exclude`/
  `exclude_with`/`exclude_without` must be the FIRST rule listed for that
  field, not just present in the array — rules before it still run even
  though the field ends up excluded.
- **Testing convention in this codebase** (Tinker, direct controller
  calls): `$request->setUserResolver(fn() => $user)` only satisfies
  `$request->user()` when a controller method is called directly — the
  `auth` middleware/`auth()->user()` facade resolve independently. For a
  FULL page render (which touches `layouts/app.blade.php` and its
  components, all of which read `auth()->user()`), you need BOTH
  `auth()->login($user)` AND the resolver, and `auth()->login($user)` must
  be called **before** `app()->instance('request', $request)` — binding a
  request into the container re-triggers Laravel's own `rebinding`
  callback for the guard-backed resolver, silently overwriting a resolver
  set on the OLD request instance if login happens after.
  `User::create(['account_status' => 1, ...])` also silently does nothing
  — that field is deliberately excluded from mass-assignment (real code
  path is `EmailVerificationService::verify()`); set it via
  `$user->account_status = 1; $user->save();` in test fixtures instead.
  Backdating any model's `created_at`/`read_at` similarly needs direct
  attribute assignment + `save()`, not `create()` — timestamps aren't
  fillable.
- **Verification toolchain available in this environment**: `php -l`,
  Blade `app('blade.compiler')->compileString()` then `php -l` on the
  *compiled* output (a raw-source lint misses the `@word`-in-comment bug
  above — only the compiled PHP reveals it), `node --check` via
  `/opt/plesk/node/24/bin/node` on `<script>` blocks extracted from a real
  Tinker-rendered page (not the raw template — unresolved `{{ }}` isn't
  valid JS), and a `getElementById(...)` cross-check (every id referenced
  in a page's scripts should resolve to a real id in that page's own
  rendered HTML). None of this substitutes for a live browser pass on
  anything involving real layout, animation, or touch interaction — several
  bugs in this project's history evaded every one of these checks and only
  surfaced live.

## Working style the user expects

- Confirm/verify actual file and DB state before trusting what a prior
  chat or this file *claims* was done — re-verify with `Read`/Tinker/
  `php -l` before building on top of something, don't take a past summary
  on faith.
- File edits: direct file access is fine, no need for manual copy-paste
  instructions.
- Test data lives on real accounts in the `influencer` Postgres DB — prefer
  disposable throwaway users (`DB::beginTransaction()`/`rollBack()` in
  Tinker) over mutating real test accounts (`hi@marex.co`, `hello@marex.co`)
  unless asked. The user does the actual browser-based live testing
  themselves — hand work back for a real pass rather than treating a
  Tinker-level check as equivalent.
- **The user works one feature area per chat** (influencer onboarding,
  brand onboarding, campaign creation, discovery, etc. each got their own
  chat) — this file is exactly how continuity works across those chats.
  Keep "Current build status" accurate before ending a chat that advanced
  a feature area.

## Admin environment (`/admin`)

**Standing rule: every future brand/influencer-facing feature needs an
admin-side management counterpart, as part of that same round of work —
not deferred to "a future admin round."** If a round adds a new model,
field, or user-facing flow, it isn't done until an admin can also view/
edit/moderate it from `/admin` (list + edit at minimum; delete and any
activate/deactivate-equivalent where that concept applies). Explicit user
instruction (2026-08-19) — the driver was `/admin` having fallen badly
behind the rest of the app (campaigns/offers/applications/rich user
fields all shipped on the brand/influencer side with no admin equivalent
for a long stretch); catching it up in one large retrofit round was
expensive, and the cost compounds the longer a gap like that is allowed
to reopen.

A third `account_type` — `admin` — logs in through the exact same Fortify
email/password flow as everyone else, but lands in a completely separate
`/admin` environment sharing nothing with the AppKit-based brand/influencer
app except that login form itself: its own layout, its own UI kit
(**Tabler**, self-hosted under `public/vendor/tabler/` — fetched once via
`curl` from Tabler's own CDN build and committed, same "no CDN at runtime"
convention this PWA already uses for Ionicons), no Turbo Drive, no AppKit
CSS/JS. Admin accounts have no profile row (no BrandProfile/
InfluencerProfile, no onboarding) — `users.name`/`email`/`username` are
all there is.

- **`EnsureAdminConfinement`** (registered globally in `bootstrap/app.php`,
  not scoped to a route group like `email.verified`/`profile.completed`
  are — it needs to run on every request in both directions) keeps the two
  apps apart: an authenticated admin hitting anything outside `/admin/*`
  gets redirected to `/admin`; a non-admin hitting `/admin/*` gets a plain
  404 (not 403 — the area's existence isn't revealed to anyone who
  shouldn't know about it). `LoginResponse` routes a freshly-logged-in
  admin to `route('admin.dashboard')` directly, so this middleware is
  mostly relevant for someone navigating away from `/admin` afterward, or
  a stale bookmark.
- **Suspension**: `users.suspended_at` (nullable timestamp, independent of
  `account_status` — a suspended account can be fully verified and still
  blocked purely by an admin's decision) is checked in
  `FortifyServiceProvider::boot()`'s `Fortify::authenticateUsing(...)`
  override — Fortify's default `Auth::attempt()` path has no way to know
  about it, so this replaces that check entirely (credentials verified by
  hand, then `suspended_at` checked, `ValidationException` thrown if set).
  The thrown message surfaces through the SAME generic login-error toast
  every other login failure already uses (`layouts/app.blade.php`'s
  `$errors->any()` block) — no separate client-side handling needed.
  `suspended_at` is deliberately kept out of `User`'s `#[Fillable]` list
  (same "too sensitive for mass assignment" precedent as `account_status`)
  — it can only change through `Admin\UserController::suspend()`.
- **`Admin\UserController`** (`routes/admin.php`) — list every account
  (search + type filter), edit anything about one (name/email/username/
  password always; `BrandProfile`'s business_name/contact_name/
  contact_phone or `InfluencerProfile`'s known_as/bio/phone depending on
  `account_type` — that type itself is NOT editable here, a user's type
  is tied to which profile row exists for them and changing it wouldn't
  create/migrate that row), suspend/unsuspend, delete (reuses the same
  `$user->delete()` cascade `AccountSettingsController::destroy()`
  already relies on), and create new admin accounts (the only type this
  endpoint can create — brand/influencer accounts only ever come from
  public registration). Self-protection: an admin can't suspend or delete
  their own account, and the last remaining admin can't be deleted, both
  to avoid locking every admin out of `/admin` entirely. Also covers, on
  the same edit page: profile picture (own `ImageCropService::
  saveCentered()` — a CENTER crop, not the brand/influencer app's
  interactive one, since Tabler/admin has no AppKit JS to host a cropper
  in), brand locations (manual formatted-address/lat/lng entry — no live
  LocationIQ search wired up here, a deliberate scope cut), influencer
  locations (typeahead against `UserController::locationSearch()`, an
  admin-scoped copy of `LocationController::search()` — the real shared
  `/locations/search` route can't be reused directly since
  `EnsureAdminConfinement` redirects any admin request outside
  `/admin/*` away before it would ever reach that controller), influencer
  socials (mirrors `AccountSettingsController::updateSocials()`), and
  influencer niches/audience (mirrors `InfluencerOnboardingController::
  updateContent()`).
- **`Admin\CampaignController`/`Admin\OfferController`** — full oversight
  of every brand's campaigns/offers, no ownership check (unlike the
  brand-side `CampaignController`/`OfferController` these mirror the
  field set/validation of, including the same admin-configurable
  `min_followers` floor — see "Minimum-followers floor" above). Campaign
  edit covers the same fields as the brand wizard plus a direct
  Active/Inactive toggle and delete (cascades to offers/applications at
  the DB level, same as the brand side); the campaign edit page also
  lists and links to that campaign's offers. `Admin\CampaignController::
  index()`'s derived `'ended'` status filter (an `offers_count`/
  `future_offers_count` comparison, not a stored column) is expressed as
  real `whereHas`/`whereDoesntHave` conditions before a real DB-level
  `paginate()` (fixed 2026-08-20 alongside the identical
  `Admin\ApplicationController::index()` fix above — previously pulled
  every campaign into memory via `->get()` on every page load).
  Offer edit mirrors `OfferController::offerRules()` for a single-offer
  edit — no independent status on Offer itself (only Campaign has one),
  so no toggle action there. Cover-image replacement on both goes through
  `ImageCropService` (center crop, plain file input) rather than the
  brand app's interactive crop sheet — same reasoning as the avatar
  upload above.
- **`Admin\ApplicationController`** — oversight across every brand's
  applications (status/search filters, real DB-level `paginate()` with
  the derived-status filter expressed as `where`/`whereHas` conditions
  before pagination — fixed 2026-08-20, previously pulled every row in
  the table into memory via `->get()` on every page load, same fix
  applied to `Admin\CampaignController::index()` below), plus a real
  delete (spam/cleanup — this table has no soft-deletes). **Status
  override (`updateStatus()`) now routes through the same real pipeline
  as `BrandApplicationController`/`ApplicationController::updateStatus()`**
  (fixed 2026-08-20, was a bare `$application->update(['status' =>
  ...])`) — accepting creates/finds the Conversation, logs
  `offer_accepted`, calls `Visit::autoScheduleIfDateKnown()`, and sends
  the notification; rejecting logs `offer_declined`/`offer_cancelled` and
  notifies, same `initiated_by === 'brand'` distinguishing logic as the
  real flow. Blocked entirely (422) once the application has a Visit —
  same invariant the brand flow enforces, forcing the Visit Override
  below (or a real `VisitController::cancel()`) instead of a blunt status
  flip silently orphaning a scheduled/completed Visit.
- **`Admin\SettingsController` + `App\Services\EnvFileService`** — edits
  the live `.env` file directly from `/admin/settings`. Deliberately
  high-blast-radius (a bad `DB_*`/`APP_KEY`/mail value can take the whole
  site down immediately, and the file holds raw secrets) — the only
  safety net is that `EnvFileService::write()` unconditionally snapshots
  the current file to `storage/app/env-backups/` before every save
  (restoring one, over SSH or via the page's own "Restore" button, is the
  actual recovery path if a change breaks booting the app enough to reach
  this page again). **Every key, including secrets, renders as a plain,
  fully-editable, unmasked text field — by explicit user decision
  (2026-08-20), not an oversight.** An earlier version of this file
  claimed a mask/reveal-toggle existed here; the system-sweep audit
  found it never did, and the user's call on being asked was to keep
  `.env` values directly editable rather than add masking — don't
  reintroduce a masking claim or masking UI here without being asked
  again. Backup filenames are
  `env-{timestamp}-{uniqid}.bak` — deliberately NOT dot-prefixed
  (`Filesystem::files()` excludes dotfiles by default, which silently
  made backups invisible to the listing before this was caught) and
  deliberately include a `uniqid()` suffix, not just a to-the-second
  timestamp (two backups within the same second — e.g. `write()`
  immediately followed by `restore()`'s own safety-net backup — would
  otherwise share a filename and the second write would silently clobber
  the first, destroying the exact backup a fast "undo" was relying on;
  both were real bugs caught during Tinker verification, not
  hypothetical). `config:clear` runs after every write/restore, wrapped
  in a try/catch — best-effort only, must never block an otherwise-
  successful `.env` write.
- Plain server-rendered form posts + redirect-with-session-flash
  throughout (`admin_success` key) — not the AJAX+JSON convention the
  brand/influencer app uses. There's no Turbo Drive here to avoid a
  full-page fade for, so there's no reason for the added complexity.
- `User::RESERVED_USERNAMES` gained `'admin'`; a public
  `User::reservedUsernames()` accessor exists so `Admin\UserController`'s
  own username-edit validation (`Rule::notIn(...)`) can reuse the same
  list instead of duplicating it.
- First admin (bootstrapped once via a Tinker command, not a re-runnable
  seeder — same "one-off data setup" convention already used elsewhere in
  this project): `admin@example.com` / username `admin` / password
  `admin` — change the password after first login, nothing enforces
  rotating it.
- Laravel's global pagination view defaults to Tailwind markup, which this
  Bootstrap-based Tabler build has no CSS for — every paginated admin
  index view explicitly requests `pagination::bootstrap-5` per-call
  rather than changing the app-wide default (nothing else in this
  codebase paginates yet).
- `Admin\DashboardController::index()` is a real stats page now (brand/
  influencer/admin counts, campaigns by derived active/inactive/ended,
  applications by status, offer count, recent signups) — no fabricated
  numbers, same "reuse real definitions" convention as the brand/
  influencer dashboards.
- Every new admin controller/service was verified via a Tinker-driven
  pass in a rolled-back DB transaction (per this file's own testing
  convention below) before being considered done — code-verified only,
  no live browser pass yet on any of the new screens.

- **Banner notifications scrapped same day, chat chime kept** — built,
  then reported as not working live, then explicitly scrapped rather
  than debugged further: `components/notifications.blade.php` is now
  just the one `<audio>` element for `chime-chat.mp3`;
  `app-notifications.js` only ever checks `notification.type ===
  'message'` and plays that chime (still silent on the message's own
  open conversation thread, same as before) — no popup UI, no
  "notification" chime for any other type. `users.notifications_enabled`
  (the banner toggle) was dropped via migration entirely, not just
  hidden — nothing referenced it anymore. `notification_sound_enabled`
  (now just "the chat chime toggle") stays, on `/app-settings`. The
  `AppNotification` model/table/`send()` creation path and the
  Notifications history page below are UNCHANGED — every type still
  gets recorded and still shows there with its own color/category, only
  the LIVE popup+non-chat-chime layer was removed.
- **In-app notifications (banners + chimes) + Notifications history page
  + sidebar/settings restructure** (2026-08-20) — **the banner half of
  this entry was scrapped the same day, see the standing note above it**.
  New `app_notifications`
  table/`AppNotification` model — named that, not `Notification`, since
  `notifications` is already Laravel's own `Notifiable` trait's
  relation/table name (User `use`s it for Fortify's mail notifications;
  reusing the name would silently collide with a different schema).
  `AppNotification::send()` is the single creation path every trigger
  point calls — `ChatController::store()`/`attach()` (a real message),
  `InfluencerProfileController::invite()` (proactive offer),
  `ApplicationController::store()` (self-apply), both controllers'
  `updateStatus()` (chat/accept/reject — `BrandApplicationController`'s
  own reject branch distinguishes `offer_declined` vs `offer_cancelled`
  the same way its event-card logging already did, for a brand
  withdrawing its own still-pending proactive offer),
  `ApplicationController::cancel()` (always `offer_cancelled`, sent
  regardless of whether a conversation exists yet — unlike the event
  card, which only logs if one does), and `VisitController::
  logVisitEvent()`/`Visit::autoScheduleIfDateKnown()` (only the
  `visit_scheduled` transition — "date confirmed" — not
  proposed/cancelled/completed). `logVisitEvent()`'s signature changed
  from `int $actorUserId` to `User $actor` to resolve the notification
  recipient via the new `Conversation::otherUser()` helper.
  **Message notifications deliberately don't always create a new row**:
  `send()` checks whether the recipient's own most-recent notification
  is ALSO type `message` for the SAME conversation (by `url`, regardless
  of read state) and, if so, updates that row in place (title/body/
  image, `read_at` cleared, `created_at` bumped so the poll's `since`
  cursor still treats it as new) instead of inserting another — keeps
  both the live banner queue and the history page from piling up one
  entry per message in a burst. Every other type always inserts fresh.
  **Live poll**: `NotificationController::poll()` (`/notifications/poll`)
  replaces the old standalone `ChatController::unreadStatus()`/`/chats/
  unread-status` entirely — folds the footer Chats-icon's unread check
  AND new notifications into the SAME response, riding the SAME
  `setInterval` in `app-theme.js` (explicit steer: reuse the existing
  poll rather than add a second one) rather than a separate interval.
  `EnsureProfileCompleted`'s onboarding-allowlist references updated
  from `chats.unread-status` to `notifications.poll` accordingly. Cursor
  (`since`) is seeded from the server's own clock rendered onto `<body>`
  (`data-notifications-since`), not the browser's, same clock-skew
  avoidance as chat's own poll. Every notification row is created
  unconditionally server-side; ALL suppression is client-side
  (`app-notifications.js`, `window.AppNotifications.handlePoll()`),
  since only the client knows what page is actually open: exactly on
  the message's own conversation thread (`/chats/{id}` matching the
  notification's url) → fully silent (that thread's own poll already
  renders it live); on the relevant LIST page (`/chats` for a message,
  `/offers` or `/applications` for everything else) → chime only, no
  banner; anywhere else → chime + banner, each independently gated by
  `notifications_enabled`/`notification_sound_enabled`
  (`document.body.dataset`, kept in sync live when a Preferences toggle
  flips, no reload needed). Banner UI is theme-source's `notification-
  material` pattern (component-notifications-mobile.html's third demo,
  "Bootstrap Style 3") — a single reusable element
  (`components/notifications.blade.php`) shown via
  `bootstrap.Toast.getOrCreateInstance()`, same mechanism `AppToast`
  already uses (the demo's `data-bs-delay`/`data-bs-autohide` ARE that
  real Bootstrap Toast API, not vendor-auto-wired — this app's own JS
  has to drive it, same as AppToast already does), queued one at a time
  client-side rather than a real multi-toast stack. Whole banner is
  tappable (no separate close icon, unlike the demo's other variants) —
  tap dismisses and navigates to the notification's `url` via
  `Turbo.visit()`. Two chime files, picked via `AppNotification::
  chime()`: `chime-chat.mp3` for messages, `chime-notification.mp3` for
  every other type — **both need to be uploaded to `public/gfx/sounds/`
  by hand** (this environment can't source arbitrary licensed audio the
  way it vendors icon/JS libraries); a missing file just fails `play()`
  silently, no crash.
  **Notifications history page** (`/notifications`, sidebar link) —
  `NotificationController::index()`, the 20 most recent regardless of
  read state, **available regardless of this account's own banner/
  sound preference toggles** (those only gate the live poll). Rendered
  as theme-source's "The Awesome / Classic Card"
  (component-card-content.html) — eyebrow + large heading + body, plain
  `card-style` for neutral types or a colored `bg-{red,green,blue}-dark`
  variant per `AppNotification::historyColor()`: red for a decline/
  cancellation, green for an acceptance, blue for a confirmed visit
  date, white/default for everything else (message, chat_opened,
  offer_invite, application_received). Only messages and acceptances
  are tappable-through-to-the-conversation in this list
  (`isHistoryClickable()`) — explicit request named only those two;
  declines/cancellations/visit-scheduled cards are informational-only
  here even though they do carry a `url` (used by the live banner
  instead). The message-dedup behavior above means this list naturally
  never shows more than one row per "new activity in this conversation"
  moment — no extra grouping logic needed at render time.
  **Preferences**: `users.notifications_enabled`/
  `notification_sound_enabled` (both default `true`), independently
  toggleable — iOS Toggle Style 2 (component-toggles.html), the first
  use of that switch variant anywhere in this app (the sidebar's
  pre-existing Dark Mode switch uses the plain `ios-switch`, no icon).
  Vendor's own check/times icon centering inside the switch knob is
  FontAwesome-glyph-specific (`line-height`-driven) and doesn't carry
  over to `<ion-icon>` at all — this app's copy uses its own from-scratch
  absolute-positioned CSS instead (see the `<style>` block wherever this
  toggle appears). `NotificationPreferenceController::update()` accepts
  either field alone (`sometimes` validation) so each switch can
  instant-save independently, same "no separate Save button" convention
  as the Theme picker.
  **Sidebar + Settings restructure**, same round, explicit request:
  the slide-out sidebar (`components/menu-main.blade.php`) is now
  Dashboard (was "Home", relabeled — `/` redirects an authenticated user
  to `/dashboard` anyway, so this now links `route('dashboard')`
  directly) → My Profile → Campaigns (brand-only; an influencer already
  has Discover for this via the footer-bar tab, so no influencer
  equivalent was added here) → Notifications, under "Settings":
  Account Settings (unchanged scope: name/business/contact/socials/
  cities/email/danger-zone) → **App Settings** (new page/route,
  `AppSettingsController`/`/app-settings` — Appearance segmented mode
  picker + quick Dark Mode toggle + Accent Color swatches, all moved
  verbatim off the old `components/menu-colors.blade.php` POPUP SHEET
  (deleted — no longer included from layouts/app.blade.php) onto this
  real page, plus the Notifications Preferences card moved off Account
  Settings onto this page too). The sidebar's own Chats link and
  "Account" section heading above Log Out were removed (Log Out is now
  its own un-headed last block) — the footer-bar's own Chats tab is
  untouched and remains the primary way to reach chat, this only
  affected the redundant sidebar copy. Moving the appearance/accent
  picker markup to a plain page needed no JS changes at all —
  `[data-set-theme-mode]`/`[data-set-accent]`/`[data-toggle-theme]` were
  already handled by app-theme.js's document-level delegated click
  listener (never scoped to the old sheet), and
  `updatePickerActiveStates()` already runs unconditionally on every
  page load, not just when that sheet opened.
  Code-verified via a full Tinker-driven pass: every trigger point
  (message/invite/application/chat-opened/accept/decline/cancel/visit-
  scheduled, including the brand's-own-proactive-offer-cancel branch and
  the repeat-Chat-tap no-duplicate guard), the message-dedup collapsing
  3 rapid messages into 1 row, `historyColor()`/`isHistoryClickable()`
  per type, a mixed-color history-page render, both Preference-toggle
  saves, and a full sidebar render for both account types (confirming
  Campaigns is brand-sidebar-only while still present on the influencer's
  own footer tab) — all in rolled-back DB transactions. Per this file's
  own standing convention, none of that substitutes for a real browser
  pass — specifically still needed: the banner's slide-down animation
  and tap-to-dismiss-and-navigate, the chime files actually playing
  (silent until uploaded to `public/gfx/sounds/`), and the relocated
  Theme/Preferences controls' live feel on `/app-settings`.
- **Cache-busted local static assets** (2026-08-20) — every local
  `public/gfx/scripts/*`/`public/gfx/styles/*` reference in
  `layouts/app.blade.php` now goes through a new `asset_v()` helper
  (`app/helpers.php`, autoloaded via `composer.json`'s `autoload.files`
  — run `composer dump-autoload` after ever touching that file) instead
  of the bare `asset()` — appends `?v={filemtime}` so a browser that
  already cached an old copy of a frequently-edited file like
  `app-theme.js` is forced to fetch the new one on next page load. This
  app has no build step (no Mix/Vite asset versioning), so nothing was
  cache-busting these URLs before. Root-caused from a real incident:
  after the notification feature shipped, a live test browser kept
  running its OLD cached `app-theme.js` for a full session — visible in
  `storage/logs/laravel.log` as a continuous stream of 500s, one every
  3s, from that script still polling the just-removed `/chats/
  unread-status` (falling through to `/chats/{conversation}`'s route-
  model binding, which then failed trying to cast the literal string
  "unread-status" to an integer) — meaning it never once reached the
  new poll/banner code, which read as "notifications don't work at
  all." A hard refresh (or any navigation once this ships) picks up the
  versioned URLs and fixes it going forward; existing open tabs from
  before this fix still need one manual hard refresh to shed their
  stale cached files.
- **`Conversation::canUserSendMessage()` re-locks on ANY terminal event,
  even after real messages were exchanged** (2026-08-20 correction) —
  this used to have a permanent-unlock shortcut
  (`Conversation::hasRealMessage()`, now deleted — it had no other
  caller) that kept a thread open forever once any real message had
  been sent, "regardless of a later cancel," by original design.
  Reported live as chatting staying enabled after a visit was cancelled
  or an application withdrawn — exactly the two moments a conversation
  should actually end. Fixed by deriving purely from
  `latestEventType()` every time, no exceptions, and adding
  `visit_cancelled` to the locking arm alongside `offer_declined`/
  `offer_cancelled` (`VisitController::cancel()` rejects the underlying
  Application, same as a plain decline/withdrawal, so it needed the
  same lock). `visit_proposed`/`visit_scheduled`/`visit_completed`
  still stay unlocked — an active or successfully finished
  collaboration, not a terminated one. Verified via Tinker: real
  messages exchanged, then a visit cancel AND, separately, an
  `ApplicationController::cancel()` withdrawal, both correctly flip
  `canUserSendMessage()` to false and both get a real 403 from a
  follow-up `ChatController::store()` call, not just a client-side
  hidden composer.

## Not started yet

- **Offer-edit 3-step wizard, card/grid unification, and the desktop
  shell — live verification still pending (2026-08-20).** Code-verified
  only, via real Tinker-driven full-page renders of every touched screen
  (`/campaigns`, brand's per-campaign Offers, `/applications`, `/offers`,
  `/discover`, `/dashboard`) confirming 200s and the right markup/classes
  present, plus Blade-compile-lint and a scan for the `@php`-in-comment
  pitfall (see "Blade" under Standing gotchas — hit this exact bug once
  while writing `offer-card.blade.php`'s own docblock this round, caught
  and fixed via a real page render, not the standalone `compileString()`
  harness — see that section's own note on why). None of this can verify
  actual desktop layout at real viewport widths, grid column counts, the
  sidebar/footer positioning, or the offer-edit wizard's step transitions
  — this needs a real browser pass at a few widths (mobile, tablet,
  desktop, large desktop) before being considered done, same as every
  other UI round in this project's history.
- **`compileString()`-based Blade linting can produce false results when
  called repeatedly in one PHP process** (discovered 2026-08-20) — a
  standalone `app('blade.compiler')->compileString($src)` call, looped
  across several files in one Tinker session (this project's own
  established verification convention), can behave inconsistently
  depending on what compiled immediately before it in the same process —
  confirmed by reproducing both a false PASS and a false FAIL on the
  exact same file depending on call ordering. **A real Tinker-driven
  page render (through Laravel's actual view-compilation/caching
  pipeline, not a bare `compileString()` call) is the authoritative
  check** — when the two disagree, trust the real render. Keep using
  `compileString()` for a quick first pass (still useful, still usually
  accurate), but confirm anything it flags — pass OR fail — against a
  real page render before trusting it.
- Mentions/tagging feature — `@` is reserved for this, not yet built.
- **Notification sound files not yet uploaded** — `public/gfx/sounds/
  chime-chat.mp3` and `public/gfx/sounds/chime-notification.mp3` need to
  be placed by hand; until then chimes fail `play()` silently (banners
  and the history page work regardless).
- New screens (chat, profile, admin) inherit the Liquid Glass system
  automatically (global override layer) but still need their own
  `theme-source`-informed layout design — check there before building
  anything new from scratch.
- **Visit scheduling/QR-PIN completion (incl. no-show handling and
  Advertisement content-approval) — live verification still pending.**
  Every part of this feature (propose/counter-propose/accept/cancel,
  QR+PIN generate/complete, mutual rating, no-show flagging, content
  submit/review, chat integration, admin override) is code-verified only
  via a Tinker lifecycle pass, per this file's own standing convention
  that a Tinker check never substitutes for a live pass. Specifically
  still needed: a real browser pass on `/offers`, `/applications`, and a
  chat thread (the pages `visit-schedule/complete/content/rate-sheet.
  blade.php` live on) — including the newest `visit-content-sheet.
  blade.php`'s influencer submit/resubmit form, brand review, and both
  "resolved" states, plus its two hand-off points (post-completion in
  `visit-complete-sheet.blade.php`, and the `openVisitSheetForId` router
  reopening a completed advertisement visit) — and the QR/camera scan
  flow can ONLY be verified on a real device — it cannot be checked from
  code review at all. A `min-height: 220px` CSS fix (see "A
  `.menu.menu-box-bottom.menu-box-detached` sheet needs to be at least
  ~200px tall..." under Standing gotchas) was just applied for a
  live-reported "sheets peeking/overlapping" bug on these same three
  sheets — not yet confirmed fixed by the user as of this note.
- **`php artisan demo:seed-visits` has not actually been run yet.** Only
  3 real `Visit` rows exist in the live DB right now, all from the
  user's own manual testing during this round (ids 7/8/9 — a cancelled,
  a proposed, and a scheduled one) — the broader "randomized variety
  across every other accepted application" backfill this command exists
  for hasn't happened. Safe to run any time (it only touches accepted
  applications with no Visit yet, so it won't disturb those 3 real rows)
  — just hasn't been invoked.
- **Chat per-application restructure + user-chosen usernames — both built
  2026-08-20, live verification still pending.** See "Chat" and
  "Username system" above for the full built shape. Code-verified only,
  via `php -l`/Blade-compile-lint on every changed file plus a Tinker
  lifecycle pass (both invite/apply directions, Chat-then-Accept,
  Chat-then-Decline re-locking, the cancel/`nullOnDelete()` survival
  path, full-page renders of `/chats`, a chat thread, `/offers`,
  `/applications`, and a public profile) — per this file's own standing
  convention, none of that substitutes for a real browser pass. Still
  specifically needed: the new username-onboarding step's live feel
  (debounce timing, icon toggle, Turbo navigation into the next step),
  and the three-way Accept/Decline/Chat sheet states on both
  `application-detail-sheet.blade.php` (brand) and `offer-detail-sheet
  .blade.php` (influencer) — the brand-side sheet's decision row layout
  changed shape (flat 2-column → Accept-full-width-then-Decline/Chat-
  pair) this round and hasn't been seen live yet.
- No "Upcoming Visits"-equivalent block was added to the brand's
  `/applications` page (only the influencer's `/offers` page got one) —
  deliberate scope call, not requested at the time, not a bug. Worth
  revisiting for symmetry if the brand side wants the same "date's here,
  go complete it" surface without opening a card first.
- **Two-step apply/invite flow with date selection — built 2026-08-20,
  live verification still pending.** See "Offer application (influencer)"
  above for the full built shape (`campaign-detail-sheet.blade.php`/
  `offer-invite-sheet.blade.php` both now Step 1 browse → Step 2 date/
  location/message, `applications.proposed_visit_date`,
  `Offer::isSpecificDate()`, `Visit::autoScheduleIfDateKnown()`).
  Code-verified only, via `php -l`/Blade-compile-lint/`node --check`
  sweeps plus a Tinker lifecycle pass covering all three scenarios
  (specific-date self-apply, range self-apply with out-of-range
  rejection, proactive invite with a suggested date outside the offer's
  own window) — per this file's own standing convention, none of that
  substitutes for a real browser pass. Still specifically needed: the
  Step 1→Step 2 transition feel on both sheets, native
  `<input type="date">` `min`/`max` enforcement across real browsers, and
  the relocated pill location picker now living inside Step 2.
  **One interpretation call made without an explicit spec, flagged to the
  user but not yet confirmed**: the proactive-invite date picker is
  always shown/required regardless of whether the underlying offer is
  specific-date or a range (pre-filled with the offer's date as a
  default when specific, freely editable otherwise) — if a specific-date
  offer should instead lock the invite flow the same way it locks
  self-application, this needs revisiting.

## Full system sweep — audit + fix rounds (2026-08-20)

Explicit user request: "a full system sweep for bugs, inconsistent designs,
workflows, flawed logics, irrelevant/redundant or old entries and
features," plus UI/UX streamlining and, mid-run, "think outside the box"
for workflow/feature ideas. Executed as 7 parallel read-only research
agents (Auth/Onboarding/Profiles, Campaigns/Offers/Discovery,
Applications/Chat/Notifications, Visits, Account/App
Settings/Dashboard/global JS, Admin panel, Cross-cutting architecture),
consolidated into a published Markdown Artifact. Raw per-domain agent
output is kept at `/root/.claude/plans/glimmering-greeting-oasis-
findings.md`; the fix-round plan (admin round + Part A/B below) is at
`/root/.claude/plans/gleaming-questing-piglet.md`.

The user then approved fixing **everything** the audit found — every
Bug/Security item, every Workflow flaw, all Dead/redundant code, the
recurring bug pattern, every UI/UX inconsistency, and all 5 big-picture
feature ideas — except `.env` masking, explicitly declined (`.env` stays
directly editable, by design, not an oversight — see
"Admin\SettingsController" below).

**Admin-panel round — done, Tinker-verified.** `Admin\ApplicationController::
updateStatus()` now routes through the real accept/decline pipeline
(conversation, event log, `Visit::autoScheduleIfDateKnown()`,
notification — was a bare status write before); admin-completed visits
default `completed_at` to today instead of silently not counting
anywhere; `Admin\ApplicationController`/`Admin\CampaignController::
index()` paginate at the DB level (SQL-equivalence to the old in-memory
filter verified against real data); the Add Admin password field is no
longer plaintext-visible. The `min_followers` floor became an app-wide,
admin-configurable setting rather than a per-offer "no minimum" — see
"Minimum-followers floor" above.

**Part A (10 bug/dead-code/UI-UX items) — done, verified.** `/menu/colors`
deleted (`/menu/main` deliberately KEPT — turned out to still be
referenced by `EnsureProfileCompleted`'s allowlist and its view still
renders fine, unlike `/menu/colors`; the audit's "unreferenced" call was
about client-side fetches only, missed the server-side allowlist
reference); chat chime allowlist gap fixed
(`app-turbo-once-patch.js`); `CampaignController::update()` now rejects
a `capacity_mode` change server-side, matching the UI's own lock;
`VisitController::propose()` now blocks reopening a `completed` visit
and rejects a past date (`'no_show'` deliberately still allowed through —
see the no-show feature below); Forgot Password is fully wired
end-to-end (AJAX request step via `#menu-forgot` + `app-theme.js`'s
`setupAjaxForgotPassword()`, a real standalone `resources/views/auth/
reset-password.blade.php` for the emailed-link step — the one screen in
this app that's deliberately NOT an action-sheet, since it's reached from
outside the app entirely — `Fortify::requestPasswordResetLinkView()`/
`resetPasswordView()` registered in `FortifyServiceProvider`, a custom
`App\Http\Responses\PasswordResetResponse` binding so success uses this
app's own `app_success` flash instead of Fortify's unused-here `status`
key); `'all'`-mode offer creation now defensively rejects 0 brand
locations; the unguarded-`DOMContentLoaded` null-deref pattern fixed
across all 6 flagged files (`campaign-wizard`/`campaign-edit-wizard`/
`add-offer-wizard`/`offer-edit-sheet`/`influencer/discover`/`account/
settings` — each guards on its own root element, discover.blade.php also
gets its scroll/resize map listeners cleaned up on `turbo:before-render`,
same convention as this app's setInterval-cleanup rule); social-username
inputs use `at-outline` consistently now; `offer-detail-sheet.blade.php`'s
redundant explicit sheet-close before `Turbo.visit()` removed; a
mid-onboarding brand/influencer navigating to their own `/{username}` now
redirects into onboarding instead of 404ing (`BrandProfileController`/
`InfluencerProfileController`/`PublicProfileController::show()` widened
to `View|RedirectResponse`). One item reviewed and deliberately left
alone: `applications.message` can't be populated by new applications
(the personal-message input was intentionally removed from apply/invite
this session) but its display blocks still degrade gracefully and
removing them would destroy real historical data — not a fix opportunity,
noted so it isn't mistaken for a missed item.

**Part B — 5 big-picture features — all 5 DONE, all Tinker-verified.**
Original design doc for all 5: `/root/.claude/plans/gleaming-questing-
piglet.md` (still useful background/rationale for each; no longer needs
reading to know what's left, since nothing is).

- **B3 (real slot-capacity enforcement + re-engagement) — DONE, Tinker-
  verified.** `Offer`/`Campaign::acceptedApplicationsCount()`/
  `remainingSlots()`, `Offer::effectiveRemainingSlots()`/`isFull()`
  (resolves per-offer-vs-pooled-campaign capacity automatically),
  `Application::scopeAccepted()`. Enforced at ACCEPT time only (not
  apply time) in both `BrandApplicationController`/
  `ApplicationController::updateStatus()`. "Spots left"/"Full" surfaced
  in `campaign-detail-sheet.blade.php`, Discover cards
  (`CampaignDiscoveryController::searchCampaigns()`), and
  `offer-invite-sheet.blade.php`. Re-engagement: `ApplicationController::
  similarOffersFor()` — a "You Might Also Like" widget on `/offers`,
  shown only when a real trigger exists (a rejected or derived-expired
  application in the last 7 days), up to 3 eligible+open campaigns,
  reusing `CampaignEligibilityService` directly. Verified: capacity
  blocks correctly in both offer-mode and campaign-pooled mode (including
  across two different offers under the same pooled campaign), the
  re-engagement trigger/exclusion/eligibility logic all confirmed against
  real fixture data. Auto-waitlist-queue (notify a waitlisted influencer
  when a slot later frees) explicitly deferred, stated plainly in the
  plan file, not silently dropped.
- **B5 (collaboration score badges) — DONE, Tinker-verified.**
  `InfluencerProfile`/`BrandProfile::mutuallyRatedVisitsCount()`/
  `reputationBadge()` (null below 3 rated collaborations; `'silver'`/
  "Trusted" at ≥70% with ≥3 rated; `'gold'`/"Top Rated" at ≥90% with ≥10
  rated — reasonable defaults, easy to tune, not sacred). Finally wires
  the previously-dead `BrandProfile::collaborationScorePercent()` in.
  Surfaced at the 3 places that matter for a decision:
  `application-detail-sheet.blade.php`/`offer-detail-sheet.blade.php`
  (the OTHER party's badge, at accept/decline time), both public profile
  hero cards, and Discover cards (memoized per-brand within one request
  via `CampaignDiscoveryController`'s `$badgeFor` closure, since several
  campaigns commonly share a brand). New Ionicons fetched:
  `trophy`/`shield-checkmark`. Verified: tier transitions (null → silver
  at 3 → gold at 10) all confirmed against real fixture data, both
  profile pages render correctly with the badge.
- **B4 (visit-day reminders) — DONE, Tinker-verified.**
  First scheduler ever registered in this app —
  `bootstrap/app.php`'s `->withSchedule()` (new import:
  `Illuminate\Console\Scheduling\Schedule`), confirmed via `php artisan
  schedule:list` that both jobs registered correctly
  (`visits:send-reminders` daily 09:00, `visits:flag-no-shows` daily
  01:00) — **still needs a real trigger in production**, either a
  `* * * * * php artisan schedule:run` cron entry, or (simpler on this
  Plesk-hosted VPS) two separate Plesk Scheduled Tasks invoking each
  command directly at its own time, no polling needed — deliberately not
  set up by Claude itself, flagged as a manual ops step. New migration
  `2026_08_20_150000_add_reminder_columns_to_visits_table` (`visits.
  reminder_sent_at`/`ready_notified_at`, both nullable, already run).
  New `app/Console/Commands/SendVisitReminders.php`
  (`visits:send-reminders`) — day-before nudge to both parties, day-of
  "you can complete this now" nudge to the influencer only, both
  idempotent via the new columns, neither logs a chat event card (matches
  this app's "not every touch gets a permanent divider" precedent).
  `AppNotification` gained type `'visit_reminder'` (`icon()`/
  `category()`/`historyColor()` blue/`isHistoryClickable()` true — new
  Ionicon fetched: `alarm`). Tinker-verified: day-before reminder fires
  exactly once per visit and is idempotent on a second run in the same
  day; the day-of "ready" nudge only fires once
  `isVisitDateReached()` and is independently idempotent; both
  notification rows land with the right recipient/type.
- **B2 (no-show handling) — DONE, Tinker-verified.**
  New `app/Console/Commands/FlagNoShowVisits.php`
  (`visits:flag-no-shows`) — every `'scheduled'` visit whose
  `scheduled_date` is strictly before today → `'no_show'` (no migration
  needed, `visits.status` is already a plain unconstrained string
  column). Deliberately does NOT reject the Application the way
  `VisitController::cancel()` does — `VisitController::propose()`
  explicitly still allows re-proposing from `'no_show'` (see Part A's A4
  entry). Party-agnostic by design (completion needs both an
  influencer-generated QR/PIN and a brand scan, so an unscanned visit
  doesn't prove fault) — the command passes the brand's own user id as a
  technical placeholder actor, but `Message::eventTitleFor()`'s new
  `'visit_no_show'` arm returns a fixed neutral string regardless of
  viewer, sidestepping `messages.sender_user_id`'s NOT NULL constraint
  without needing a migration. `Message` also gained `'visit_no_show'` in
  `eventIcon()`/`eventGradientClass()`/`isClickableEventCard()` (opens
  `visit-schedule-sheet.blade.php` same as the other visit_* types — new
  Ionicon fetched: `alert-circle`). `Conversation::canUserSendMessage()`/
  `messagingLockReason()` re-lock on `'visit_no_show'` (with its own
  distinct message mentioning re-proposing stays possible, not just the
  generic declined/cancelled wording). `AppNotification` gained type
  `'visit_no_show'` (red history color, NOT clickable in the history list
  — treated like `visit_cancelled`, not like `offer_accepted`). Admin
  visibility: `'no_show'` added to the Visit Override `<select>`
  (`admin/applications/show.blade.php`) and
  `Admin\ApplicationController::updateVisit()`'s validation, plus the
  Applications list's status filter/badge coloring (orange) in both
  `admin/applications/index.blade.php` and `show.blade.php` — `ucfirst()`
  would've rendered "No_show" so both got an explicit label override.
  **No score penalty this round** — stated as a deliberate, narrower cut
  in the plan file (a no-show visit is simply never rated, so it has no
  effect either direction on `collaborationScorePercent()` today).
  Tinker-verified: status flips to `no_show` without touching the
  Application's own status; `canUserSendMessage()` re-locks; the neutral
  `eventTitleFor()` wording renders identically for both viewers; a
  second run of the command is a no-op for an already-flagged visit;
  `VisitController::propose()` (A4) correctly allows re-proposing from
  `no_show`. One real front-end gap found and fixed during verification
  (not caught by Tinker, which only exercises the backend): `visit-
  schedule-sheet.blade.php`'s `renderFromVisitData()` had no branch for
  `status === 'no_show'` — it fell through to the generic "proposed"
  branch and would have rendered stale/wrong text (the visit's old
  `proposed_date`/`proposed_by_user_id` from before it became
  `scheduled`). Fixed with a dedicated `#visit-schedule-noshow-block`
  (info text + a date input that re-uses the existing `submitPropose()`
  path) — same fix pattern as the admin/detail-sheet `no_show` label gap
  below. `application-detail-sheet.blade.php`/`offer-detail-sheet.
  blade.php`'s own `visit_status` text maps were missing a `no_show`
  entry too (fell through to `''`) — both got one.
- **B1 (Advertisement content-approval) — DONE, Tinker-verified.** New
  `visits` columns (`content_status`/`content_url`/`content_note`/
  `content_submitted_at`/`content_reviewed_at`/
  `content_reviewed_by_user_id`/`content_review_note`) — only relevant
  when `Visit::requiresContentApproval()` (`application.offer.
  collaboration_type === 'advertisement'`); a `'review'` offer's visit
  flow is untouched, straight from completed to rating as before.
  `VisitController::submitContent()` (influencer only, requires
  `completed` + `requiresContentApproval()`, allowed from `null` or
  `changes_requested` only — blocks a resubmit while `pending`) and
  `::reviewContent()` (brand only, requires `content_status ===
  'pending'`, decision `approved`/`changes_requested`) — both log a chat
  event (`content_submitted`/`content_approved`/
  `content_changes_requested`, all three added to `Message::eventIcon()`/
  `eventGradientClass()`/`isClickableEventCard()`/`eventTitleFor()` with
  normal perspective-aware You/Brand/Influencer wording — no special-
  casing needed, unlike `visit_no_show`'s neutral wording) and notify the
  other party (`AppNotification` gained the same three types —
  `content_submitted`/`content_changes_requested` blue,
  `content_approved` green, all three history-clickable). Deliberately
  nullable `content_url`/`content_note`, either alone is a valid
  submission (an Instagram Story has no permalink, so a note-only
  submission — what was posted, where — has to be acceptable) — the
  validation requires at least one of the two, not both. New
  `components/visit-content-sheet.blade.php`, same "populated via the
  existing `GET /visits/{id}` fetch" convention as the other three visit
  sheets (`show()`'s JSON extended with `collaboration_type`/
  `requires_content_approval`/`content_status`/`content_url`/
  `content_note`/`content_review_note`) — influencer view branches on
  no-submission-yet (form) / `pending` (waiting) / `changes_requested`
  (brand's feedback + the same form, resubmit) / `approved`
  (confirmation + a "Continue" button that hands off to
  `openVisitRateSheet()`); brand view branches on nothing-submitted
  (waiting) / `pending` (the submission + Approve/Request Changes) /
  already-resolved (read-only summary). `@include`d on the same three
  pages as the other visit sheets (`brand/applications/index.blade.php`,
  `influencer/offers.blade.php`, `chat/show.blade.php`).
  **Two integration points, both updated**: (1)
  `visit-complete-sheet.blade.php`'s post-completion handoff — right
  after `VisitController::complete()` succeeds, an `activeRequiresContentApproval`
  flag (set from the visit data already fetched to open that sheet)
  decides whether to open the content sheet first or fall straight
  through to the rate sheet, exactly as before B1 for a `'review'`
  offer. (2) The shared `window.openVisitSheetForId` router (in
  `visit-schedule-sheet.blade.php`, the single dispatch point every
  clickable event card AND both `application-detail-sheet.blade.php`/
  `offer-detail-sheet.blade.php`'s "View Visit"/"View Rating" button
  already call) — for a `completed` visit, it now opens the content
  sheet instead of the rate sheet whenever THIS viewer still has a
  content action outstanding (influencer: nothing submitted yet or
  changes were requested; brand: a submission is pending their review),
  otherwise falls through to rate sheet unchanged. Rating itself stays
  fully independent of content approval, per explicit design — it's
  about how the on-site visit went, not whether the content got
  approved, so `VisitController::rate()` has zero content-approval
  awareness and neither flow blocks the other.
  **Admin**: `Admin\ApplicationController::updateVisit()`/`admin/
  applications/show.blade.php`'s Visit Override gained the same four
  fields (content status dropdown + link/note/review-feedback text
  areas, shown only when the offer is `'advertisement'` or content was
  already submitted) — same "every feature needs an admin counterpart in
  the same round" standing rule as every other piece of this app.
  Tinker-verified end to end: both collaboration types' `requiresContentApproval()`
  values, every blocked case (wrong role, wrong offer type, empty
  submission, resubmit-while-pending, double-review), the full submit →
  changes-requested → resubmit → approve lifecycle with correct event
  titles/notifications/colors at each step, `show()`'s JSON payload, that
  rating succeeds independently of the content flow's current state for
  both an advertisement and a review offer, and the admin override
  (setting and clearing all four fields). `php -l` + Blade-compile-lint +
  `node --check` (on a real Tinker-rendered page's extracted script,
  plus a `getElementById` cross-check) all clean.

All 5 Part B features are now done and Tinker-verified. A final full-repo
`php -l` + Blade-compile-lint sweep (every file under `app/`, `database/`,
`routes/`, `config/`, and all 58 `.blade.php` views, not just this
session's changed files) came back clean. None of this substitutes for a
live browser pass, per this file's own standing convention — see
"Visit scheduling/QR-PIN completion" and "Chat per-application
restructure" under "Not started yet" below for what's still specifically
outstanding on that front (B1's three new sheet states — influencer
submit/resubmit form, brand review, both "resolved" states — need the
same live pass as the other three visit sheets, plus the two content
integration points above).
