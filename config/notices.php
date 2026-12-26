<?php

/** Emails and alerts (user decisions 2026-12-25). */
return [
    // Messages nobody has read are emailed once, after this long; older ones than a day are left alone.
    'unread_after_minutes' => 60,
    'unread_up_to_hours' => 24,

    // A new invitation: a little time for the brand to correct it, then the creators it suits.
    'announce_after_minutes' => 10,
    'announce_within_days' => 3,
    'announce_per_day' => 2,
    'near_km' => 60,

    // A place for tonight: told at once to creators this close, so many times a day at most, and later into the evening.
    'tonight_km' => 30,
    'tonight_per_day' => 2,
    'tonight_until' => 22,
    // Never at night, in the creator's own time.
    'quiet_before' => 9,
    'quiet_from' => 21,

    // The week's overview: Thursday, 10:00 in the creator's own time.
    'weekly_day' => 4,
    'weekly_hour' => 10,
    'weekly_shown' => 6,

    // One email for each new kind of error, but never a flood of them.
    'error_emails_per_hour' => 5,
    'errors_kept_days' => 90,
];
