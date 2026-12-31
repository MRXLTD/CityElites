<?php

return [
    // One login for several brands ("Your brands"): switched off for now (user decision 2026-12-26). Whoever has several sees the one they used last.
    'several_brands' => (bool) env('SEVERAL_BRANDS', false),

    // Who may join: two-letter country codes, in the order the form lists them. Empty: everybody.
    'countries' => (string) env('JOIN_COUNTRIES', 'LV,EE,LT,FI'),
    // Somebody we could not take may ask again after this many months.
    'ask_again_months' => max(0, (int) env('ASK_AGAIN_MONTHS', 3)),
    // The fewest social media profiles a creator applies with.
    'min_platforms' => 2,
    // And a brand: where we can see what it does.
    'min_platforms_brand' => 1,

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
