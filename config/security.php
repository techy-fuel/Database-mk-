<?php

return [
    // Users who manage accounts or roles must set up an authenticator app before doing anything else.
    'require_two_factor' => (bool) env('REQUIRE_TWO_FACTOR', true),

    'locales' => ['en' => 'ltr', 'ur' => 'rtl'],
];
