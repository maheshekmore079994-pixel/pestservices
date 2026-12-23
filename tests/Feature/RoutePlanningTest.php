<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\ServiceSite;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RoutePlanningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_suggest_orders_stops_by_nearest_site_and_leaves_unpinned_last(): void
    {
        [$dispatcher, $organization, $branch, $client, $technician] = $this->context();
        $day = CarbonImmutable::parse('2026-12-28 09:00', 'Asia/Kolkata');

        // Earliest stop is at Andheri; Bandra is near it, Thane is far, the fourth site has no pin.
        $andheri = $this->appointment($organization, $branch, $client, $technician, $day, 'Andheri', 19.1197, 72.8464);
        $thane = $this->appointment($organization, $branch, $client, $technician, $day->addHour(), 'Thane', 19.2183, 72.9781);
        $bandra = $this->appointment($organization, $branch, $client, $technician, $day->addHours(2), 'Bandra', 19.0596, 72.8295);
        $nopin = $this->appointment($organization, $branch, $client, $technician, $day->addMinutes(30), 'Unknown', null, null);

        $this->actingAs($dispatcher)
            ->post(route('appointments.route.suggest'), ['technician_id' => $technician->id, 'date' => '2026-12-28'])
            ->assertRedirect(route('appointments.route', ['technician_id' => $technician->id, 'date' => '2026-12-28']));

        $this->assertSame(1, $andheri->refresh()->route_sequence);
        $this->assertSame(2, $bandra->refresh()->route_sequence);
        $this->assertSame(3, $thane->refresh()->route_sequence);
        $this->assertSame(4, $nopin->refresh()->route_sequence);
        $this->assertDatabaseHas('audit_events', ['action' => 'appointments.route.planned', 'auditable_id' => (string) $technician->id]);

        $this->actingAs($dispatcher)
            ->get(route('appointments.route', ['technician_id' => $technician->id, 'date' => '2026-12-28']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('appointments/route')
                ->where('summary.planned', true)
                ->where('summary.withoutPin', 1)
                ->where('summary.stops', 4)
                ->where('stops.0.id', $andheri->id)
                ->where('stops.1.id', $bandra->id)
                ->where('stops.3.id', $nopin->id)
                ->where('stops.0.legKm', fn ($km) => $km > 6 && $km < 8)
                ->where('permissions.plan', true));
    }

    public function test_manual_order_is_saved_and_rejects_a_stale_stop_list(): void
    {
        [$dispatcher, $organization, $branch, $client, $technician] = $this->context();
        $day = CarbonImmutable::parse('2026-12-28 09:00', 'Asia/Kolkata');
        $first = $this->appointment($organization, $branch, $client, $technician, $day, 'A', 19.1, 72.8);
        $second = $this->appointment($organization, $branch, $client, $technician, $day->addHour(), 'B', 19.2, 72.9);

        $this->actingAs($dispatcher)
            ->put(route('appointments.route.update'), ['technician_id' => $technician->id, 'date' => '2026-12-28', 'order' => [$second->id, $first->id]])
            ->assertRedirect();

        $this->assertSame(1, $second->refresh()->route_sequence);
        $this->assertSame(2, $first->refresh()->route_sequence);

        $this->actingAs($dispatcher)
            ->from(route('appointments.route'))
            ->put(route('appointments.route.update'), ['technician_id' => $technician->id, 'date' => '2026-12-28', 'order' => [$second->id]])
            ->assertSessionHasErrors('order');
    }

    public function test_planning_requires_update_permission_and_viewing_requires_view(): void
    {
        [, $organization, $branch, $client, $technician] = $this->context();
        $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($viewer->id, ['role' => 'auditor', 'permissions' => json_encode(['appointments.view'])]);
        $branch->users()->attach($viewer->id, ['role' => 'auditor', 'permissions' => json_encode(['appointments.view'])]);
        $this->appointment($organization, $branch, $client, $technician, CarbonImmutable::parse('2026-12-28 09:00', 'Asia/Kolkata'), 'A', 19.1, 72.8);

        $this->actingAs($viewer)->get(route('appointments.route', ['date' => '2026-12-28']))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('permissions.plan', false)->where('summary.stops', 1));
        $this->actingAs($viewer)->post(route('appointments.route.suggest'), ['technician_id' => $technician->id, 'date' => '2026-12-28'])->assertForbidden();
        $this->actingAs($technician)->get(route('appointments.route'))->assertForbidden();
    }

    /** @return array{0: User, 1: Organization, 2: Branch, 3: Client, 4: User} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Nature Pest '.uniqid(), 'slug' => 'nature-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'HO', 'code' => 'HO']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'Client', 'code' => 'CL', 'type' => 'commercial', 'status' => 'active', 'phone' => '9876501234']);

        $dispatcher = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($dispatcher->id, ['role' => 'dispatcher', 'permissions' => json_encode(['appointments.view', 'appointments.update'])]);
        $branch->users()->attach($dispatcher->id, ['role' => 'dispatcher', 'permissions' => json_encode(['appointments.view', 'appointments.update'])]);

        $technician = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($technician->id, ['role' => 'technician', 'permissions' => json_encode(['visits.execute.assigned'])]);
        $branch->users()->attach($technician->id, ['role' => 'technician', 'permissions' => json_encode(['visits.execute.assigned'])]);

        return [$dispatcher, $organization, $branch, $client, $technician];
    }

    private function appointment(Organization $organization, Branch $branch, Client $client, User $technician, CarbonImmutable $start, string $name, ?float $lat, ?float $lng): Appointment
    {
        $site = ServiceSite::create([
            'organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id,
            'name' => $name, 'code' => strtoupper($name).'-'.uniqid(), 'address_line_1' => $name.' Road', 'city' => 'Mumbai', 'status' => 'active',
            'latitude' => $lat, 'longitude' => $lng,
        ]);

        return Appointment::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id, 'service_site_id' => $site->id,
            'appointment_number' => 'APT-'.uniqid(), 'status' => 'scheduled',
            'scheduled_start' => $start->utc(), 'scheduled_end' => $start->addHour()->utc(), 'timezone' => 'Asia/Kolkata',
            'service_type' => 'General pest control', 'priority' => 'normal', 'assigned_to' => $technician->id,
        ]);
    }
}
