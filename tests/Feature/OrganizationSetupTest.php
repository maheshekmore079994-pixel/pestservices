<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OrganizationSetupTest extends TestCase
{
    use RefreshDatabase;

    public function test_verified_user_can_create_first_organization_and_branch(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);

        $response = $this->actingAs($user)->post(route('organization.store'), [
            'name' => 'Nature Pest Services',
            'legal_name' => 'Nature Pest Services Private Limited',
            'branch_name' => 'Head Office',
            'branch_code' => 'ho',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'default_locale' => 'mr',
        ]);

        $response->assertRedirect(route('dashboard'));

        $organization = Organization::query()->firstOrFail();
        $this->assertSame($organization->id, $user->fresh()->current_organization_id);
        $this->assertDatabaseHas('branches', ['organization_id' => $organization->id, 'code' => 'HO']);
        $this->assertDatabaseHas('organization_user', ['organization_id' => $organization->id, 'user_id' => $user->id, 'role' => 'owner']);
        $this->assertDatabaseHas('audit_events', ['organization_id' => $organization->id, 'action' => 'organization.created']);
        $this->assertSame(1, AuditEvent::query()->count());
    }

    public function test_user_cannot_create_a_second_organization_through_setup(): void
    {
        $user = User::factory()->create(['email_verified_at' => now()]);
        $organization = Organization::create(['name' => 'Existing', 'slug' => 'existing']);
        $organization->users()->attach($user->id, ['role' => 'owner']);
        $user->update(['current_organization_id' => $organization->id]);

        $this->actingAs($user)->post(route('organization.store'), [
            'name' => 'Second Company',
            'branch_name' => 'Head Office',
            'branch_code' => 'HO',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'default_locale' => 'en',
        ])->assertForbidden();

        $this->assertSame(1, Organization::query()->count());
    }
}
