<?php

return [
    // Delivered bookings the brand never answers are released after this many days ("silence approves").
    'auto_release_days' => (int) env('COLLAB_AUTO_RELEASE_DAYS', 7),

    // Visit pass lifetime and abuse limits (same rules as the legacy QR/PIN flow).
    'pass_minutes' => 10,
    'checkin_attempts_per_minute' => 10,
    'pass_max_misses' => 5,

    // A cancellation this close to the slot start is flagged as late.
    'late_cancel_hours' => 24,
];
