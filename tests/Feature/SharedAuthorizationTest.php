<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SharedAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_owner_receives_administrator_menu_capabilities(): void
    {
        [$user] = $this->member('owner');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('authorization.role', 'owner')
                ->where('authorization.isAdministrator', true)
                ->where('authorization.modules.clients', true)
                ->where('authorization.modules.inventory', true)
                ->where('authorization.modules.finance', true)
                ->where('authorization.actions.team.roles.manage', true)
                ->where('authorization.actions.reports.export', true));
    }

    public function test_restricted_staff_receives_only_explicit_capabilities(): void
    {
        [$user] = $this->member('dispatcher', [
            'clients.view' => true,
            'appointments.view' => true,
            'appointments.create' => true,
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('authorization.role', 'dispatcher')
                ->where('authorization.isAdministrator', false)
                ->where('authorization.modules.dashboard', true)
                ->where('authorization.modules.clients', true)
                ->where('authorization.modules.appointments', true)
                ->where('authorization.modules.inventory', false)
                ->where('authorization.modules.team', false)
                ->where('authorization.actions.appointments.create', true)
                ->where('authorization.actions.appointments.dispatch', false)
                ->where('authorization.actions.reports.export', false));
    }

    /** @param array<string, bool> $permissions
     * @return array{User, Organization}
     */
    private function member(string $role, array $permissions = []): array
    {
        $user = User::factory()->create();
        $organization = Organization::create([
            'name' => 'Nature Pest Services',
            'slug' => 'nature-pest-'.strtolower($role),
        ]);
        $organization->users()->attach($user->id, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'joined_at' => now(),
        ]);
        $user->update(['current_organization_id' => $organization->id]);

        return [$user, $organization];
    }
}
