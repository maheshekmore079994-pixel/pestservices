<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_activity_log_is_permission_and_organization_scoped(): void
    {
        [$auditor, $organization] = $this->member('auditor', ['activity.view']);
        [$foreignActor, $foreignOrganization] = $this->member('owner');
        $visible = AuditEvent::create([
            'organization_id' => $organization->id,
            'actor_id' => $auditor->id,
            'action' => 'client.created',
            'result' => 'success',
            'source' => 'web',
            'occurred_at' => now(),
            'metadata' => ['code' => 'VISIBLE'],
        ]);
        AuditEvent::create([
            'organization_id' => $foreignOrganization->id,
            'actor_id' => $foreignActor->id,
            'action' => 'client.created',
            'result' => 'success',
            'source' => 'web',
            'occurred_at' => now(),
            'metadata' => ['code' => 'HIDDEN'],
        ]);

        $this->actingAs($auditor)
            ->get(route('activity.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('activity/index', false)
                ->has('events.data', 1)
                ->where('events.data.0.id', $visible->id)
                ->where('events.data.0.actor.email', $auditor->email));
    }

    public function test_activity_log_denies_staff_without_explicit_permission(): void
    {
        [$staff] = $this->member('branch_manager');

        $this->actingAs($staff)
            ->get(route('activity.index'))
            ->assertForbidden();
    }

    /** @return array{User, Organization} */
    private function member(string $role, array $permissions = []): array
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $organization = Organization::create([
            'name' => 'Organization '.$user->id,
            'slug' => 'activity-'.$user->id,
        ]);
        $organization->users()->attach($user, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ]);
        $user->update(['current_organization_id' => $organization->id]);

        return [$user, $organization];
    }
}
