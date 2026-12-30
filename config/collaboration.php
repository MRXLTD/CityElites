<?php

return [
    // Advertisement content the brand never answers is released after this many days ("silence approves").
    'auto_release_days' => (int) env('COLLAB_AUTO_RELEASE_DAYS', 7),

    // A review completes by itself after this many days, unless the brand says that something agreed is missing.
    'review_release_days' => 3,

    // A request or an invitation nobody answers: whoever has to is reminded after these days, and the day before the date; it expires after the last or once the date has come.
    'answer_reminder_days' => [2, 5],
    'answer_days' => 7,

    // At the door the creator agrees to a walk-in on their own phone, within this time.
    'walk_in_minutes' => 120,

    // Content that is late this many times over: no new requests until some of it is handed in.
    'overdue_allowed' => 3,

    // Gifts: without an address the creator is reminded after these days, and at last it goes to somebody else ...
    'gift_address_reminder_days' => [2, 5],
    'gift_address_days' => 14,
    // ... the brand is reminded to send it; and the creator is asked whether it has arrived, until it counts as received.
    'gift_send_reminder_days' => 5,
    'gift_arrived_reminder_days' => 14,
    'gift_received_days' => 30,

    // Nobody was scanned: after this many days of silence the creator is asked instead of the brand, and after as many again it closes for good.
    'arrival_brand_days' => 3,
    'arrival_creator_days' => 7,

    // How long a creator may object to a no-show.
    'objection_days' => 7,

    // Ratings open with the completion and close this many days later.
    'rating_days' => 7,

    // Wrong cards and numbers at the door, for each person.
    'checkin_attempts_per_minute' => 10,

    // A cancellation this close to the slot start is late; this many within 12 months count as one no-show.
    'late_cancel_hours' => 24,
    'late_cancels_per_no_show' => 3,

    // Hours a status sees a new invitation before everyone else (Collaboration\EarlyAccess).
    'early_access' => [
        'insider' => (int) env('EARLY_ACCESS_INSIDER', 6),
        'club' => (int) env('EARLY_ACCESS_CLUB', 12),
        'city_elite' => (int) env('EARLY_ACCESS_CITY_ELITE', 24),
    ],
];
