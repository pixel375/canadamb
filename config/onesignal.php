<?php

return [
    // The app IDs are public. Signing and API credentials never belong here.
    'apps' => [
        'canadamb.ca' => [
            'id' => 'fb62f05e-640e-4e2d-8ad7-b658fe0318df',
            'identity_key' => env('CANADAMB_ONESIGNAL_IDENTITY_KEY'),
        ],
        'brandonmb.ca' => [
            'id' => 'aa77853c-3cf3-4891-8f4f-d9fb529b7835',
            'identity_key' => env('BRANDONMB_ONESIGNAL_IDENTITY_KEY'),
        ],
    ],
    'additional_app_ids' => env('CANADAMB_ONESIGNAL_PORTAL_APP_IDS', '{}'),
    // Preparation only. Do not load the SDK or send notifications.
    'private_pilot' => false,
    // Explicit, authenticated owner test only. No ordinary sender or guest SDK.
    'owner_test' => true,
    // Private owner-only activity pilot, with a separate explicit device opt-in.
    'owner_activity' => true,
    // Owner-approved production opt-in, including password-gated preview.
    'member_delivery' => true,
];
