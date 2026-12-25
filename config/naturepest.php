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
    'tracking' => [
        // How often an on-duty phone sends its position, and when the office view calls it stale.
        'ping_interval_seconds' => (int) env('NATUREPEST_TRACKING_PING_SECONDS', 120),
        'stale_after_minutes' => (int) env('NATUREPEST_TRACKING_STALE_MINUTES', 15),
        // Location pings are personal data: they are deleted after this many days. Duty sessions and
        // the visit start/finish locations sealed into visit events are kept.
        'retention_days' => (int) env('NATUREPEST_TRACKING_RETENTION_DAYS', 90),
    ],
    'messaging' => [
        // 'log' writes messages to the application log; 'twilio' delivers SMS and WhatsApp (config/services.php).
        'driver' => env('NATUREPEST_MESSAGING_DRIVER', 'log'),
        // Prefixed to 10-digit national numbers when building E.164 recipients.
        'default_country_code' => env('NATUREPEST_MESSAGING_COUNTRY_CODE', '91'),
    ],
    'android' => [
        // The Play Store / APK wrapper (android/) opens the PWA as a Trusted Web Activity. The package name
        // and the SHA-256 fingerprints of its signing keys are published at /.well-known/assetlinks.json
        // so Android trusts the app to show the site full screen. Several fingerprints: comma separated.
        'package_name' => env('NATUREPEST_ANDROID_PACKAGE', 'com.naturepestservices.field'),
        // Download link of the signed APK shown on the "Get the app" page. Empty: the app serves its own
        // copy at /downloads/naturepest-field.apk when that file exists (built from android/, see the runbook).
        'apk_url' => env('NATUREPEST_ANDROID_APK_URL', ''),
        'apk_path' => 'downloads/naturepest-field.apk',
        // SHA-256 of the release signing key (F:\Mahesh\naturepest-android-signing, outside the repository).
        // The fingerprint is public by design: it is what the site publishes so Android trusts the app.
        'sha256_fingerprints' => array_values(array_filter(array_map(
            'trim',
            // An empty .env value (NATUREPEST_ANDROID_FINGERPRINTS=) also means "use the release key".
            explode(',', (string) (env('NATUREPEST_ANDROID_FINGERPRINTS')
                ?: 'E5:51:08:47:8E:C4:94:F8:BD:9F:3E:9D:0F:07:BD:A8:3E:52:DE:4C:61:D9:13:85:B8:39:33:84:BB:98:DA:03')),
        ))),
    ],
    'sync' => [
        'max_batch_size' => 50,
        'max_clock_skew_minutes' => 5,
        'max_age_hours' => (int) env('NATUREPEST_SYNC_MAX_AGE_HOURS', 72),
    ],
];
