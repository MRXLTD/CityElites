# Collaboration model (v2 proposal, Phase 0)

One aggregate, `Collaboration`, replaces `applications` + `visits` + the
derived `displayStatus()`. It is the single source of truth for "where is this
deal". Conversations, deliverables and payments hang off it.

Status: **design only.** No migration exists yet. Because the database holds
test accounts only, v2 tables are created fresh and seeded with fixtures; there
is no data migration from `applications`/`visits`.

## Vocabulary

| Old | New (code and UI) |
| --- | --- |
| Offer | Invitation (`offers` table keeps its name for now) |
| Campaign | Collection (optional grouping) |
| Application | Request (a Collaboration in `requested`) |
| Visit | Booking (a Collaboration from `confirmed` on) |

## States

```
requested --accept--> confirmed --check_in--> checked_in --deliver--> delivered --release--> completed
    |  \                  |  \                       \
    |   waitlist          |   no_show                 dispute --> (admin decision)
    |                     cancel
    decline | expire | withdraw           (all exits keep the row)

delivered --request_changes (advertisement only, brand, note)--> checked_in --deliver--> delivered
```

Stored states: `requested`, `waitlisted`, `confirmed`, `checked_in`,
`delivered`, `completed`, `declined`, `expired`, `cancelled`, `no_show`,
`disputed`. Nothing is derived at read time. `expired` and `no_show` are
written by the scheduler.

Instant Book: `requested` is skipped; the row is created directly in
`confirmed` when the slot's rules and the creator's tier allow it.

Cash deals add a guard: `confirmed` requires `payments.status = funded`.

## Transitions

| Transition | Actor | Guard | Event |
| --- | --- | --- | --- |
| request | creator | eligible, no active request for the invitation, slot has capacity or waitlist | `CollaborationRequested` |
| accept | brand | slot capacity under row lock; if cash, escrow funded | `CollaborationConfirmed` |
| decline | brand | requested only | `CollaborationDeclined` |
| withdraw / cancel | either | before check-in; cancel fee rules | `CollaborationCancelled` |
| check_in | brand host | valid pass (QR token or PIN), throttled | `CollaborationCheckedIn` |
| mark_no_show | scheduler | slot date passed, no check-in | `CollaborationNoShow` |
| deliver | creator | proof submitted | `DeliverySubmitted` |
| approve / auto-release | brand / scheduler | approved, or N silent days | `CollaborationCompleted` |
| dispute | either | within dispute window, reason from fixed list | `CollaborationDisputed` |

Each transition is one action class. It runs inside a transaction, appends a
row to `collaboration_events`, and dispatches a domain event. Notifications,
push, chat event cards and standing updates are listeners of those events, never
called from controllers.

## Tables (proposed)

- `collaborations`: id, offer_id, slot_id, creator_user_id, brand_profile_id,
  location_id, status, initiated_by (`creator`|`brand`), party_size,
  proposed_note (the single intro note), confirmed_at, checked_in_at,
  delivered_at, completed_at, cancelled_by, cancel_reason.
  Unique active request per (offer, creator) via a partial index on active states.
- `collaboration_events`: append-only log (id, collaboration_id, type, actor_id,
  payload, created_at). Replaces `logEvent` cards and the status derivation.
  Chat event cards render from this table.
- `offer_slots`: id, offer_id, starts_at, capacity, party_size_max, instant_book
  (bool), instant_min_tier, blackout (bool). Replaces "specific dates" N-offer hack.
- `deliverables`: id, offer_id (template) and collaboration_id (instance), kind,
  due_at, proof_url, proof_note, status (`pending`|`submitted`|`approved`|`changes_requested`).
- `threads` / `messages`: one thread per collaboration, opened at `confirmed`.
  Before that, only `proposed_note` and one brand reply.
- `payments`: id, collaboration_id, provider, provider_ref, amount_cents,
  currency, platform_fee_cents, status (`pending`|`funded`|`released`|`refunded`|`split`),
  funded_at, released_at. The provider holds the money; this table mirrors it.
- `payouts`: creator payout requests mirrored from the provider (KYC status
  lives with the provider, we keep a reference).
- `memberships`: user_id, tier (`member`|`insider`|`icon`), standing_score,
  strikes, reviewed_at. Updated by listeners, never by controllers.
- `plans` and `brand_subscriptions`: admin-configurable pricing (monthly fee,
  included scans, per-scan fee, seats, houses, escrow take rate).

Carried over unchanged: `users`, profiles, social accounts, niches, audience,
brand locations, push subscriptions, notifications.

## Rules to preserve from v1

All locations vs chosen locations per invitation; pooled capacity across a
collection; per-invitation platform and follower rules; handles stored without
`@`; blind mutual rating; PIN throttling (10/min per user, 5 misses burn the
code); admin overrides go through the same transition actions and leave an audit
row.

## Open questions

- Cancel fee percentages and the silent-day release window (settings, not code).
- Whether `collaborations.status` uses a PHP enum plus a Postgres CHECK, or a
  small state-machine package. Default: native enum, no package.
- Escrow provider (Mangopay or Stripe Connect), decided after the sandbox spike.
