<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\ServiceSite;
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

    public function test_branch_staff_dashboard_excludes_other_branch_clients_and_visits(): void
    {
        $organization = Organization::create(['name' => 'Branch org', 'slug' => 'branch-org']);
        $allowedBranch = Branch::create(['organization_id' => $organization->id, 'name' => 'Allowed', 'code' => 'ALLOWED']);
        $hiddenBranch = Branch::create(['organization_id' => $organization->id, 'name' => 'Hidden', 'code' => 'HIDDEN']);
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user->id, [
            'role' => 'dispatcher',
            'permissions' => json_encode(['clients.view', 'appointments.view'], JSON_THROW_ON_ERROR),
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $allowedBranch->users()->attach($user->id, ['role' => 'dispatcher', 'permissions' => '[]']);

        foreach ([[$allowedBranch, 'Visible'], [$hiddenBranch, 'Hidden']] as [$branch, $label]) {
            $client = Client::create([
                'organization_id' => $organization->id,
                'code' => strtoupper($label),
                'name' => $label.' Client',
                'status' => 'active',
            ]);
            $site = ServiceSite::create([
                'organization_id' => $organization->id,
                'client_id' => $client->id,
                'branch_id' => $branch->id,
                'code' => strtoupper($label).'-SITE',
                'name' => $label.' Site',
                'address_line_1' => '1 Service Road',
                'city' => 'Mumbai',
                'status' => 'active',
            ]);
            Appointment::create([
                'organization_id' => $organization->id,
                'branch_id' => $branch->id,
                'client_id' => $client->id,
                'service_site_id' => $site->id,
                'appointment_number' => strtoupper($label).'-APT',
                'status' => 'scheduled',
                'scheduled_start' => now()->addDay(),
                'scheduled_end' => now()->addDay()->addHour(),
                'timezone' => 'Asia/Kolkata',
                'service_type' => 'General pest control',
            ]);
        }

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('metrics.activeClients', 1)
                ->has('upcomingVisits', 1)
                ->where('upcomingVisits.0.client', 'Visible Client'));
    }

    public function test_planned_module_routes_enforce_server_side_permissions(): void
    {
        $organization = Organization::create(['name' => 'Scoped modules', 'slug' => 'scoped-modules']);
        $staff = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($staff->id, [
            'role' => 'dispatcher',
            'permissions' => json_encode(['appointments.view'], JSON_THROW_ON_ERROR),
            'status' => 'active',
            'joined_at' => now(),
        ]);

        $this->actingAs($staff)->get(route('finance.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('equipment.index'))->assertForbidden();
        $this->actingAs($staff)->get(route('reports.index'))->assertForbidden();
    }
}
