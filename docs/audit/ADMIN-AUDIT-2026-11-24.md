# Admin audit, 24 November 2026

Scope: `/admin`, what members use in the React app, API v1, domain code, scheduled
commands, checked against code and the live schema (read only). Severity: **high**
(harm, data loss, lockout), **medium** (wrong or missing), **low** (wording, tidiness).
Status: fixed, decision (yours), proposed (not built).

Verified with 257 PHPUnit tests (33 new), client lint, types and token tests, the
member journeys creator, brand, join, chat and restored, and the new `admin-v2` journey at phone and
desktop. Not checked: a real device, real push delivery, real emails.

## 1. Bugs

| # | Sev | Finding | Where | Status |
|---|---|---|---|---|
| 1 | high | The test suite wrote its fake 3-line `.env` files into the live backup folder; 57 of 69 "backups" offered for one-click restore would have taken the site down | `EnvFileService`, `AdminSettingsSessionTest` | fixed: only whole files listed or restored; tests and sandbox can no longer write there |
| 2 | high | Suspension only blocked the next login: an open session or app token kept full access; a suspended brand's invitations stayed in Discover | `EnsureNotSuspended`, `User::signOutEverywhere`, `Offer::scopeOpenToCreators` | fixed |
| 3 | high | Deleting an account, invitation or collection erased confirmed bookings without telling the other side, left dead notification links and private chat files | `Domain/Collaboration/Removal` | fixed |
| 4 | high | A join request with two handles on one platform was accepted, then failed with an error page when the approved creator chose a password | `JoinRequest`, `MembershipService`, `JoinScreen` | fixed |
| 5 | high | Saving any handle (Account or admin) recreated all of them, so an Instagram or X count fell to 0 for good while those platforms are not crawled | `InfluencerProfile::syncSocials` | fixed |
| 6 | high | Open sign-up (`POST /register`) is still reachable: accounts skip the review queue and can browse | `.env` `MEMBERSHIP_OPEN_REGISTRATION` | decision 1 |
| 7 | med | Login and "forgot password" failed when the email's capitals differed | `User::findByEmail` | fixed |
| 8 | med | Saving Settings rewrote every line of `.env`, folded inline comments into values and added a blank line each time; a line break in a value could add another setting | `EnvFileService`, `SettingsController` | fixed |
| 9 | med | Waitlist: the brand was not told when a request moved up; raising a date's places moved nobody | `NotifyParties`, `placesAdded` | fixed |
| 10 | med | A brand could remove its last date; the invitation then vanished from its own lists | API `last_date` | fixed |
| 11 | med | Discover and brand profiles listed invitations whose last date had started (or that never had one) | `scopeOpenToCreators` | fixed |
| 12 | med | Changing the guests left existing dates with the old party size | `Offer::syncPartySize` | fixed |
| 13 | med | Admin could change the collaboration type under open bookings (approval or attendance would switch mid-way) | `Admin/OfferController` | fixed |
| 14 | med | Undoing a no-show gave an error page when the creator had booked again | `adminCheckIn` | fixed |
| 15 | med | An unsent or removed message kept its shared location, and its words stayed in the other person's notification | `ThreadService` | fixed |
| 16 | med | A photo or location added by an admin did not complete a brand's profile | `Admin/UserController` | fixed |
| 17 | med | Admin socials: duplicate platform gave an error page; removing the last handle or niche was refused | `Admin/UserController` | fixed |
| 18 | low | An expired brand invitation told the creator "Your request expired" and told the brand nothing | `NotifyParties` | fixed |
| 19 | low | Every booking push began "Notification"; fallback and test pushes opened a retired URL | `AppNotification` | fixed |
| 20 | low | Legacy page linked to a member profile an admin is bounced from | `admin/applications/show` | fixed |
| 21 | low | Server time shown unlabelled on join requests, members, backups | `admin/partials/when` | fixed |
| 22 | low | Refused booking actions were logged as errors (50 MB log) | `bootstrap/app.php` | fixed |
| 23 | low | "Today" (check-in, PIN, no-show) is the UTC day, so a slot between midnight and the local offset counts as the day before | `CollaborationMachine` | decision 6 |

## 2. Missing admin counterparts

| Member feature | See | Edit | Delete | Override | Status |
|---|---|---|---|---|---|
| Invitations (list across brands, by code, state, reward) | new | yes | yes | pause | fixed, `/admin/invitations` |
| Rewards, gallery, platforms, locations, guests | yes | yes | yes | | brand API's limits now |
| Dates, any time, places, Instant Book | yes | places and Instant Book new | yes | | fixed |
| Bookings: request, waitlist, confirm | yes | | cancel | confirm new | fixed |
| Ratings | yes | new (set, clear) | | yes | fixed (known gap) |
| Content review | yes | no | no | complete | proposed A8 |
| Reschedule | yes | | | move | complete; new filter "New date proposed" |
| Threads and attachments | yes | no | message | | complete |
| Join requests | yes | private note new | new | own words, reconsider, withdraw new | fixed |
| Account approval (only approved creators are in the Club) | new | new | | | fixed |
| Club, standing, member card | yes | finish, shimmer | | via ratings | standing in the app's words |
| Crawler | new dashboard panel | no | | no | proposed A3 |
| Creator cities, brand locations | yes | yes | yes | | brand search by address: proposed A9 |
| Notifications, push devices | yes | no | device | test push | complete |
| Preferences (theme, accent, chime) | yes | no | | | view only is enough |
| Contact messages | yes | read state | yes | | complete |
| Public site text and photos | no | no | | | in code; proposed A10 |

## 3. Redundant

Removed (provably unused by the app): admin timing, window and slot fields; collection
dates, featured flag and pooled capacity fields; the "ended" collection filter; counts
of legacy applications; legacy status override and the two `visits:*` schedules now run
only with `LEGACY_UI=true`. No table, column or data was dropped.

Kept, needs your word (decision 4): Audience checkboxes (not shown anywhere), the Legacy
section (13 applications, 9 visits, 11 chats), 22 invitations without dates (test data),
`.env` font and theme keys (marked "only the retired screens"), unread keys (marked).

API without a front-end caller: `PUT /house/slots/{slot}` (brands cannot edit a date,
only remove and add), `POST /collaborations/{code}/check-in` (older PIN route, replaced
by `/house/scan`), `GET /me` and `/health` (for native apps). No front-end call lacks an
endpoint.

## 4. Harmony

Fixed: one list of platforms (the join form offered 3 of 5), reward and type names,
booking status words, standing words, niche limit (admin 6, join 8), guest and name
limits, phone format, email case, "Creator", "Invitation", "Collection", "Live / Paused",
brands listed by business name, legacy badge labels renamed to City Elite / Well regarded,
missing error words in the app, platform names in "you need ..." messages.
OpenAPI and client types regenerated. N+1: none on any admin page (2 to 40 queries).

## 5. Ideas, by value and effort

| # | Idea | Value | Effort | Advice |
|---|---|---|---|---|
| A1 | Audit log of every admin action (today only bookings keep one) | high | small | do first |
| A2 | Reports from members ("report this member / message") with a queue; `disputed` ("In review") exists but nothing sets it | high | medium | do |
| A3 | Crawler controls: refresh now, crawl a join request's handles so reviewers see real counts | high | small | do |
| A4 | Admin roles and two-factor sign-in (Settings shows every secret) | high | medium | do before launch |
| A5 | Announcements to all, brands or creators (in-app and push) | medium | small | do |
| A6 | View as member (read only) | medium | medium | later |
| A7 | Bulk approve, waitlist, pause | medium | small | when queues grow |
| A8 | Edit or return a delivery on a party's behalf | medium | small | with A2 |
| A9 | Address search for brand locations in admin | low | small | nice to have |
| A10 | Editable public site text and photos | medium | medium | later |
| A11 | Featured invitations (the column is there) | medium | small | product choice |
| A12 | System health page: last scheduler run, mail, push, disk, log errors | medium | small | do |
| A13 | Creators edit niches, brands edit a date, in the app | medium | small | do |
| A14 | Use the join request's city as the creator's home city | medium | small | do |

## 6. Decisions for you

1. **Turn off open registration?** Advice: yes. Settings → Club rules → Open registration → Off.
2. **May an account that is not approved use the app?** 25 live accounts (test ones) are "email
   verified" only: they can request and publish, but creators are not in the Club. Advice: require approval.
3. **Suspending: cancel the open bookings too?** Today they stay, for an admin to cancel. Advice: ask in the dialog.
4. **Clear the leftovers of the retired app?** Legacy section, 22 dateless invitations, audience field, and the
   35 remaining fake `.env` backups (hidden now, still on disk). Advice: yes, all test data.
5. **Which ideas next?** Advice: A1, A3, A13, A14, then A4 before launch.
6. **Local days:** store each brand location's time zone so "today" is the visit's own day? Advice: yes, before launch.
