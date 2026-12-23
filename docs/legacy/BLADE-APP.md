# The retired Blade/AppKit app: notes

Moved here from `CLAUDE.md` on 2026-12-23. These screens are no longer
reachable on the live site (`LEGACY_UI=false`, see "Legacy UI retired" in
`CLAUDE.md`); the code stays as a reference and is served in the sandbox and
the test suite (`LEGACY_UI=true`). Read this only when touching that code.
Rules here do **not** apply to the React app or the iPhone app.

## Hard UI/UX conventions (explicit user decisions — ask before deviating)

- **Feedback** = AppKit toasts only (`AppToast.success/error/warning`,
  `components/feedback.blade.php` + `app-feedback.js`), top-positioned.
  Server-side: flash `app_success`/`app_error`. Exception: OTP entry is an
  action-sheet (its *errors* are toasts).
- **Auth UI** = action-sheets in the main layout
  (`components/action-sheets.blade.php`) posting to Fortify routes. No
  `/login`/`/register` pages; guests redirect to `/`
  (`redirectGuestsTo('/')`). Registration is AJAX (`ajax-register-form`,
  `setupAjaxRegistration()` in `app-theme.js`); Fortify returns a bare
  `201` with empty body on success — only parse JSON on the 422 path.
  Forgot-password request is AJAX (`#menu-forgot`,
  `setupAjaxForgotPassword()`); the emailed reset link lands on the one
  deliberate standalone page, `auth/reset-password.blade.php`
  (`PasswordResetResponse` flashes `app_success`).
- **Text fields**: AppKit "Modern Fields" (`input-style has-borders
  has-icon`), every field with a leading filled Ionicon. Only add
  `validate-field` when AppKit's regex for that `type=` is right — never on
  phone (`type="tel"` regex is US-only) or decimal `type="number"`.
- **Selection UI** = interest-check pills (`theme-source/page-interests.html`).
  Checkbox/radio (`form-check icon-check`) only for genuine binary toggles.
  Row-anywhere click for checkbox/radio rows is handled once, globally
  (`app-theme.js`, "CHECKBOX / RADIO ROW CLICK DELEGATION") — never per
  screen.
- **Handles**: leading `at-outline` icon; typed and stored without `@`
  (strip a leading `@` client + server side). Same for `users.username`.
  `@` is reserved for a future mentions feature.
- **Phone numbers** start with `+` (enforced live as typed); whitespace
  stripped client + server side.
- **Visual design: Apple "Liquid Glass"**, light + dark, in
  `public/gfx/styles/app-theme.css` + `app-theme.js`. **Never edit vendor
  `bootstrap.css`/`bootstrap.min.js`/`custom.js`** — every change is an
  override in `app-theme.css` (deleting the override is the revert path).
  Content (cards) keeps AppKit colors; chrome (`#footer-bar`, `.menu`
  sheets, `.tab-controls`, `.modal-content`, toasts) is translucent
  `backdrop-filter: blur(20px) saturate(180%)`. Pill buttons/badges, iOS
  sliders. Respects `prefers-reduced-transparency`/`prefers-contrast`.
- **No header bar** (removed); heroes/maps bleed under the translucent iOS
  status bar (`black-translucent`).
- **Theme mode + accent persisted per account** (`users.theme_mode`/
  `accent_color`, `POST /preferences/theme`; guests use localStorage),
  rendered server-side on `<body>` — no client-only flash of default
  theme. Picker lives on `/app-settings`.
- **Icons: Ionicons, self-hosted** (`public/gfx/scripts/ionicons/`, never
  CDN), filled by default, `-outline` only for the checkbox pair
  (`square-outline`/`ellipse-outline` → `checkbox`/`checkmark-circle`) and
  explicitly requested ones. **New icon → vendor it:** `curl
  https://unpkg.com/ionicons@7.4.0/dist/ionicons/svg/{name}.svg -o
  public/gfx/scripts/ionicons/svg/{name}.svg` (a missing file is a silently
  blank icon; `PageRenderTest` catches static ones, not names built in JS).
  Sizing rules:
  1. Vendor sizes icons via bare `i` selectors that don't match
     `<ion-icon>`; each pattern used has an `ion-icon` restatement in
     `app-theme.css` ("Ionicons replacing FontAwesome") — a new pattern
     needs its own.
  2. `font-size` does nothing on `<ion-icon>` — use `width`/`height`
     (shadow DOM forces `content-box`).
  3. Don't copy a vendor `i` rule's `width` (a FontAwesome centering
     trick); `ion-icon` width/height is the visual size.
  4. Sizeless containers (`.icon-xs/.icon-m/.icon-xxl`) need explicit
     size + padding so `width + 2*padding` matches the original footprint.
  5. `vertical-align: middle` (set globally) avoids the descender gap.
  6. Bottom bar is `footer-bar-4` (icon-only, accent circle behind the
     active icon). `footer-bar-6`/`.circle-nav` is dead; tab labels under
     icons were tried and rejected.
- **Pinch-zoom disabled** — keep all three layers together: viewport
  `user-scalable=no`, CSS `touch-action: pan-x pan-y`, JS
  `gesturestart`/multi-touch blocker in `app-theme.js`.
- **Bottom sheets are drawers**: `menu menu-box-bottom rounded-m` (+
  `wizard-menu-step` for max-height/GPU layer), exactly like login/signup.
  **Never add `menu-box-detached`** (retired app-wide 2026-08-20 — it
  floats as an inset card instead of a flush drawer). **Centered dialogs
  are a separate component**, `menu-box-modal` (`theme-source/component-
  action-modals.html` `#menu-maps` pattern): the chat location/image
  viewers and the four visit sheets (`visit-schedule/complete/content/
  rate-sheet`, class `visit-action-modal`, `data-menu-width="350"` and
  deliberately NO `data-menu-height` so their multi-state content sizes
  itself). Don't apply drawer rules to modals or vice versa.
- **Desktop shell** (all in `app-theme.css`): breakpoints **768 / 1024 /
  1440** — reuse these exact numbers. `.card-grid` is the shared card grid
  (1/2/3/4 columns, `align-items: start`; dashboard stat tiles
  `.dashboard-hero-stats` are 2×2 on phones, 4-across on tablets); put bare `.card-style` cards
  directly in it (their margin is zeroed). At 1024px+: `#menu-main`
  becomes a persistent 260px left sidebar (same markup, CSS only; footer
  Menu tab `#footer-menu-tab` hidden), the bottom bar stays too (explicit
  decision) as a flush sticky bar starting at `left: 260px`, and every
  `.menu-box-bottom` sheet (except `.menu-box-bottom-full`) is capped to
  `width: 600px; max-width: calc(100vw - 40px)` centered via
  `left/right + margin: auto` — **never `translateX(-50%)`**, which would
  replace the sheet's own show/hide transform. Dashboard hero: at desktop
  `.dashboard-hero-row` = photo left + the 4 stats in one column right;
  below desktop the stats are a `.card-grid` under the hero. Known gap:
  nothing reacts to a live resize across a breakpoint mid-session.
- **Fonts** via `.env` `APP_FONT_HEADING`/`APP_FONT_BODY` → `--font-heading`/
  `--font-body` (defaults Sora/Inter, Google Fonts). Never hardcode a font.


## Data model rules

- Several models have non-default table names (`InfluencerSocial` →
  `influencer_social_accounts`, niches/audience similar) with explicit
  `$table`. "Relation does not exist" → check
  `Schema::getColumns('table')` and try a fresh Tinker before assuming the
  code is wrong.
- Relations use dedicated pivot-like models (`InfluencerLocation`,
  `InfluencerSocial`, `InfluencerNiche`, `InfluencerAudience`,
  `CampaignNiche`, `OfferPlatform`, `OfferLocation`), not `belongsToMany`.
  Keep this pattern.
- **Locations**: influencer cities use the local GeoNames `locations`
  table (`php artisan locations:import`, unthrottled — fires per
  keystroke); brand addresses use **LocationIQ** (`LocationIqService`,
  server-side key, metered → throttled) into `brand_locations`. Both are
  WGS84 so haversine across them is fine; name matching across them is not.
- `users.account_status`: 0 registered, 1 email-verified (only ever set by
  `EmailVerificationService::verify()`), 2 admin-reviewed. Not fillable.
  `account_level` 1 is reserved for a future 1M+ badge. `account_type`:
  `influencer` / `brand` / `admin`.
- **Campaign vs Offer ownership** (settled): Campaign = name, description,
  cover, niches, capacity mode/total slots, status. Offer = optional `name`
  (`Offer::displayName()` falls back to the campaign name), collaboration
  type, brand brief, payment (type/cash amount/descriptions), min
  followers, allow-ineligible, own required cover, platforms, locations,
  timing (window start/end, slots, guests). "Specific dates" mode creates
  N independent Offer rows.
- **Shared definitions — always use these, never re-derive inline:**
  - `CampaignEligibilityService` — eligibility (niches from Campaign,
    followers/platforms from Offer), used by Discover AND the apply gate.
  - `Offer::isSpecificDate()`, `Offer::dateLabel()`,
    `Offer::isBookable()` / `scopeBookable()` (last visit day ≥ today,
    date-string comparison — never `->isPast()` on a date column, it
    expires the day itself at midnight).
  - `Offer::eligibleLocations()` — resolves `location_mode` `'all'`
    (dynamic: the brand's current locations) vs `'specific'`
    (`offer_locations`).
  - `Offer/Campaign::remainingSlots()`, `Offer::effectiveRemainingSlots()`/
    `isFull()` (resolves per-offer vs pooled campaign capacity).
  - `Application::scopeAccepted()`, `scopeCompleted()`/`isCompleted()`
    (visit `completed_at` set — a real stored fact), `isExpired()`
    (pending + offer no longer bookable; derived, never stored),
    **`displayStatus()`** — the one derived status every list uses
    (influencer `/offers`, brand `/applications`, admin; values in
    `Application::DISPLAY_STATUSES`, incl. `expired`/`no_show`; admin
    mirrors it as SQL for DB pagination), `displayStatusLabel()` (handles
    `no_show` → "No-Show"), `acceptWithinCapacity()` (the only accept
    path for users — capacity check under a campaign row lock).
  - `Visit::isMutuallyRated()`, `isVisitDateReached()`,
    `requiresContentApproval()`.
  - `Concerns\HasReplyTimeStat`, `*Profile::collaborationScorePercent()`,
    `reputationBadge()`.
- **Admin-configurable app-wide bounds** (`config/app.php` ← `.env`,
  editable live at `/admin/settings`): `min_followers_threshold`
  (`MIN_FOLLOWER_THRESHOLD`, default 2000 — every offer's required
  `min_followers` must be ≥ this; no "no minimum" option) and
  `description_min_length`/`description_max_length`
  (`DESCRIPTION_MIN_LENGTH`/`MAX_LENGTH`, defaults 30/500; live values
  20/300) applied to campaign description, offer brand brief, cash and
  comped descriptions. Every client-side mirror (slider min, the
  `*_MIN`/`*_MAX` JS constants, "Minimum N characters" hints in the
  campaign/offer wizards and edit sheet) reads the same config — never
  hardcode these numbers.
- `Application.offer_location_id` and `proposed_visit_date` are resolved
  server-side, never trusted from the client: one eligible location →
  auto-set; several → required and validated against the set (both apply
  and invite show the same pill picker). `BrandLocation::isInUse()` blocks
  deleting a location an offer/application still references; a brand's
  last location can't be removed (max 10, `BrandProfile::MAX_LOCATIONS`).
- **Uploads** all use GD crop-to-webp: `CampaignController::
  uploadCoverImage()` (1200×675, campaign AND offer covers →
  `storage/app/public/campaigns/`), `BrandOnboardingController::
  uploadProfileImage()` / influencer equivalent (500×500 square). Client
  crop rectangles are re-clamped server-side. Admin uses
  `ImageCropService::saveCentered()` (center crop, no interactive cropper).
- **Brand identity**: a brand has no generic "Name" field anywhere (UI
  shows `business_name` and Contact Person `contact_name`/`contact_phone`).
  `users.name` stays NOT NULL as an internal placeholder kept in sync as
  `contact_name ?: business_name` in `CreateNewUser`,
  `AccountSettingsController::updateProfile()` and
  `Admin\UserController::update()`. Influencers keep one personal `name`
  plus optional `known_as` (display as `known_as ?: user->name`).

## Usernames & URLs

- `users.username`: one namespace for both types, NOT NULL, unique,
  `regex:/^[a-z0-9-]+$/`, lowercased, not in `User::RESERVED_USERNAMES`
  (keep that list in sync with every top-level single-segment path in
  `routes/web.php`; `User::reservedUsernames()` exposes it).
- **User-chosen** as the first onboarding step
  (`UsernameOnboardingController`, `users.username_selected_at`).
  Registration still writes a throwaway `User::generateUsernameFrom()`
  value to satisfy NOT NULL (also used by admin-created accounts and the
  factory — don't remove it). Editable later in Account Settings
  (`updateUsername()`, same rules; live check reuses
  `onboarding.username.check`).
- `EnsureProfileCompleted` checks `username_selected_at` first (influencer/
  brand only — admins never have it), then each type's
  `profile_completed_at`.
- Profile = bare **`/{username}`** (`profiles.show`,
  `PublicProfileController`): serves the React app (404 status for unknown
  or suspended members); a public code there (`/BXXXX`) redirects to the
  username. It **must stay the last route in `routes/web.php`** (catch-all).
  The retired Blade profile is at `/classic/{username}` (LEGACY_UI only).
- URL map (React app): `/`, `/how-it-works`, `/about`, `/contact`, `/discover[/EXXXX]`, `/bookings[/CXXXX[/pass]]`,
  `/requests[/CXXXX]`, `/invitations[/new|/EXXXX]`, `/inbox[/CXXXX]`, `/scan`,
  `/me[/account]`, `/house`, `/settings`, `/login`, `/join*`,
  `/welcome/:token`, `/password/*`, `/admin/*`, `/{username}`. The legacy URL
  set (`/dashboard`, `/offers`, `/chats/{id}`...) only redirects (see "Legacy
  UI retired"). Route *names* kept legacy prefixes
  (`brand.campaigns.index` → `/campaigns`, `brand.onboarding.*`,
  `influencer.onboarding.*`) so `route()` callers didn't change.


## Features (current state)

Everything below is built and covered by code/tests. "Live-verified"
means the user has confirmed it in a real browser; everything else still
needs that pass (see "Open items").

- **Registration / OTP / login / logout** — live-verified. Email
  verification is a hard gate: `EnsureEmailVerified` (`email.verified`,
  keyed on `account_status < 1` only — never add a session-flag
  co-requirement) wraps every app route; the OTP sheet has no close icon
  and `app-theme.js` blocks `.close-menu`/`.menu-hider` while `#menu-otp`
  is open; its auto-open script lives once in `layouts/app.blade.php`.
  OTP = 5 guesses per code, 10-minute expiry; resend is throttled.
- **Influencer onboarding** (`/onboarding/about-you` incl. required square
  profile photo, `/socials`, `/content`) — live-verified except the photo
  step. `CreateNewUser` creates an empty `InfluencerProfile` at
  registration (so the photo upload has a row; `phone` nullable at DB
  level, required by the step).
- **Brand onboarding** (`/onboarding/location`): required profile picture
  + 1–10 LocationIQ-searched locations, `BrandOnboardingController::
  complete()` sets `profile_completed_at`.
- **Account Settings** (`/account`): brand — photo, locations (reuses the
  onboarding endpoints), business name, contact person; influencer —
  photo, name, socials/follower counts. Both — username, email change
  (`EmailChangeService`, OTP to the new address), delete account
  (password re-entry; every child row cascades). Influencer bio is
  admin-editable only (a self-edit UI was built and scrapped by request).
- **App Settings** (`/app-settings`): appearance mode, dark toggle, accent
  swatches, chat-chime toggle (`notification_sound_enabled`). Handled by
  `app-theme.js`'s document-level delegation, no page JS.
- **Sidebar** (`components/menu-main.blade.php`): Dashboard → My Profile →
  Campaigns (brand only) → Notifications; Settings: Account Settings, App
  Settings; Log Out. Footer bar (Chats tab etc.) is primary navigation.
- **Dashboards** (`DashboardController`, `home.brand`/`home.influencer`) —
  all real data, no fabricated numbers (cards without a real data source
  were dropped). Influencer: applications/completed/collaboration score,
  pending, upcoming visits, reply time, eligible offers now, new this
  week, Recent Activity, Recommended (3 eligible campaigns, apply via the
  shared detail sheet), profile card. Brand: campaigns/applications/Total
  Reach (one max-platform follower count per distinct accepted
  influencer), pending/completed/approval rate/response time,
  applications this week, Recent Activity, Recent Applicants, Top
  Campaign (most applications), location card. The "this week"
  highlight cards use plain flow layout (no `data-card-height` + absolute
  `card-center`/`card-bottom`, which overlapped). `.dashboard-hero-row`
  owns the page gutter at desktop; both its columns sit at margin 0.
  Recent Activity = chat
  event log for this profile's conversations (eager-load
  `conversation.brandProfile`/`influencerProfile.user` or it N+1s).
- **Campaigns (brand)** `/campaigns` — live-verified except the latest
  card/grid and offer-edit wizard. 3-step create and edit wizards,
  3-step add-offer wizard, 3-step offer-edit wizard (same step split as
  add-offer). Active/Inactive/Ended grouping (Ended is derived: no offer
  with a future window end; wins over status). 220px cards in
  `.card-grid`; per-campaign Offers list uses shared
  `components/offer-card.blade.php`. Capacity mode can't change after
  creation (enforced server-side too).
- **Discover (influencer)** `/discover`: search, sort (Near Me/Newest/
  Oldest — distance computed in PHP to the nearest of a brand's
  locations, not a SQL join), Show (Eligible/Ineligible/All), niche
  filter, self-hosted Leaflet map (calls `map.invalidateSize()` once
  leaflet.css loads, fixing the first-load blank map), result cards in
  `.card-grid`, spots-left/full and brand reputation badges.
- **Apply (influencer)** — `components/campaign-detail-sheet.blade.php`
  (Discover, Dashboard, brand profile): Step 1 browse offers (per-offer
  eligibility, brief), "I'm Interested" → Step 2 date (none for a
  specific-date offer; otherwise a required date bounded to the window
  and never before today) + location → `POST /applications`
  → navigates into the new conversation. Wizard-style step chrome
  (`setStep(n)`), Step 1 hidden while on Step 2.
- **Invite (brand)** — `components/offer-invite-sheet.blade.php` from an
  influencer profile's "Offer" button: Step 1 campaign/offer accordion,
  Step 2 date (always required, prefilled for a specific-date offer,
  not bound to the window but never in the past) + location →
  `POST /influencers/{id}/invite` (campaign must be active, offer
  bookable). Open question to the user: whether specific-date offers
  should lock the invite date instead.
- **Apply/invite gates** (server): campaign active, offer belongs to it
  and is bookable, one application per influencer per campaign,
  eligibility unless `allow_ineligible_to_apply`, location resolution,
  date rules above. Capacity is enforced at **accept** time, not apply.
- **Offers page (influencer)** `/offers`: Status (incl. derived Expired)
  + Sort; filter changes swap only `#offers-results` via an
  `X-Requested-With` XHR to the same route (brand `/applications` works
  the same with `#applications-results`). Cards in `.card-grid` via
  `offer-card`. "Upcoming Visits" block (every scheduled visit, Complete
  Offer once the date is reached). "You Might Also Like" (up to 3
  eligible open campaigns) only after a rejection/expiry in the last 7
  days. Detail sheet `offer-detail-sheet.blade.php`.
- **Applications (brand)** `/applications`: Type (Applications / My
  Offers / All via `initiated_by`), Status (same set as `/offers`, incl.
  Expired/No-Show), Sort; cards show the applicant's photo + name
  (campaign cover fallback), offer as subtitle; `application-detail-
  sheet.blade.php` with the other party's reputation badge (an expired
  application offers Decline only).
- **Filter controls** (`.segmented-control`) scroll horizontally when
  options don't fit; `app-theme.js` centers the active one on
  `turbo:load`. `offer-card` image cards carry a bottom `bg-gradient`
  scrim for legibility.
- **Decisions — Accept / Decline / Chat**, symmetric: whoever *receives*
  a pending application decides — **pending only**; a decided
  application can't be re-decided (422) (brand for self-applications via
  `BrandApplicationController::updateStatus()`; influencer for a brand's
  invite via `ApplicationController::updateStatus()`). A brand can never
  accept/chat its own invite (403). Chat leaves the application pending
  and just unlocks messaging. Accept is blocked when the application is
  expired or the offer is full; on accept the conversation logs
  `offer_accepted` and `Visit::autoScheduleIfDateKnown()` creates a
  `scheduled` visit from `proposed_visit_date` (or the offer's single
  date) — unless that date has already passed, in which case the parties
  propose a fresh one. Decline logs `offer_declined`, or
  `offer_cancelled` when a brand withdraws its own pending invite.
- **Cancel / withdraw**: influencer `ApplicationController::cancel()`
  (pending, or accepted with no visit yet) and brand
  `BrandApplicationController::cancel()` (`DELETE /applications/{id}`,
  accepted with no visit yet) **hard-delete** the application (frees the
  one-per-campaign slot), logging `offer_cancelled` first. Once a Visit
  exists, cancellation goes through `VisitController::cancel()` instead.
- **Chat** — one conversation **per Application**
  (`conversations.application_id` unique, nullable, `nullOnDelete()` so
  history survives a cancel; `Conversation::findOrCreateForApplication()`
  is the only creation path), created at **apply/invite time**. A second
  collaboration between the same pair is a separate thread. Pre-
  2026-08-20 chat data was wiped deliberately.
  - **Messaging gate** (`Conversation::canUserSendMessage()`, enforced
    server-side in `store()`/`attach()`, mirrored in the UI via
    `messagingLockReason()` and live `can_send` on poll): before any
    decision event, exactly ONE real message total (either party), then
    locked; after that, derived purely from `latestEventType()` (the
    permanent event log, not live application state — cancel deletes the
    application): `chat_opened`/`offer_accepted`/most visit & content
    events unlock; `offer_declined`/`offer_cancelled`/`visit_cancelled`/
    `visit_no_show` lock (no-show reopens once a new date is proposed).
  - **Event cards** = messages with `event_type` (body null) via
    `Conversation::logEvent(type, subtitle, actorId, note, visitId)`.
    Titles are computed per viewer by `Message::eventTitleFor()` ("You…" /
    "{Brand}…"); `event_title` column is unused. Subtitles use
    `Offer::displayName()` (+ date for visit events). Clickable cards
    (`Message::isClickableEventCard()`): every `visit_*`/`content_*`
    event (opens the right visit sheet via `window.openVisitSheetForId()`
    in `visit-schedule-sheet.blade.php`) and `offer_accepted` (opens the
    application/offer detail sheet via `window.openApplicationSheetForId()`
    in `chat/show.blade.php`, which includes those sheets per role). Each
    clickable card shows a contextual pill from `Message::eventAction()`
    reflecting the visit's/application's CURRENT state (accent = action
    for this viewer, neutral = informational); keep it in sync with the
    router's dispatch logic — the same decision lives in both places.
  - Thread header is `.page-title-pinned`: a frosted-glass bar that never
    scroll-fades (`updatePageTitleFade()` skips it) — the thread auto-
    scrolls to the newest message, so the standard fade left it hidden.
    Use the same class for any future page that must keep its title.
  - Thread: latest 50 messages, "Show older" via `before_id`; bubble markup
    lives once in `chat/messages-list.blade.php` (JS `appendBubble()`/
    `appendEventCard()` mirror it for polled JSON). Poll every 3–4s
    (new messages, edits via `updated_messages`, unsends via
    `deleted_message_ids`, `read_up_to` receipts, `can_send`), cursors
    seeded from the server clock. Edit/unsend own messages within 15 min
    (unsend = soft delete, no tombstone). Attachments: file (`mimes:`
    allowlist, extension from content), photo/camera (webp, ≤1600px),
    location (lat/lng, OSM embed modal); 10MB cap. Typing indicator was
    removed — don't retry without a new approach. No contextless
    "Message" button anywhere — threads only come from apply/invite.
- **Visits** (`App\Models\Visit`, 1:1 with Application) — lifecycle
  `proposed → scheduled → completed`, or `cancelled` (also rejects the
  application), or `no_show`.
  - `VisitController::propose()` (either party; date ≥ today; allowed
    from none/proposed/scheduled/no_show, never from completed/cancelled;
    every new date clears reminder/ready flags and any QR/PIN).
    `accept()` only by the non-proposer.
  - **Reschedule**: proposing while `scheduled` stores
    `previous_scheduled_date`, logs `visit_reschedule_requested` and
    notifies; a counter-proposal during it keeps that original date;
    the other party can Accept, counter, Cancel, or **Decline**
    (`declineReschedule()` → back to the original date, logs
    `visit_reschedule_declined`, notifies; refused if that date has
    passed). First-time proposals have no decline (countering is the
    decline).
  - **Completion**: influencer `generateCode()` (once the date is
    reached; 48-char QR token + 4-digit PIN, 10-minute shared expiry);
    brand `complete()` with token or PIN (`hash_equals`, throttled 10/min
    per user, and 5 misses burn the current code — cache-counted per
    visit+expiry).
    QR generated/scanned client-side (`qrcode.js`, `jsQR.js`, loaded once
    in the layout `<head>`). Scan frame: square `aspect-ratio` wrapper,
    `object-fit: cover`, and `-webkit-transform: translateZ(0)` on the
    `<video>` itself (iOS black-video bug; fine here because the video
    has no competing transform).
  - **Advertisement content approval** (only when `collaboration_type ===
    'advertisement'`): after completion the influencer `submitContent()`
    (link and/or note) → brand `reviewContent()` approve /
    changes_requested → resubmit. Events + notifications for each step.
    Rating is independent of content approval.
  - **Mutual rating**: yes/no each side, once, after completion; **blind
    until both have rated** (`isMutuallyRated()` gates both reveal and
    scoring). Badges: `reputationBadge()` null below 3 rated visits,
    silver "Trusted" ≥70% with ≥3, gold "Top Rated" ≥90% with ≥10.
  - **Sheets** (all `menu-box-modal`, fetched from `GET /visits/{id}`):
    `visit-schedule-sheet`, `visit-complete-sheet`, `visit-content-sheet`,
    `visit-rate-sheet`, included on `/offers`, `/applications` and chat.
    `openVisitSheetForId()` dispatches by status (completed → content
    sheet if this viewer has a content action pending, else rate sheet).
    All date pickers there have `min` = today.
  - **Scheduled commands** (registered in `bootstrap/app.php`
    `withSchedule()`): `visits:send-reminders` daily 09:00 (day-before to
    both parties; day-of "ready" to the influencer; idempotent via
    `reminder_sent_at`/`ready_notified_at`) and `visits:flag-no-shows`
    daily 01:00 (scheduled + date passed → `no_show`, application stays
    accepted, party-agnostic event title). **Running since 2026-11-17 (see Open
    items).**
  - `php artisan demo:seed-visits` — one-off demo-data command (randomizes
    visit states for accepted applications without one). Never run yet.
- **Notifications** — `app_notifications` table / `AppNotification`
  (not `Notification`: Laravel's `Notifiable` owns that name).
  `AppNotification::send()` is the single creation path, called from
  every decision/visit/content trigger above (visits: proposed,
  scheduled, cancelled, reschedule requested/declined — not completed,
  which happens face to face); message notifications for
  the same conversation update the recipient's latest row in place
  instead of piling up. `NotificationController::poll()`
  (`/notifications/poll`) rides the one global `app-theme.js` interval
  that also drives the footer Chats unread icon. **Live banners were
  scrapped** (web push replaces them when the app is closed — see
  "Web push" below); the chat chime remains (`chime-chat.mp3`, silent on
  that conversation's own open thread; files are present in
  `public/gfx/sounds/`). History page `/notifications`: 20 most recent,
  colored per `historyColor()` (red decline/cancel/no-show/reschedule-
  declined, green accepted/content-approved, blue scheduled/reschedule-
  requested/reminders/content steps), tappable per `isHistoryClickable()`.
- **Public profiles** `/{username}`: hero uses the uploaded photo
  (gradient fallback). Influencer: bio, cities, socials + followers,
  stats (completed collaborations / collaboration score / reply time),
  completed-campaign grid, "Offer" button for brands. Brand: business,
  location, stats, active-campaign grid tappable by influencers (apply
  sheet). Self-view is read-only.
- **Cache-busted assets**: every local `public/gfx` script/style in the
  layout goes through `asset_v()` (`app/helpers.php`, autoloaded — run
  `composer dump-autoload` after editing it) → `?v={filemtime}`.
- **Service worker cleanup**: `app-sw-cleanup.js` (both layouts, incl.
  admin) unregisters every SW **except `/push-sw.js`** + clears caches,
  and stubs `navigator.serviceWorker.register` (only `/push-sw.js` gets
  through) so AppKit's own registration can't throw. The push worker
  must never get a `fetch` handler or caches — a fetch-intercepting
  worker is what once broke Turbo on iOS.
- **Web push** (per device, opt-in): `minishlink/web-push`, VAPID keys
  in `.env` (`VAPID_PUBLIC_KEY`/`PRIVATE_KEY`/`SUBJECT` → `config/
  services.php` `webpush`; blank = disabled; rotating them orphans every
  subscription). `push_subscriptions` (upsert by endpoint — one account
  per device at a time). `AppNotification::send()` → `deliverPush()` →
  `WebPushService::sendToUser()` (after the response via `defer()`,
  inline from console commands; skips suspended users; deletes expired
  endpoints). Messages share a tag per conversation. Client
  `app-push.js` (`window.AppPush`): App Settings toggle, one-time
  dashboard prompt `components/push-prompt-card` (only while permission
  is "default"; "Not Now" is per device), iPhone-in-Safari shows an Add
  to Home Screen hint instead (iOS push needs the installed app).
  Logout deletes that device's row (session `push_endpoint` + `Logout`
  listener in `AppServiceProvider`); re-login re-attaches it only for
  users who opted in on that device (localStorage). Manifest is the
  dynamic `/manifest.webmanifest` route (name from `APP_NAME`; icons are the
  "CE" app icon set from the user, 2026-12-18: `public/favicon.ico`,
  `apple-touch-icon.png`, `icon-192/512(-maskable).png`; the iOS app's is
  `Assets.xcassets/AppIcon.appiconset`, one 1024px image). **The iOS icon's E
  and bottom glow follow the accent** (user request 2026-12-18): alternate
  icons `AppIcon-<accent>` (lime = main) made by
  `clients/apps/ios/scripts/accent-icons.php` from the base icon and
  accents.ts (rerun when either changes), listed in project.yml
  `ASSETCATALOG_COMPILER_ALTERNATE_APPICON_NAMES`; `AccentIcon.follow()`
  only when App Settings → "Apply to app icon" is ticked (off by default,
  user decision 2026-12-18; otherwise the lime icon), on becoming active (iOS shows its own note on each
  change; skipped under screenshot flags). The web's installed icon cannot change. Tests swap in
  `Tests\Fakes\FakeWebPushService`; `phpunit.xml` blanks the keys.

## Gotchas of the Blade/AppKit screens

- **Sheet bottom spacing**: vendor zeroes `.menu .content` bottom margin;
  `app-theme.css` (end of file) restores 20px globally, and the last
  element of each sheet also carries its own `mb-3`. If a sheet with a
  fixed `data-menu-height` gains spacing, raise the height too or it
  clips. Check new sheets at authoring time.
- **Turbo Drive**
  - `.menu-hider` is created as a sibling of `<body>` by vendor JS;
    `app-theme.js` moves it into `#page`. Keep.
  - Vendor's sheet-close leaves `transform: translateX(-0px)` on
    `.page-content`/`.header`/`#footer-bar`, which breaks fixed children —
    `app-theme.css` forces `transform: none !important`. Keep.
  - Page-specific inline scripts re-run on every visit.
    `app-turbo-once-patch.js` makes their `DOMContentLoaded` listener
    `{once: true}` via a call-stack check that can misfire onto other
    pages — so **every page script must null-check its root elements and
    bail out first**, and null-guard every lookup before use.
  - Every page-specific `setInterval` (and window scroll/resize listener)
    must be cleared on `turbo:before-render` (`{ once: true }`). The
    global footer/notification poll is the one deliberate exception
    (registered once inside `app-theme.js`'s one-time guard).
  - Never set `transform` (e.g. `translateZ(0)`) on anything vendor
    positions with `transform` (`.menu`, `.menu-box-*`); for a GPU layer
    use `opacity: .999 !important`.
  - Never close one sheet and open another in the same tick — just call
    the next sheet's open function (it deactivates the current one), or
    `Turbo.visit()` away.
  - `app-turbo.js` strips `.menu-active` from every sheet/hider on
    `turbo:before-cache` so cached snapshots never contain an open sheet.
    Keep.
  - Vendor/library `<script src>` belongs in `layouts/app.blade.php`'s
    `<head>` (loaded once, deduped by Turbo), never inside an included
    component (re-inserted async on every visit → races). Exception:
    genuinely single-page libraries (Leaflet on Discover, Splide on
    Campaigns).
  - `app-swup-disable.js` (loaded between `bootstrap.min.js` and
    `custom.js`) replaces `window.Swup`/`SwupPreloadPlugin` with no-ops:
    AppKit's bundled Swup router was hijacking the same link clicks as
    Turbo and throwing on the missing `#preloader`. Keep the load order.
- **Blade**: never mix `@php(...)` and `@php … @endphp` in one file; never
  write a literal `@word` in any comment in a `.blade.php` file (Blade
  compiles it).
- `EnsureProfileCompleted` redirects silently — never add an `app_error`
  flash to it (it fired repeatedly under concurrent requests). The
  notification poll route is allowlisted there and the footer is hidden
  during onboarding.

## Never seen in a live browser before it was retired

- **Needs a live browser pass** (code/test-verified only): the desktop
  shell at real widths (sidebar, flush footer, 600px sheets, grid column
  counts); offer-edit 3-step wizard; new card grids (Campaigns, Offers,
  Applications); dashboards' responsive layout; two-step apply/invite
  sheets incl. native date `min`/`max`; Accept/Decline/Chat sheet states
  on both sides; username onboarding step; brand onboarding; all four
  visit modals across their states (schedule incl. reschedule/decline,
  complete incl. **QR camera scan on a real device**, content submit/
  review, rate); `offer_accepted` card → detail sheet from chat; action
  pills; Account Settings username edit; App Settings page; admin
  screens; sheet bottom spacing (global 20px + per-sheet `mb-3` may now
  look doubled — drop one if so).
- No "Upcoming Visits" block on the brand `/applications` page (only the
  influencer side has one) — deliberate scope call, worth revisiting.
- Deferred/not started: mentions/tagging (`@` reserved), auto-waitlist
  (notify when a slot frees), no-show score penalty.

