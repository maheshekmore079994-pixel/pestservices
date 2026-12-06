<?php

namespace Tests\Feature;

use App\Models\AccessRole;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AccessRoleManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_administrator_can_create_update_and_archive_a_custom_role(): void
    {
        [$administrator, $organization] = $this->member('owner');

        $this->actingAs($administrator)->post(route('roles.store'), [
            'name' => 'Service supervisor',
            'description' => 'Reviews service operations.',
            'permissions' => ['clients.view', 'appointments.view'],
        ])->assertRedirect(route('roles.index'));

        $role = AccessRole::query()->sole();
        $this->assertSame($organization->id, $role->organization_id);
        $this->assertSame('service_supervisor', $role->key);
        $this->assertDatabaseHas('audit_events', ['action' => 'access.role.created', 'auditable_id' => $role->id]);

        $this->actingAs($administrator)->patch(route('roles.update', $role), [
            'name' => 'Senior service supervisor',
            'description' => 'Reviews operations and reports.',
            'permissions' => ['clients.view', 'appointments.view', 'reports.view'],
        ])->assertRedirect(route('roles.index'));
        $this->assertSame(['clients.view', 'appointments.view', 'reports.view'], $role->fresh()->permissions);

        $this->actingAs($administrator)
            ->patch(route('roles.archive', $role))
            ->assertRedirect(route('roles.index'));
        $this->assertSame('inactive', $role->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'access.role.archived', 'auditable_id' => $role->id]);
    }

    public function test_role_catalogue_combines_read_only_system_roles_and_organization_roles(): void
    {
        [$administrator, $organization] = $this->member('owner');
        $role = AccessRole::create([
            'organization_id' => $organization->id,
            'key' => 'quality_reviewer',
            'name' => 'Quality reviewer',
            'permissions' => ['reports.view'],
        ]);

        $this->actingAs($administrator)
            ->get(route('roles.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('roles/index', false)
                ->where('permissions.manage', true)
                ->where('roles', fn ($roles) => collect($roles)->contains(
                    fn (array $item) => $item['key'] === 'organization_admin' && $item['system'] === true,
                ) && collect($roles)->contains(
                    fn (array $item) => $item['id'] === $role->id && $item['system'] === false,
                )));
    }

    public function test_non_administrator_cannot_manage_roles_even_with_team_view(): void
    {
        [$staff] = $this->member('dispatcher', ['team.view']);

        $this->actingAs($staff)->get(route('roles.index'))->assertOk();
        $this->actingAs($staff)->post(route('roles.store'), [
            'name' => 'Unauthorized role',
            'permissions' => ['clients.view'],
        ])->assertForbidden();
        $this->assertDatabaseCount('access_roles', 0);
    }

    public function test_guessed_cross_organization_role_id_cannot_be_changed(): void
    {
        [$administrator] = $this->member('owner');
        [, $other] = $this->member('owner');
        $foreignRole = AccessRole::create([
            'organization_id' => $other->id,
            'key' => 'foreign_role',
            'name' => 'Foreign role',
            'permissions' => ['clients.view'],
        ]);

        $this->actingAs($administrator)->patch(route('roles.update', $foreignRole), [
            'name' => 'Compromised role',
            'permissions' => ['reports.export'],
        ])->assertNotFound();
        $this->assertSame('Foreign role', $foreignRole->fresh()->name);
    }

    public function test_assigned_role_must_be_reassigned_before_archive(): void
    {
        [$administrator, $organization] = $this->member('owner');
        $role = AccessRole::create([
            'organization_id' => $organization->id,
            'key' => 'assigned_role',
            'name' => 'Assigned role',
            'permissions' => ['clients.view'],
        ]);
        $staff = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($staff, [
            'role' => $role->key,
            'permissions' => json_encode($role->permissions, JSON_THROW_ON_ERROR),
        ]);

        $this->actingAs($administrator)
            ->patch(route('roles.archive', $role))
            ->assertStatus(409);
        $this->assertSame('active', $role->fresh()->status);
        $this->assertDatabaseMissing('audit_events', ['action' => 'access.role.archived', 'auditable_id' => $role->id]);
    }

    /** @return array{User, Organization} */
    private function member(string $role, array $permissions = []): array
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $organization = Organization::create([
            'name' => 'Organization '.$user->id,
            'slug' => 'organization-'.$user->id,
        ]);
        $organization->users()->attach($user, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ]);
        $user->update(['current_organization_id' => $organization->id]);

        return [$user, $organization];
    }
}
