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
];
