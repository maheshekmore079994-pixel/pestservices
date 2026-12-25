<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GetAppPageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_any_member_can_open_the_get_app_page_and_sees_the_apk_only_when_configured(): void
    {
        $organization = Organization::create(['name' => 'Nature Pest', 'slug' => 'nature-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'HO', 'code' => 'HO']);
        $technician = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($technician->id, ['role' => 'technician', 'permissions' => json_encode(['visits.execute.assigned']), 'status' => 'active', 'joined_at' => now()]);
        $branch->users()->attach($technician->id, ['role' => 'technician', 'permissions' => json_encode(['visits.execute.assigned'])]);

        config()->set('app.url', 'https://admin.example.test');
        config()->set('naturepest.android.apk_url', '');
        config()->set('naturepest.android.apk_path', 'downloads/does-not-exist.apk');
        config()->set('naturepest.android.sha256_fingerprints', []);

        $this->actingAs($technician)->get('/get-app')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('get-app')
                ->where('siteUrl', 'https://admin.example.test')
                ->where('secure', true)
                ->where('android.apkUrl', null));

        config()->set('naturepest.android.apk_url', 'https://github.com/example/releases/latest/download/app.apk');
        config()->set('naturepest.android.sha256_fingerprints', ['AA:BB']);

        $this->actingAs($technician)->get('/get-app')
            ->assertInertia(fn (Assert $page) => $page
                ->where('android.apkUrl', 'https://github.com/example/releases/latest/download/app.apk')
                ->where('android.verified', true));

        // Without an explicit URL the app offers its own copy as soon as the file is in public/.
        config()->set('naturepest.android.apk_url', '');
        config()->set('naturepest.android.apk_path', 'robots.txt');

        $this->actingAs($technician)->get('/get-app')
            ->assertInertia(fn (Assert $page) => $page
                ->where('android.apkUrl', 'https://admin.example.test/robots.txt'));
    }
}
