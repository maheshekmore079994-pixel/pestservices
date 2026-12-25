<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;

/**
 * Digital Asset Links statement for the Android wrapper (android/, ADR 0010).
 *
 * Android fetches this file once when the app is installed. If the package name and signing
 * fingerprint match, the Trusted Web Activity shows the site full screen without a URL bar.
 * With no fingerprints configured the statement is an empty list, which is valid and harmless.
 */
class AssetLinksController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $package = (string) config('naturepest.android.package_name');
        /** @var list<string> $fingerprints */
        $fingerprints = config('naturepest.android.sha256_fingerprints', []);

        $statements = $fingerprints === [] ? [] : [[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target' => [
                'namespace' => 'android_app',
                'package_name' => $package,
                'sha256_cert_fingerprints' => array_map(
                    static fn (string $fingerprint): string => strtoupper($fingerprint),
                    $fingerprints,
                ),
            ],
        ]];

        // Chrome fetches this file itself and honours the cache header, so keep it short: a longer
        // value made a corrected statement invisible to already-installed apps for a full hour.
        return response()
            ->json($statements)
            ->header('Cache-Control', 'public, max-age=300');
    }
}
