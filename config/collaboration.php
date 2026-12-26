<?php

return [
    // Advertisement content the brand never answers is released after this many days ("silence approves").
    'auto_release_days' => (int) env('COLLAB_AUTO_RELEASE_DAYS', 7),

    // A review completes by itself after this many days, unless the brand says that something agreed is missing.
    'review_release_days' => 3,

    // A request the brand does not answer: reminded after these hours, expired at the last.
    'answer_reminder_hours' => [24, 48],
    'answer_hours' => 72,

    // Nobody was scanned: after this many days of silence the creator is asked instead of the brand, and after as many again it closes for good.
    'arrival_brand_days' => 3,
    'arrival_creator_days' => 7,

    // How long a creator may object to a no-show.
    'objection_days' => 7,

    // Ratings close this many days after they open.
    'rating_days' => 14,

    // Visit pass lifetime and abuse limits (same rules as the legacy QR/PIN flow).
    'pass_minutes' => 10,
    'checkin_attempts_per_minute' => 10,
    'pass_max_misses' => 5,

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
