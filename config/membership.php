<?php

return [
    // While true the legacy open registration still works. Set MEMBERSHIP_OPEN_REGISTRATION=false
    // at cutover so joining is by request only.
    'open_registration' => (bool) env('MEMBERSHIP_OPEN_REGISTRATION', true),

    // How long an approval invitation stays valid.
    'invite_days' => (int) env('MEMBERSHIP_INVITE_DAYS', 14),

    // Short reasons the reviewer can pick; sent to the applicant.
    'decline_reasons' => [
        'reach' => 'We are not able to offer membership at your current reach.',
        'fit' => 'We do not think the club is the right fit right now.',
        'incomplete' => 'We could not verify the details in your request.',
        'business' => 'We could not confirm that this business is yours.',
    ],
    'waitlist_reasons' => [
        'capacity' => 'We are admitting new members in small groups and will come back to you.',
        'city' => 'We do not have enough invitations in your city yet.',
    ],
];
