<?php

return [
    'locales' => [
        'en' => 'English',
        'hi' => 'हिन्दी',
        'mr' => 'मराठी',
    ],
    'default_timezone' => env('APP_TIMEZONE', 'Asia/Kolkata'),
    'default_currency' => env('APP_CURRENCY', 'INR'),
    'legacy_organization_slug' => env('LEGACY_ORGANIZATION_SLUG', 'nature-pest-demo'),
    'legacy_source_directory' => env(
        'LEGACY_SOURCE_DIRECTORY',
        storage_path('existing system/Material Excel Sheets'),
    ),
    'attachments' => [
        // 'heuristic' runs the built-in content controls; 'clamav' adds a local ClamAV daemon scan.
        'scanner' => env('NATUREPEST_ATTACHMENT_SCANNER', 'heuristic'),
        'disk' => env('NATUREPEST_ATTACHMENT_DISK', 'local'),
        'max_bytes' => (int) env('NATUREPEST_ATTACHMENT_MAX_BYTES', 15 * 1024 * 1024),
        'max_per_visit' => (int) env('NATUREPEST_ATTACHMENT_MAX_PER_VISIT', 60),
        'max_image_pixels' => 50_000_000,
        'allowed_mime_types' => ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
        'clamav_binary' => env('NATUREPEST_CLAMAV_BINARY', 'clamdscan'),
        'scan_timeout_seconds' => 30,
    ],
    'finance' => [
        'fiscal_year_start_month' => (int) env('NATUREPEST_FISCAL_YEAR_START_MONTH', 4),
        'estimate_validity_days' => 30,
    ],
    'sync' => [
        'max_batch_size' => 50,
        'max_clock_skew_minutes' => 5,
        'max_age_hours' => (int) env('NATUREPEST_SYNC_MAX_AGE_HOURS', 72),
    ],
];
