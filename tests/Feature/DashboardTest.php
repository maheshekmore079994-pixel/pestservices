<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_dashboard_metrics_are_scoped_to_the_users_organization(): void
    {
        $user = User::factory()->create();
        $organization = Organization::create(['name' => 'Nature Pest Services', 'slug' => 'nature-pest']);
        $otherOrganization = Organization::create(['name' => 'Other Company', 'slug' => 'other-company']);
        $organization->users()->attach($user, ['role' => 'owner']);
        $otherOrganization->users()->attach($user, ['role' => 'auditor']);
        $user->update(['current_organization_id' => $organization->id]);

        Client::create([
            'organization_id' => $organization->id,
            'code' => 'NPS-0001',
            'name' => 'Visible Client',
        ]);
        Client::create([
            'organization_id' => $otherOrganization->id,
            'code' => 'OTH-0001',
            'name' => 'Hidden Client',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard')
                ->where('metrics.activeClients', 1)
                ->where('hasOrganization', true));
    }

    public function test_user_can_change_to_a_supported_locale(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch(route('preferences.locale'), ['locale' => 'mr'])
            ->assertRedirect();

        $this->assertSame('mr', $user->fresh()->locale);
    }

    public function test_user_cannot_change_to_an_unsupported_locale(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from(route('dashboard'))
            ->patch(route('preferences.locale'), ['locale' => 'xx'])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('locale');
    }
}
