<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TeamManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_administrator_can_create_staff_without_an_invitation(): void
    {
        [$owner, $organization, $branch] = $this->organizationMember('owner');

        $response = $this->actingAs($owner)->post(route('team.store'), [
            'name' => 'Field Technician',
            'email' => 'field@example.test',
            'password' => 'Correct-Horse-2026!',
            'password_confirmation' => 'Correct-Horse-2026!',
            'locale' => 'mr',
            'role' => 'technician',
            'permissions' => ['appointments.view', 'inventory.barcodes.lookup'],
            'branch_ids' => [$branch->id],
        ]);

        $response->assertRedirect(route('team.index'));
        $member = User::query()->where('email', 'field@example.test')->firstOrFail();
        $this->assertTrue(Hash::check('Correct-Horse-2026!', $member->password));
        $this->assertNotNull($member->email_verified_at);
        $this->assertDatabaseHas('organization_user', [
            'organization_id' => $organization->id,
            'user_id' => $member->id,
            'role' => 'technician',
            'status' => 'active',
        ]);
        $this->assertDatabaseHas('branch_user', ['branch_id' => $branch->id, 'user_id' => $member->id]);
        $this->assertSame(
            ['appointments.view', 'inventory.barcodes.lookup'],
            json_decode((string) $organization->users()->whereKey($member->id)->firstOrFail()->pivot->permissions, true, 512, JSON_THROW_ON_ERROR),
        );
        $this->assertDatabaseHas('audit_events', [
            'organization_id' => $organization->id,
            'action' => 'team.member.created',
            'auditable_id' => (string) $member->id,
        ]);
        $event = AuditEvent::query()->where('action', 'team.member.created')->firstOrFail();
        $this->assertStringNotContainsString(
            'Correct-Horse-2026!',
            json_encode($event->metadata, JSON_THROW_ON_ERROR),
        );
    }

    public function test_staff_directory_is_scoped_and_exposes_role_options_to_administrators(): void
    {
        [$owner] = $this->organizationMember('owner');
        [$other] = $this->organizationMember('owner', [], 'other');

        $this->actingAs($owner)
            ->get(route('team.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('team/index')
                ->has('members', 1)
                ->where('members.0.id', $owner->id)
                ->where('permissions.manage', true)
                ->has('options.roles'));

        $this->assertNotSame($owner->id, $other->id);
    }

    public function test_non_administrator_cannot_create_or_change_staff(): void
    {
        [$staff, , $branch] = $this->organizationMember('dispatcher', ['team.view' => true]);

        $this->actingAs($staff)->post(route('team.store'), [
            'name' => 'Unauthorized',
            'email' => 'unauthorized@example.test',
            'password' => 'Correct-Horse-2026!',
            'password_confirmation' => 'Correct-Horse-2026!',
            'locale' => 'en',
            'role' => 'technician',
            'permissions' => ['appointments.view'],
            'branch_ids' => [$branch->id],
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'unauthorized@example.test']);
    }

    public function test_deactivated_staff_cannot_authenticate_or_use_organization_access(): void
    {
        [$owner, $organization, $branch] = $this->organizationMember('owner');
        $member = User::factory()->create([
            'email' => 'disabled@example.test',
            'current_organization_id' => $organization->id,
        ]);
        $organization->users()->attach($member->id, [
            'role' => 'technician',
            'permissions' => json_encode(['appointments.view'], JSON_THROW_ON_ERROR),
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $branch->users()->attach($member->id, [
            'role' => 'technician',
            'permissions' => json_encode(['appointments.view'], JSON_THROW_ON_ERROR),
        ]);

        $this->actingAs($owner)->patch(route('team.update', $member), [
            'name' => $member->name,
            'email' => $member->email,
            'locale' => 'en',
            'role' => 'technician',
            'status' => 'inactive',
            'permissions' => ['appointments.view'],
            'branch_ids' => [$branch->id],
        ])->assertRedirect(route('team.index'));

        $this->actingAs($member)
            ->get(route('dashboard'))
            ->assertRedirect(route('login'));
        $this->assertGuest();

        $this->post(route('login.store'), [
            'email' => $member->email,
            'password' => 'password',
        ]);
        $this->assertGuest();
    }

    public function test_branch_scoped_manager_sees_only_staff_in_allowed_branches(): void
    {
        [$manager, $organization, $allowedBranch] = $this->organizationMember('branch_manager', ['team.view' => true]);
        $hiddenBranch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Hidden branch',
            'code' => 'HIDDEN',
        ]);
        $visible = User::factory()->create(['name' => 'Visible staff', 'current_organization_id' => $organization->id]);
        $hidden = User::factory()->create(['name' => 'Hidden staff', 'current_organization_id' => $organization->id]);

        foreach ([$visible, $hidden] as $member) {
            $organization->users()->attach($member->id, [
                'role' => 'technician',
                'permissions' => '[]',
                'status' => 'active',
                'joined_at' => now(),
            ]);
        }

        $allowedBranch->users()->attach($visible->id, ['role' => 'technician', 'permissions' => '[]']);
        $hiddenBranch->users()->attach($hidden->id, ['role' => 'technician', 'permissions' => '[]']);

        $this->actingAs($manager)
            ->get(route('team.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('members', 2)
                ->where('members', fn ($members) => collect($members)->pluck('id')->contains($manager->id)
                    && collect($members)->pluck('id')->contains($visible->id)
                    && ! collect($members)->pluck('id')->contains($hidden->id))
                ->has('options.branches', 1)
                ->where('options.branches.0.id', $allowedBranch->id)
                ->where('permissions.manage', false));
    }

    public function test_updating_branch_scope_preserves_memberships_in_other_organizations(): void
    {
        [$owner, $organization, $branch] = $this->organizationMember('owner');
        $otherOrganization = Organization::create(['name' => 'Other organization', 'slug' => 'other-organization']);
        $otherBranch = Branch::create([
            'organization_id' => $otherOrganization->id,
            'name' => 'Other branch',
            'code' => 'OTHER',
        ]);
        $member = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($member->id, [
            'role' => 'technician',
            'permissions' => json_encode(['appointments.view'], JSON_THROW_ON_ERROR),
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $otherOrganization->users()->attach($member->id, [
            'role' => 'auditor',
            'permissions' => json_encode(['reports.view'], JSON_THROW_ON_ERROR),
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $branch->users()->attach($member->id, ['role' => 'technician', 'permissions' => '[]']);
        $otherBranch->users()->attach($member->id, ['role' => 'auditor', 'permissions' => '[]']);

        $this->actingAs($owner)->patch(route('team.update', $member), [
            'name' => $member->name,
            'email' => $member->email,
            'locale' => 'en',
            'role' => 'dispatcher',
            'status' => 'active',
            'permissions' => ['appointments.view', 'appointments.dispatch'],
            'branch_ids' => [$branch->id],
        ])->assertRedirect(route('team.index'));

        $this->assertDatabaseHas('branch_user', [
            'branch_id' => $otherBranch->id,
            'user_id' => $member->id,
            'role' => 'auditor',
        ]);
    }

    public function test_organization_admin_cannot_change_global_identity_of_a_shared_account(): void
    {
        [$owner, $organization, $branch] = $this->organizationMember('owner');
        $otherOrganization = Organization::create(['name' => 'Shared other', 'slug' => 'shared-other']);
        $member = User::factory()->create([
            'name' => 'Shared identity',
            'email' => 'shared@example.test',
            'current_organization_id' => $organization->id,
        ]);

        foreach ([$organization, $otherOrganization] as $memberOrganization) {
            $memberOrganization->users()->attach($member->id, [
                'role' => 'technician',
                'permissions' => '[]',
                'status' => 'active',
                'joined_at' => now(),
            ]);
        }
        $branch->users()->attach($member->id, ['role' => 'technician', 'permissions' => '[]']);

        $this->actingAs($owner)->patch(route('team.update', $member), [
            'name' => 'Taken over',
            'email' => 'taken-over@example.test',
            'locale' => 'en',
            'role' => 'technician',
            'status' => 'active',
            'permissions' => ['appointments.view'],
            'branch_ids' => [$branch->id],
        ])->assertStatus(409);

        $this->assertSame('shared@example.test', $member->refresh()->email);
    }

    public function test_last_administrator_cannot_demote_their_own_role(): void
    {
        [$administrator, , $branch] = $this->organizationMember('organization_admin');

        $this->actingAs($administrator)->patch(route('team.update', $administrator), [
            'name' => $administrator->name,
            'email' => $administrator->email,
            'locale' => 'en',
            'role' => 'technician',
            'status' => 'active',
            'permissions' => ['appointments.view'],
            'branch_ids' => [$branch->id],
        ])->assertStatus(409);
    }

    /** @param array<string, bool> $permissions
     * @return array{User, Organization, Branch}
     */
    private function organizationMember(string $role, array $permissions = [], string $suffix = 'primary'): array
    {
        $organization = Organization::create([
            'name' => 'Organization '.$suffix,
            'slug' => 'organization-'.$suffix.'-'.str()->random(6),
        ]);
        $branch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Head office',
            'code' => 'HO-'.str()->upper(str()->random(4)),
        ]);
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user->id, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $branch->users()->attach($user->id, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ]);

        return [$user, $organization, $branch];
    }
}
