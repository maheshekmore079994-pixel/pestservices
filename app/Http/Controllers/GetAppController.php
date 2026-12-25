<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Get the app": one page every signed-in user can open to install the web app on
 * their phone, download the Android package when one is published, and send the
 * link to a colleague. Nothing here is permission-gated: installing is for everyone.
 */
class GetAppController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $apkUrl = trim((string) config('naturepest.android.apk_url'));
        $apkPath = (string) config('naturepest.android.apk_path');

        if ($apkUrl === '' && $apkPath !== '' && is_file(public_path($apkPath))) {
            $apkUrl = rtrim((string) config('app.url'), '/').'/'.ltrim($apkPath, '/');
        }

        return Inertia::render('get-app', [
            'siteUrl' => rtrim((string) config('app.url'), '/'),
            'secure' => str_starts_with((string) config('app.url'), 'https://'),
            'android' => [
                'apkUrl' => $apkUrl !== '' ? $apkUrl : null,
                'packageName' => (string) config('naturepest.android.package_name'),
                'verified' => count((array) config('naturepest.android.sha256_fingerprints')) > 0,
            ],
        ]);
    }
}
