<?php

namespace Tests\Feature;

use Tests\TestCase;

class AndroidAssetLinksTest extends TestCase
{
    public function test_asset_links_are_empty_until_a_signing_key_is_configured(): void
    {
        config()->set('naturepest.android.sha256_fingerprints', []);

        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/json')
            ->assertExactJson([]);
    }

    public function test_asset_links_publish_the_wrapper_package_and_fingerprints(): void
    {
        config()->set('naturepest.android.package_name', 'com.naturepestservices.field');
        config()->set('naturepest.android.sha256_fingerprints', ['ab:cd:ef', '01:23:45']);

        $this->get('/.well-known/assetlinks.json')
            ->assertOk()
            ->assertExactJson([[
                'relation' => ['delegate_permission/common.handle_all_urls'],
                'target' => [
                    'namespace' => 'android_app',
                    'package_name' => 'com.naturepestservices.field',
                    'sha256_cert_fingerprints' => ['AB:CD:EF', '01:23:45'],
                ],
            ]]);
    }

    public function test_asset_links_do_not_require_a_session(): void
    {
        $this->get('/.well-known/assetlinks.json')->assertOk()->assertHeaderMissing('Set-Cookie');
    }
}
