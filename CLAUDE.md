# Influencer — Project Context

Read this fully before doing any work. It is the persistent memory for this
project across chat sessions.

**Maintenance convention:** *current state + standing rules*, not a build log.
Edit an entry in place when a feature changes; a root-caused bug becomes one
terse rule under "Standing gotchas"; never append "Nth round" sections.
Consolidated on 2026-08-19, 2026-10-01 and 2026-12-23 (from 136 KB): every
older rationale is in git history (`git log -p CLAUDE.md`). **(U)** marks an
explicit user decision: ask before deviating from one.

The first, Blade app was deleted with 0.16.0 (U): it is in the git history before
tag `v0.16.0`.

## What this is

A marketplace connecting hospitality/lifestyle **Brands** with verified
**creators** (influencers) for collaborations paid in experiences, products,
gift cards or the brand's own terms. A brand publishes an **Invitation**;
creators request a spot (or the brand invites them), the parties chat, the
brand scans the creator's Member card on the day, both rate each other.
Selective, members-club positioning: explicitly NOT a coupon app.

**Vocabulary** (code → what members read): offer → Invitation;
collaboration → Booking (one state machine); thread → conversation in the
Inbox; status → Member / Insider / Club / City Elite. "House" in code means a
brand's own space, never the platform.

**Product decisions (U):** pre-launch, test accounts only. English first,
more languages from the admin (see "Texts and languages"). Creators are **never charged** (say "complimentary for creators", never "creators never pay", U 2026-12-26). **No cash**: the platform is
never the middleman for money (if cash returns: escrow by a licensed
provider, Mangopay or Stripe Connect). Brands pay by subscription only, never per
visit (U 2026-12-25, see "Plans"). Company: MRX LTD, UK (U)
(PSD2, DAC7, ad disclosure need a lawyer/accountant). Store listing within a
year. Android: fully native, built closer to launch (U 2026-12-25). Dropped: chat nudge, venue integrations. Deferred:
translation, access waves, Wallet pass, AI builder, mentions (`@` reserved).

Plans (private claude.ai docs): audit
`https://claude.ai/artifact/ApUzMkCfiYAYMQGqr3iGbB`, blueprint
`https://claude.ai/artifact/4Y3n98E8YSDdBLD6ycjHVY`. The original product
spec is not in the repo: ask the user.

## Map

- **Backend**: Laravel 13 (PHP 8.5), PostgreSQL 16 only. API first: `/api/v1`
  (`routes/api.php`, `app/Http/Controllers/Api/V1`, resources in
  `app/Http/Resources/Api/V1`), domain code in `app/Domain/{Billing,
  Collaboration,Membership,Identity,Messaging,Notices,Site,Social,SupportDesk,Team,Trust,Ops}`. Architecture note:
  `docs/architecture/collaboration.md`.
- **Web app**: `clients/` npm workspace (React 19, TypeScript, Vite, Tailwind
  v4): `packages/tokens` (themes, accents, card finishes → CSS and Swift),
  `packages/ui` (components, one icon set), `packages/i18n` (`en.ts`, typed
  keys), `packages/api` (client generated from `docs/openapi.json`),
  `packages/features` (screens by area; brand screens in `house/`), `apps/web`
  (routes in `App.tsx`, `/gallery`).
- **iPhone app**: `clients/apps/ios`, fully native SwiftUI (see "iPhone app").
- **Admin**: Blade + Adminator at `/admin`.
- Live site **www.cityelites.com**, Plesk VPS (AlmaLinux 8), this folder. The
  site runs as `s2.labs.internationa_1dpxh8lcchd`. PHP edits, config and
  routes are live at once (nothing is cached but views); the web app only
  after `bin/publish-app`.
- **GitHub**: `MRXLTD/CityElites` (remote `origin`), working branch `master`,
  `main` synced now and then. CI `.github/workflows/ci.yml` (server + clients)
  and `ios.yml`. History was rewritten 2026-12-17 (a leaked key) and
  2026-12-31 (a bought template; copies on this server in `/root/template-copy`, the old history in `/root/uploads-backup`).

## How to work

- Verify file/DB state before trusting this file. Edit files directly. Keep
  one feature area per chat; update this file before ending.
- **Every member-facing feature ships with its admin counterpart** and with
  tests, on the web **and** the iPhone.
- Never commit keys or `.claude/settings.local.json`; admin sign-in details
  are never written in the repository (it may be public). Stage files by name:
  the user's own uncommitted files (`app/Console/Commands/DemoRiga.php`,
  `tests/Feature/DemoRigaTest.php`, `public/gfx/images/landing/marex-kai-dj-ella*`)
  never go into a commit.
- Real accounts (`hi@marex.co`, `hello@marex.co`) live in the `influencer`
  DB: don't change them unless asked, never send them test emails. Experiment
  in the test suite or the sandbox. Never run `migrate --env=testing` (it used
  the live DB once).
- Run artisan as the site user (`runuser -u <site user> --
  /opt/plesk/php/8.5/bin/php artisan … </dev/null`) and `chown` what root
  created back to `<site user>:psacln`, or the site 500s/403s later.
  Node: `/opt/plesk/node/24/bin`.
- The user tests on a real iPhone (touch, camera, feel): hand UI work back for
  that explicitly.

### Checks

- `bin/verify` = `php -l` + PHPUnit on `influencer_testing` (about a minute); parts
  side by side may use `influencer_testing_p1` to `_p9`.
  `--clients` adds lint, types and unit tests; `--e2e` adds the gallery's axe
  checks and per-theme reference pictures (after a wanted change:
  `npx playwright test --update-snapshots=changed` in `clients/apps/web`);
  `--browser` adds the page sweep.
- After any API change: `DB_DATABASE=influencer_testing
  DESCRIPTION_MIN_LENGTH=30 DESCRIPTION_MAX_LENGTH=500 php artisan
  scramble:export --path=docs/openapi.json && npm --prefix clients run
  api:generate` (a test fails when the file is stale).
- **`bin/browse`** (headless Chromium, `tools/browser`) drives an isolated
  sandbox on 127.0.0.1:8765 with its own DB (`influencer_browser`), mail in
  the log and its own web build: `build` (after every client change), `seed`,
  `sweep [--as roles] [--width …]` (every current page, fails on any console
  error or 4xx/5xx), `shot <path> --as brand --width mobile`, `run <scenario>
  --width mobile|tablet|desktop` (scenarios `*-v2` in
  `tools/browser/scenarios`; reseed after one that changes data). `SANDBOX=1` to `3`
  in front is another sandbox beside the first (port, database, pictures), so scenarios
  can run side by side; those that read a code from the mail log share one. Accounts and
  fixtures: `BrowserSeed.php` (`brand@`, `team@` Ines (works for it and owns Rooftop 22), `influencer@` Mia, `influencer2@` Leo
  (City Elite), `new@` and `newbrand@` before their first setup, `admin@sandbox.test`,
  password `password`). Pictures land in
  `tools/browser/out`. Look at mobile AND desktop before handing back.
- Publish the web: `bin/publish-app` (builds to `public/app`, served by
  `SpaController`).
  **Open pages update themselves (U 2026-12-30)**: every API answer names the published build (`TellWebBuild`), and an
  older page loads the next page a member goes to anew (`features/src/newBuild.ts`; never on Back, in a drawer or right after
  saving). Earlier builds' files stay 7 days for the moments before that; if one is gone all the same, `BrokenPage` reloads without a word.
- **Versions (U 2026-12-24)**: one number for everything in `VERSION` (the app's
  Me → This build, the health check, the admin's footer), what changed in
  `CHANGELOG.md`, which also says which part of the number to raise; each line stands under Added, Changed, Fixed or Removed, a version has its date and a headline (`dd.mm.yyyy · …`; Admin → System → Changelog shows the file, U 2026-12-31). Every IPA is a
  new version: raise it first.
- **iPhone builds**: only a push to `master` that touches iOS paths, with a
  `VERSION` that has no tag `v…` yet, makes an IPA and its tag (the user wants to
  know before one runs, and sees pictures first). Check first on
  `ios-check/<name>`: compiles, screenshots and runs both XCUITest journeys,
  no IPA; a name ending in `-macos-15` uses the older image. Its Xcode is
  stricter, so submit the same code to both: each job has to pass once, and
  GitHub drops queued jobs unstarted (rerun the failed ones). The path filter
  needs an iOS change among the first 300 files of the push, or start it by hand (`gh
  workflow run ios.yml --ref <branch>`). A release waits less in both queues: the same commit also on
  `release/<version>-macos-15`; the first app file makes the tag, then cancel the
  other run. A black screenshot is a slow simulator:
  compare it with the other image's.
  Artifacts: `ipa`, `screenshots`, `journey-Creator`, `journey-Brand`, `symbols`.
  Every IPA goes to `storage/app/ios-builds/run-<run id>/App-<number>.ipa` (U), owned
  by the site user, and from there to the user with a brief changelog.

## Look and words (web and iPhone)

- **Theme** `rawtracks` (black, accent lime `#e7f400`) and `rawtracks-light`;
  other themes only prove the skeleton in the gallery. Headings Plus Jakarta Sans at 700 from 20px up and 500 below, the wordmark at 800, letters not too close (U 2026-12-30; token `displayWeight`, class `.font-display`); body Inter on the
  web, SF Pro on iPhone (U). Uppercase tracked labels.
- **Reskin rules (lint and tests enforce them):** semantic tokens only (no
  hex, raw px or arbitrary values outside the token package), no strings or
  icons in features, layout patterns not pixels. Accent tints are
  `color-mix(… var(--ch-color-action) …)`, never a literal lime.
- **Shapes are Apple's (U):** controls are capsules (`control`); cards, sheets,
  lists and multi-line text are rounded rectangles (`lg`), nested shapes
  concentric; `pill` for tags and counts; `round` for circles, the tab bar;
  `member` for the card. Avatars are always circles, but a profile's own photos are
  rounded squares (U 2026-12-26): at its top on wide screens, in Your profile, the setup and while framing.
- **The glow at the foot of a page is very faint (U 2026-12-30)**: 6% of the accent (`tokens`, the error pages, iOS). It was tried at 26% and 14%.
- **Appearance belongs to the account (U):** auto/light/dark + 12 accents
  (`PATCH /me/preferences`); nothing in the browser. `SpaController` writes the
  member's `<meta name="appearance">` for the first paint; signed out = dark
  lime. App Settings applies a pick at once and reverts if saving fails. **A change of accent fades, never cuts, and pages before the login
  are always lime while the iPhone's icon stays as chosen (U 2026-12-30).**
- **Logo** (U): the crown mark, crown in the accent, bar in the text colour
  (web `LogoMark`/`Wordmark`, iOS `LogoMark` in DesignSystem). The name is
  split at its last space or capital and always links to `/`. App icons and
  favicon are the crown set.
- **City Elite only (U 2026-12-23):** the crown appears for the top status and
  nowhere else, always the logo's own mark (web `Icon name="logo"`, iOS
  `LogoMark`), never a drawn crown, seal or medal. **Their photo wears the
  crown in a bubble at the top right, everywhere, and no ring** (web and iOS
  `Avatar elite`; ring withdrawn 2026-12-24). Every API answer with
  a creator's photo says so: `badge` (`isTop`) or `elite` (inbox, thread,
  updates, `/me`; lists use `Reputation::elite()`). The Club's tab icon and its title on the iPhone's Desk (in the text's colour, U) are the
  logo mark too. In the Club they stand in a row of their own above everybody else.
- **In dark mode an accent has one shade, words and icons too, never a paler second one (U 2026-12-30)**; light mode's words are darker.
- **City Elite is always our own lime, whatever accent a member chose (U 2026-12-30)**: the crown, its bubble (black crown) and the
  words (web `text-elite`, iOS `theme.eliteInk`; black on white in light mode, where only the crown stays lime). Not on the member card.
- **Only a notice that is plain text has a colour (U 2026-12-30)**: good news our own lime whatever the accent (black words on it in light
  mode: web `Banner tone="notice"`, iOS `theme.noticeInk`/`noticeSoft`), orange warns, red is for errors alone. A card with buttons is neutral (`AskCard`).
- **Brands have a rating, never a status (U 2026-12-25)**: "4.9/5" or "5/5" with the verified badge to its right, never a star before it (U 2026-12-30, `Rating`). Nobody has a bio: there
  is one intro line and the About tab (U 2026-12-26, see "Profiles").
- **Words:** "Brand", never "venue"; "Status", never "Standing"; "Card
  number", never "member no."; "eligible", never "qualify"; "Experience",
  never "comp"; "For you" / "By invitation". Members never see a score, a rate
  or "%" (except a brand's stars, U 2026-12-25): `features/src/format.ts` (iOS `StandingText`, `BookingText`,
  `HouseText`) words them: counts are digits, never spelled out (U 2026-12-25), "An audience of 129K"
  (`shortCount()`: one decimal, half up, "<1K"), replies in short bounds, dates
  through `formatSlot()`. **Every date is dd.mm.yyyy (U 2026-12-30)**, no weekday, no month's name; only the member card says "Aug 2026" (`formatMonth`, iOS `BookingText.since`) (`formatDay`,
  iOS `BookingText.numbers`, PHP `d/m/Y`, in `DateField`, never a visible `type="date"`: typed, and a tap opens our own calendar or clock with it, U 2026-12-31: `PickerField`, as the browser's takes the keyboard for itself; the admin has the same in `admin.js`; `DateFormatTest` looks for others). Nothing names the product or domain in code: `{app}`
  in i18n, `APP_NAME`, `APP_URL`, `config('app.support_email')`, iOS
  `AppConfig.displayName`.
- **A photo in a drawer is a card with room around it, never from edge to edge, the main words on it (U 2026-12-30)** (`Cover` with children).
- **Photos never animate (U)**; carousels swipe, dots are buttons, no arrows;
  card photos are 16:9. Disabled buttons stay solid (the accent darkened).
  Small ways out (Log out, Leave, Report) stand in the middle without an arrow, all alike
  (U 2026-12-30: web `QuietLink`, iOS `QuietLabel`).
- **What is chosen: in the iPhone app the accent on glass, never a solid block of it; on the website, at
  every size, the solid accent (U 2026-12-30)**: menus (`ch-menu-on`), every pill or
  small card to choose (`ch-chip`, iOS `choiceGlass(_:on:)`). Buttons are solid everywhere. **Sliders of tabs are neutral like Apple's on both sides, and what stands below one slides with it (U 2026-12-30)** (`TabPager`). **In light mode lime words and icons are
  black, never olive (U 2026-12-30)**: `accent` is for words, `action` for edges, dots, fills and the crown.
- **No page ever shows a spinner or one grey block (U 2026-12-30)**: while it loads it shows its own
  layout in grey with a light passing over it (web `Skeleton*` in `Skeleton.tsx`, `PageHeader loading`; iOS
  `Loading*` in `Loading.swift`, pictures with `-screenshot.loading`). A new page brings its own. Spinners only inside buttons and uploads.
- **In a row of choices the default stands first (U 2026-12-30)**: what is marked when a page opens is never the second.
- **A single switch has the system's green (`switchOn`), never the accent; several things to
  tick are checkboxes (U 2026-12-30)**, on neutral glass on the iPhone (U 2026-12-31, `neutralGlass`; never green), in the accent on the website (U). Red numbers are one component everywhere (`RedCount`).
- **An invitation or a booking is a photo with its words on it (`PhotoCard`, U 2026-12-30)**, never higher than wide, in two sizes and no
  third: `large` (one in a row on phones: Discover, bookings, a brand's own Invitations; flat, 2:1) and `small` (8:5, words below; two in a row where
  more must fit). **Only the first photo stands on a card (U 2026-12-31; the small round previews are gone)**: the gallery is there once it is open. A tag stands
  top left on glass, a heart top right; never the other side's photo (U 2026-12-30). **People are squares of ONE size, City Elites a little larger (U)** (`PortraitCard`).
- **A row of niches is one line that a round button unfolds (U 2026-12-30)** (`FoldChips`), fading out where there are more (U 2026-12-31). **Fields with a least or most count along below (U)** (`Count`).
  **Several photos are switched by small round photos on glass (U)** (`PhotoDots`), never by thin lines.
- **What the plan leaves out stays visible, dimmed, and says which plan opens it (U 2026-12-30)** (`UpgradeCard`); on the iPhone "Included in {plan}", no price, no offer. **Everything about plans comes from the server (U 2026-12-31)**: names, features, limits, words and photos (`Feature::opens()`, `photo()`), so no change to them waits for an update of the app.
- **Each kind of collaboration has one icon everywhere (U)**: review star, advertisement megaphone, attendance ticket, gift gift (`typeIcons.ts`).
- **No row runs across a desktop with a gap in its middle (U 2026-12-30)**: from 72rem on, pages stand in
  `Columns` (`even`, or `aside`: a wide one and a narrow one; `useWide()` where something has
  another place there), rewards in `ch-pairs`, a date's fields in `ch-fields`. One below the other on phones, in the phone's own order.
- **Headers are glass (U 2026-12-24, after the user's own example):** a page
  goes in sharp just below its header and is blurred more and more towards the
  top, as it sinks into the bar's colour; no edge anywhere. `HeaderGlass` on both
  sides, four sheets of blur over each other: web in `PageHeader`, the chats, the
  site's menu and `ClockGlass` (pages without a bar); iOS in `TabPages` and
  `topGlass()`, which every other page has. Nothing around
  the sheets may have an opacity, a mask or a filter: the blur is gone then.
  A tab's page has its title and button on one line, to save space, and a
  page's own button is a round icon there (New request, New invitation), never
  a large pill below.
- **Titles shrink on scroll (U 2026-12-24), on phones:** a page's title gets smaller
  as the page scrolls and grows back at the top. Tabs that open lists (Inbox,
  Bookings/Requests, Invitations) stay below it: every slider of
  tabs is 2rem / 32pt high, everywhere (U 2026-12-26), and gets 6% smaller with the title (U
  2026-12-30). **Both Homes
  and Discover: the title is the page's first line and scrolls away (U
  2026-12-25)**: web `PageHeader scrolls`, iOS `HeaderPage`. Web: `PageHeader` with
  `tabs`, sizes in `.ch-top*`; iOS: `ShrinkingHeader` (in `TabPages`, `ChipsPage`). Pages opened
  from another one have the small title in the middle of the bar on the iPhone.
  What a header loses in height it gives back below: a page never jumps (`tops-v2`).
- **Titles name the open list (U 2026-12-23):** Now / Upcoming / Requests, Live / Ended / All invitations, on both sides, changing with the tab or swipe.
- **Pages that stand alone** (`DoorPage`, U 2026-12-30: declined, deactivated, Welcome back): plain black (white in light mode), no logo, no photo, no icons,
  on the iPhone the content at the bottom left, on the website one column in the middle like the login; "We’ll be right back" and "Something broke" are among them. The welcome after an approval and Under review (U 2026-12-31) stand on the film, dark for everybody (web `FilmPage`, iOS `LoginPage`), and so does the website's login (U 2026-12-31, `AuthPage film`): at the left on wide screens, at the foot on phones, without the logo, the crown above its title, which leads to Home. Reset password and New password have the film on a computer only (`film="wide"`); on phones and in the app they and Request access are plain (U). One file for both sides (U: `public/gfx/video/welcome.mp4`, H.264 without sound, first picture `welcome.webp`). The server's own error pages (`resources/views/errors`) look the same, with the logo.

## Web app

- **Shell** (`AppShell`): phones = floating glass tab bar, creators with a floating
  My Card. **Scan (U 2026-12-25): never floating**; always in the brands' rail and
  sidebar, a tile on Home, on phones in the bar of
  Invitations (right of the plus, U) and Bookings, as on the iPhone. Tablets = 96px rail; desktop (1024+) = 256px
  sidebar with Settings and the account. Brands: Invitations with
  an open envelope, as on the iPhone; the Club is in the rail and sidebar only, phones open it from its card on Home, and every tab of the phone's bar is as wide as the others (U 2026-12-30). `menuPlace()` in `App.tsx` decides the
  marked item (settings pages are Me on phones, Settings elsewhere; someone's
  profile = Club or Discover). Signed-in pages are `max-w-6xl`, the public site
  `max-w-7xl`. **Beside the menu every signed-in page begins 48px from the top (U
  2026-12-25)**; Back, a page's buttons and a profile's photo begin on the logo's line, 32px (U 2026-12-30). A small accent caption stands above every title
  (`eyebrow`, U), following the open tab, so titles line up. On phones the sides are 20px
  everywhere, `px-5` (`bin/browse run widths-v2` at every width measures it). Your
  own profile has no Settings cog (U 2026-12-26): on phones Me opens `/settings`, as on the iPhone (one's profile first,
  no title), beside the menu Me is the profile. **Bookings and Inbox wear a red bubble with a number (U 2026-12-26)**:
  `bookings` in `GET /inbox/summary`, `Collaboration::scopeWaitingFor()`, which a test holds to `availableActionsFor()`.
- **`PageHeader` knows two kinds of pages (U 2026-12-30).** Of the menu: no Back; phones have the
  large title in the bar itself (one line that shrinks to fit), wider screens as the page's first
  line, which scrolls away, and only the tabs stay. Opened from another page: Back above the
  title, always in the same place; scrolled, it stays and a small title fades in beside it. No
  title slides from one place to another. Back leads to the page above when a page was opened
  from a link. `hero` replaces the title on profiles. `Sheet` = drawer (dialog
  at lg) with a `footer`. Feedback = `useToast()` banners. `SegmentedControl
  block` shares the width but never goes narrower than its words (it scrolls).
  Pills keep their own width and wrap; on phones rows of them may scroll.
- `ListRow`: a date or message goes in `detail` (its own line on phones, never
  cut off), a status or day in `tag` (the title's line), as on the iPhone.
- Sticky bars are black glass (`glass glass-bar`, token `surfaceBar`). A page
  without a bar (Discover) needs its own strip behind the clock of an installed
  app: check with `bin/browse run installed-v2` (a simulated notch).
- **No pinch zoom on phones (U 2026-12-26)**: `index.html`'s viewport, `touch-action`
  on `html` and `gesturestart` in `main.tsx` (iPhones ignore the viewport's word).
- Navigating to a new page scrolls to the top (not on Back); `useBack()`
  returns to where you came from. Discover and its drawer are ONE route
  (`/discover/:code?`).
- **Public pages dissolve into each other (U 2026-12-24)**, never cut: `AppRouter`
  (in place of BrowserRouter, which cannot do it) wraps their page changes in
  `dissolve()` (packages/ui, a view transition), as the phone's menu does. The
  photo comes first, the words follow, the menu's accent bar glides; all there
  within two thirds of a second (U: longer felt slow). App pages, login and
  logout change at once. No `img.decode()` inside: drawing is paused.
- Pages: `/` (Home or the landing page), `/notifications`, `/discover[/EXXXX]`,
  `/bookings[/CXXXX]`, `/requests[/CXXXX]`, `/invitations[/new|/EXXXX]`,
  `/club`, `/inbox[/CXXXX]`, `/scan`, `/card`, `/me` (→ your
  own profile), `/access`, `/past/CXXXX`, `/open` (the page between an email's link and the app), `/me/account|card|support[/TXXXX]|leave`, `/house/locations`,
  `/house/content` (`?invitation=EXXXX`), `/house/team`, `/team/:token`, `/settings` (list), `/settings/app|privacy|plan`,
  `/{username}`, `/login*`, `/join`, `/join/brand` (`?from=BXXXX`), `/activate[/:number]`, `/password/*`, the
  site pages, `/gallery`. The list for the server is in `routes/web.php`; every
  first segment is in `User::RESERVED_USERNAMES`; a later same-URI Laravel
  route wins, so never reuse a path of the server's own.
- `index.html` has `%APP_NAME%` placeholders filled per request (rename = no
  rebuild). Assets at `/app/assets`, `Cache-Control: no-cache` on pages.

## iPhone app

- XcodeGen `project.yml`; `Packages/DesignSystem` (tokens generated into
  `Generated/Tokens.swift` by `tokens:build`, glass, type, components: **the
  only place with iOS version checks**) and `App/Sources` (`Core` = API and
  models, `Screens`, brand screens in `Screens/House`). Minimum iOS 17, every
  feature on every version; iOS 26+ gets real Liquid Glass (U: imitations "feel
  imitated"). System tab bar. No Mac here: GitHub builds an unsigned IPA the
  user installs with iLoader (free Apple ID: 7 days, no push).
- Repo variables `APP_NAME`, `API_BASE_URL` name the build; without a server
  every screen shows `Sample` data. Screenshot flags: `LaunchOptions` in
  `MainApp.swift`, `scripts/screenshots.sh`. Every string is `tr("…")` with the English in the
  code (`Words.swift`) and must match `en.ts` in meaning.
- `APIClient` (snake_case, `error.localizedDescription` is the server's own
  message), `TokenStore` (Keychain), `Session` (401 anywhere signs out;
  `handle(_:)`), `String?.url` for picture links, `OpenRoute` to push a page
  from code (each tab passes its `path` to `.appRoutes`).
- **Tabs that page** (Bookings/Requests, Invitations) are DesignSystem
  `TabPages`: a title that follows the page, the slider, and pages swiped with
  a page-style `TabView`, never a drag gesture (rows would open). That pager
  fills the screen, so it must not inset itself for the bars (`PagerStaysPut`),
  or a list opened from the slider lands under the header. `TabSlider` =
  Apple's `UISegmentedControl` with the accent thumb (a drawn one on iOS
  17–25); an extra tap recogniser makes one tap enough inside scroll views.
- Vertical pages use `PageScrollView`, never a bare `ScrollView` (stack
  overflow crash on long pages). Every page outside `HeaderPage` and `TabPages`
  has `topGlass()` on its scroll view. A mark beside a word in a `List` is an
  HStack, never a `Label`.
- Sizes follow Apple: buttons 50pt (compact 34, 44pt tap), titles
  34/28/22/20/17; Next booking's title is `.headline` (U). Only My Card may
  turn (`Orientation`). Splash: crown + name in Extra Bold, ≥1 s (U).
- Creators: Home, Bookings, Discover, Inbox, Me (Discover in the middle, U 2026-12-26; also on the web's phone bar, while its rail and sidebar keep Home, Discover, Bookings). Brands: Home (never "Desk" on screen, U 2026-12-30; the code still says so), Invitations,
  Bookings (U 2026-12-26: never "Requests" in the menu; the page stays `/requests`), Inbox, Me (the Club opens from Home). Tapping a tab again
  reopens its first screen. Me has no title.
- **Joining is in the app too (U 2026-12-30)**: Request access (Activate your card, I'm a creator, I represent a brand). Emails' links open the very page (`<scheme>://open/<path>`). The login has a film in
  place of the photo, on the iPhone only; it never stops what other apps play (`Chime.leaveOthersPlaying()`, U 2026-12-31). The icon follows the accent only if App Settings → Apply to app
  icon is ticked (`scripts/accent-icons.php` makes the icons).
- **Web links open in a drawer over the app (U 2026-12-31, after Instagram's; `WebDrawer`)**, never in Safari: round X, address, round refresh, "…" with "Open in external
  browser" alone. `MainApp` hands it to every `openURL` and `Link`, so a page never calls `UIApplication.open` for one; maps, phone numbers and iOS's Settings stay iOS's own. Stripe's way back after a payment (`?paid=`, `?changed=plan`) shows the good news, tells our server and closes it (`afterPayment` reloads what the plan had left out).
- UI tests (`UITests`, helpers in `JourneyTestCase`) run against a throwaway
  server on the Mac (`browser:seed --reference=fixture --ios`), each side in
  parts (`test1…`, `test2…`, in that order; a tap on something missing ends a part);
  `-journey.scan`/`-journey.photo` stand in for the camera and photo picker,
  `-journey.calm` leaves out the headers' blur (XCTest waits a minute per tap
  for anything held half-way through an animation: its look is in the pictures);
  `film(name) { }` records what a picture cannot show (`<name>-frames/` in the artifact);
  while the file `FACE` stands, Face ID says yes (`test4SavedLogin`).
  They use `thumbTap` (one tap must do), `swipeThrough`, `expectHeading`.

## Collaborations (`app/Domain/Collaboration`)

- **`CollaborationMachine` is the only thing that changes a status**
  (requested, waitlisted, confirmed, checked_in, delivered, completed, declined,
  cancelled, expired, no_show, not_delivered, disputed); `availableActionsFor()`
  decides the buttons both apps show. `CollaborationTransitioned` → `NotifyParties`.
  `collaborations:sweep` hourly does everything below that waits for time;
  `collaborations:send-reminders` daily 09:00 (both the day before, the creator on
  the day). Refusals are `{error:{code,message,context}}`, not logged. The numbers
  are in `config/collaboration.php`.
- **Booking rules (U 2026-12-25)**:
  - *Terms*: a booking has its own copy (`terms`, `Terms::of()`, set when it is
    created): show `agreed()`, never the invitation as it is now. Changing reward,
    brief, guests or reuse asks everyone booked (`terms_proposed`); undecided
    requests take the new ones.
  - *Answers*: 7 days or the date, both ways, with reminders.
  - *Nobody scanned*: never a no-show by itself. After the day the brand is asked
    (`arrived`/`not_arrived`), after 3 days the creator, after 7 more it expires. It may answer from the end of the day on; creators read "Waiting for the brand" until they are asked: a question never stands where nobody can answer it (U 2026-12-31).
    A no-show said by the brand can be objected to for 7 days: `disputed`, settled
    in the admin (attended or no-show).
  - *Content*: due 3/7/14/30 days after the visit (`deliver_by`), reminder the day
    before; then the brand extends or closes (`not_delivered`).
  - *Reviews* complete after 3 days unless the brand says something agreed is
    missing; advertisements need approval (7 days of silence approve).
  - *Late cancellation* (< 24 h): three in 12 months weigh as one no-show.
  - *Asking again* follows three rules (`ask` in the invitation's answer); a booking that is over offers Request again by the same rules, only where the brand allows repeats (`may_ask_again`, U 2026-12-31); a closed date is `is_blackout` (no new requests, bookings stay).
  - *Deadlines* 3 to 90 days, or flexible (`deliver_days` 0: a soft end after 30). Three overdue: no new requests.
- Tables `offer_slots`, `collaborations`, `collaboration_events`. An invitation
  is an `offers` row with its own brand, `status`, description and `offer_niches`
  (collections went with 0.16.0, U); slots mirror its window columns
  (`Offer::syncWindowFromSlots()`).
- **Dates**: every booking has a slot; a slot may be any time that day
  (`any_time`, stored 23:59 UTC). Send times as ISO with an offset, never a bare
  local datetime. "Today" is the day where the visit takes place
  (`brand_locations.timezone`, `Collaboration::isVisitDay()`); never
  `isToday()`. An invitation keeps at least one date; day and time are fixed
  once someone is booked. Raising places calls `placesAdded()`,
  changing guests `Offer::syncPartySize()`.
- **Types**: review (creative control), advertisement (brief; needs approval),
  attendance (check-in completes it, nothing to deliver), gift (by post, pick-up or a code; "Accept/Request this gift", no rating). What is to be made is
  chosen, not typed (`content`: videos, posts, live stream per platform). Walk-ins from Scan. No minimum followers, no Tonight, no
  extras for a status and no "use of the content" any more (U 2026-12-30).
- **Locations (U 2026-12-30, `Places`)**: each may have its own hours, an address can be changed, one in use goes only when another takes over; who is
  booked is asked, who only asked is told. **Remote**: brands without a place have cities and a radius instead, never both; no check-in, the creator starts
  (`start`), the brand may say it didn't happen; attendance needs a place.
- **Content for a reward is an ad by law (U)**, reviews too: the booking says how to mark
  it, and no delivery goes out without the tick "It's marked as an ad" (`ad_labelled`).
- **New invitation has four steps (U 2026-12-30)**, and counts live who fits (`house/reach`, with the one change that helps most). Repeat copies everything but
  the dates. `SuggestedCreators` offers up to ten who fit.
- **Requests and invites**: brands cannot invite into a full slot, creators may
  join a waitlist; Instant Book confirms at once; one eligible location is set
  by the server, several must be chosen. The receiver of an undecided request
  gets Decline, never Cancel. Reschedules propose another open slot.
- **Check-in (U)**: the creator only shows the card; the brand scans it or
  types the 8 digits (`GET /house/scan/{member}` → confirm the face → `POST
  /house/scan {collaboration_id, card, typed}`). No PIN.
- **Ratings (U 2026-12-25)**: 1–5 stars and a comment for the two sides and the
  admins only, from the check-in on, blind until both have
  rated or 7 days are over; then a one-sided rating counts and is shown. 4 and 5 are
  positive. Brands show "4.9/5" ("5/5", never "5.0", U) from three ratings on (`Reputation::brandRating`),
  before that "New"; creators only ever show their status. **Rewards**: 1–4 of experience,
  product, gift_card, custom with the brand's words (`Offer::REWARD_TYPES`,
  `House\RewardInput`).
- What creators may request: `Offer::scopeOpenToCreators()`. Limits: 5 photos
  (cover first, staged tokens from `POST /house/covers`), 4 niches, minimum
  followers ≥ `MIN_FOLLOWER_THRESHOLD`, description lengths from Admin →
  Settings (never hard-code them).
- **Deleting** an account or an invitation goes through `Removal`,
  never `->delete()`.
- Server words mirror the client's: `Status::label()`, `Reputation::words()`,
  `Offer::REWARD_LABELS`, `Offer::COLLABORATION_TYPES`.
- **A booking's own texts are plain blocks, no accordion; proposing another date, withdrawing and cancelling are buttons, on a desktop in the right column (U 2026-12-30).** Every action the conversation shows (asking, inviting, a yes or a no, cancelling, delivering, a new date, changed terms, completing…) leads there (U 2026-12-31: always, also where nobody can write; `posted`, iOS `perform`; a rating and Scan stay where they are).
- The name above the title of an opened invitation or booking opens that profile (web `NameLink`), **never on a card, where it would be tapped by mistake** (U 2026-12-30).
- On a desktop a booking has the other side's card first in the sidebar, and its buttons under the photo, above the brief (U 2026-12-30).
- **The photo of an opened invitation or booking (U 2026-12-30)** carries the tag at the top left, brand · kind, title and facts (`PhotoTop`, iOS `PhotoPage`); **no dates on phones** (`wide`), their tile stands below; with two photos or more the strip of small ones is at the right, halfway up. A brand's own invitation on phones opens the same way.
- The booking page looks like the invitation (U): photos, brand, When, Where,
  Guests, Type, actions, brief, What you receive; **no timeline, on either side** (U 2026-12-26; the admin has it).

## Perks, deliveries (U 2026-12-25)

- **Perks by status**: `Collaboration\EarlyAccess` (hours in Admin → Settings): City
  Elite see an invitation at once, the Club after 12 h, Insider after 18, everybody after
  24; not with less than 48 h to its first date. Hidden from lists until then, a direct
  link says when. `min_status` on an invitation holds always (never "on request"); a brand
  may still invite anybody. `instant_status` on a date, the order
  of the waitlist, of requests and of the Club by `users.status_rank`
  (`statuses:refresh`, daily).
- **Deliveries**: `delivery_items`, ten links and ten pictures (private disk); what the
  brand wants is its own words (`deliverables`), part of the terms. No Results page, no PDF.
- **Calendar**: a signed `.ics` link and Google's and Outlook's; the iPhone opens iOS's
  own form and asks for no access.
- **Without internet (U)**: `features/src/offline.ts` (IndexedDB) and iOS `LastAnswers` keep
  what was loaded for 14 days, for this member alone; Log out takes it away. What changes
  something is never queued. The words: just "You’re offline" (U).
- **Your profile saves by a button (U 2026-12-30; saving by itself is gone)**: every block shows Save once something in it has
  changed, then a grey Saved (web `Block`/`useBlock`, iOS `SaveRow`/`BlockSaves`). Ticks and App settings still save at once.
- **Statistics** (`Domain/Stats`, Admin → Statistics): numbers per day and which members
  used the app on which day, 13 months. No cookies, nobody named.
- **Link previews** (`Site\LinkPreview`, `/share/{code}.jpg`). What is hidden from guests
  has none.

## Status, card and reputation

- `Reputation::RULES`; **a status once reached stays (U 2026-12-30)** (`status_reached`; only an admin sets a lower one), the way to the next is shown in four
  steps (`WaySteps`): Insider 5+ mutually rated collaborations and 80% positive; Club 15+,
  88%, 5 brands; City Elite 30+, 95%, 10 brands. An admin can fix a creator's status (`status_override`);
  members never see that it was set.
- **Card** (`GET /me/card`, web `MemberPass`, iOS `MemberCard`): full screen on
  black, prints the status (City Elite prints "Elite", the crown before it, U 2026-12-26), number as two blocks of
  four, bare QR of `/MXXXX`. Finishes and shimmers unlock by status
  (`CardStyle`); locked ones are greyed out inside a clearer edge, still easy to
  see (U), never with a lock. Card settings has
  the finishes on one strip that scrolls sideways, the statuses above it, a short line between them (U;
  `CardFinishPicker`; desktop shows all ten). **The light on a card (Holo and
  Glitter redone, U 2026-12-25)**: `CardShimmer` over the finish, *under* the words
  and the code; no spark near the code (a scanner missed it once). One light
  (`cardLight.ts`, `CardLight.swift`) counts in turns, so nothing jumps; it stays
  where it is in the room as the phone turns. Colours come from each finish
  (`tokens/src/cardFoil.ts`, tests keep the ink readable); the drawings are the same
  on both sides (`cardFoil.ts`, `CardArt.swift`). Look at all ten: `bin/browse run
  card-light-v2` (reads every code too) and the pictures `dark-cards-*`. Number:
  `User::newCardNumber()` (first two digits in a pattern, never 0 or 2 first (U 2026-12-30), Luhn check digit),
  never the M-code, never reissued; the admin can give a member another one.
- "Completed" counts completed ones alone, never cancelled ones; a profile with none says "Not yet", never 0 (U 2026-12-31).
- The profile row shows Status, Collaborations, Replies; Audience = each
  platform's rounded count, linked.

## Members (`app/Domain/{Identity,Membership}`)

- **Login (U)**: email first (`POST /auth/start`), then "Receive a code" or "Log in with password". **Whoever has no
  password gets the code at once and is never offered one (U 2026-12-31)**; an unknown address looks like one with a password.
  **Everybody with an account gets a code and is let in (U 2026-12-31)**, also under review, declined, suspended or paused, and
  lands on their one page: `MembershipTest` holds every case, website and app. Codes are 6 digits, 10 minutes, 5 tries, hashed (`LoginCodes`), the email's
  link signs in only from JavaScript. A saved login signs in with one look, at
  the first step (U 2026-12-24): phones fill in email and password together only
  while the page has both, so the email step also has a real password field
  behind the email, invisible but never hidden, without a size or out of the tab
  order. On the iPhone the keyboard opens only once that form stands still (`LoginScreen.go`), and is closed when
  somebody comes back from another page.
  Forgot password = code or link, new password, signed in at once
  (`ResetCodes`). API login with `device_name` gives a bearer token; the web
  uses the Sanctum cookie (`GET /session`).
- **Joining (U 2026-12-30, `Signup`), the same for creators and brands (U 2026-12-31)**: `/access`, then one form each, of one shape, with the least our team needs: country (`JOIN_COUNTRIES`: LV, EE, LT, FI) and city; an
  emailed code confirms the address and opens the account, **under review** until an admin decides. A creator gives two social media profiles at least, a brand one (`min_platforms_brand`). Declined: a kind page with
  the date from which they may ask again (`ASK_AGAIN_MONTHS`, 3) and one reminder then; asking again is the same form, filled in (`AskAgainForm`, iOS `AskAgainSheet`). After the approval: the welcome, then the first setup. A creator's approval emails the card with **Activate your card**: the number
  alone signs in once, within 30 days, sent off by its last digit (U 2026-12-31). Fortify `/register` is off. Nobody learns from an answer who is a member; emails match whatever their capitals
  (`User::findByEmail()`).
- **Only approved members use the app** (`account_status` 2, alias `approved`).
- **First setup (U 2026-12-25)**: before the app opens, one step at a time and none to
  skip (`Membership\Setup`; `/me` says `setup`, the steps still open): **a password first (U
  2026-12-26; only for people in their first setup)**, then creators one to five photos (U; brands too),
  name and cities, accounts, birthday, phone; brands pictures, first location, contact.
  `POST /me/setup` confirms a step, the last one accepts the terms (their version is
  kept). **Nothing said in the request is asked again (U 2026-12-31)**: `Setup::told()` leaves out socials and birthday, and `setup_told` in
  `/me` the fields name, city and contact_name. A round button leads back to steps already done (U 2026-12-31), which only the apps
  know (`looking`); the password may be changed there until the setup is over. `Setup::reopen()` asks one again. Asking, accepting, publishing and inviting
  go through `Setup::require()`. **The username is chosen there, once (U 2026-12-26)**: creators on the name's step,
  brands with their pictures (`Membership\Username`, `username_open`); later only an admin changes it. An 18th birthday is needed, and birthdays and
  creators' phone numbers are for admins only.
- **No proof that an account is theirs (U 2026-12-26, "until I think of something new")**: handles
  are typed, the audience is crawled; the setup needs one account. The code in the bio of 0.15
  to 0.17.0 is in the git history (`AccountProof`); its columns (`proven_at`, `proof_*`) are
  still in the table, unused: empty them before anything new reads them. Parked: signing in with
  each platform; `/connect/…` is kept free for it.
- **New brands wait for an admin (U) under review, as creators do (U 2026-12-31; looking around meanwhile is gone)**: `account_status` 1
  and a request until somebody approves or declines (with a reason, by email) in `/admin/membership`; `approved_at` starts the free months. A second
  brand of the same person sets itself up first (`askForBrand`), then waits the same way.
- **Suspended (U 2026-12-25)**: a member stays logged in, and can log in with a
  code, a password or a new one, but only to one page: "Card deactivated"
  (brands "Membership deactivated"; "suspended" is the admin's word alone), Log
  out, Get support (`POST /support/suspended`: one open ticket, answered whole by
  email). `EnsureNotSuspended` (alias `active`) refuses the rest with
  `account_suspended`; admins, and iPhone builds before 0.14.0 (`AppVersion`,
  header `X-App-Version`), are logged out and refused.
- What stands between the login and the app (suspended, under review,
  declined, the welcome, the first setup, welcome back) is chosen in one place: web
  `RequireAuth`, iOS `Me.door`. Pages that wait for our team ask again every 10 seconds (`useAskAgain`, iOS `AsksAgain`). **Whoever is approved is
  welcomed once (U 2026-12-30)**: `users.greet_at`, `welcome` in `/me`, `POST /me/welcomed`; one that has set itself up before, on its Home, never in the middle of something.
- **Report and Block (`Domain/Trust`, U)**: a round "…" on somebody's profile and in a
  chat, a small link on an invitation; guests can report a profile. Reports are decided
  in Admin → Reports (dismiss, warn, remove the content, suspend): the reporter hears
  that we acted, never what we did; the other side gets the reason. A block is only
  between a brand and a creator, hides both from each other everywhere (every new list
  of people or invitations leaves out `Blocks::around($userId)`), closes their chats,
  waits for upcoming bookings, and nobody is told.
- **Privacy & security (U)**: password (with the old one or a code; ends every other
  sign-in), the devices (`SignIns`: web sessions and app tokens),
  the blocked, `GET /account/export` (`DataExport`, one ZIP: a new table about members
  belongs in it), the legal pages.
- **How long we keep things** is in `Membership\Retention` and word for word in the privacy
  policy (`resources/legal/privacy.md`): change both. The terms and the policy are ours,
  written for MRX LTD (Companies House 14174587), and wait for a lawyer before the
  launch; Admin → Texts overrides them (`SiteTexts`), and their date is their version.
- **Uploads go with what they belong to (U 2026-12-26)**: `Services\Uploads::drop()` when a photo
  is replaced or its owner deleted (the models' events; `Removal` for what the database cascades),
  `sweep()` daily for the rest. A new column that names a file needs its line there, or the
  sweep deletes its files. It never runs outside production.
- **Leaving (U)**: Pause (not while bookings are open, undecided requests end;
  signed out, hidden; logging in reactivates and shows Welcome back once, `welcome_back`
  in `/me`; after a year paused, warned a week before, cancelled) or Cancel my card (password or a
  code with an email of its own, `ConfirmCodes`, never a login code; brands "Cancel my membership"). `cancelled_cards` keeps the record.
- **Settings order (U)**: creators Your profile, App settings, Card settings (U 2026-12-31),
  Privacy & security, Member support; brands (U 2026-12-26) Your profile, Manage team,
  Manage locations, App settings, Your plan, Privacy & security, Support. Log out as a link; on the website it leads to Home, as pausing and cancelling do (U 2026-12-31).
- Account: name / known as, photo (500²; framed in its rounded square first, drag and
  zoom, U: web `PhotoPicker kind="profile"`, iOS `PhotoCropper`, the same ones
  that frame an invitation's covers; admin `gfx/admin/photo-framer.js`, any file
  input with `data-frame`; held and dragged into another order, the first is the main one),
  "social media profiles" (never "social accounts", U 2026-12-30; a field per platform, empty =
  none), **one city (U 2026-12-30)**, 1–4 niches (brands may have some too, `brand_content_niches`), languages from a list
  (`Identity\Languages`; whoever chose none counts for all; a line on Home asks for them), email change by code. No
  username changes (U). Handles are stored without `@`, phones start with `+`
  (`PhoneField`, a country and the rest; one list of codes on each side).

## Team, several brands, plans (`app/Domain/{Team,Billing}`, U 2026-12-25)

- **Team**: everybody has a login of their own; their locations decide which visits they hear about, not what they see. **Manager or Staff (U 2026-12-30)**: staff do everything with
  invitations and bookings, managers also the plan, the team and the brand's settings (`EnsureManager`, `managers_only`); the owner closes the brand and can hand it on (`Team::handOver`). A person without a brand of their own is a `users` row of type
  `team` (code P…, no username). Invited by email (`TeamInvite`, 14 days), joined on the web.
- **One login, one brand for now (U 2026-12-26)**: "Your brands" is switched off
  (`SEVERAL_BRANDS`, Admin → Settings → Club rules; `several_brands` in `/me`): nobody
  opens a second brand or joins a second team, and whoever has several sees the one used
  last (`Acting::seats()`). The rest of this section is for when it is on.
- **One login, several brands**: a brand is a `users` row of type `brand`; a second one
  opened by the same person has no email. Behind the middleware `acting`,
  `$request->user()` is the **brand's** account and `Acting::login($request)` the
  person; `/me`, `/me/brand(s)` and logging out are the person's. The header `X-Brand`
  says which brand; a page of another one answers 409 `other_brand` and the apps change
  over by themselves. Whatever is about a person (password, email, devices, notices,
  name in chats) asks `Acting`, never `user()`.
- `AppNotification::send()` to a brand reaches its team (each a row and a push of their
  own); `toPerson()` one of them. Only whoever opened a brand pauses or cancels it.
- **Plans** are rows (`plans`, `/admin/plans`): Free, Plus €69, Pro €99 a month; every
  feature on or off, some with a limit (`Billing\Feature`). At the start
  nothing is limited. What counts is the dearest of running free time (`plan_grants`)
  and a subscription that is paid (`Plans::of()`), else the free plan.
- **Five features the plans tell apart (U 2026-12-31)**: How it's going, advertisements and an invitation's Results from the first paid plan on; invitations by
  status and All content in one place (`DeliveredContent`, `/house/content`, one ZIP) in the largest. `InvitationResults` counts seen, requests, visits, audience.
  The other ideas on that list were not chosen.
- **A plan only stops something new** (`Plans::require()`, 403 `plan_limit` with words
  ready to show): live invitations, bookings, locations and people stay. A creator's yes
  to an invitation is never refused; Instant Book beyond the plan becomes a request.
- New brands get 3 months of Pro from their approval, without a card; then Free. Bringing
  in a business (`/join/brand?from=BXXXX`) gives both a free month after its first payment
  (`Referrals`; never between brands of the same people). All of it is set in the admin.
- **Stripe** (`Billing\Stripe`, plain HTTP, version in the class; no package): paying,
  the card and dearer changes happen on Stripe's pages, on the website only. The iPhone
  app itself names no price: **Your plan opens the website's plan page in its drawer, already logged in (U 2026-12-31)** (`WebDrawer.openPlan`, `POST /house/plan/website` with `drawer`, one use, two minutes; the page stands alone there, `AppShell bare`). Apple's rules 3.1.1 don't allow that in every country: to be settled before the App Store. Admin → Plans →
  Connect takes the secret key and sets up products, prices and the webhook by itself.
  `plans:sweep` (daily) reads again what a webhook missed, warns a week before free time
  ends and says when it has ended. `STRIPE_FAKE=true` (sandbox) answers without Stripe.
  **Every price includes VAT (U 2026-12-31)**, everywhere it is named, the price without it in small print below (a free plan: "VAT not applicable"; `Currency::vat()`, 21% in euros, 20% in pounds, Admin → Plans); `STRIPE_TAX` only makes Stripe say how much of it is VAT, off until the accountant says how.
- **Discounts (U 2026-12-30)** (`Billing\Discount(s)`, Admin → Plans): for new sign-ups, first upgrades or existing brands, each
  brand once; a Stripe coupon per length, made on demand (`<CODE>-<months>`). Months count payments: free time comes first
  (`Discount::lasts()`). The new price is the dominant one, the old one struck through beside the tag (U). While one for new
  brands runs, the plans stand on the site's Home too. Visitors can't choose a plan, only "Request brand access" (U).
- **The panel of plans (U 2026-12-31)**: the switches stand in the middle above it; only the largest plan is on the lime artwork (`topPlan`, by price, never by name), the one a brand is on has the tag "Current plan" and an outline in the accent with the panel's own corners, the largest plan the tag alone. Name, price and every feature stand on one line in all plans (`ch-plan`, shared rows, one order for all: what a plan leaves out at its foot, `inOneOrder`); what is saved is a tag beside the name, the old price beside the new one, one small line below (without VAT · a month).
- **Euro or British Pound (U 2026-12-30)**, by name on the switch, on phones by € and £, so that both switches stay on one line (U 2026-12-31, `PriceSwitches`): chosen with the first paid plan and kept
  (`Billing\Currency`, `Plans::currencyOf()`). A plan has a price of its own at Stripe per currency, an amount off a coupon per currency;
  pounds are offered once every plan on offer has a price in them. Stripe's own conversion on its page is off (`adaptive_pricing`).
- **Paid by the year for less (U 2026-12-30)** (`Billing\Period`; per plan `year_off_kind` percent, amount or months): a product of its own at Stripe, so that
  discounts, which are for months only, never count for it. Into a year at once; out of one, and free months, when it is over (`PlanSweep`, `Billing::afterYear`).
- **The free plan may get a price (U 2026-12-30)**: then nobody pays nothing (`Plan::none()`, slug `none`); brands on it keep it a month.

## Inbox, updates, support

- **The Inbox is what people write, the bell on Home what happened (U 2026-12-30).** Inbox: one list on
  one surface, tabs All, Unread, Upcoming, Requests; for a brand the creator's photo is the large one. Past conversations open from Past bookings. Notifications
  (`GET /notifications`, `/notifications`): `waiting` on top, worked out each time from what the member has to answer, then
  `app_notifications` rows (never `message`), created only by `AppNotification::send()`; rows show the
  member's current name and photo (`subject_user_id`), `headline` + `action`. The bell counts new notifications, the
  Inbox unread messages (`GET /inbox/summary`); two sounds (U 2026-12-30): `chime-conversation` for chats and support, in an open one too (`chime.ts`, iOS `Chime`), `chime-update` for the rest. iPhone builds before 0.19.0
  (`AppVersion::HAS_BELL`) get the old answers.
- **A notice that a list is empty stands on the plain background, never on a card (U 2026-12-30)** (Home's large tile stays one).
- **No list stands straight on the background (U 2026-12-26)**: rows are on a rounded surface, on the
  iPhone an inset grouped `List` with `theme.surface` behind its rows.
- **Every request, invitation and booking has its conversation in the Inbox from the start (U 2026-12-31)**, whether or not somebody
  has written: the row says what was written or what happened last (`last_event`); what is over leaves a week after the last thing in it. Older
  messages load on scrolling up (`GET …/thread/older?before=`).
- `ThreadService` decides who may write: nobody while a request is undecided
  until the brand starts the conversation (from the booking or in the conversation itself; which **opens the thread at once**,
  U); open once confirmed; closed after cancel/decline and 90 days after
  completion. Enter sends (`MessageField`), Shift or Ctrl with it begins a line. A picture is a bubble of its own; a brand's messages show the first name of who wrote. Edit/unsend 15 minutes. An open conversation asks briefly
  (`GET …/thread?after=&version=`): every 3 seconds, 6 and 15 when quiet, 20 in a hidden
  window; a request is never held open (it took a PHP process each). The first notice shows the
  invitation's card (`invitation` in the thread answer). Attachments: photo,
  file ≤10 MB, location (private disk).
- **Support** = conversations (`SupportDesk`, codes TXXXX) **on their own page under Settings (U
  2026-12-30)**, never in the Inbox: `/me/support` lists them and begins a new one with a topic
  (`SupportDesk::TOPICS`), `/me/support/TXXXX`; the other side is "Member
  Support" with the lime crown whatever the accent (web `SupportAvatar`). An answer is a red number on Me and a red number on Support. Either side closes, a closed one is never reopened; support and the site's
  Contact form are one Inbox in the admin (`SupportDesk\AdminInbox`); a website message
  waits there until answered or put away.
- **Announcements** (`Notices\Announcement`, Admin): to creators, brands or both, a hundred
  people a minute, first to oneself; members can switch News off.
- **An email's button logs its reader in (U 2026-12-31)**: `AppLink::to($path, $user)` adds a login (`Identity\EmailLogins`: once, 7 days, over when the password or address
  changes) that `/open` or the app uses. `$user` is whoever the email goes to, never somebody else. None in emails about plans, for admins, about security, in "Turn these emails off"
  or in team invitations; Activate your card keeps its own.
- **Emails share one design (U)**: a Mailable in `app/Mail` on `emails/layout`
  with a text version (`{!! !!}` there), added to `EmailDesignTest`; never
  `Mail::raw`. Sent synchronously with the live SMTP. **Our icon in mail apps (U 2026-12-31)**: `public/gfx/images/mail-logo.svg` (SVG Tiny PS) is named by the DNS record `default._bimi`; it needs DMARC at quarantine or stricter. Their typeface comes from our own
  `/mail-font.woff2` (any origin may read it), never from Google.
- **Notices (`Domain/Notices`, U 2026-12-25)**: every update is a row, a push (web and
  iPhone) and an email, by kind (`NoticeKind`: a new `type` needs its line there), and
  each kind has an Email and a Push switch in App settings; missing = on. Emails leave
  after the answer (`Outbox`), never to a suspended, paused or reserved address;
  "Turn these emails off" is a signed link that needs a tap. Unread messages: one
  email after an hour. New invitations: at most two pushes a day, 9–21 in the
  creator's own time and within 60 km, and one email a week (`config/notices.php`).
  Admins get emails too (`AdminAlerts`), each with their own switches.
- **iPhone push** (`ApnsService`, iOS `Core/Push.swift`) is complete but for Apple's key
  (`APNS_*` in Admin → Settings): with it `/me` says `iphone_push` and the app offers
  push on Home. A tapped notice opens its `url`.
- **Web push** (opt-in per device): VAPID keys in `.env`; rotating the keys orphans every
  subscription. `/push-sw.js` is also what opens the web app without internet: its
  `fetch` handler goes to the network first, and only for the app's own pages and files.
  Tests fake the sender, except one in `WebPushTest` that runs the real one
  against a mock client: keep it (push never worked until 2026-12-23 and no
  test showed it).

## Brand and creator pages

- **Discover leaves out what is theirs already (U 2026-12-31)**: asked for, booked or completed is in Bookings; it comes back when it came to nothing, or when the brand lets them repeat and has another date (`AskingAgain::mayAsk()`).
- **Discover** has a list and a grid button beside its title (U 2026-12-30; list first, it is the default): large cards or small ones side by side, `discover_view`, kept with the account. Cards glide to their places in a new order, never jump (U; web
  `useGlide`, iOS one `withAnimation`), and the map stays put while the places
  are the same. Nothing above the cards may come, go or change height with the
  order (one caption line, always there; a location notice in every order). Map (greyscale, accent pins; the list slides over it; drawing the list down opens it, only with a swipe that begins once the page rests at its top, U 2026-12-31: iOS `turnsWhenDrawnAtTop`, web `useDrawMap`), then **two rows of pills (U 2026-12-30)**: the order as a small
  menu (Near you / Latest / Earliest) with For you (default) / All / Saved, then the niches, one's own under For you, every one under
  All: always visible, never behind a button, and no trips (U 2026-12-26); no search. Tags (U 2026-12-30): every invitation has one (U 2026-12-31, `tagOf`, iOS `photoTag`): one's own booking's status, By request / By invitation, Waitlist (orange, every date full: no "Full" at the foot any more), Early access, Instant, New, else Available in the member's accent. New in our lime whatever the accent (token `brand`), Instant green, on dark glass in every theme (`ch-photo-tag`). Ineligible invitations are greyscale:
  "By request" (the tag orange, the message grey) where one may still ask, "By invitation" (dim white) where only the brand can ask them (U 2026-12-30: never "Not eligible", never red). **Never say why, in any word (U 2026-12-30)**: no audience, status, niche or platform, two gentle lines alone (`invitation.byRequest`/`byInvitation`). A brand may
  invite anybody, who then sees "{brand} invited you." (`by_brand`). One wide card in a row on phones, two on wider screens. The heart on a card saves its brand.
- **Both Homes are a mosaic of tiles (U 2026-12-26)**, the bell and one's own photo at the top right (U 2026-12-30): two columns, four from tablets
  up (web `Tiles.tsx`, `.ch-tiles`; iOS `Tiles.swift`). Home: next booking large, without a Open card button (U 2026-12-30; without
  one the best new invitation), My Card in its finish, Eligible now on the accent,
  numbers with a large dim icon that open their lists; below, "Fresh, for you" with small cards. My Card wears its
  shimmer; no floating card here. A brand's
  (`coming`, `club_faces`, `rating` in `GET /house/desk`): the next arrivals large, to swipe (from tablets up two thirds as wide, the next one fading out at the edge, U 2026-12-30), The Club with faces, Scan,
  whoever is open by their faces with one word each (U 2026-12-31, `Waiting::onHome()`: what waits for the brand, then the invitations it sent; answered on their own page, not here), numbers, rating;
  below, "How it's going" and the **top three invitations** (U).
- **Lists (U 2026-12-30)**: Now (happening, gifts on their way, in delivery, to rate), Upcoming (under its days), Requests (All, Incoming, Sent; the red
  number), and Past behind a round button, under how it ended, headings only from two groups on (`groupBookings()`, iOS `BookingGroup`). The page opens on Now
  if anything is going on. Home counts only what the brand has to answer.
- **Bookings and Requests are cards, never rows (U 2026-12-25)**: `PhotoCard`
  with the invitation's cover, on it the status on glass, coloured (U 2026-12-30: requested orange, confirmed green, delivered
  accent, completed dim white, declined and no-show red, expired and cancelled faded, a cancelled card's photo greyscale (U 2026-12-31); `statusTone()`, iOS `StatusTone`) and the other side's
  name; one in a row on phones. Each needs its full name for
  screen readers (`label`), as a brand sees several of one creator.
- **Saving a creator is a heart (U 2026-12-26)**, never a bookmark, red once saved in every theme (U 2026-12-30, token `badge`); on a profile the buttons
  stand in the order Invite, heart, three dots (one's own: Edit, three dots), on both sides (iOS: one toolbar, `moreActions(before:)`);
  Share profile is the first line behind the dots (U 2026-12-30).
  **Creators save brands the same way (U 2026-12-26)**: `saved_brands`, `/saved/brands`, Discover → Saved (the
  brands as cards, their open invitations below).
- **The Club (U 2026-12-26)**: every creator a square photo (U 2026-12-30) with status, name, city and
  audience on it (web `PortraitCard`, iOS `ClubCard`), in a grid, never a list. City Elites
  come first in a wider row of their own that swipes (`GET /house/club?shelf=1` gives them
  apart, in `elites`; without `shelf`, for older iPhone builds, they are in `data`). On phones
  the people come first and filters sit behind a button, on both apps. Wider screens show search, city,
  Show, Audience and Order; platforms and niches sit behind More filters (U).
- **Profiles (U 2026-12-26)**, creators and brands alike. **Phones and the iPhone: the big
  photo** (`ProfileCover`): from the top of the screen, as wide as the page, fading into the
  page's colour where the name stands. It **stays put while the page moves over it and is
  blurred more and more**, late and softly (U; at most 12px), and sinks into the page's colour until nothing of it is left (U); **its top fades into the page's own colour: black in dark mode, white in light mode (U; black in both was withdrawn, it hid the black clock)**; on it the status (City Elite's with the crown), name
  (a Known as has the own name below it in brackets, `real_name`), handle and place, niches
  as one caps line, the accounts always on one line, three or more over the full width, one or two together at the left (U)
  (`.ch-accounts`, iOS `ViewThatFits`), then the numbers in a row. **Tablets and
  desktop: compact**: a rounded square photo (U, web `ProfileSquare`), beside it the words, both beginning and
  ending on the same lines at every width (U; `.ch-profile-top`), the accounts and the numbers in rows, on tablets below both,
  the blurred photo behind. Without a photo a phone shows the round one with initials. One `ProfileTop`
  on each side. **Up to five photos** (`profile_photos`, `Identity\ProfilePhotos`, the main one first): they
  slide every 5 s until a hand touches them (`useSlideshow`, iOS `Slides`); phones have small
  round ones (22px) on a narrow glass strip at the right of the big photo, halfway between the buttons and the name, wider screens the same strip along its foot
  (U). A tap opens the gallery, rounded squares to swipe; one's own asks View or Change. The whole upload is kept,
  so a photo can be framed again (Reframe); ones from before 0.18.0 can only be zoomed into.
- **A profile's two tabs (U 2026-12-26)**, full width, to tap or swipe (web `Strip`, iOS
  `SwipePages`), **About first; while it is empty the page opens on Collaborations (U)**: *Collaborations* (a brand's is called **Collaborate**, U 2026-12-30: Open invitations, Past collaborations, Collaborators; a creator's in two rows to swipe; past collaborations; then **Collaborators** in rows to swipe,
  cards like the Club's: a brand's creators, a creator's brands with their stars; hidden while there are none) and
  *About* (`Identity\About` has the catalogue: three answers out of ten questions per type, good to know, free
  text; edited at `/me/about`; visitors see no empty About). The `intro` line (≤100) stands under the handle.
- **Brands' accounts are counted like creators' (U 2026-12-30)**; one not counted yet shows its icon alone, never the platform's name; the username stands small under every network.
- `photo_url` = the larger copy (`{name}-large.webp`, up to 1200;
  `ImageCropService::saveProfile()`); photos from before 0.17.0 have none.
- **No Back link on profiles, on the web (U 2026-12-25)**; the iPhone keeps its arrow.
- Profiles are public at `/{username}` (guests get a Collaborate strip that asks to log in or to sign up, with `?return=` back to it (U 2026-12-26; kept in `return-to` for the ways in that go on from an email)).
  **Public profile (U 2026-12-31; `guests_see_profile`, `Identity\PublicProfile`)**, a switch in Your profile, is about visitors who aren't logged in alone: members and
  brands see every profile. Off: visitors get 403 `profile_private`, a dim, very blurry shape of a profile that asks them to log in (`HiddenProfile`, always the same picture), and read the
  name in no list, past collaboration or link preview either (every new page for guests asks `PublicProfile`). **Blocked, paused, suspended, cancelled or waiting for approval**: the same page for everybody,
  "This profile is currently not available" (403 `profile_unavailable`), never why. **404 "Page not found" is for nobody at all.** The username of a cancelled card stays reserved for good (`User::usernameIsFree()`).
  **Guests log in in a window over the page (U)** wherever they have the menu beside it (`GuestShell`, `LoginSheet`), and stay on that page. Share (web `ShareProfile`: the phone's own
  sheet, on a desktop the link is copied; iOS `ShareLink`). 
- **Places are named by street and city (U 2026-12-25)**: `BrandLocation::label()`
  on the server, `label` in every answer. Picking every one is "All locations"
  (`togglePlace`, iOS `ChosenPlaces`); one where a creator is booked cannot go.
- **Never count down what a brand has (U 2026-12-30)**: "all your locations", "your entire team"; the limit of 20 (`BrandProfile::MAX_LOCATIONS`) is said only once reached.
- **Locations** (`/house/locations`): LocationIQ search, added by cached
  `place_id`; never the last one or one in use.
- Uploads are cropped again on the server to WebP (`ImageCropService`).

## Follower counts (`app/Domain/Social`)

Nobody types numbers anywhere (U). YouTube, TikTok and Facebook are scraped
from logged-out pages; Instagram and X go through Bright Data
(`SOCIALS_BRIGHTDATA_API_KEY`, paid per record, reused for 168 h) or a proxy.
`socials:refresh` daily 03:00; a new or changed handle is counted right after
the response; blocks and errors leave the count unchanged. Always change
handles with `InfluencerProfile::syncSocials()`. **A handle belongs to one approved member (U 2026-12-31, `TakenHandles`)**: refused, and said while it is typed; who had it before keeps it. The same for emails and phone numbers (`Identity\TakenContacts`; a number only among creators or among brands, U 2026-12-31, and the brands of the same people share theirs); the forms to join never say it, U: a warning on the request in the admin does. Audience = every platform
added up; an invitation counts only the platforms it asks for, and one reaching the
minimum is enough (U 2026-12-25). Checks without saving:
`socials:brightdata-check`, `socials:proxy-check`. Off in tests
(`SOCIALS_ENABLED=false`), faked in the sandbox.

## Public site (`features/src/{landing,site}`)

`/`, `/how-it-works`, `/download`, `/about`, `/contact` in `SiteLayout` (menu
order = `SITE_PAGES`); signed-out forms in `AuthPage`. **Heroes (U
2026-12-24)**: only Home's fills the screen (its photo, U 2026-12-31: `hero-pair.avif`, 51 KB, `.webp` for older browsers; both faces free of the words at every width, the heads just below the menu, `.ch-home-photo`); every other page opens on the same
low one (`HERO` in `blocks.tsx`: 480px on a desktop, words at its foot, leads of
three lines on a phone) and every title is 4.5rem (3rem on phones). Their photo
fades out with a mask (`ch-hero-photo`), never with paint. The slides on How it
works swipe; arrows only on a desktop. **Download (U)**: App Store, Google Play
and the web version. The stores' buttons are placeholders ("Coming soon") until
Admin → Settings has `APP_STORE_URL` / `GOOGLE_PLAY_URL`; at launch use the
stores' official badges. Photos greyscale only (Unsplash,
`public/gfx/images/site`), no brand logos. Banned (U): vertical text, circular arrow buttons (except the How
it works slider), accent tiles over photos, photo galleries/marquees, all-caps
manifestos, hover photos, any photo zoom or parallax. Section labels are
`<Pill tone="accent">`; FAQs use `Accordion`. The sample card is always
Electric (`standard` in the data, U 2026-12-26) + Sheen, MEMBER, 1111 0000. The status scale lists the four
statuses and what earns each. The marquee video and `Banner-img-1.jpg` are
template art, licensed and staying (U 2026-12-25);
`clients/scripts/banner-folds.php` makes that artwork's folds without their
colour, which Home's "New for you this week" lays over the member's accent
(hard-light, U 2026-12-24; a token test keeps its words readable). The highlighted
plan, the lime tiles and the first answer on About stand on the same artwork (U 2026-12-26): `features/src/folds.ts`,
iOS `AccentFolds`.

## Admin (`/admin`)

- **On Adminator 4.5 (U 2026-12-31)**: its built CSS in `public/vendor/adminator`, ours over it in `public/gfx/admin/admin.css`,
  `admin.js` (menus, tabs, dialogs, search, dates; no package), icons from `public/vendor/tabler/icons`. Black, the website's typefaces,
  classic sidebar, compact; dark, light or automatic per admin (`/admin/security`). Use its parts (`card`, `kpi`, `tabs`, `badge`, `btn--…`), `.row` with
  `c1`–`c12` / `l…`, `.stack`; the lists' pages are `admin.partials.pager`.
- Plain form posts, flash `admin_success` (an action without it is not in the Log), `data-confirm`, times through `admin.partials.when`.
  **The admin has a login of its own at `/admin` (U 2026-12-31)**, with a session of its own (`AdminSession`: cookie `…-admin`, path `/admin`), so an admin
  can use the site as a visitor or a member at the same time; an admin's address never logs in on the website or in the app (`User::mayLogIn()`).
  `EnsureAdminConfinement` shows guests that login and members a 404.
- Roles owner / manager / support (`AdminRoles`, by route name: give a new route its place; managers see subscriptions, only owners
  change them or see payments), optional two-factor. One owner always remains.
- **Menu in five groups (`Support\AdminMenu`)**: Overview (Dashboard, Statistics), Club (Requests, Members with Cancelled cards, Invitations,
  Bookings), Care (Inbox, Reports, Announcements), Money (Subscriptions, Payments, Plans with Discounts, Free months, Stripe), System (Settings,
  Texts, Health with Errors and Log, Changelog). A place with several pages shows them as tabs. The search (Ctrl K, `SearchController`) finds members,
  invitations, bookings, pages and settings. A new scheduled command needs its line in `Ops\JobRuns::LABELS`.
- **Any brand's plan can be changed (U 2026-12-31)**, up or down, on its own page: `BillingDesk::set()`, a grant with the reason `set`. It lasts until the current period is over (a
  subscription ends then), after that the brand renews itself.
- **Money through Stripe (`Billing\BillingDesk`)**: change a brand's plan (from the next payment, or settled now), discounts, end or go on,
  refunds in full or part, another try, void. Tried against the real test account 2026-12-31. **Test payments are no income (U 2026-12-31)**: `subscriptions.live`, `Invoice::real()`, tag Test.
- **Close the club** (`Site\Maintenance`, `ClosedForNow`, Settings → The app): everybody but admins gets a 503 with `X-Closed`, on which the web app
  and the iPhone show "We’ll be right back" and come back by themselves; login, Stripe's webhook and error reports stay open.
- **Texts and languages (U 2026-12-30, `Domain/Words`, Admin → System → Texts)**: every text of the website, the iPhone app, the server and the
  emails is edited there, in every language; languages are added, renamed, switched on and off, removed. Nothing changes for
  members before **Publish**, which needs no app update: answers carry `X-Words` (`lv.3`) and both apps fetch `GET /words/{language}`.
  With one language there is no choice to be seen; with more, App settings has a block (kept with the account, and on the phone after Log out)
  and the website a round button after Log in. A language switched off falls back to English.
  **A sidebar shows where a text appears (U 2026-12-31, `Words\Places`)**: pictures of both apps with a box around it, in `storage/app/word-places` (not in
  git). They are made by walking through every page: `bin/word-places` for the website, the journeys' `words-*.txt` for the iPhone
  (`words:places <folder> --iphone`); do both again when pages have changed.
  **One and many (U 2026-12-31, `Words\Numbers`)**: a language has a field per form of its own (Latvian: 1, 21 / 0, 10, 11 / the rest), kept as `~one~{original}`; the
  apps get the rule as 200 letters (`plural`). The first whole number in a text decides; words beside a number of their own get it as `count`
  (`t(key, { count })`, `tr("…", count:)`) and stand in `Numbers::BESIDE`; what a new placeholder for a number is called stands in `Numbers::NAMES`.
  **The website changes its language in place (U 2026-12-31)**: `changeWords()` and everything is drawn once more from the top (`main.tsx`), never a reload: so no
  `t()` in a constant, a `useMemo` or a `useState`.
  **Google Translate beside every translation (U)** (`GoogleTranslate`, `GOOGLE_TRANSLATE_KEY`): only fills the field.
  Only what can be read on the picture gets a box (`tools/browser/words.mjs`, `Places::readable()`): after a new walk look at the boxes themselves, cut out in one sheet.
  A text that stands in one place alone is never kept as that place (`@name`), and nothing written may be hidden from the admin (`Words::tidy()`); what the
  site's pages borrow from the app is in `Catalogue::ALSO`.
  In code the English text is the key: PHP `w('… {name}', [...])`, web `t()` from `en.ts`, iPhone `tr("…")`, never a word built from pieces or
  from an enum's name. After changing texts: `npm run texts:build` in `clients`, then `php artisan words:collect` (as for the API, on the test
  database); `WordsTest` fails when the lists in `resources/words` are stale. In English still: iOS's permission questions, the data export.
- Settings are grouped (`AppSettings::TABS`, names in `LABELS`); the tab Server has the rest of the `.env`, **unmasked and
  editable (U)**, without what nothing reads (`UNUSED`). Every save backs the file up to `storage/app/env-backups`.

## Data and URLs

- **No numeric ids in URLs**: `PublicCode` (5 capitals, no I/O): B brand, M
  creator, A admin, E invitation, C booking = request = chat, T support.
  Routes opt in per parameter (`{offer:code}`).
- `/{username}` is the last route in `routes/web.php`; codes there redirect.
  Usernames: lowercase, unique across types, not reserved.
- Several models set `$table` (`InfluencerSocial` →
  `influencer_social_accounts`); relations use pivot-like models, not
  `belongsToMany`. `users.name` is an internal placeholder for brands (show
  `business_name`); show members by `User::displayName()`.
- Cities: local GeoNames `locations`; addresses: LocationIQ →
  `brand_locations`.
- Fresh databases build from `database/schema/pgsql-schema.sql`; re-run
  `schema:dump` (no `--prune`) now and then.
- Demo data: `demo:v2`,
  `demo:riga` (18 made-up brands on live) `seed|remove`.

## Security and operations

- Limiters (`AppServiceProvider`): `email-code`, `login-code`,
  `join`, `contact`, `geocode`; add one for anything that sends email, checks a
  short code or calls a paid API. Every model-bound route checks ownership and
  gets a cross-party test.
- Fortify only does the login's and logout's routes and the rule for new passwords;
  everything else of it is off.
- **PHP's own limits** are Plesk's (`plesk bin site --update-php-settings cityelites.com
  -settings <file>`), never the generated pool file: 24 processes, uploads 16 MB (request
  20), memory 256 MB. They were 2 MB until 2026-12-26 and larger files failed, which no test
  shows.
- **Scheduler** runs from the site user's crontab (PHP 8.5). Nothing is queued;
  if something implements `ShouldQueue`, add a worker.
- **Backups**: `db:backup` daily 23:30 UTC → `storage/app/db-backups/nightly-*`
  (checked with pg_restore, 30 days); Plesk's nightly file backup takes them
  along, on this server. A copy elsewhere: postponed by the user ("Decide
  later"). Restore: `pg_restore --clean --if-exists --no-owner -h 127.0.0.1 -U
  influencer -d <database> <file>`, on a scratch database first.
- DBs `influencer` (live), `influencer_testing`, `influencer_browser`
  (disposable; never point a tool at the live one).
- Composer: `COMPOSER_ALLOW_SUPERUSER=1 /opt/plesk/php/8.5/bin/php
  /usr/local/psa/var/modules/composer/composer.phar`, then chown back.
  `composer audit --locked` was clean on 2026-12-25: keep it so.
- **Errors** (`Ops\ErrorLog`, Admin → Errors): the server's faults, the browser's
  (`errorReports.ts`, `BrokenPage`) and the iPhone app's (crashes, unreadable answers),
  by kind, for 90 days, one email for each new kind; codes and tokens are cut out.
- `SESSION_COOKIE` is fixed in `.env` so renaming the app signs nobody out.

## Standing gotchas

- **iPhone: a phone's main thread has a 1 MB stack, the simulator's 8.** Many screens as
  one SwiftUI type overflow it at the start (0.14.0 closed right after opening for every
  brand, and no simulator showed it). Each tab, door and pushed page is `.boxed()`, a long page's
  sections are `part { }`, and what every view reads is a reference (`Theme`), never a large
  value; `scripts/stack-depth.py` measures every page on the Macs; the
  journeys run as Release with a phone's 1 MB; the phone's build asks for 8 (`project.yml`).
- API resources read `request()`, not the injected FormRequest clone (share via
  `request()->attributes`). Scramble infers weak types from closures: cast
  values and describe shapes in the docblock.
- `SpaController::__invoke()` takes no arguments (Laravel passes route
  parameters by position): use `page($status)`.
- Tailwind scans only `packages/ui` and `packages/features`. `cx` does not merge
  classes: two paddings on one element = whichever CSS comes later.
- Lightning CSS keeps only `-webkit-backdrop-filter` when both values are equal:
  `glass` feeds them from two variables (`e2e/glass.spec.ts`).
- `--ch-gradient-backdrop` holds two gradients: one `background-size` for all
  layers. The page's container traps `fixed`: full-screen things use a portal,
  strips are `sticky`. A page animation must end (`backwards`, never `both`), or
  Chrome drops the blur of every bar inside. The card is sized to its stage (`card-stage`, `cqh`), not the
  viewport.
- iPhone: a page that slides in is laid out with animations off, and a blur held
  then is whole at once (a grey bar with a hard edge, 0.11.0): `BlurSheet.hold()`
  turns them on, and the sheets are held again after the slide. Look at headers with
  `-screenshot.slidesIn YES`, not launched straight into the page.
- iPhone: a sheet of the headers' blur (`BlurSheet`) is a blur held on its way
  (all of `.dark` is 20pt, of `.light` 30pt). Size, then mask, then blur: with
  the mask last it ends in a hard line. Stopping the animator loses the blur.
- iOS may lay its own player over any `<video>`: decoration plays there as
  `<img src="….mp4">` (Safari's engine only; `Marquee`).
- Playwright's WebKit on Linux draws no `backdrop-filter` at all: judge glass on
  the web in the simulator's Safari on a Mac (`simctl openurl`).
- iPhone: every login gets fresh pages (`SessionGate`, `.id(session.logins)`):
  SwiftUI can bring back pages that faded out at Log out, on their old tab. While
  they fade `me` is gone: pages name the member with `session.shown`.
- iPhone: a picture that fills its frame (`scaledToFill`) still takes taps where it is cut
  off, over the buttons beside it: `.allowsHitTesting(false)` on it, `contentShape` on the frame.
- iPhone: whatever is private (a chat's photo, a delivery's picture) needs the token: `InboxAPI.attachment`, never `RemotePhoto` or `AsyncImage` (delivered pictures never showed until 0.22.0).
- iPhone: a `ZStack` gives flexible views (a `Canvas`) the size of its largest child, not
  its own frame's: say theirs (the glitter's sparks sat in the card's top left, 0.14.0).
- iPhone: never a `ViewThatFits` inside another one: with a text about as wide as its room the two measure
  each other forever, and iOS closes the app after ten seconds (profiles, 0.21.1). Measure the text instead.
- iPhone: nothing behind a header's buttons may have a tap gesture (they lose
  their taps to it); a nearly clear colour keeps taps from the rows instead.
- iPhone: a closure written in main-actor code that iOS may call on another
  thread (an `errorHandler`, a completion) is `@Sendable`, or the app crashes
  there (closing My Card did, when a turn of the screen was not answered).
- The older Xcode gives up on one long SwiftUI expression ("unable to
  type-check"): gestures, layers and arithmetic in parts with their types.
- An effect must not return what `window.scrollTo()` gives back: newer browsers answer
  with a promise, which React then calls as the clean-up. Braces.
- Leaflet markers are buttons named like the invitation: scenarios find cards
  with `locator('button').filter({ hasText })`.
- `imagedestroy()` is deprecated; `STRICT_DEPRECATIONS=1 bin/verify` before a
  PHP upgrade.
- Validation: `exclude_if`/`exclude_unless` first. Postgres join-updates: raw
  `UPDATE … FROM`. `account_status` and timestamps are not fillable: use
  `forceFill()`.
- Pint gates only the API paths in CI.
- YouTube needs the cookie `SOCS=CAI` from this German server. Instagram and X
  refuse datacenter IPs.
- Dark finishes print a light QR: the scanners also read inverted frames.
- A wrong server error right after root-side work: check file ownership first.

## Open items

- For the user on a real iPhone (0.11.0 tried, all good, 2026-12-25):
  the look and feel of each new build.
- Before launch: the terms and the privacy policy checked by a lawyer and an accountant,
  removing every demo and test account (U), making the repository private again.
- Not built: a typing indicator.
