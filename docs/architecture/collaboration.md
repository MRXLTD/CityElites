# The collaboration model

One aggregate, `Collaboration`, is the single source of truth for a deal
between a brand and a creator: request, booking, check-in, delivery and rating
are states of the same row, and its code (CXXXX) is the request, the booking
and the conversation. Code: `app/Domain/Collaboration`.

## States

```
requested --accept--> confirmed --check in--> checked_in --deliver--> delivered --approve--> completed
   |   \                 |  \                    |   ^                    |
   |    waitlisted       |   no_show             |   '--request changes---'  (advertisement only)
   |                     cancelled               '--> completed              (attendance: at check-in)
   declined | expired | cancelled                every exit keeps the row

gift:     requested --accept--> confirmed --sent--> --received--> completed      (no visit, no rating)
walk-in:  the brand scans --> requested (walk_in) --the creator agrees--> checked_in
```

- Instant Book skips `requested` (`offer_slots.instant_book`, with an optional
  lowest creator status in `instant_status`); a gift may be `gift_first_come`.
- A brand can complete a booking at any time from the check-in on.
- A creator may join the waitlist of a full date; a freed or added place moves
  the first one up to `requested`. A brand cannot invite into a full date.
- One active collaboration per creator and invitation (partial unique index).
- `disputed`: the creator objects to a no-show; the admin settles it.

## Who changes what

`CollaborationMachine` is the only code that changes a status. Every method
takes a row lock, checks who acts and from which state, writes the new state,
appends to `collaboration_events` and dispatches `CollaborationTransitioned`;
`Listeners\NotifyParties` turns that into updates and push messages.
`availableActionsFor()` tells a party what they can do next, and both apps draw
their buttons from it.

| Who | Methods |
| --- | --- |
| Creator | `request`, `deliver`, a gift's address and `received`, the yes to a walk-in |
| Brand | `invite`, `checkInByCard`, `walkIn`, `complete`, `requestChanges`, a gift's `sent` |
| Whoever received the request | `accept`, `decline` |
| Either | `cancel`, `proposeReschedule`, `acceptReschedule`, `declineReschedule`, `rate` |
| Admin (always with a reason) | `adminMove`, `adminCheckIn`, `adminComplete`, `adminConfirm`, `adminRate`, `adminCancel` |
| Scheduler | `sweep` (hourly): expired requests, visits nobody scanned, lapsed date changes, overdue content, "silence approves", gifts nobody confirmed |
| Deleting an account or invitation | `closeForRemoval`, called by `Removal` |

## Tables

- `collaborations`: the parties, invitation, date (`offer_slot_id`), location,
  status with its timestamps, a proposed date change (`proposed_slot_id`,
  `reschedule_*`), the delivery and asked changes, both ratings, reminders,
  `conversation_opened_at`.
- `offer_slots`: the dates of an invitation (`starts_at`, `any_time`,
  `capacity`, `party_size_max`, Instant Book). A place is held from `confirmed`
  on.
- `collaboration_events`: append-only history (type, actor, from and to,
  payload). The chat's notices and the admin history are drawn from it.
- `collab_messages`, `collab_reads`: the conversation (`app/Domain/Messaging`).

`offers` is an invitation (its brand, status, description and niches are its own);
it keeps its old name, and its window columns mirror the slots.

## Rules worth knowing

- "Today" is the day where the visit takes place (`Collaboration::timezone()`).
- Ratings open with the completion, for 7 days, and stay hidden until both sides
  have rated or the time is over (`Reputation`). A gift has none.
- What was agreed is the booking's own copy (`terms`, `Terms::of()`), with the
  content piece by piece (`Content`).
- Asking again: `AskingAgain` decides (never sent, declined, cancelled, no-show,
  been there, over).
- A brand has addresses or, without a place of its own, cities with a radius
  (`Places`, `brand_locations.remote`), never both. For cities there is no check-in:
  the creator sends `start`, the brand may confirm it or say it didn't happen.
- Who fits an invitation and how many that is: `InvitationMatch` and `Reach`.
- Refusals are `CollaborationException`s: `{error: {code, message, context}}`.

## Not built

Payments. If cash deals return, `confirmed` would require money held by a
licensed provider (Mangopay or Stripe Connect), mirrored in its own table; the
platform never holds it.
