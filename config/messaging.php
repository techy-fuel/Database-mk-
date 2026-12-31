<?php

/*
 * Nothing real is sent until a channel is switched to "live" AND all its settings are filled in.
 * In "mock" the whole process runs, but every message is recorded as simulated, never as sent.
 */
return [
    // Below this age a guardian must agree. The institution has not decided this yet; 18 is the careful choice.
    'consent_age' => (int) env('MESSAGING_CONSENT_AGE', 18),

    'max_attempts' => 3,

    'whatsapp' => [
        'driver' => env('WHATSAPP_DRIVER', 'mock'),
        'per_minute' => (int) env('WHATSAPP_PER_MINUTE', 300),
        'version' => env('WHATSAPP_API_VERSION', 'v27.0'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
    ],

    'email' => [
        'driver' => env('EMAIL_DRIVER', 'mock'),
        'per_minute' => (int) env('EMAIL_PER_MINUTE', 60),
    ],
];
