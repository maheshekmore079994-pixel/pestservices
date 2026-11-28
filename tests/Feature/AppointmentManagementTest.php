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

class AppointmentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_index_is_scoped_to_allowed_branches(): void
    {
        [$user, $organization, $branch, $client, $site] = $this->context('dispatcher', ['appointments.view']);
        $visible = $this->appointment($organization, $branch, $client, $site);
        $otherBranch = $this->branch($organization, 'OTHER');
        $otherSite = $this->site($organization, $client, $otherBranch, 'OTHER-SITE');
        $this->appointment($organization, $otherBranch, $client, $otherSite, ['appointment_number' => 'APT-HIDDEN']);

        $this->actingAs($user)->get(route('appointments.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('appointments/index')
                ->has('appointments.data', 1)
                ->where('appointments.data.0.id', $visible->id)
                ->where('options.branches.0.id', $branch->id)
                ->where('permissions.create', false));
    }

    public function test_owner_can_schedule_with_timezone_conversion_and_initial_history(): void
    {
        [$user, $organization, $branch, $client, $site] = $this->context();
        $technician = User::factory()->create();
        $organization->users()->attach($technician->id, ['role' => 'technician']);
        $branch->users()->attach($technician->id, ['role' => 'technician']);

        $this->actingAs($user)->post(route('appointments.store'), $this->payload($branch, $client, $site, [
            'assigned_to' => $technician->id,
        ]))->assertRedirect(route('appointments.index'));

        $appointment = Appointment::query()->sole();
        $this->assertSame('2026-12-01 04:30:00', $appointment->scheduled_start->format('Y-m-d H:i:s'));
        $this->assertSame('scheduled', $appointment->status);
        $this->assertDatabaseHas('appointment_status_history', ['appointment_id' => $appointment->id, 'from_status' => null, 'to_status' => 'scheduled']);
        $this->assertDatabaseHas('audit_events', ['action' => 'appointment.created', 'auditable_id' => $appointment->id]);
    }

    public function test_schedule_rejects_mismatched_client_site_and_invalid_time_range(): void
    {
        [$user, $organization, $branch, $client, $site] = $this->context();
        $otherClient = $this->client($organization, 'OTHER');

        $this->actingAs($user)->post(route('appointments.store'), $this->payload($branch, $otherClient, $site, [
            'scheduled_end_local' => '2026-12-01T09:00',
        ]))->assertSessionHasErrors(['service_site_id', 'scheduled_end_local']);

        $this->assertDatabaseCount('appointments', 0);
    }

    public function test_non_admin_cannot_schedule_for_unassigned_branch_or_assign_outsider(): void
    {
        [$user, $organization, $branch, $client, $site] = $this->context('dispatcher', ['appointments.create']);
        $otherBranch = $this->branch($organization, 'OTHER');
        $otherSite = $this->site($organization, $client, $otherBranch, 'OTHER-SITE');
        $outsider = User::factory()->create();

        $this->actingAs($user)->post(route('appointments.store'), $this->payload($otherBranch, $client, $otherSite))
            ->assertSessionHasErrors('branch_id');
        $this->actingAs($user)->post(route('appointments.store'), $this->payload($branch, $client, $site, ['assigned_to' => $outsider->id]))
            ->assertSessionHasErrors('assigned_to');
    }

    public function test_valid_status_transitions_append_history_and_invalid_transition_is_rejected(): void
    {
        [$user, $organization, $branch, $client, $site] = $this->context();
        $appointment = $this->appointment($organization, $branch, $client, $site);

        $this->actingAs($user)->patch(route('appointments.status', $appointment), ['status' => 'dispatched'])
            ->assertRedirect(route('appointments.index'));
        $this->actingAs($user)->patch(route('appointments.status', $appointment), ['status' => 'completed'])
            ->assertSessionHasErrors('status');

        $this->assertSame('dispatched', $appointment->fresh()->status);
        $this->assertDatabaseHas('appointment_status_history', ['appointment_id' => $appointment->id, 'from_status' => 'scheduled', 'to_status' => 'dispatched']);
        $this->assertDatabaseCount('appointment_status_history', 1);
    }

    public function test_cancel_requires_reason_and_is_idempotent(): void
    {
        [$user, $organization, $branch, $client, $site] = $this->context();
        $appointment = $this->appointment($organization, $branch, $client, $site);

        $this->actingAs($user)->patch(route('appointments.cancel', $appointment), [])->assertSessionHasErrors('reason');
        $this->actingAs($user)->patch(route('appointments.cancel', $appointment), ['reason' => 'Client requested another date'])->assertRedirect();
        $this->actingAs($user)->patch(route('appointments.cancel', $appointment), ['reason' => 'Retry'])->assertRedirect();

        $this->assertSame('cancelled', $appointment->fresh()->status);
        $this->assertNotNull($appointment->fresh()->cancelled_at);
        $this->assertDatabaseCount('appointment_status_history', 1);
    }

    public function test_cross_tenant_appointment_ids_are_not_found(): void
    {
        [$user] = $this->context();
        [, $otherOrganization, $otherBranch, $otherClient, $otherSite] = $this->context();
        $foreign = $this->appointment($otherOrganization, $otherBranch, $otherClient, $otherSite);

        $this->actingAs($user)->put(route('appointments.update', $foreign), $this->payload($otherBranch, $otherClient, $otherSite))->assertNotFound();
        $this->actingAs($user)->patch(route('appointments.cancel', $foreign), ['reason' => 'Guess'])->assertNotFound();
    }

    public function test_each_action_requires_its_explicit_permission(): void
    {
        [$user, $organization, $branch, $client, $site] = $this->context('auditor', ['appointments.view']);
        $appointment = $this->appointment($organization, $branch, $client, $site);

        $this->actingAs($user)->get(route('appointments.index'))->assertOk();
        $this->actingAs($user)->post(route('appointments.store'), $this->payload($branch, $client, $site))->assertForbidden();
        $this->actingAs($user)->patch(route('appointments.cancel', $appointment), ['reason' => 'No'])->assertForbidden();
        $this->actingAs($user)->patch(route('appointments.status', $appointment), ['status' => 'dispatched'])->assertForbidden();
    }

    /** @return array{User, Organization, Branch, Client, ServiceSite} */
    private function context(string $role = 'owner', array $permissions = ['*']): array
    {
        $organization = Organization::create(['name' => 'Nature Pest '.uniqid(), 'slug' => 'nature-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = $this->branch($organization, 'HO');
        $client = $this->client($organization, 'CLIENT');
        $site = $this->site($organization, $client, $branch, 'SITE');
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user->id, ['role' => $role, 'permissions' => json_encode($permissions)]);
        $branch->users()->attach($user->id, ['role' => $role, 'permissions' => json_encode($permissions)]);

        return [$user, $organization, $branch, $client, $site];
    }

    private function branch(Organization $organization, string $code): Branch
    {
        return Branch::create(['organization_id' => $organization->id, 'name' => $code, 'code' => $code]);
    }

    private function client(Organization $organization, string $code): Client
    {
        return Client::create(['organization_id' => $organization->id, 'name' => $code, 'code' => $code, 'type' => 'commercial', 'status' => 'active']);
    }

    private function site(Organization $organization, Client $client, Branch $branch, string $code): ServiceSite
    {
        return ServiceSite::create(['organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id, 'name' => $code, 'code' => $code, 'address_line_1' => '1 Main Road', 'city' => 'Pune', 'status' => 'active']);
    }

    /** @param array<string, mixed> $overrides */
    private function payload(Branch $branch, Client $client, ServiceSite $site, array $overrides = []): array
    {
        return [...[
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'service_site_id' => $site->id,
            'scheduled_start_local' => '2026-12-01T10:00',
            'scheduled_end_local' => '2026-12-01T11:00',
            'timezone' => 'Asia/Kolkata',
            'service_type' => 'General pest control',
            'priority' => 'normal',
            'instructions' => 'Call before arrival',
            'assigned_to' => null,
        ], ...$overrides];
    }

    /** @param array<string, mixed> $overrides */
    private function appointment(Organization $organization, Branch $branch, Client $client, ServiceSite $site, array $overrides = []): Appointment
    {
        return Appointment::create([...[
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'service_site_id' => $site->id,
            'appointment_number' => 'APT-'.uniqid(),
            'status' => 'scheduled',
            'scheduled_start' => now()->addDay(),
            'scheduled_end' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Kolkata',
            'service_type' => 'General pest control',
            'priority' => 'normal',
        ], ...$overrides]);
    }
}
