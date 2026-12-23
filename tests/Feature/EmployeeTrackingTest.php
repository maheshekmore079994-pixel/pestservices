<?php

namespace Tests\Feature;

use App\Domain\Tracking\Actions\ManageDutySessions;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\LocationPing;
use App\Models\Organization;
use App\Models\ServiceSite;
use App\Models\ServiceVisitEvent;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class EmployeeTrackingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_duty_is_explicit_idempotent_and_location_is_accepted_only_while_on_duty(): void
    {
        [$owner, $organization, $branch] = $this->baseContext();
        $technician = $this->member($organization, $branch, 'technician', ['visits.view', 'visits.execute.assigned', 'tracking.duty']);
        $pings = ['pings' => [['latitude' => 18.5204, 'longitude' => 73.8567, 'accuracy_m' => 12, 'captured_at' => now()->toIso8601String()]]];

        $this->actingAs($technician)->postJson('/tracking/pings', $pings)->assertStatus(409)->assertJsonPath('onDuty', false);
        $this->assertDatabaseCount('location_pings', 0);

        $this->actingAs($technician)->post('/tracking/duty/start', ['device_id' => 'phone-1', 'location' => ['latitude' => 18.52, 'longitude' => 73.85, 'accuracy_m' => 20]])->assertRedirect();
        $this->actingAs($technician)->post('/tracking/duty/start', ['device_id' => 'phone-1'])->assertRedirect();
        $this->assertDatabaseCount('duty_sessions', 1);
        $this->assertDatabaseHas('audit_events', ['action' => 'tracking.duty.started', 'actor_id' => $technician->id]);

        $this->actingAs($technician)->postJson('/tracking/pings', [...$pings, 'device_id' => 'phone-2'])->assertStatus(409);
        $this->actingAs($technician)->postJson('/tracking/pings', [...$pings, 'device_id' => 'phone-1'])->assertOk()->assertJsonPath('accepted', 1)->assertJsonPath('session.pingCount', 2);
        $this->assertDatabaseHas('location_pings', ['user_id' => $technician->id, 'source' => 'ping', 'latitude' => '18.520400']);

        $this->actingAs($technician)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('duty.pingCount', 2));
        $this->actingAs($owner)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->where('duty', null));

        $this->actingAs($technician)->post('/tracking/duty/end', ['reason' => 'end_of_day'])->assertRedirect();
        $this->assertDatabaseHas('duty_sessions', ['user_id' => $technician->id, 'status' => 'off_duty', 'ended_reason' => 'end_of_day']);
        $this->actingAs($technician)->postJson('/tracking/pings', [...$pings, 'device_id' => 'phone-1'])->assertStatus(409);
        $this->actingAs($technician)->post('/tracking/duty/end')->assertSessionHasErrors('duty');

        $outsider = $this->member($organization, $branch, 'sales', ['clients.view']);
        $this->actingAs($outsider)->post('/tracking/duty/start')->assertForbidden();
        $this->actingAs($outsider)->get('/team/live')->assertForbidden();
    }

    public function test_office_live_view_is_branch_scoped_and_shows_the_current_visit(): void
    {
        [$owner, $organization, $branch, $client, $site] = $this->baseContext();
        $otherBranch = Branch::create(['organization_id' => $organization->id, 'name' => 'Nashik', 'code' => 'NSK']);
        $technician = $this->member($organization, $branch, 'technician', ['visits.view', 'visits.execute.assigned', 'tracking.duty']);
        $farAway = $this->member($organization, $otherBranch, 'technician', ['visits.view', 'visits.execute.assigned', 'tracking.duty']);
        $dispatcher = $this->member($organization, $branch, 'dispatcher', ['appointments.view', 'tracking.view']);
        $order = $this->issuedOrder($owner, $organization, $branch, $client, $site, $technician, 'LIVE');

        $this->actingAs($technician)->post('/tracking/duty/start', ['location' => ['latitude' => 18.5, 'longitude' => 73.8, 'accuracy_m' => 9]]);
        $this->actingAs($farAway)->post('/tracking/duty/start');
        $this->actingAs($technician)->post('/service-visits/start', [
            'work_order_id' => $order->id, 'reason' => 'Arrived at the site and started work.', 'idempotency_key' => 'start-live',
            'location' => ['latitude' => 18.500100, 'longitude' => 73.800200, 'accuracy_m' => 8, 'captured_at' => now()->toIso8601String()],
        ])->assertRedirect();

        $event = ServiceVisitEvent::query()->where('event_type', 'started')->firstOrFail();
        $this->assertSame(18.5001, $event->metadata['location']['latitude']);
        $this->assertSame(73.8002, $event->metadata['location']['longitude']);
        $this->assertDatabaseHas('location_pings', ['source' => 'visit_start', 'service_visit_id' => $event->service_visit_id]);

        $this->actingAs($dispatcher)->get('/team/live')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('team/live')
                ->where('summary.onDuty', 1)
                ->where('summary.onVisit', 1)
                ->has('staff', fn (Assert $rows) => $rows->each(fn (Assert $row) => $row->where('name', fn ($name) => $name !== $farAway->name)->etc()))
                ->has('staff.0', fn (Assert $row) => $row
                    ->where('name', $technician->name)
                    ->where('onDuty', true)
                    ->where('latitude', 18.5001)
                    ->where('currentVisit.number', $order->work_order_number)
                    ->etc()));

        $this->actingAs($owner)->get('/team/live')->assertInertia(fn (Assert $page) => $page->where('summary.onDuty', 2));
    }

    public function test_old_location_pings_are_pruned_but_sessions_and_visit_locations_survive(): void
    {
        [, $organization, $branch] = $this->baseContext();
        $technician = $this->member($organization, $branch, 'technician', ['tracking.duty']);
        $session = app(ManageDutySessions::class)->clockOn(['organization_id' => $organization->id, 'actor_id' => $technician->id]);
        LocationPing::create([
            'organization_id' => $organization->id, 'user_id' => $technician->id, 'duty_session_id' => $session->id, 'source' => 'ping',
            'latitude' => '18.500000', 'longitude' => '73.800000', 'captured_at' => now()->subDays(120), 'received_at' => now()->subDays(120),
        ]);
        LocationPing::create([
            'organization_id' => $organization->id, 'user_id' => $technician->id, 'duty_session_id' => $session->id, 'source' => 'ping',
            'latitude' => '18.500000', 'longitude' => '73.800000', 'captured_at' => now()->subDays(2), 'received_at' => now()->subDays(2),
        ]);

        Artisan::call('tracking:prune');

        $this->assertDatabaseCount('location_pings', 1);
        $this->assertDatabaseCount('duty_sessions', 1);
        $this->assertStringContainsString('Deleted 1 location pings', Artisan::output());
    }

    /** @return array{0: User, 1: Organization, 2: Branch, 3: Client, 4: ServiceSite} */
    private function baseContext(): array
    {
        $organization = Organization::create(['name' => 'Track org '.uniqid(), 'slug' => 'track-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Pune', 'code' => 'PUN']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'Track Client', 'code' => 'CLIENT', 'type' => 'commercial', 'status' => 'active']);
        $site = ServiceSite::create([
            'organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id,
            'name' => 'Primary Site', 'code' => 'SITE', 'address_line_1' => '1 Main Road', 'city' => 'Pune',
            'state' => 'Maharashtra', 'postal_code' => '411001', 'status' => 'active',
        ]);

        return [$owner, $organization, $branch, $client, $site];
    }

    /** @param  list<string>  $permissions */
    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id, 'preferred_timezone' => 'Asia/Kolkata']);
        $organization->users()->attach($user, [
            'role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'status' => 'active', 'joined_at' => now(),
        ]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        return $user;
    }

    private function issuedOrder(User $owner, Organization $organization, Branch $branch, Client $client, ServiceSite $site, User $technician, string $suffix): WorkOrder
    {
        $appointment = Appointment::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id,
            'service_site_id' => $site->id, 'appointment_number' => 'APT-'.$suffix.'-'.uniqid(), 'status' => 'scheduled',
            'scheduled_start' => now()->addHour(), 'scheduled_end' => now()->addHours(2), 'timezone' => 'Asia/Kolkata',
            'service_type' => 'General pest control', 'priority' => 'normal', 'instructions' => 'Call before arrival', 'assigned_to' => $technician->id,
        ]);
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $order = $lifecycle->prepare([
            'organization_id' => $organization->id, 'appointment_id' => $appointment->id, 'document_mode' => 'digital',
            'required_document_types' => [], 'actor_id' => $owner->id, 'reason' => 'Prepared for field execution.',
            'idempotency_key' => 'prepare-'.$suffix.'-'.$appointment->id,
        ]);
        $lifecycle->transition([
            'organization_id' => $organization->id, 'work_order_id' => $order->id, 'event_type' => 'issued',
            'actor_id' => $owner->id, 'reason' => 'Issued for field execution.', 'idempotency_key' => 'issue-'.$suffix.'-'.$order->id,
        ]);

        return $order->fresh();
    }
}
