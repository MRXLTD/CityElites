# Influencer — Project Context

Read this fully before doing any work. It is the persistent memory for this
project across chat sessions.

**Maintenance convention:** this file is *current state + standing rules*,
not a build log. When a feature lands or changes, edit its entry in place.
When a bug is root-caused, add one terse rule to "Standing gotchas" and drop
the debugging story. Never append an "Nth round" section. The file was
consolidated on 2026-08-19 (from ~4,350 lines) and again on 2026-10-01 (from
~2,400) — the full older text, including every original rationale and
root-cause narrative, is in git history (`git log -p CLAUDE.md`) if you
ever need the "why" behind a rule.

**Latest handover:** `docs/handover/HANDOVER-2026-12-18.md` (uncommitted
state, live changes, next steps) and `docs/handover/CONTINUE-PROMPT.md`.

## What this is

A marketplace connecting hospitality/lifestyle **Brands** with verified
**Influencers** for collaborations paid in comped experiences or the brand's own
terms (cash deals are off for now). Brands post **Campaigns**, each holding one or more bookable
**Offers** (a date/collaboration-type/payment/reach combination).
Influencers who meet eligibility criteria apply (or brands invite them),
the parties chat, agree a visit date, and the brand scans the influencer's
Member card (or a PIN) on site to complete it; both then rate each other. Two
collaboration types: **Advertisement** (brand-scripted; content needs brand
approval after the visit) and **Review** (influencer has creative
control). Premium/selective positioning — explicitly NOT a coupon app.

The original product spec came from ChatGPT planning conversations and
isn't stored in this repo — ask the user if you need it.

## Rebuild direction (decided 2026-11-17) — read before planning any UI work

Everything below this section describes the **current (legacy) build**. A
full front-end rebuild is agreed; do not invest in the AppKit/Blade UI
beyond bug fixes. **Phase 0 landed 2026-11-17** (details below).

- **Plans (private claude.ai docs):** audit
  `https://claude.ai/artifact/ApUzMkCfiYAYMQGqr3iGbB`, blueprint (decisions,
  modular skeleton, escrow, roadmap)
  `https://claude.ai/artifact/4Y3n98E8YSDdBLD6ycjHVY`. Design mockups:
  phone `.../LgmdvfutaTafccbnFeugkg`, desktop `.../F7q3FQQrs4ER1YkP5DG2uc`,
  remaining screens `.../412bpFVtPE7GMdxJKFCr8v`.
- **Design status (2026-11-19):** "app-ified" Rawtracks. Default theme
  **`rawtracks`** (dark: black, lime `#f1fc00`, Plus Jakarta Sans headings at
  500 (was Space Grotesk, then 300; user decisions 2026-12-18, web and iOS:
  token `displayWeight`, which every `.font-display` line follows on the web
  and `displayFont` on iOS (bundled Medium face)),
  Inter body (was Heebo; user decision 2026-11-20), uppercase tracked labels) + **`rawtracks-light`**; shapes are
  Apple's iOS shape rules, web and iOS (user decision 2026-12-18,
  "follow all iOS guidelines"; ended the sharp-corner trial): controls are
  capsules (`control` = 9999px: buttons, single-line fields incl. the file
  field, segmented controls, filter chips); containers (cards, sheets,
  lists) and multi-line text (web `TextArea`, iOS `FilledField(multiline:)`)
  are rounded rectangles (`lg`); nested shapes stay concentric; iOS draws
  continuous corners. `pill` is for tags and counts; circles (icon buttons, dots,
  accent swatches) use the `round` radius token, round in every theme but
  studio. The phone tab bar (and its active tab) also uses `round`: always a
  rounded glass pill (user decision 2026-11-20). The member card (`MemberPass`, its skeletons) uses `member`, always
  rounded like a real card (user decision 2026-11-20). Club/studio themes kept for the
  gallery. **Three layouts** in `AppShell` (breakpoints md 768 / lg 1024):
  phones = floating glass pill tab bar (+ floating Scan for brands); tablets
  = 96px icon rail; desktop = 256px sidebar with a secondary item
  (Settings) and the account card. `PageHeader` = iOS large title that hands
  over to a compact blurred bar (back button, centred title, `BarButton`
  actions). `Sheet` = drawer (dims and blurs the page behind, `.ch-overlay`) with grab handle + drag-to-dismiss (centred
  dialog at lg), `footer` slot for the CTA. `ToastProvider`/`useToast` =
  top banners (the feedback pattern). iOS `SegmentedControl` and `Switch`,
  filled `TextField`, `Card tone="list"` = inset grouped list, `Stat` tiles,
  `MapView` (Leaflet + OSM tiles, always greyscale (user decision
  2026-11-20; pins keep the accent), also inverted in dark), `AccentPicker`.
  `Avatar` is always a full circle (user decision 2026-11-24; `round` token):
  sm 48px, md 64px (list rows), lg 112px / 144px from md (profiles, Me).
  **Appearance**: `ThemeProvider` mode auto/light/dark + accent swatch
  (`packages/tokens/src/accents.ts`, 11 incl. lime default; per-scheme
  fill/text values, contrast-tested) applied as CSS-var overrides; saved to
  the account via `PATCH /api/v1/me/preferences` (`theme_mode`,
  `accent_color` in `User::ACCENT_COLORS`, `notification_sound_enabled`).
  **The look belongs to the account only (user decision 2026-12-18):**
  nothing is kept in the browser (old `collabhub.appearance*` keys are
  deleted on load). `SpaController` writes the signed-in member's
  `<meta name="appearance" data-mode data-accent>` into the page (first
  paint is theirs; `Cache-Control: no-cache, private`); guests get none.
  `AppearanceFollowsAccount` (App.tsx, every route incl. the site pages)
  calls `useTheme().setAppearance()`: the account's values when signed in,
  `null` = the default look (dark + lime) once signed out. App Settings
  shows a pick at once and reverts to the account's on a failed save.
  Test `AppearanceTest`; journey `bin/browse run appearance-v2`.
  **Restored from the original app** (2026-11-19): Discover map (phones/tablets:
  sticky at the top, the list slides over it and its opacity follows the scroll
  over the map's height, `useMapFade`; desktop: the page is exactly one screen
  tall (`lg:h-dvh lg:-mb-10` cancels the shell padding), the map fills its side
  and only the list column scrolls) + Sort (near
  me/newest/oldest, device location → saved city fallback banner) + Show
  ("For you" first and selected by default, then All; user decisions; words
  "For you"/"By invitation" since 2026-12-18) + niche pills (For you: All
  niches + the member's own (`/me` `niches`); All: every niche); cards never
  say "Eligible": an ineligible invitation gets a neutral glass "By invitation"
  tag, greyscale photos and a muted map pin (`PhotoCard tagTone="neutral" muted`), others may
  show "New"; invitation detail as a drawer over
  Discover (`/discover/:code`); Home dashboard (stat tiles, next booking, "new
  for you this week", recommendations); updates (the Inbox's second tab, see
  "Inbox"; `GET /api/v1/notifications`, `POST .../read`; v2 changes notify
  the other party via `Listeners\NotifyParties` on `CollaborationTransitioned`);
  App Settings (`/settings`: appearance, dark toggle, accent, push toggle via
  `/push-sw.js` + `/push/subscriptions`, message chime); Me as an iOS
  settings list. Invitations API now has location lat/lng, niches, created_at;
  `/me` has accent, chime, image_url, home city, push_key.
  **Restored, round 2** (2026-11-19): Account (`/me/account`; API
  `GET|PATCH /account`, `POST /account/photo` (500² centre crop),
  `PUT /account/socials`, `POST /account/email` + `/email/verify`
  (EmailChangeService OTP); no username changes (user decision
  2026-12-18, PATCH ignores it); leaving: see "Leave and Support" under
  Joining). Public profiles
  (`/{username}`, `GET /profiles/{username}`, public since 2026-12-18:
  guests get the site menu in the shell, "Log in" as the shell action, no
  top bar (`PageHeader bar={false}`) and the "Collaborate with me/us"
  marquee as a full-width strip flush to the bottom edge (`CollaborateStrip`
  in AppShell's `footer`; the phone tab bar sits above it) → `/join/brand` or
  `/join`; hides suspended and paused) with standing from `Domain\Collaboration\Reputation` (legacy
  rated visits + v2 ratings; Trusted ≥70%/3, Top Rated ≥90%/10), badges on
  Desk requests, booking creator cards and Discover/brand. Brand invites a
  creator from the profile (`POST /house/invitations/{offer}/invite`, with
  date + location pickers). Blind mutual rating (`POST /collaborations/{id}/
  rating`, after check-in; `rating.{mine,theirs,revealed}`) and reschedule
  (`/reschedule`, `/reschedule/accept`, `/reschedule/decline`; proposes
  another open slot of the same offer; actions `reschedule`,
  `accept_reschedule`, `decline_reschedule`, `withdraw_reschedule`, `rate`
  come from `availableActionsFor`). Chat: booking event cards between
  messages (with an accent pill when it needs you), attach sheet (photo,
  file pdf/office/txt/csv/zip ≤10MB stored with original name and served as
  a download, device location as an OSM link card), message edit UI.
  Brand invitation edit drawer (all fields incl. campaign description) +
  cover upload. Notifications for reschedules and revealed ratings.
  Journey: `bin/browse run restored-v2` (reseed after).
  **Brand locations** (2026-11-20): `/house/locations` (House → Locations;
  the Desk "Finish setting up" banner) — map, list, remove (never the last,
  never one an invitation or open v2 booking uses: `BrandLocation::isInUse()`),
  add by LocationIQ search. API `GET|POST /house/locations`,
  `GET /house/locations/search?q=` (throttle `geocode`),
  `DELETE /house/locations/{id}`; a location is added by the `place_id` of a
  result cached server-side for that brand (30 min), so coordinates never
  come from the client. Photo + ≥1 location completes the brand
  (`BrandProfile::completeIfReady()`, also after an Account photo upload).
  Legacy `/onboarding/location*` now redirects here (no legacy page is served
  any more). Sandbox: `LOCATIONIQ_FAKE=true` returns canned Lisbon/Porto
  addresses; journey `bin/browse run locations-v2`.
  **Creator cities** (2026-11-20): Account → Cities, 1 to 3 in order, first =
  home (Discover's fallback when location is off); search the local GeoNames
  `locations` table by name prefix, largest first (`GET
  /account/cities/search?q=`, LIKE wildcards escaped), save with `PUT
  /account/cities {ids}`. Journey `bin/browse run cities-v2`.
  Navigation to a new page scrolls to the top (Shell effect on routeKey,
  skipped for POP/back).
  **Content review** (2026-11-20): an advertisement's delivery can be sent
  back (`POST /collaborations/{code}/changes {note}`, brand only, action
  `request_changes`; a review cannot, `advertisement_only`): delivered →
  checked_in with `changes_note`/`changes_requested_at`, the creator
  resubmits (sheet prefilled; `delivery_rounds` counts), notifications both
  ways, note shown in the timeline and admin. Resource adds
  `content_approval`, `changes{note,at,open}`, `delivery.rounds`; both sides
  now see the delivered link/note. Journey `bin/browse run content-v2`
  (Leo's delivered "Wine pairing night" fixture).
  **Attendance type** (2026-11-20, for events): third `collaboration_type`
  (`attendance`) next to review/advertisement; the brand's check-in scan moves
  the booking straight to `completed` (no delivery/approval; rating still
  open; `Collaboration::isAttendance()`). Uses ordinary slots, reschedule
  stays. Builder chip + admin offer select; legacy Blade wizards untouched.
  **Any time** (2026-11-20): a slot's time is optional. Builder/House date
  rows have a date field and an optional time field (`slotFields()` in
  `features/src/format.ts`); a time is sent as ISO with the browser's offset
  and stored in UTC (app timezone is UTC; never send a bare local
  datetime); no time → API `any_time: true` with the bare day, stored
  `offer_slots.any_time` with `starts_at` = 23:59 UTC that day (so "today",
  isPast and no-show sweeps still work; an any-time day may be today).
  Every API slot/event exposes `any_time`; always show slots through
  `formatSlot(iso, any_time)` ("Sat, 5 Dec · Any time"; any-time days are
  read in UTC so they never shift a day).
  **Booking rules (2026-11-20):** every collaboration needs a slot (request
  and invite refuse none: `date_required`); a brand cannot invite into a
  full slot (only creators join a waitlist); accept is refused once the
  slot has started; the hourly sweep also drops reschedule proposals whose
  date has started (`reschedule_lapsed`). The receiver of an undecided
  request gets Decline, never Cancel. List tabs show count bubbles from
  `GET /collaborations/counts` (same scopes as the list, past not counted;
  `SegmentedControl` option `count`).
  **Booking reminders** (2026-11-20): `collaborations:send-reminders`
  daily 09:00 (next to the legacy `visits:send-reminders`): confirmed
  bookings whose slot is tomorrow notify both sides, today the creator
  ("show your pass"); once each via `reminder_sent_at`/`day_of_notified_at`
  (claimed with a conditional update), cleared when a reschedule is
  accepted; shown on the admin booking page. Type `v2_reminder`.
  **Desk figures** (2026-11-20): `GET /house/desk` adds `insights`
  (v2 bookings only): total reach (each booked creator once, their whole
  audience), approval rate (brand's own confirm/decline events on
  creator requests), `response_minutes` (reply time in collab threads, the
  legacy HasReplyTimeStat rule), requests in 7 days, completed, top
  invitation (most collaborations). Desk shows them under "How it's going"
  plus Top invitation.
  **Inbox = Messages | Updates** (user decision 2026-12-23, web and iOS, both
  sides): there is no bell, Activity page or Recent activity block any more.
  Updates = `AppNotification::scopeUpdates()` (everything but `message`
  rows); opening the tab marks them read; `/inbox?tab=updates` (old
  `/activity`, `/notifications` go there). One badge: `GET /inbox/summary`
  `{unread (sum), messages, updates}`; the chime follows `messages` only.
  **My Card** (2026-11-20): creators' shell action (where brands have Scan)
  opens `/card`, a full-screen member card (`MemberPass` in ui, rendered in
  a portal because the page transition's transform traps `fixed`; wake
  lock). `GET /me/card`; the QR holds `url('/'.code)` (MXXXX); the profile
  API accepts codes and the SPA replaces the URL with the username; a phone
  camera follows the link.
  **No PIN any more (user decision 2026-12-18):** creators only show the
  card; the brand scans it or types the card number on Scan (checked by
  `isCardNumber()` in format.ts before any lookup; `GET /house/scan/{number}`
  accepts the 8 digits, error `pass_invalid_number`; check-in `typed: true`
  records method `card_number`). The PIN route stays for older builds.
  **Booking page = the invitation's look** (user decision 2026-12-18, web and
  iOS): photos, brand, title, status, When/Where (map link)/Guests/Type,
  actions, description, brief, What you receive; the booking API's `offer`
  carries images/description/brief/rewards, `location` lat/lng. Creators see
  no timeline or note. Change date is dimmed when no other date is open.
  Home's four tiles open their lists (web `/bookings?scope=`).
    **The card is the visit pass (user decision 2026-11-20):** no per-visit QR
  passes any more. "Show card" (booking, Home) opens `/card` (old
  `/bookings/CXXXX/pass` redirects there). Brand Scan reads the card
  (`memberCodeIn`) → `GET /house/scan/{member}` (who + their confirmed
  bookings with this brand today; changes nothing) → confirm screen (photo,
  "check that this is the person") → `POST /house/scan {collaboration_id,
  card}` → `CollaborationMachine::checkInByCard()` (card must be that
  booking's creator, on the day). Fallback: a per-booking PIN, unchanged
  rules (10 min, throttled, burns after misses) — the creator taps "Show
  PIN" beside "Show card" on the booking and on Home's next booking
  (`PinAction`; **never on the card screen**, user decision 2026-12-17, iOS
  too) →
  `POST /collaborations/{code}/pass` returns `{pin, expires_at}` only;
  brand picks the arrival + types it (`POST /house/scan {collaboration_id,
  code}`). The `checked_in` event payload records `method` card|pin.
  `pass_token` is no longer written. Journey `bin/browse run scan-card-v2`
  (stubs BarcodeDetector on the fake camera). Finishes (10, `tokens/src/cardFinishes.ts`, contrast-
  tested, list mirrored in `User::CARD_FINISHES` and checked by a test) and
  shimmers (matte/sheen/holo/glitter, CSS in ui styles.css) are saved as
  `users.card_finish`/`card_shimmer` via `PATCH /me/preferences`; picked in
  Card Settings (`/me/card`, a row on Me; live preview + Open My Card), not
  App Settings. Absolute full screen
  (Fullscreen API where allowed; leaving it closes), any tap dismisses.
  Shimmer follows the device tilt (`useTiltLight`, deviceorientation;
  iPhone permission asked on the My Card tap) and animates by itself on
  static devices. Card number = `users.card_number` (`User::cardNumber()`,
  `newCardNumber()`; user decision 2026-12-18): first block = two random
  digits in a random pattern 1212/1111/1122/2211/2121 (first digit never 0),
  then 3 random digits and a Luhn check digit (`isCardNumber()`); shown as
  two blocks of four; never the M-code. Migration `2026_12_18_120000`
  reissued every existing number.
  **Creator statuses and card styles** (user decisions 2026-12-18):
  Member / Insider / Club / City Elite, `Reputation::RULES` (every rule
  must hold, recalculated each time, so it can drop): Insider 5+ counted
  (mutually rated) collaborations, 80%+ positive; Club 15+, 88%+, 5+
  different brands; City Elite 30+, 95%+, 10+ brands, no no-show in 12
  months, a counted collaboration in the last 6 months. **Brand levels**
  (2026-12-23, "keep them variable"): rows in `brand_levels`
  (`Domain\Collaboration\BrandLevel`, max 8), edited by an owner at
  `/admin/brand-levels` (Members → Brand levels; name, order and every rule: rated visits, positive %,
  different creators, months without a cancelled booking, months active);
  seeded Member / Patron / Signature / City Elite. Nothing else depends on
  them yet (no perks). `Reputation::forBrand()` answers `label` and
  `badge.top`; clients show those, never their own list of names. An admin
  can fix a brand's level on its user page, as for creators. The card prints
  the status top right (`/me/card` `tier_label`; City Elite prints "Elite").
  `Domain\Collaboration\CardStyle`: finishes and shimmers unlock by status,
  each status keeping those below: Member Standard + Matte (no shimmer
  block); Insider Rose gold, Desert, Glacier + Sheen; Club Emerald,
  Bordeaux, Sapphire + Holo; City Elite Black (white ink, accent glow bottom
  right, token `glow`), Gold, Platinum + Glitter. **An admin can fix a creator's status**
  (admin user page → Status: Automatic or one of the four; user request
  2026-12-18): `influencer_profiles.status_override` (+ `_at`, `_by`),
  applied in `Reputation::forCreator()` via `withOverride()` (keeps
  `earned` and `set_by_admin` for admin), so the card, finishes, profile and
  Instant Book all follow until set back to Automatic. Members never see that
  it was set (`Reputation::forMembers()` on the profile API). Route
  `admin.users.status.update` (`/creator-status`; `/status` is the account
  approval). Test in `AdminBookingsTest`. A pick above the status is
  refused by `PATCH /me/preferences`; a member who drops keeps the pick in
  the DB but the card shows Standard/Matte (`CardStyle::shown()`). Card
  Settings groups finishes by status ("Your status" / "Reach
  X"), locked ones dimmed, never lock icons (user decision). iOS launch
  flag `-screenshot.status member|insider|club|city_elite` (sample card).
  Card follows the screen orientation (`portrait:`/`landscape:`; denser on
  short screens) and fills the app, never the browser's full-screen mode.
  The card is sized to its stage (ui `card-stage` = size container,
  `card-fit*` use `cqh`), never the viewport; card-v2 checks it stays whole
  on a turned phone and a short (SE) phone.
  **Status in words** (user decision 2026-11-20; members see the word
  "Status", never "Standing", user decision 2026-12-18): members never see a
  score, rate or "%". `features/src/format.ts` words them: standing
  (New to the club / Building their status / Well regarded / City
  Elite (top rank, named after the product; user decision 2026-11-23), from the Reputation badge tier; seal icon via `StandingSeal`),
  collaborations (spelled out one to nine, digits from 10), replies (from
  `reply_minutes`, the shared `HasReplyTimeStat::averageReplyMinutes()`
  over legacy chats and v2 threads), "An audience of 129K" (K/M kept),
  request welcome. The profile shows Status, Collaborations (the number)
  and Replies (`replyShort()`: <1 hour, <2 hours, <1 day, <3 days, <1 week,
  <3 weeks, 3 weeks+) in one row under Audience (user decision 2026-12-18);
  admin keeps figures.
  **Grids** (user decision 2026-12-18): Discover and profile collaborations
  / open invitations are two columns (`PhotoCard compact` on iOS); Home "New
  for you" is a swipe row of grid-size cards (two and a peek). Next booking,
  Bookings, Inbox and the invitation page stay full width.
  Discover has no search (web and iOS). Card photos are preloaded: the web
  `Carousel` loads every photo once the first has; iOS `PhotoCache`
  (DesignSystem) caches and prefetches a carousel's photos.
  **Card details** (user decisions 2026-11-20): tier as plain text; bare
  QR in the card's ink (`QrCode bare level="L"`, URL upper-cased for
  alphanumeric mode, a version-2 code; dark finishes give inverted codes,
  which the in-app scanner reads). Finishes override
  `--ch-color-on-member-card` (the built CSS reads `--ch-*` directly).
  Glitter = 140 seeded random sparkles (`Glitter.tsx`) lit by tilt/pointer
  via `useTiltLight(ref, on, onLight)`. A bank-card layout was tried and
  reverted; the user will rethink the layout.
  Wording rules from the user:
  "Brand" (never "venue", anywhere: not every brand has a physical location),
  "Card number" (never "member no."), "eligible" (never "qualify").
  Journey `bin/browse run card-v2`.
  **The Club** (2026-11-20, brands; tab "Club", gem icon, `/club`): the
  creators a brand can meet. `GET /house/club` (q name/handle, niche, city
  name prefix, platform, min_audience, sort audience|newest, 24 per page):
  only approved (`account_status` ≥ 2), profile-complete, unsuspended
  creators; standing per item via Reputation (N queries per page, fine at
  this size). Cards open `/{username}` (Invite there). Sandbox creators are
  seeded approved; `bin/browse` login checks `/api/v1/session` (the legacy
  /dashboard turns away status 2). Journey `bin/browse run club-v2`.
  **Layout rules (user decisions 2026-11-20):** top bar 64px with 48px
  buttons; the sticky bar spans the whole page area (`bar-bleed` against
  the shell's `@container`) while Back/title keep to the page column; chat
  header uses an icon button for Open booking on phones. Controls spread
  across the width: SegmentedControls `block`, side-by-side filter groups
  in equal grid columns; pills keep their own width and wrap, never
  stretched to fill a row (user decision 2026-12-18; phones keep scrolling rows).
  Six phone tabs (brands) use `NavItem.shortLabel` ("Invites") and tighter
  tracking. iOS tab sliders are DesignSystem `TabSlider`: iOS 26+ Apple's own
  `UISegmentedControl` on real Liquid Glass with an accent thumb (user
  decision 2026-12-23: the drawn one "feels imitated"), iOS 17–25 the drawn
  frosted one; 40pt, the whole slot taps, a finger slides across. Home's four stat tiles are the small size (web
  `Stat size="sm"`, iOS `StatTile(compact:)`). Bookings rows show the status
  pill (Confirmed in green), never "Show card". The web login has no
  "Request membership" link (joining starts from the site's buttons).
  Disabled buttons stay solid (primary = the accent darkened, never faded;
  user decision 2026-12-18, web and iOS). Top-bar
  text buttons use `Button size="bar"` and status pills `Pill size="bar"`
  (48px, like `BarButton`). Counts on invitations use `countLine` ("One
  request", "None booked"). App Settings has no Dark mode switch
  (the Auto/Light/Dark control covers it). My Card always sits on black
  (`bg-stage`). The landing header is clear at the top and glass once
  scrolled.
  **Invitation gallery** (2026-11-21): 1 to 5 photos, the cover
  (`offers.feature_image`) first, the rest in `offers.gallery` (jsonb, in
  order; `Offer::imagePaths()/imageUrls()/MAX_IMAGES`). Publish takes
  `images` (staged tokens from `POST /house/covers`, or the old single
  `cover`); `PUT /house/invitations/{offer}/images {images: keys}` reorders,
  adds and removes in one go (key = file name stem = staging token; first
  becomes the cover). APIs expose `images` (creator: URLs; brand:
  `{key,url}`). `GalleryEditor` (features/house) in the Builder and on the
  invitation page (make cover, remove, add via the cropper). ui `Carousel`
  (native scroll-snap, dots that are buttons, no arrows) in
  `PhotoCard` and `Cover`, so cards and the invitation drawer swipe.
  `PhotoCard` is a clickable block whose title is the real button (a
  `<button>` cannot hold a scrolling track). Card photos are 16:9 (user
  decision 2026-11-21, the upload crop), Home's row cards `w-64`. Admin offer edit lists the
  gallery (remove ticks, add photos, max 4 besides the cover). Sandbox:
  "Tasting menu for two" has four photos.
  **Profile hero** (2026-11-21; reworked 2026-12-18, user decisions, web as
  on iOS): `PageHeader hero` replaces the large title with the page's own
  block, NOT boxed in a card: photo left and, right of it, name, @handle,
  place, then in the accent creators' `audienceLine` ("An audience of 60.3K")
  or brands' open invitations (`countLine`, plus their location count when
  more than one), then the niches as one caps line joined by " · " (never
  pills: they take too much room). The member's photo, blurred (`blur-lg`,
  a token: only `blur-sm|md|lg` exist) under a `bg-bg/65` tint, runs from the
  very top of the screen under the bar (`bar-bleed`, absolute in the page)
  and fades into the page. Below: the Status / Collaborations / Replies row,
  then Audience. The bar button on your own profile says "Edit" (Invite for
  brands). "House" means a brand's own space, never the platform ("New to
  the club").
  **Navigation** (2026-11-21): booking/request detail has Conversation
  (`/inbox/CXXXX`); Back on booking, request, pass, thread and brand
  invitation pages returns to the previous page (`useBack(fallback)` in
  App.tsx: history when `location.key !== 'default'`, else the list). The
  inbox thread is full width (bar and scroll area to the edges, content in
  the column) and one screen tall from tablets up. The active tab highlight covers the
  whole tab (icon and label) on the phone bar and tablet rail. The brand's Scan action
  stays on `/scan` and closes the scanner. Home "New for you this week" says
  "N invitations". The thread bar's name/photo opens the other party's
  profile (`other.username`). Brands' `/house` opens their own profile, like `/me`.
  **Notifications show current names and photos** (2026-11-21):
  `app_notifications.subject_user_id` (the member a row is about) +
  `subject_name` (the name as written into the title). `AppNotification::
  send(..., $imageUrl, ?User $about)`; without `$about` the photo passed
  identifies the member (it is their current one at send time). The API
  swaps `subject_name` at the start of the title for `User::displayName()`
  and always uses `User::profileImageUrl()` (initials when none), plus
  `subject {name, username}`. Migration `2026_11_21_110000` backfilled:
  v2 rows by booking code, older rows by a counterparty whose name opens
  the title. Updates about nobody use an avatar-sized tile. Journey `bin/browse run round-v2` (reseed after).
  **Still not ported** (parity audit 2026-11-20): collections (grouping
  invitations, collection-level edit, pooled capacity), list sort + status/type filters on
  Bookings/Requests, "You might also like" after a decline/expiry, the
  one-time push prompt card, camera capture in chat attachments.
  **Rules from the admin audit (2026-11-24,
  `docs/audit/ADMIN-AUDIT-2026-11-24.md`):**
  - Deleting an account, invitation or collection always goes through
    `Domain\Collaboration\Removal` (cancels live bookings first so the other
    side is told, moves the waitlist, clears dead notification links, deletes
    chat files). Never `->delete()` a User/Offer/Campaign from a controller.
  - Suspension acts at once: `User::signOutEverywhere()` plus the
    `EnsureNotSuspended` guard (web group; alias `active` on the signed-in
    API). Suspended brands' invitations are hidden and cannot be requested.
    An admin-set password also signs out everywhere.
  - What creators can ask for is `Offer::scopeOpenToCreators()` (live, active
    member, a date ahead); Discover and brand profiles use it. An invitation
    keeps at least one date (API `last_date`).
  - Handles are saved with `InfluencerProfile::syncSocials()`: unchanged
    handles keep their count (never delete and recreate them). One per
    platform, join form included (`AccountController::PLATFORMS`, labels in
    `InfluencerSocial::PLATFORM_LABELS`).
  - Raising a date's places calls `CollaborationMachine::placesAdded()`;
    changing guests calls `Offer::syncPartySize()`.
  - Emails match whatever their capitals (`User::findByEmail()`).
  - Refused actions (CollaborationException and friends) are not logged.
  - **Only approved members use the app** (user decision 2026-11-24):
    `account_status` 2 (`User::isApproved()`, API alias `approved`, error
    `membership_pending`); before that only session, me, preferences, account
    and account deletion answer, and the app shows `PendingScreen`. Test
    fixtures are approved by default.
  - **A visit's "today" is the day where it takes place**:
    `brand_locations.timezone` (set from the coordinates by `Timezones::near()`
    on save), `Collaboration::timezone()/isVisitDay()/visitOn()`. Never use
    `isToday()` or a UTC day on a slot. Tests `LocalDayTest`.
  - Account → Niches (`PUT /account/niches`, 1 to 4: `InfluencerProfile::
    MAX_NICHES`; an invitation also has at most 4, `Campaign::MAX_NICHES`,
    user decision 2026-12-18; migration `2026_12_18_130000` kept the first
    four); brands edit a date
    (`EditSlotSheet`, day and time fixed once someone is booked or waiting).
    A join request's city becomes the home city; its handles are counted
    right away (`FollowerSync::lookupHandles()`), "Count now" in admin.
  - Discover and its drawer are ONE route (`discover/:code?`): two routes
    rebuilt the page under the drawer. Journey `discover-drawer-v2`. The
    shell's scroll reset depends on the page key only.
  - Words: `Status::label()`, `Reputation::words()`, `Offer::REWARD_LABELS`,
    `Offer::COLLABORATION_TYPES` mirror the client's i18n.
  **Follower crawler** (2026-11-20; goal: no misrepresented audiences, no
  typed numbers, always current): our own scrapers of logged-out public
  pages, no third-party APIs (user decision). `app/Domain/Social`:
  YouTube (`/@h/about`, `subscriberCountText`, 3 significant figures; needs
  cookie `SOCS=CAI` or this German server gets the EU consent page), TikTok
  (`__UNIVERSAL_DATA_FOR_REHYDRATION__` user-detail, `statsV2`), Facebook
  (og:description "N followers"; a missing page redirects to login like a
  block does, so a control page decides), Instagram (`web_profile_info`
  JSON) and X (full headless Chromium, `tools/browser/scrape-x.mjs`; the
  user says the count sits in `.max-w-full.text-body.font-normal.text-primary`).
  Instagram and X refuse this server's datacenter IP (IG login wall, X 403 or
  blank page; a newer Chromium (Playwright 1.65.1, Chromium 159) did not help),
  so they are only crawled through a proxy. Provider: **Webshare**
  (user decision 2026-11-20): `SOCIALS_WEBSHARE_USERNAME/PASSWORD/COUNTRY`
  (default us) → `PageClient::proxyUrl()` = `http://{user}-{cc}-rotate:pw@
  p.webshare.io:80` (new IP per request, Instagram) or `{user}-{cc}-{n}`
  with a session (one IP per X render); `SOCIALS_PROXY_URL` overrides it.
  `socials:proxy-check [instagram:natgeo x:nasa]` shows exit IPs and tries
  lookups without saving. **Status 2026-11-20:** the credentials in .env
  (`labsinternational`) are a datacenter list (10 numbered proxies,
  HostPapa/Leaseweb IPs; numbered sessions above 10 give 407): IG 429, X
  refuses. So `.env` has `SOCIALS_PROXY_PLATFORMS=` (empty = IG/X stay
  self-reported) until a residential plan's credentials are in; then delete
  that line, run proxy-check, and check that `{user}-us-{random}` sessions
  work on residential (the docs say so; untested). The X renderer skips
  images/media/fonts, keeps a Chromium profile (`storage/app/socials/
  x-browser`, disk cache for X's bundles, cookies cleared each run) and
  prints wire `bytes` to size the bandwidth plan.
  Free fallback kept: `bin/relay` (any home computer; `--install` starts it
  at login) holds a reverse SSH SOCKS tunnel (`ssh -R 127.0.0.1:1080`),
  `bin/relay-setup '<pubkey>'` (root) creates the locked-down `crawler-relay`
  account, then `SOCIALS_PROXY_URL=socks5h://127.0.0.1:1080`. Schedule: one `socials:refresh` daily 03:00 (proxied platforms are
  skipped while the proxy is unreachable; `--route=direct|proxied` exists
  for manual runs). Plumbing tested with a stand-in SOCKS
  server; IG/X scrapers still untested against live pages (no relay yet). `social_lookups` = one result
  per platform + lower-cased handle; `influencer_social_accounts.verified_at`.
  **Bright Data for Instagram and X** (user decision 2026-12-04, reverses
  "no third-party APIs" for those two): `BrightDataFetcher`, Web Scraper API
  datasets v3 (`POST {base}/scrape?dataset_id&format=json&include_errors=true`
  with `{input:[{url}]}`, Bearer key; a 202 snapshot is polled up to
  `wait_seconds`, then retried later). On whenever `SOCIALS_BRIGHTDATA_API_KEY`
  is set (platforms `SOCIALS_BRIGHTDATA_PLATFORMS`), and it wins over the
  proxy (`PageClient::usesProxy()` is false for them). Billed per successful
  record, so paid counts are reused `SOCIALS_BRIGHTDATA_FRESH_HOURS` (168) in
  the nightly run (`FollowerSources::freshHours()`); daily limits still cap
  spend. Errors: 401/403/429/400/404 stop the platform for the run; error
  records saying dead page/not found/private → not found; else retried.
  Record fields: Instagram `account`/`followers`, X `id`/`followers`; a
  missing account is `{error: "This account doesn't exist", error_code:
  "dead_page"}` (seen live). Live-tested 2026-12-04 (key in `.env`, blanked
  in phpunit.xml): IG ~2s, X ~14s per lookup. `socials:brightdata-check [instagram:natgeo x:nasa]`
  tries lookups without saving. Admin dashboard badges the source. Tests
  `BrightDataTest`.
  **Nobody types follower numbers anywhere** (user decision 2026-11-20:
  join, Account, legacy onboarding/settings, admin all take handles only;
  the join request no longer has `followers`). `InfluencerSocial`'s
  `following_count`/`verified_at` are not fillable: a new or renamed handle
  starts from `FollowerSync::knownCount()` (last good lookup, else 0) via
  the model's `saving` hook; afterwards only FollowerSync writes them (query
  updates). Seeders/test fixtures use `forceCreate`. Account shows "N
  followers, counted on X" when `verified_at`, else "Not counted yet".
  Older rows typed before this keep their number until crawled (on a
  platform not crawled right now, e.g. IG/X while the proxy is off, they
  stay as typed). Socials expose `crawled`/`verified_at`;
  found → count written onto every account with that handle; not found or
  hidden → 0 (back-off 1, 2, 4… ≤30 days); transient error → unchanged,
  retry in 6h; block (login wall, captcha, blank, 429) → unchanged, stops
  that platform for the run. A platform not crawled right now keeps its last count.
  `socials:refresh [--platform] [--limit]` daily 03:00, stalest first,
  per-platform daily fetch caps + 2.5s pacing (`config/socials.php`); a new
  or edited handle is looked up right after the response (model `saved` hook
  → `defer`, 10/creator/hour). Admin user page shows each handle's crawl
  status. Tests: `SOCIALS_ENABLED=false` in phpunit, `tests/Feature/Social`
  fake every request; sandbox `SOCIALS_FAKE=true`. Not built: proof that
  the creator owns the handle (a bio code the crawler checks), crawling a
  join request's handles so admins see counts in the review queue,
  follower history.
  **Follower counts in short** (user decision 2026-12-04): `shortCount()` in
  `features/src/format.ts` — one decimal rounded half up with K/M/B,
  anything that rounds below 1K is "<1K" (945 <1K, 950 1K, 1,949 1.9K,
  1,950 2K, 9,950 10K, 11,550 11.6K, 999,950 1M; tests
  `features/tests/format.test.ts`). Used everywhere a count is shown
  (profiles, Club, Desk via `audienceLine`).
  **Account → Social accounts** = one row per platform (user decision
  2026-12-18, web and iOS): icon, "@", the handle field and a round button:
  accent "+" adds/saves, muted "−" removes a saved handle (and saves). Saving re-counts every handle at
  once (`FollowerSync::crawlCreator`, Bright Data included, 15-min reuse,
  10/hour). Settings show no follower counts (user decision; the profile
  does) (`SocialsSection`). Weekly for Bright Data via its fresh_hours.
  **Profile audience row**: creators' platforms in equal columns across the
  width under the card (icon
  over the rounded count, each a link to the handle's page, `platformUrl()`),
  above Standing/Collaborations/Replies; the top card shows no follower
  counts and the old Socials list is gone. Journey `socials-v2`.
  **Audience = every platform added up** (user decision 2026-11-20):
  `InfluencerProfile::audience()` (SQL: `SUM(following_count)`) for profiles,
  the Club (sort, `min_audience`), Desk reach and the `creator.followers` on
  bookings. Invitation eligibility ("min followers") stays per platform.
  **Platform logos:** outline icons `instagram|tiktok|youtube|facebook|x` in
  ui `icons.ts` (keys = API platform names); `isPlatform`/`platformName` in
  `features/src/format.ts`. Used on profiles, Account, Join and the brand's
  booking card.
  **Admins in the app:** an admin signed in through `/login` (or on any app
  page) is handed to `/admin` by a full page load (`AdminHandoff` in
  App.tsx); the old "Brand tools are on the way" notice is gone. Journey
  `bin/browse run admin-login-v2`.
  **Landing page** (2026-11-20): guests at `/` get `LandingScreen`
  (`features/src/landing`; hero, feature strip, how it works, for
  influencers/brands, positioning — the original landing's content in the
  Rawtracks look; the strip under the hero is ui `Marquee`, the Rawtracks
  text marquee on a looping video, `public/gfx/video/landing-strip.mp4` =
  the Rawtracks demo clip (lime liquid, so black words) as a placeholder,
  replace with licensed footage; the two audience cards sit on Rawtracks
  demo art (`Event-img-8.jpg` creators, `Banner-img-1.jpg` brands, same
  caveat) via ui utilities `on-dark`/`on-lime`, which re-point the colour
  tokens so text and buttons follow whatever the theme); members at `/` get Home; `/join?as=brand` preselects
  brand. Every signed-out screen (login, password forgot/reset, join,
  received, welcome) uses `AuthPage` (features/auth: wordmark top left, one
  unboxed max-w-md column, `long` for join) on ui `bg-auth`
  (black with the backdrop's grey top and accent bottom glows, no photo (user
  decision 2026-12-18, iOS too), on a
  fixed `::before` layer that fills the screen while long pages scroll over
  it, never tiled; not background-attachment, which iOS ignores; dark schemes only, light keeps
  `bg-backdrop`). `--ch-gradient-backdrop` holds TWO gradients, so a
  layered background needs one `background-size` for all layers, not a list. **Builder cover** (2026-11-20): required; `CoverPicker` (features/house)
  + `CoverCropper` (ui: drag, pinch, slider, arrow keys; 16:9) draws the crop on
  a canvas (keeps phone EXIF orientation) and uploads the JPEG to
  `POST /house/covers` → token (cache `house-cover:{token}`, 1 day, per brand);
  publish requires `cover`. `POST /house/invitations/{offer}/cover` uses the
  same picker; both accept optional `crop_x/y/width/height` (source px,
  clamped server-side, `ImageCropService::save()`).
  **Rewards, no cash** (user decisions 2026-11-23; cash is off for
  compliance, the platform is never the middleman for money; never say
  "comp"/"comped"/"complimentary" to members, the word is Experience): an
  invitation has 1–4 rewards, `offers.rewards` jsonb `[{type, details}]` in
  the fixed order `Offer::REWARD_TYPES` = experience, product, gift_card,
  custom, each with the brand's words (≤ `REWARD_DETAILS_MAX` 1000, ≥ the
  description min). `Offer::rewardList()` / `rewardsFrom()`; validation in
  `House\RewardInput` (house API store/update and admin). `payment_type`
  keeps the first type for reference only; `comped_description`,
  `custom_terms`, `cash_*` are no longer read (cash columns cleared by
  migration `2026_11_23_110000`, rewards built from the old fields by
  `2026_11_23_120000`). APIs expose `rewards` (collaborations
  `offer.reward_types`), never an amount. Client `features/src/rewards.tsx`:
  `RewardsEditor` (Builder, edit drawer; Experience on by default),
  `RewardsList` (creator invitation: "What you receive", custom carries the
  not-part-of-any-payment note, gift card "Issued and honoured by
  {brand}"), `rewardsLine()` for cards ("Experience + Gift card"). Admin
  offer edit: one textarea per type (`reward_details[type]`, empty = not
  offered). Legacy Blade wizards (LEGACY_UI only) still say cash. Journey
  `bin/browse run terms-v2`.
  **Page widths:** signed-in pages all `max-w-6xl` (user decision
  2026-12-19); the public site `max-w-7xl`; Sheet `md:max-w-3xl`,
  dialog `lg:max-w-2xl`.
  **Public site pages** (2026-11-23): `/`, `/how-it-works`, `/about`,
  `/contact` share `SiteLayout` (features/src/site): top menu with the
  pages numbered 01–04 and an accent bar under the current one (desktop,
  centred), a two-line accent menu button below lg opening a full-screen
  index in the display face (Escape closes, focus returns); members see
  "Open the app" instead of Log in/Join; accent CTA band (ui `on-action`,
  follows the accent swatch) and a plain footer. Public for guests and members (outside RequireAuth).
  **Site page layouts** (reworked 2026-11-23 after the user found the first
  versions ugly and too close to Rawtracks). Banned on the site: vertical
  text, circular arrow buttons (except the How it works hero slider), square accent tiles over photos, drifting
  photo galleries/marquees (until real member photos exist), giant all-caps
  manifestos, hover photos, an accent bar under the footer. How it works =
  `HeroSlider` (01/02/03 pager at the bottom, round arrow buttons vertically centred at the sides, user decision; the words never run under them), "The path" rows (`ch-focus-list/-row`:
  hovering one blurs and dims the others), three collaboration types as one
  compared panel (content/approval/complete), reward grid, Member card beside
  its text on a dimmed `PhotoBand` (`on-dark` + scrim, readable in every
  theme), standing scale, questions. FAQs always use ui `Accordion` (animated
  unfold, one open at a time, instant under reduced motion). About =
  `PhotoHero`, story, principles, two photo tiles, quote on a dimmed band.
  Contact = the original plain form page (`SiteHero`, aside list). Photo
  carousels have no arrows: the dots are buttons (`photoLabel`).
  **Section labels** on the site are always `<Pill tone="accent">` (the Home
  "By invitation" badge; user decision 2026-11-23), never a line plus caps text.
  **Photos never animate** (user decision 2026-11-23): no zoom on load or
  hover, no parallax, on the site or in app cards; hero slides only cross-fade.
  Blocks live in `site/blocks.tsx`; motion CSS (`ch-reveal`, `ch-progress`, `ch-focus-row`, `ch-fold`, `ch-plus`, utility `ch-outline`)
  in ui styles.css, all off under prefers-reduced-motion.
  **Photos: greyscale only** (user decision): Unsplash, fetched already
  greyscale from the CDN (`images.unsplash.com/photo-{id}?sat=-100&fm=webp`;
  unsplash.com search and its API refuse this server) into
  `public/gfx/images/site/{name}.webp` (`photo(name)`); no brand logos in
  shot; every site `<img>` also carries `grayscale`. Contact form:
  `POST /api/v1/contact` (throttle `contact` 5/hour/IP, always 202, hidden
  `website` honeypot keeps nothing, links a signed-in member) →
  `contact_messages`; Admin → Messages (`/admin/messages`: unread/all,
  topic, search; opening marks read; mark unread, delete; unread badge).
  No email is sent for a message. Journeys `bin/browse run site-v2`
  (reseed after), `site-look` (scrolls and captures each page whole),
  `site-overflow` (fails if a page scrolls sideways).
  **Sticky menus are black glass** (user decision 2026-11-23): top bars, phone
  tab bar, rail and sidebar use `glass glass-bar`, filled by the `surfaceBar`
  token (`#00000080` in Rawtracks dark, the theme's own glass elsewhere);
  other glass (toasts, cards, tags, carousel arrows, chat composer) keeps
  `surfaceGlass`.
  Theme values tinted by the accent (`shadow.glow`, the backdrop tint) are
  written as `color-mix(in srgb,var(--ch-color-action) N%,transparent)` so
  the accent swatch carries through; never a literal lime.
  Gotchas: on phones the brand's floating Scan button is hidden inside
  `/inbox/:id` (it covered Send). The CSS minifier (Lightning CSS) merges
  `backdrop-filter`/`-webkit-backdrop-filter` with identical values and keeps
  only the `-webkit-` one, which Chromium ignores (no blur at all): `glass`
  feeds them from two differently named variables, and
  `apps/web/e2e/glass.spec.ts` checks the computed blur on the built gallery;
  Leaflet markers are `role=button` with the invitation title, so scenarios
  locate cards with `locator('button').filter({ hasText })`. Mockups in
  `design/rawtracks/` (`ref/`, `shots/` gitignored); the theme zip must stay
  out of `public/`. Journey: `bin/browse run shell-v2 --width
  mobile|tablet|desktop`. Legacy Blade pages are not restyled. Not final.
- **Decisions of 2026-12-19 (web and iOS unless noted):** logo = crown
  mark (`public/gfx/images/brand/mark-{crown,bar}.png` masks: crown in the
  accent, bar in the text colour; web ui `LogoMark` left of `Wordmark`, iOS
  `LogoMark` + imagesets `MarkCrown`/`MarkBar` on the splash and login); app
  icons/favicons are the crown set (iOS accent icons remade by
  `accent-icons.php`). The wordmark keeps the space ("CITY ELITES"). iOS
  splash (`SplashView` in MainApp: bold Plus Jakarta (Bold face bundled),
  first word white, rest accent, ≥1 s, fades). Me (web) = your own profile
  (`/me` redirects; its gear opens `/settings`); `/settings` = the list in
  this order: Your profile, Card settings (brands: Locations), App settings
  (`/settings/app`, legacy `/app-settings` too), Member Support, Log out as a
  small link; the same for brands. iOS Me/Inbox/Bookings have no
  title; iOS Home has an "Open invitations" row;
  empty Upcoming offers Browse invitations. Bottom tabs reopen their first
  screen (iOS `generation` ids). Update rows: API `headline` (the member)
  + `action` (rest of the title). Member Support: the app icon as avatar,
  list in the Inbox look. Discover: Near you / Latest / Earliest with a
  caption each; tags "On request" (ineligible) and "Instant". Invitation
  page: eligibility under the title, description, Minimum reach `5.5K+` and
  Guests "You plus N" (hidden at 0), What you receive; "Additional guests"
  0…N, hidden when none allowed; a single open date is preselected. Niches
  editor = chosen pills with × in a field, the rest below, dimmed at 4.
  A crown beside a word inside a `List` is an HStack, never a `Label` (its icon gets a column of its own). Status marks are solid crowns, never a seal/medal (`StatusCrown`; iOS `crown.fill`): City Elite's in the accent. The site's status scale has one on every status; Club cards show every creator's status (`standing.status`; City Elite accent, others Pill `tone="muted"`, a muted white) and two niches + "+N". The Club tab's icon is the crown outline. Own profile
  photo tap = change it; others' = enlarged. Collaborate strip passes
  `?return=/{username}` (login and brand join come back; creator applications
  do not). iOS sizes follow Apple: buttons 50pt (compact 34pt, 44pt tap),
  titles 34/28/22/20/17; TabSlider rows 40pt on glass, a finger slides across them (tap gestures, not Buttons, which would undo a slide). Inbox and Bookings start 26pt down, as Me does; a list's first row has no line above it. Leave's two choices open and shut by height (web `.ch-drawer`, iOS `Collapsible`), never a fade. Splash name in Extra Bold, tight. iOS Bookings (a brand's Requests) and Inbox: the lists page sideways under the fixed slider (user decisions 2026-12-23): DesignSystem `TabPages`, a page-style `TabView`, never a drag gesture (rows would open). The Inbox loads the other tab ahead but marks updates read only once their tab is open.
  **Every signed-in page and public profiles are `max-w-6xl` (72rem, the Desk's), Discover's desktop split included.** Log out is a small plain link everywhere, never a pill (user decision 2026-12-23): under the sidebar's account on desktop, on Settings for phones and tablets (no sidebar). The site's yellow blocks use `Banner-img-1.jpg` as a cover background (`on-lime`). The site's sample card is always Standard lime + Sheen, MEMBER, 0000 1111, in the app card's layout. Card shimmers (iOS):
  tilt follows the screen orientation, milder on dark cards, holo = pale
  foil lines, glitter = 1,800 fine flecks (grey grain on light cards).
  Marquee words bold. Favicon = the crown cropped close (`public/favicon.ico`, 16–64 px). The site's status scale shows the four creator statuses with what earns each; site copy follows card-number check-in, Instant Book and brands joining at once.
- **Architecture:** keep Laravel + PostgreSQL as an API-first backend
  (`/api/v1`, OpenAPI, domain modules Identity/Offers/Bookings/Messaging/
  Payments/Membership/Alerts). New React + TypeScript client workspace
  (`clients/packages/{tokens,ui,api,i18n,features}`, `clients/apps/{web,
  mobile}`). **The iOS app is fully native** (SwiftUI, no web views; user
  decision 2026-12-17, replaces the Capacitor plan): the look and feel of
  the web app (tokens, fonts, accents, glass bars, member card), not a
  pixel copy; native iOS behaviour (sheets, navigation, gestures) wins
  where it fits better. Same `/api/v1` (bearer tokens: login with
  `device_name`). Not Inertia (native apps can't use page props).
  iOS decisions (user, 2026-12-17): body text in Apple's system font (SF
  Pro; Inter stays on the web), headings in Plus Jakarta Sans; the bottom tab
  bar is the system glass tab bar, as in modern iOS apps (not the web's
  black pill). **Minimum iOS 17, every feature on every version**; the look
  may differ slightly by version: iOS 26+ gets Apple's Liquid Glass, iOS
  17–25 frosted glass (blur material + the theme's tint). Version checks
  live only in the design-system package, never in screens. No Mac:
  GitHub repo + GitHub Actions macOS runners build an unsigned IPA; the user installs it with iLoader under a free Apple ID (no
  Apple Developer account for now: apps expire after 7 days, no push
  notifications). The App Store needs the paid account later.
  **iOS skeleton (2026-12-17):** `clients/apps/ios` = XcodeGen
  `project.yml` (the .xcodeproj and Info.plist are generated, not in git),
  `Packages/DesignSystem` (theme, `glassSurface`/`frostedTabBar`, type,
  components; the only place with iOS version checks) and `App/Sources`
  (creator tabs on sample data, App Settings, My Card, a server check).
  `Generated/Tokens.swift` is written by `packages/tokens/scripts/swift.ts`
  during `tokens:build` (Rawtracks dark + light, accents, card finishes;
  it refuses values it cannot convert; CI fails when it is stale). Plus
  Jakarta Sans static TTFs (OFL, Light/Regular/Medium) are bundled in the package. `.github/workflows/
  ios.yml` (macos-26, iOS-path pushes to master) uploads artifacts `ipa`
  (unsigned) and `screenshots` (`scripts/screenshots.sh`, launch args
  `-screenshot.tab`, `-appearance.mode`). Repo variables `APP_NAME`,
  `API_BASE_URL` name the build; unset = "Preview", no server (sample
  data, no login). Strings are inline until en.ts is generated for iOS. Bookings' icon is a
  calendar on web and iOS (user decision 2026-12-18; never a ticket).
  **Signed in (2026-12-17):** `App/Sources/Core` = `APIClient` (snake_case
  JSON, `{error:{code,message}}` → `APIError`), `TokenStore` (Keychain,
  this device only), `Session` (preview/starting/signedOut/offline/
  signedIn; 401 anywhere signs out; the account's theme/accent apply on
  sign-in, App Settings saves them via PATCH /me/preferences), `SessionGate`
  (login, PendingScreen for unapproved, `BrandRootView` for brands).
  Me shows the account + Log out. My Card = `GET /me/card` in DesignSystem
  `MemberCard` (the web's MemberPass: upright, landscape when the phone
  turns; bare QR in the card's ink via CoreImage). Only My Card may turn:
  Info.plist lists portrait + landscape, `Orientation` (AppDelegate mask)
  unlocks while it is open. Screenshot flags `-screenshot.login`,
  `-screenshot.landscape` (simctl saves turned shots sideways).
  **Bookings on real data (2026-12-17):** `Core/Bookings.swift` (Booking =
  CollaborationResource, `BookingsAPI`, `BookingText` = the web's words and
  `formatSlot`); list with Upcoming/Requests/Delivery/Past + counts, booking
  page (actions from `available_actions`; Show card + `PinAction` on the
  visit day), Home figures and next booking. Without a server, the same
  screens run on `Sample.allBookings` (API-shaped JSON). The screenshot
  build is always serverless (`API_BASE_URL=""` in ios.yml); the IPA uses
  the repo variables (set 2026-12-17: City Elites, live server). Flags
  `-screenshot.bookings <scope>`, `-screenshot.booking <code>`.
  **Discover, invitation, Inbox on real data (2026-12-17):** `Core/
  Invitations.swift` (+ `LocationFetcher`; Near me = device, else
  `me.home`), `Core/Messages.swift` (inbox, thread long poll, multipart
  photo/file, location, edit/unsend, private attachments via
  `APIClient.data(sitePath:)`); routes `AppRoute` (`Routes.swift`). Map =
  MapKit greyscale (`saturation(0)`) with accent pins drawn over it via
  MapReader. Discover is laid out as on the web (user decision 2026-12-18):
  no bar, the map across the top 42% (under the status bar), the list's
  rounded sheet scrolls up over it while the map stays put and fades over
  its own height; title, search, Sort/Show and niches are in the sheet (no
  map toggle; screenshot flag `-screenshot.scrolled`). Inbox tab badge polls `inbox/summary` every 20s. Login has no
  app name, a photo across the top fading to black with Welcome back and
  the form at the bottom, always dark (`LoginBackdrop`, asset `LoginPhoto`,
  user decision 2026-12-18; Forgot password keeps `AuthBackdrop`, black with
  the two glows), a show-
  password eye and autocorrect off (iOS changed typed passwords); Forgot
  password is an app screen (`AuthScreens.swift`). **No sign-up in the app**
  (user decision 2026-12-18): joining is on the web only; the login has no
  "Request membership" link, but has "Activate your card"
  (`ActivateCardScreen`, as on the web).
  **Saved passwords sign in by themselves** (user decision 2026-12-18, web
  and iOS): when the password field goes from empty to a whole password at
  once (autofill; a paste does not count on the web) the login is sent
  without a tap. Browse scenarios rely on it (`fill` is one change).
  **Email-code login (2026-12-18, web and iOS):** the login asks for the
  email first (Continue), then a step "How would you like to log in?" with
  "Receive a code" or "Log in with password" (no code is sent unless asked
  for; buttons never share the email page; user decision); `POST /auth/login-code` (always 202, `resend_after` 30 s;
  unknown/suspended addresses get no mail; throttle `login-code` per IP plus
  per member 1/30 s, 10/hour) emails `LoginCodeMail` (code first in the
  subject so phones offer it above the keyboard; a "Log in" button =
  `/login/link/{token}`). `Domain\Identity\LoginCodes`: 6 digits, 10 min,
  5 tries, one-time, HMAC-hashed in `login_codes`, a new code ends the last.
  `POST /auth/login-code/verify {email, code}` and `/auth/login-link
  {token}` answer like `/auth/login` (`device_name` = bearer token). The
  link page signs in only from JS (mail scanners open links), after the
  session check settles; with `?app=<scheme>` (only schemes in
  `IOS_URL_SCHEMES`, the iOS bundle ids) on an iPhone it opens
  `<scheme>://login/<token>` (iOS `Session.open`, `onOpenURL`;
  `CFBundleURLTypes` = the bundle id). Code boxes: web ui `CodeInput`
  (one input, `one-time-code`), iOS DesignSystem `CodeField`
  (`.oneTimeCode`); both sign in at the 6th digit and shake on a wrong one.
  **Forgot password (2026-12-23, web and iOS):** one email with a 6-digit
  code and a link (`ResetCodes` extends `LoginCodes`; `login_codes.purpose`
  login|reset, never interchangeable). Web `/password/forgot` = email → code
  → new password; the link (`/password/reset/{token}`, 60 min) opens the last
  step. `POST /auth/forgot-password` (always 202), `/auth/reset-password/code
  {email, code}` → `{token}` (ends the emailed link), `/auth/reset-password`
  signs in at once (like `/auth/login`; every other sign-in ends): never a
  "log in" link afterwards (user decision). Tests `PasswordResetApiTest`,
  journey `password-reset-v2` (reseed after).
  **Emails share one design** (user decision 2026-12-23): `emails/layout`
  (crown + name on black, `mark-email.png`), via `emails/auth/code` (any
  code), `emails/message` (plain lines + button) or their own view, always
  with a text version (`{!! !!}` there, it is not HTML). Always a Mailable in
  `app/Mail`, never `Mail::raw`; a new one goes into `EmailDesignTest`
  (`EMAIL_PREVIEW_DIR=<dir>` writes each to a file).
  "Log in with password" stays. Mail goes out with the live SMTP settings
  (`MAIL_*` in Admin → Settings). Tests `LoginCodeApiTest`, journey
  `login-code-v2`; the iOS UI journey logs in with the code from the CI
  server's mail log (`TEST_RUNNER_MAIL_LOG`); other scenarios press
  "Log in with password". Browse scenarios can `allow(/pattern/)` an
  expected refusal.
  **Profiles (2026-12-18):** `ProfileScreen` (`AppRoute.profile`), standing
  in words (`StandingText`, mirrors format.ts). The blurred photo behind
  the profile block runs from the top of the screen (under the bar) and
  fades into the page below the block.
  **Creator side complete (2026-12-18):** Account (`AccountScreen`: photo,
  details, username, email code, socials, cities, niches, delete; `Core/
  Account.swift`), Updates in the Inbox (`UpdatesTab.swift`; `ActivityAPI.route()`
  maps a notification URL to an `AppRoute`; `InboxBadge` holds the counts), Card Settings (finish, shimmer,
  live preview; DesignSystem `CardShimmer` = CoreMotion tilt light, sweeps
  by itself without a sensor), Edit profile on your own profile, the message
  chime (App Settings → Sound, `Chime`, ambient). Account pages are
  `AppRoute` cases (`.account`, `.cardSettings`, `.appSettings`,
  `.server`). Booking replies were checked against every live status.
  Screenshot flag `-screenshot.me account|card-settings|profile`, `-screenshot.updates YES`.
  **Creator journey in CI (2026-12-18):** job `journey` in ios.yml starts a
  throwaway server on the Mac (Homebrew PostgreSQL, `php artisan serve` on
  127.0.0.1:8765, `browser:seed --reference=fixture --ios`; the snapshot of
  niches/segments/larger cities is `database/fixtures/reference.json`, `--ios`
  adds Mia's booking to deliver, one to rate and a second brunch date) and runs
  `UITests/CreatorJourneyTests` (XCUITest, target `AppUITests`): login,
  Discover request, today's booking (card, new date), delivery
  and rating, Inbox message, Me pages, log out; artifact `journey-Creator` = a
  screenshot per step (`journey-Brand` for the brand's). The app may use plain http only to local addresses
  (`NSAllowsLocalNetworking`). The simulator build is ad-hoc signed (unsigned
  builds have no Keychain); `TokenStore` keeps the token in memory if the
  Keychain refuses. iOS's Save Password prompt is dismissed by the test.
  **Brand side on iOS (2026-12-23):** `BrandRootView` = Desk, Invitations,
  Requests, Inbox, Me (a phone bar holds five: the Club opens from the Desk).
  `Core/House.swift` (`HouseAPI`, models, `MemberCardCode`) and
  `Screens/House/`: Desk, Invitations + detail + date and edit sheets,
  Builder (full-screen form; says what is still missing), `HouseForms`
  (photos with 16:9 cropper, rewards, niches shared with Account), Scan,
  Club + filters + `InviteSheet` (a creator's profile → Invite), Locations.
  Bookings/Booking screens are shared (`forBrand`, `isBrandSide`). The
  scanner reads each other camera frame as its negative: dark cards print a
  light code, which Apple's reader misses (`CardReader`). CI: `ios.yml` runs
  `CreatorJourneyTests` and `BrandJourneyTests` (matrix; shared helpers
  `JourneyTestCase`; `-journey.scan`/`-journey.photo` stand in for the camera
  and the photo picker). **A push to `ios-check/<name>` compiles and runs
  both journeys without making an IPA**; only `master` makes one. Branch names
  ending in `-macos-15` use that older Mac image, for when GitHub has no
  `macos-26` free (it then drops queued jobs unstarted: rerun the failed
  ones; `-macos-15-intel` compiles but is too slow for the journeys). The
  path filter needs an iOS change in the push.
- **Reskin rules (enforced by lint/tests):** semantic tokens only (no hex,
  raw px or arbitrary values outside the token package); themes are token
  files; headless a11y primitives + thin styled layer; layout patterns not
  pixels; no strings or icons in features; component gallery + per-theme
  screenshot tests; Phase 0 ends with two themes switching live.
- **Product decisions:** pre-launch, test accounts only (data is
  discardable, no migration). English only (translation-ready). Creators
  **never pay**. Cash deals are off for now (see "Rewards, no cash");
  if they return, brand pays creator via **escrow held by a
  licensed payments provider** (Mangopay vs Stripe Connect to be tested; the
  platform never holds funds itself) with cashout after KYC. Businesses
  choose subscription, per-scanned-booking fee, or hybrid (plans are
  admin data). Joining is **request to join** (admin review queue, optional
  invite codes). Company is incorporated in Latvia (lawyer/accountant for
  PSD2, DAC7, ad disclosure). Store listing in year one.
- **Phase 0 built (all additive; nothing in public/ or the legacy UI changed):**
  `clients/` npm workspace (React 19, TypeScript, Vite, Tailwind v4):
  `packages/tokens` (3 themes: club-black, club-light, `studio` proof theme;
  generates CSS vars + Tailwind mapping; contrast tests), `packages/ui` (16
  components, one icon set, ThemeProvider), `packages/i18n` (English
  catalogue, typed keys), `packages/api` (client generated from
  `docs/openapi.json`), `apps/web` (component gallery + sample screen).
  Backend: `/api/v1` (health, me), Sanctum tokens, Scramble OpenAPI export,
  `docs/architecture/collaboration.md` (the v2 state machine and tables).
  Commands: `bin/verify --clients` (lint, types, token tests), `bin/verify
  --e2e` (adds axe accessibility + per-theme screenshot tests),
  `npm --prefix clients run dev` (gallery), `DB_DATABASE=influencer_testing
  DESCRIPTION_MIN_LENGTH=30 DESCRIPTION_MAX_LENGTH=500 php artisan
  scramble:export --path=docs/openapi.json && npm --prefix clients run
  api:generate` after any API change (testing DB and code-default limits keep
  the output the same everywhere; a test fails if the file is stale).
  Chromium for Playwright lives in `clients/.browsers` (gitignored); restore with
  `PLAYWRIGHT_BROWSERS_PATH=clients/.browsers npx playwright install chromium`.
- **Domain core landed (2026-11-17):** `app/Domain/Collaboration/` —
  `CollaborationMachine` is the only thing allowed to change a
  collaboration's status (request, invite, accept, decline, cancel,
  issuePass, checkIn, deliver, approve, sweep); `availableActionsFor()`
  decides what each party can do next and the API forwards it. Tables:
  `offer_slots`, `collaborations`, `collaboration_events`. `collaborations:sweep`
  runs hourly (no-shows, expiry, auto-release). Legacy `applications`/`visits`
  still power the old UI until cutover. Errors surface as
  `{error:{code,message,context}}` (see bootstrap/app.php). API v1 now has
  auth/login+logout, invitations (list/show), collaborations (list/show/
  request/accept/decline/cancel/pass/check-in/delivery/approve).
- **Root cutover (2026-11-17):** the React app now serves the site root: `/`, `/login`, `/join*`, `/welcome/:token`, `/discover*` (Discover; was `/explore` until 2026-11-20, which now 301s via `LinkRedirectController::explore`, stored notification links rewritten by migration `2026_11_20_130000`), `/bookings*`, `/requests*`, `/invitations*`, `/inbox*`, `/scan`, `/house`, `/me`, `/gallery` (list in `routes/web.php`, all in `User::RESERVED_USERNAMES`; a later same-URI Laravel route overrides an earlier one, so never reuse a legacy path). Built assets stay at `/app/assets` (`VITE_BASE=/app/`, router basename empty via `VITE_ROUTER_BASE`); old `/app/...` URLs redirect to the root path. Guests are redirected to `/login`. `demo:v2 seed|remove` creates/deletes tagged `@demo.collabhub.test` accounts on the live DB. `demo:riga seed|remove` (seeded on live 2026-12-04): 18 made-up brands (`@riga.demo.test`, unusable passwords) with 34 invitations across Riga, densest in Vecrīga/Centrs, covering every type, reward mix, follower floor, platform, guests, location mode, date style, gallery size, collections and one paused; checked against the Builder's rules; photos from the Unsplash CDN cached in `storage/app/demo-photos`; remove goes through `Removal` and deletes their photos. Test `DemoRigaTest`.
- **Public codes in URLs (2026-11-20):** no numeric IDs in user-facing URLs. `App\Support\PublicCode`: 5 capital letters, prefix + 4 from `ABCDEFGHJKLMNPQRSTUVWXYZ` (no I/O). Prefixes: **B** brand, **M** creator, **A** admin (users.code), **E** invitation (offers.code), **C** collaboration (collaborations.code — one code for its booking, request AND chat: `/bookings/CXXXX`, `/requests/CXXXX`, `/inbox/CXXXX`). Trait `Models\Concerns\HasPublicCode` fills it on create; routes opt in per parameter with `{offer:code}` / `{collaboration:code}` / `{user:code}` (API v1 and admin users/offers/collaborations). Resources expose `code` next to `id`; the SPA navigates and calls the API with codes only. Still numeric (internal, not in scope): campaigns, legacy applications/conversations/visits, membership requests, locations, slots, messages, push devices. Profiles are **`/{username}`** at the root (React app, members only); `/BXXXX`/`/MXXXX` and old `/members/{username}` redirect there. Old numeric app links (`/bookings/12`, `/discover/7` or `/explore/7`, `/bookings/12/pass`) 301 to codes via `LinkRedirectController` (booking codes only to the two parties). Migration `2026_11_20_100000_add_public_codes` backfilled codes and rewrote stored `app_notifications.url`.
- **Legacy UI retired (2026-11-20):** the Blade/AppKit screens are no longer reachable. `Http\Middleware\RetireLegacyUi` (global) 301s every legacy page to its place in the new app (`/dashboard`→`/`, `/classic/discover`→`/discover`, `/offers*`→`/bookings`, `/applications*`→`/requests`, `/chats*`→`/inbox`, `/campaigns*`→`/invitations` (a legacy offer edit URL → its E-code), `/notifications`→`/activity`, `/account`→`/me/account`, `/app-settings`→`/settings`, `/register`→`/join`, `/forgot-password`→`/password/forgot`, `/reset-password/{t}`→`/password/reset/{t}`) and 404s legacy endpoints. `/onboarding/location*` → `/house/locations`. The code stays as a reference: `LEGACY_UI=true` (set in the bin/browse sandbox and phpunit.xml) keeps it all served, with the legacy profile at `/classic/{username}` and the legacy Discover at `/classic/discover`. Password reset is in the React app (`/password/forgot`, `/password/reset/:token`, API `POST /auth/forgot-password` (always 202) and `/auth/reset-password`; reset emails link there via `ResetPassword::createUrlUsing`). Fortify's POST `/register` is refused on live (`MEMBERSHIP_OPEN_REGISTRATION=false` since 2026-11-24; Settings → Club rules).
- **Creator app preview (was at `/app/`, now root, see above) (2026-11-17):** log in with any
  existing creator account. `packages/features` holds the screens (login,
  Discover, invitation + request, bookings, booking detail with
  accept/decline/cancel/deliver/approve, the QR+PIN pass); `/app/gallery` is
  the component gallery. Built by `bin/publish-app` into `public/app`
  (gitignored), served by `SpaController` for deep links. Auth is the Sanctum
  cookie session (SPA asks `GET /api/v1/session`, POSTs carry the CSRF token
  from `/sanctum/csrf-cookie`). Brand screens, Inbox, membership requests and
  payments are not built yet (Home shows a placeholder for Inbox; brands see a
  "coming" notice).
  The v2 data lives in the live DB, but only the sandbox has v2 demo rows:
  `bin/browse seed` then `bin/browse run creator-v2 --width mobile|desktop`
  drives the whole creator journey (login, request, pass, brand check-in via
  the API, delivery, approval).
- **Brand app at `/app/` (2026-11-17):** same URL space, role-aware
  (`Role` in `apps/web/src/App.tsx`): brand login lands on the Desk. Screens
  (`packages/features/src/house`, lazy chunk): Desk (stats, today's arrivals,
  requests with inline accept/decline), Invitations (live/ended list, detail
  with pause/resume and date management), Builder (one form publishes the
  invitation, its collection and its slots), Requests (scopes incl. today/
  delivery/past; booking detail shows creator evidence), Scan (Member card via
  BrowserDetector/jsQR, confirm, check in; card number typed when it won't scan; persistent Scan action in the shell).
  API: `/api/v1/house/*` (desk, options, invitations CRUD, cover, slots,
  scan), guarded by `account.type:brand`. A brand invitation is still an
  `offers` row + a `campaigns` collection created on publish; slots drive the
  legacy window/capacity columns. **Not built:** team roles and host-only scan
  mode, results reports, shortlists, cover upload UI (API exists), campaign
  edit beyond pause/dates.
  **Admin layout (2026-11-24):** nav = Dashboard ("Needs you" list, counts,
  follower crawler per platform), Requests, Members, Invitations
  (`/admin/invitations`, every brand's, by state live/paused/ended/no dates,
  as creators meet it: `Admin\OfferController::stateOf()`), Collections
  (`campaigns` rows: description, niches, live/paused; the columns only the
  retired app read are not edited), Bookings, Messages, Settings, Log (Legacy
  pages only with LEGACY_UI=true, else 404).
  Times use `admin.partials.when`. Journeys `admin-v2`, `audit-v2`
  (reseed after).
  **Admin access (2026-11-24):** roles owner / manager / support
  (`users.admin_role`, null = owner; `Support\AdminRoles`, by route name;
  give a new admin route its place there; one owner always remains).
  Two-factor (authenticator app, recovery codes) is each admin's choice at
  `/admin/security` (their name in the top bar; it also changes their own
  email, with a 4-digit code sent to the new address via `EmailChangeService`
  and a note to the old one, and password, 12+ characters with the current
  one, signing other devices out; test `AdminOwnAccountTest`); `EnsureAdminAccess` asks for
  it once per sign-in and checks the role; an owner can reset a colleague's.
  **Log** (`/admin/log`, `admin_actions`): `LogAdminAction` records every
  non-GET that ends in an `admin_success` flash, so an admin action must
  flash one; never passwords, codes or setting values.
  **Admin for v2 (2026-11-20):** `/admin/collaborations` (nav "Bookings";
  search by C/M/E code, name; filter status and type) and the booking page
  (code, type, date via `admin.partials.slot-time`, pending reschedule,
  stage timestamps, both ratings with the blind note, history with actor,
  check-in method, new date and reason; messages with photo/file/location
  links, `admin.collab-messages.attachment`). Overrides, each with a
  required reason, through the machine: `adminMove` (another future date
  of the offer), `adminCheckIn` (confirmed or a mistaken no-show →
  checked in; attendance completes), `adminComplete` (checked in /
  delivered → completed), `adminConfirm` (requested / waitlisted),
  `adminRate` (set or clear either rating; event `rating_changed`),
  `adminCancel`; NotifyParties tells both sides (not for ratings).
  Admin offer edit has no timing fields (window/slots mirror the dates via
  `Offer::syncWindowFromSlots()`, shared with the brand API); the Dates card
  lists, adds (date + optional time in the admin's browser zone, sent as
  `tz`), changes places and Instant Book, and removes dates
  (`OfferSlot::activeCount()` 0, never the last). An old invitation without
  dates comes back when it gets one. The collaboration type is fixed while
  bookings are open.
  Slot input normalising lives in `OfferSlot::attributesFrom()`. Admin
  times render as `<time data-local datetime>` (or `option`), localised by
  the admin layout script. User page: Member Card & Standing (code, card
  number, tier, Reputation figures, appearance, chime; finish/shimmer
  editable) and Recent Notifications. Dashboard counts v2 bookings by
  stage; legacy applications sit under nav "Legacy". Delete confirms name
  the booking counts (offer `collaborations()` cascades). Tests
  `AdminBookingsTest`.
  Browser journeys: `bin/browse run creator-v2` and `brand-v2`.
- **Joining (reworked 2026-12-18, user decisions):** `app/Domain/Membership`.
  **Brands register and start at once**: `/join?as=brand` (business name,
  their name, email) → `POST /join/brand` (always 202) emails a 6-digit code
  (`JoinCodeMail`, the login email's look without a button; nothing stored
  but a 30-min cache entry, `BrandSignup`) → `POST /join/brand/verify` opens
  the account (`MembershipService::registerBrand`, approved, no password:
  email-code login) and signs in; the Desk then asks for photo + locations.
  An address that already has an account gets a normal login code instead,
  and the same box signs it in (nobody learns who is a member).
  **Creators apply** with the least we need to check them: name, email,
  city, handles (counted by the crawler; every platform one `HandleRow`,
  the same row as Account → Social accounts: "+" opens an empty one, "−"
  clears a typed one; no platform pills; user decision 2026-12-18), 1-4 niches (first = main). No
  "why", no username (it starts as their first handle, `usernameFrom()`), no
  screenshot field in the form (API still takes `proof`). Table
  `membership_requests`, admin queue `/admin/membership` (approve /
  waitlist / decline with templates or own words, note, reconsider, delete).
  **Approval opens the account at once** and emails `MembershipWelcome`: the
  card drawn in Standard with the card number and an "Activate your card"
  button. **Activate your card** (user decision 2026-12-18: the card number
  alone, no email): web `/activate` and `/activate/:number`, iOS
  `ActivateCardScreen`; on the login's email page "Forgot password?" (left) and
  "Activate your card" (right) are one row of links under Continue, web and iOS (user
  decision 2026-12-18; iOS opens its own screen, never the site).
  `POST /auth/activate {card_number}` signs in once (`users.card_activated_
  at`); only an approved creator's unopened card, within 30 days of the last
  welcome sent (`membership_requests.invited_at`, `AuthController::
  ACTIVATION_DAYS`); `GET /me/card` also sets it (others may have seen the
  number). Misses: 5/hour per IP, 200/hour in all; throttle 10/min; error
  `invalid_card`. The email's button = `MembershipWelcome::activationUrl()`
  = `/activate/{number}?app=<first IOS_URL_SCHEMES>`: on an iPhone the page
  opens `<scheme>://activate/<number>` and the app activates by itself
  (`Session.open`, signed out only), with "Activate on this browser
  instead"; elsewhere the number is filled in and one tap activates (never
  by itself: mail scanners open links). After that: email codes.
  Admin can resend the welcome until the card is used. Older approvals that
  sent a set-password link (`/welcome/:token`, `POST /join/accept`) still
  work. Brands from older brand requests get a welcome without a card.
  Live: `MEMBERSHIP_OPEN_REGISTRATION=false` (Fortify `/register` refused).
  Tests `MembershipTest`. **Approval, decline and codes send real emails.**
- **Leave and Support (2026-12-18, user decisions):** Account ends with a
  small "Leave {app}" link → `/me/leave` (iOS `AppRoute.leave`): **Pause
  membership** (accent; `POST /account/pause`: `users.paused_at`, signed out
  everywhere, no push, hidden from Discover/Club/profiles; any signed-in
  request afterwards clears it in `EnsureNotSuspended`, i.e. logging in
  reactivates) or a muted **Cancel my card** (`POST /account/delete`:
  password, or for members without one a `code` from `/auth/login-code`;
  optional `reason`; account payload `has_password`). `Domain\Membership\
  Leaving`; `members:sweep-paused` daily 10:00 emails `PausedCardWarningMail`
  (Reactivate = log in) 7 days before a year paused, then cancels.
  `Removal::user(..., $how, $reason)` first writes `cancelled_cards` (holder,
  email, card number, status, reason; how member|inactive|admin; admin
  deletions too); `User::cardNumber()` never reissues one. Admin → Cancelled
  cards (`/admin/cancelled-cards`); the join review flags an email that held
  a card. Leave: Pause is open by default; opening Cancel collapses Pause
  into a button and back (user decision 2026-12-18, web and iOS).
  **Support = conversations** (user decision 2026-12-18): `app/Domain/
  SupportDesk` (`SupportTicket` code TXXXX, `SupportMessage`, `SupportDesk`
  service). Me → Support lists the member's requests ("New request" at the
  top once there is a history, in the middle when none); `/me/support/new`,
  `/me/support/TXXXX` = a thread in the chat's look (web reuses inbox
  `Bubble`; iOS `SupportThreadScreen`), text + one photo or file, polled
  every 5 s. Either side closes; a closed request stays readable, never
  answered or reopened (`ticket_closed`, 409). API `GET|POST /support/tickets`,
  `GET /support/tickets/{code}?after=`, `POST .../messages`, `POST .../close`,
  `GET /support/messages/{id}/attachment`; old `POST /support {message}`
  (builds ≤43) opens a ticket. Member messages email `SupportTicketMail` to
  SUPPORT_EMAIL; team answers notify (`support_reply`/`support_closed`, push)
  and email `SupportTicketReplyMail` with a link to the thread. Admin →
  Support (`/admin/support`: open / waiting for us / closed, answer with an
  optional file and "close after", close). Admin → Messages is the site's
  Contact form only (Reply by email, `SupportReplyMail`). Tests
  `SupportApiTest`; journey `support-v2`. Tests `SupportApiTest`,
  `LeavingApiTest`; journey `leave-v2` (reseed after).
- **Signup pages are separate** (2026-12-18): `/join` creators, `/join/brand`
  brands (old `?as=brand` still works); the site header has no Request
  membership button. Journey `join-v2` follows the current flow.
- **Inbox/chat backend (2026-11-17):** `app/Domain/Messaging` (`ThreadService` decides who may write: nobody while a request is undecided until the brand taps Start conversation (`POST /collaborations/{code}/conversation`, action `start_conversation`, `conversation_opened_at`; user decision 2026-12-18), open once confirmed, closed after cancel/decline, 14 days after completion; edit/unsend 15 min; admin remove). Tables `collab_messages`, `collab_reads`. API: `GET /inbox`, `/inbox/summary`, `/collaborations/{id}/thread?after=&since=&wait=` (long-poll up to 20s: the realtime channel, swappable for Reverb), `POST .../messages` (text + photo), `PATCH|DELETE /messages/{id}`, `GET /messages/{id}/attachment` (private disk). Admin: messages + Remove on `/admin/collaborations/{id}`. SPA: `/app/inbox` (list with unread pills) and `/app/inbox/:id` (thread: bubbles, photo attach, unsend, seen, lock banner) in `packages/features/src/inbox`; `useThread` is the only realtime transport (long-poll loop); nav badge via `useUnread` (20s). Journey: `bin/browse run chat-v2`. Not built: message edit UI (API exists), typing indicator, event cards in the thread.
- **v2 gotchas:** `SpaController::__invoke()` takes no arguments — Laravel passes route parameters (`{any}`, `{token}`) positionally, so use `page($status)` for a non-200; the sandbox's `php -S` cannot serve SPA deep links (production
  can), so scenarios navigate inside the app; API resources read
  `request()` not the injected FormRequest clone (share data via
  `request()->attributes`); Tailwind only scans `packages/ui` and
  `packages/features` (`apps/web/src/app.css` `@source`); Scramble infers
  weak types from closures, so cast values in resources (`(int)`, `(bool)`).
- **Vocabulary:** Invitation (offer), Collection (campaign, optional),
  Request (application), Booking (visit; one Collaboration state machine),
  Thread, Tier (Member/Insider/Icon).
- **Dropped/deferred ideas:** chat nudge and venue integrations dropped;
  translation, access waves, Wallet pass, events, AI builder deferred.
- Example dates in mockups follow the 2026 calendar (17 Nov 2026 is a
  Tuesday).

## Stack & environment (legacy build)

- Laravel 13.25, **PHP 8.5** (since 2026-12-04; `/opt/plesk/php/8.5/bin/php`,
  used by the cron, `bin/verify` and `bin/browse`, override with `PHP_BIN`;
  and root's shell `php`), PostgreSQL 10.23 (app is **Postgres-only**;
  Postgres-specific SQL is fine), Plesk VPS (AlmaLinux 8.10). Domain
  **www.cityelites.com** (was influencer.labs.international until
  2026-12-04); path
  `/var/www/vhosts/server.woop.cc/influencer/pwa`. Site runs as the Plesk
  user `s2.labs.internationa_1dpxh8lcchd` (owner of `artisan`).
- Git: real history since 2026-08-14 — commit normally. Main branch
  `main`, working branch `master`. GitHub: private `MRXLTD/CityElites`
  (remote `origin`, first push 2026-12-17; `gh` signed in as root with a
  fine-grained token for that repo; commits as MRXLTD's noreply address).
  CI = `.github/workflows/ci.yml` (GitHub has no .env: the backend job
  makes an APP_KEY, copies .env.example and writes a page shell at
  `public/app/index.html`; `docs/openapi.json` is title "API", server
  `/api/v1` via a Scramble transformer in AppServiceProvider, so the export
  is the same everywhere). History was rewritten 2026-12-17 to drop
  `.claude/settings.local.json` (it held the LocationIQ key; now ignored),
  so commit hashes in older notes no longer exist (pre-rewrite bundle in
  `storage/app/git-backups/`). Never commit keys. Pushing `master` is how
  the iOS app gets built (the agreed loop); `main` is synced now and then.
- Auth: Laravel Fortify (registration, login, password reset only — see
  Security) + this app's own 4-digit email OTP verification.
- Frontend: **AppKit** (purchased Bootstrap + vanilla-JS mobile theme),
  assets in `public/gfx/`. Reference HTML for every component lives in
  `theme-source/` — **check it first and ask the user which file to base a
  new screen on** before designing from scratch.
- No React/Vue/build step: Blade + vanilla JS + `fetch()`. **Turbo Drive is
  active** — read the Turbo gotchas before touching navigation or script
  lifecycle. AppKit's bundled Swup router is neutered (see gotchas).
- Node (verification only, not app runtime): `/opt/plesk/node/24/bin/node`
  (not on PATH).
- Config/routes are NOT cached in production (`php artisan about`); views
  are. Changes to config/routes are live immediately.

## Verification (run this, every change)

**`bin/verify`** — the one command to run before handing work back. It:
1. `php -l` on every PHP file (app/bootstrap/config/database/routes/tests);
2. runs the PHPUnit suite (`php artisan test`) against the dedicated
   **`influencer_testing`** Postgres DB (pg_hba md5 rule for it is in
   `/var/lib/pgsql/data/pg_hba.conf`; `phpunit.xml` forces the DB name and
   `tests/TestCase.php` refuses to run against anything else, since
   `RefreshDatabase` drops every table);
3. restores `storage/` + `bootstrap/cache/` ownership to the site user
   (root-run commands otherwise leave root-owned compiled views → silent
   500s later).

The suite (`tests/Feature/`, fixtures in `tests/Concerns/BuildsMarketplace.php`
— fully onboarded brand/influencer/offer/application builders that pass
every middleware) covers: visit lifecycle incl. reschedule/decline/counter,
reminders/no-show commands, PIN throttling, chat locking; apply/accept/
invite gates, capacity, the one-message rule, cross-party authorization;
security (disabled Fortify endpoints, OTP resend throttle, admin
confinement, verification gate); and **`PageRenderTest`**, which renders
every main screen for brand, influencer, guest and admin, and on each page
runs `node --check` on every inline `<script>`, asserts every
`<ion-icon name>` has a vendored SVG, and flags directly-dereferenced
`getElementById('x').…` with no such element.

**Add a test with every behavior change** — this replaces the old habit of
throwaway Tinker passes. Prefer driving real routes (`actingAs()` +
`postJson(route(...))`) over calling controllers directly.

**Fresh databases build from `database/schema/pgsql-schema.sql`** (a
`php artisan schema:dump` of the live schema, 2026-10-01), then run any
newer migrations. Needed because the early migrations can't build from
zero (`influencer_locations` etc. reference `influencer_profiles` before
it's created). After adding migrations, re-run `php artisan schema:dump`
(no `--prune`) occasionally to keep the snapshot current.

### Headless browser — `bin/browse` (Playwright + Chromium)

Real-browser screenshots, scripted flows and videos, against an
**isolated sandbox**, never the live site: the same codebase served by
`php -S 127.0.0.1:8765` (as the site user) with `DB_DATABASE=
influencer_browser`, `MAIL_MAILER=log`, `LOCATIONIQ_KEY=` blank,
`APP_DEBUG=true`. Tooling lives in `tools/browser/` (own `package.json`;
`node_modules/`, `.browsers/` and `out/` are gitignored — restore with
`cd tools/browser && npm ci && PLAYWRIGHT_BROWSERS_PATH=.browsers npx
playwright install chromium`; system libs `alsa-lib at-spi2-atk
mesa-libgbm` are installed).

- `bin/browse build` — builds the React app for the sandbox into
  `storage/browser-app` (served at `/app-sandbox/assets` only when
  `SPA_BUILD_PATH` is set). The sandbox never uses the live `public/app`, so
  UI changes are verified **before** `bin/publish-app`. Rebuild after every
  client change; `run`/`shot`/`sweep` refuse to start without a build. The
  sandbox runs with `LEGACY_UI=true` (legacy reference), so the legacy
  redirects are covered by PHPUnit, not the browser.
- `bin/browse seed` — reset the sandbox (`php artisan browser:seed`,
  refuses any DB but `influencer_browser`). Fixture world + accounts
  (`brand@` / `influencer@` / `influencer2@` / `admin@sandbox.test`,
  password `password`) are documented in
  `app/Console/Commands/BrowserSeed.php`: pending self-application,
  pending brand invite, expired application, a visit scheduled **today**
  (conversation 4 — QR/PIN completion reachable), a pending reschedule
  (conversation 5). Reference tables are copied read-only from live.
- `bin/browse shot <path...> --as <role> --width mobile|tablet|desktop|wide|all|<px> [--full] [--dark]`
- `bin/browse sweep` — every main page × role × width; fails on any
  console error, uncaught exception, or same-origin 4xx/5xx/failed request.
  Also part of `bin/verify --browser`.
- `bin/browse run <scenario> [--video]` — scripted, multi-party flows in
  `tools/browser/scenarios/` (API in its README): `login-ui` (real
  action-sheet login), `visit-complete` (influencer generates the code,
  brand enters the PIN from the chat card — runs with a fake camera, so
  the scanner path renders too), `push-optin` (dashboard prompt, App
  Settings toggle, push worker survives the legacy-SW cleanup — headless
  Chromium has no push service, so real delivery is tested on a device
  via Admin → user → Send Test Notification). Data-changing scenarios:
  reseed after.
- Output in `tools/browser/out/` — look at the PNGs with the Read tool
  (they're how Claude "sees" the UI) and send them / the WEBM videos to
  the user with SendUserFile.
- Logins are verified (a failed Fortify login is also a 302) and cached
  per role in `out/.auth/` — Fortify allows 5 logins/minute/account;
  `seed` clears the cache and the limiter.
- `--full` also paints the off-screen bottom sheets (OTP etc.) into the
  capture — to inspect something below the fold, scroll it into view in
  a scenario instead (`el.scrollIntoView()` then `shot`).
- Use it after every UI change, at mobile AND desktop, before handing
  back. Headless Chromium denies geolocation (Discover shows its
  "location denied" fallback — expected).

**Visible browser for the user**: the Claude-in-Chrome tools drive the
user's own Chrome (they watch it happen) once its extension is connected
(`list_connected_browsers`). That hits whatever site the tab is on — on
the live site, read-only browsing only; do flows in the sandbox.

What none of this replaces: a **live pass on a real device** by the user
for touch, real camera/QR scanning, iOS Safari quirks and feel. Hand UI
work back for that explicitly.

Still useful by hand: Tinker for one-off data inspection
(`timeout 60 php artisan tinker --execute '...' < /dev/null` — without the
stdin redirect it can hang waiting for input). Blade
`compileString()` linting in a loop is unreliable (false passes/fails
depending on order) — trust a real render (i.e. the test suite).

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

## Security & ops

- **Rate limits** (`AppServiceProvider::boot()`, applied per route as
  `throttle:<name>`): `email-code` 2/min + 10/hour (OTP resend, email-
  change request), `visit-code` 10/min (PIN completion), `geocode` 40/min
  (LocationIQ search). Login uses Fortify's own limiter (5/min). A
  throttled non-JSON request redirects back with an `app_error` toast
  (`bootstrap/app.php` exception renderer); JSON callers get 429 +
  message. Add a limiter for any new endpoint that sends email, checks a
  short code, or calls a paid API.
- **Fortify features**: only `registration` and `resetPasswords` are on.
  `updateProfileInformation` (would change email with no OTP),
  `updatePasswords`, `twoFactorAuthentication`, `passkeys` are disabled
  because there's no UI for them — re-enable only alongside one. (The
  2FA columns/passkeys table still exist; nobody is enrolled.)
- **Authorization**: every route that binds a model checks ownership in
  the controller (`authorizeApplication`/`authorizeEitherParty`/
  `authorizeConversation` or explicit `abort_unless`). New model-bound
  routes must do the same and get a cross-party test.
- **File ownership (recurring)**: anything created under `storage/`,
  `bootstrap/cache/` or `public/` by a root-run command is unwritable/
  unservable for the site user (nginx `disable_symlinks if_not_owner`
  403s root-owned symlinks; root-owned compiled views break the next
  recompile). `bin/verify` fixes storage/cache automatically; otherwise
  `chown -R s2.labs.internationa_1dpxh8lcchd:psacln <path>` (`chown -h`
  for symlinks). Check this FIRST when a "server error" appears after
  server-side work.
- Queue: `QUEUE_CONNECTION=database`, but nothing is queued (mail is
  sent synchronously) — no worker needed unless something starts
  implementing `ShouldQueue`.
- **Database backups (2026-12-23):** `db:backup` daily 23:30 UTC
  (`Domain\Ops\DatabaseBackup`) → `storage/app/db-backups/nightly-*.dump`
  (pg_dump custom format, 0600, only kept once pg_restore can read it; 30
  days, never fewer than 7; hand-made dumps there are never cleared). Plesk
  does not know the PostgreSQL database (its "influencer" is an empty MySQL
  one), but its nightly file backup (00:02, kept on this server) takes the
  folder along. Admin → Dashboard shows the last copy and warns after 26 h.
  Restore: `pg_restore --clean --if-exists --no-owner -h 127.0.0.1 -U
  influencer -d <database> <file>`; try it on a scratch database first.
  Still missing: a copy off this server.
- Extra DBs (owner `influencer`, md5 rule in pg_hba, localhost only):
  `influencer_testing` (PHPUnit) and `influencer_browser` (bin/browse
  sandbox). Both disposable; never point either tool at `influencer`.

## Admin environment (`/admin`)

**Standing rule: every brand/influencer-facing feature ships with its
admin counterpart in the same round** (list + edit at minimum; delete /
activate-deactivate where meaningful).

- Separate app sharing only the login form: own layout, **Tabler** UI
  (self-hosted `public/vendor/tabler/`), no Turbo, no AppKit. Plain form
  posts + redirect with `admin_success` flash. Paginated views pass
  `pagination::bootstrap-5` explicitly.
- `EnsureAdminConfinement` (global middleware): admins outside `/admin/*`
  → redirect `/admin`; non-admins on `/admin/*` → 404; `logout` always
  passes through. `LoginResponse` sends admins to `admin.dashboard`.
- Suspension: `users.suspended_at` (not fillable), checked in
  `FortifyServiceProvider`'s `authenticateUsing()`; set via
  `Admin\UserController::suspend()`.
- `Admin\UserController` ("Members"): list/search (also code, handle, card
  number)/filter by type and state, account status (registered / verified /
  approved; only approved creators are in the Club), edit everything (incl.
  profile fields, photo via center crop, brand locations by manual
  address/lat/lng, influencer cities via `locationSearch()`, socials,
  niches), suspend (optionally cancelling open bookings), delete (via
  `Removal`), create admins with a role. Can't suspend/delete
  self; can't delete the last admin. Account type isn't editable.
  Push Devices card on the edit page (`Admin\PushSubscriptionController`:
  list, Send Test Notification — synchronous, reports how many devices
  accepted — and Remove). Admin layout also renders an `admin_error`
  flash.
- `Admin\CampaignController` (Collections) / `OfferController`
  (Invitations): the brand API's own limits, pause, delete via `Removal`,
  center-crop photos. See "Admin layout" above.
- `Admin\ApplicationController` (Legacy): only with `LEGACY_UI=true`. The live
  legacy applications, visits and chats, and the 22 invitations without dates,
  were deleted 2026-11-24 (dump kept:
  `storage/app/db-backups/influencer-20261124-before-cleanup.dump`).
- `Admin\SettingsController` + `EnvFileService`: "Club rules" first
  (`App\Support\AppSettings::RULES`, editable even before `.env` has a line
  for them, validated), then the whole live `.env` as the file groups it.
  **Values are shown unmasked and editable by explicit user decision** —
  don't add masking. A save rewrites only the lines that changed and backs up
  first to `storage/app/env-backups/env-{timestamp}-{uniqid}.bak` (not
  dot-prefixed, unique suffix). Only whole files (APP_KEY and DB_DATABASE)
  are listed or restored; a service built on another file keeps its backups
  beside that file (tests used to fill the live folder), and the sandbox
  cannot write at all.
- `Admin\DashboardController`: real counts only.
- Admin sign-in details are never written in the repository (it may be public).

## Standing gotchas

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
- **Nothing names the domain or the product in code** (user decision
  2026-12-04): links come from `APP_URL`, mail links from `SUPPORT_EMAIL`
  (`config('app.support_email')`, falls back to `MAIL_FROM_ADDRESS`), the
  name from `APP_NAME`. SPA: `index.html` has `%APP_NAME%` placeholders that
  `SpaController` fills at request time (rename = no rebuild); i18n reads
  `<meta name="application-name">` (`appName()`, dev/preview fall back to
  `VITE_APP_NAME` via Vite `envDir` = the Laravel root) and every message
  fills `{app}` by itself — write `{app}`, never the name. The text logo is
  `<Wordmark {...wordmarkParts()} />` (name split at its last space or
  capital) and always links to `/` (journey `logo-home`). Blade uses
  `config('app.name')`. Test `AppNameTest`. Design mockups
  (`design/rawtracks/build.mjs`) read APP_NAME and the APP_URL host too.
- **PHP upgrades**: Laravel ignores deprecations in tests; run
  `STRICT_DEPRECATIONS=1 bin/verify` to make each one fail. `imagedestroy()`
  is deprecated (8.5) — never call it.
- **Session cookie name is fixed** (`SESSION_COOKIE` in `.env`, live
  `city-elites-session`, default `app-session`): it used to derive from `APP_NAME`, so renaming
  the app in Admin → Settings signed everyone out and lost the "saved"
  flash (looked like nothing saved). Admin Settings warns under the keys
  that still do this (APP_KEY, SESSION_*). Test `AdminSettingsSessionTest`.
- **iOS scrolling pages use `PageScrollView`** (DesignSystem), never a bare
  vertical `ScrollView {}`: SwiftUI copies a ScrollView's whole content on
  the main thread's stack, and a long page built inline overflowed it
  (EXC_BAD_ACCESS in `___chkstk_darwin` under
  `SystemScrollViewContainer.adjustedContent`, every crash report of builds
  10-38: booking, invitation, profile…). `PageScrollView` keeps the content
  boxed (AnyView). Horizontal rows of cards may stay ScrollView.
- **Blade**: never mix `@php(...)` and `@php … @endphp` in one file; never
  write a literal `@word` in any comment in a `.blade.php` file (Blade
  compiles it).
- `EnsureProfileCompleted` redirects silently — never add an `app_error`
  flash to it (it fired repeatedly under concurrent requests). The
  notification poll route is allowlisted there and the footer is hidden
  during onboarding.
- Laravel validation: `exclude_if`/`exclude_unless`/etc. must be the FIRST
  rule for the field.
- Postgres join-updates: use raw `UPDATE … FROM` via `DB::statement()` —
  the query builder's join-update becomes `ctid IN (…)` and loses the
  joined table.
- Testing quirks (Tinker or tests): `User::create(['account_status' =>
  1])` silently ignores it (not fillable) — use `forceFill()`/direct
  assignment; same for timestamps. When calling controllers directly in
  Tinker, call `auth()->login($user)` before `app()->instance('request',
  …)` and also set `setUserResolver()`.
- Pagination views: Laravel defaults to Tailwind markup — pass
  `pagination::bootstrap-5` (admin) explicitly.

- **Composer on this box:** `/usr/local/bin/composer` is a Plesk wrapper;
  call `/opt/plesk/php/8.3/bin/php /usr/local/psa/var/modules/composer/composer.phar`.
  `composer.json` is root-owned, so run as root with `COMPOSER_ALLOW_SUPERUSER=1`
  and then `chown -R` vendor/composer.*/bootstrap/cache/storage back to the
  site user. Run artisan as the site user: `runuser -u s2.labs.internationa_1dpxh8lcchd -- php artisan ...`.
- **Pint** fails on legacy code; only new v2 paths are style-gated in CI.
- `composer audit` reports 18 advisories across 8 packages (checked
  2026-11-17); review and update before launch.

## Open items

- **Scheduler:** running since 2026-11-17 — the site user's crontab has
  `* * * * * /opt/plesk/php/8.3/bin/php .../influencer/pwa/artisan schedule:run`
  (set up by Claude at the user's request). Visit reminders (09:00) and
  no-show flagging (01:00) are the retired app's and only run with
  `LEGACY_UI=true`; bookings have their own sweep and reminders. No queue worker yet: nothing is
  queued. When something implements `ShouldQueue`, add a minutely
  `queue:work --stop-when-empty` entry or a Plesk-managed worker.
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

## Working style the user expects

- Verify actual file/DB state before trusting what a past chat or this
  file claims — re-check before building on it.
- Edit files directly; no copy-paste instructions.
- Real test accounts (`hi@marex.co`, `hello@marex.co`) live in the
  `influencer` DB — don't mutate them unless asked; use the test suite /
  `influencer_testing` (or a rolled-back transaction) for experiments.
  Never trigger real emails to real accounts while testing.
- The user does the live browser testing — hand UI work back for it
  explicitly rather than treating code/tests as equivalent.
- One feature area per chat; this file is the continuity. Update the
  relevant entry before ending a chat that changed something.
