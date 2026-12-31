<?php

/** For servers without root access. A VPS uses deploy/backup.sh instead and leaves BACKUP_PUBLIC_KEY empty. */
return [
    // From "php artisan app:backup-key". The private key is shown once and never stored on the server.
    'public_key' => env('BACKUP_PUBLIC_KEY'),
    'directory' => env('BACKUP_DIR') ?: storage_path('app/backups'),
    // Every backup contains all photos, and shared hosting has little space.
    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 7),
    // The nightly backup starts after this hour, in the time zone of the application.
    'hour' => 2,
];
