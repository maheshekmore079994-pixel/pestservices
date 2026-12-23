<?php

namespace Tests\Feature;

use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\ServiceSite;
use App\Models\User;
use App\Models\WorkOrder;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FieldExperienceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_technician_home_lists_only_their_own_work_for_today_and_carried_over_days(): void
    {
        [$owner, $organization, $branch, $client, $site] = $this->baseContext();
        $technician = $this->member($organization, $branch, 'technician', [
            'appointments.view', 'visits.view', 'visits.execute.assigned', 'visit_materials.view', 'visit_materials.record_outcome',
        ]);
        $colleague = $this->member($organization, $branch, 'technician', ['visits.view', 'visits.execute.assigned']);
        $now = CarbonImmutable::now('Asia/Kolkata')->setTime(10, 0);
        $today = $this->issuedOrder($owner, $organization, $branch, $client, $site, $technician, 'TODAY', $now->addHours(2));
        $this->issuedOrder($owner, $organization, $branch, $client, $site, $technician, 'OLD', $now->subDays(2));
        $this->issuedOrder($owner, $organization, $branch, $client, $site, $technician, 'NEXT', $now->addDays(3));
        $this->issuedOrder($owner, $organization, $branch, $client, $site, $colleague, 'OTHER', $now->addHour());

        $this->actingAs($technician)->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('dashboard/field')
                ->has('today', 1, fn (Assert $row) => $row->where('number', $today->work_order_number)->where('status', 'ready')->etc())
                ->has('carriedOver', 1)
                ->has('upcoming', 1)
                ->where('counts.total', 1)
                ->where('counts.done', 0)
                ->where('permissions.execute', true)
                ->where('permissions.review', false));

        $this->actingAs($technician)->get('/visits')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('visits/index')->where('fieldMode', true));

        $this->actingAs($owner)->get('/dashboard')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('dashboard')->where('authorization.fieldMode', false));
        $this->actingAs($owner)->get('/visits')
            ->assertInertia(fn (Assert $page) => $page->where('fieldMode', false));
    }

    public function test_reviewers_and_dispatchers_keep_the_office_dashboard(): void
    {
        [, $organization, $branch] = $this->baseContext();
        $reviewer = $this->member($organization, $branch, 'branch_manager', ['visits.view', 'visits.execute.assigned', 'visits.review']);
        $dispatcher = $this->member($organization, $branch, 'dispatcher', ['appointments.view', 'appointments.create', 'appointments.dispatch', 'visits.execute.assigned']);

        $this->actingAs($reviewer)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->component('dashboard'));
        $this->actingAs($dispatcher)->get('/dashboard')->assertInertia(fn (Assert $page) => $page->component('dashboard'));
    }

    public function test_staff_can_sign_in_with_a_mobile_number_in_any_common_format(): void
    {
        $user = User::factory()->create(['phone' => '9876543210']);

        foreach (['+91 98765 43210', '098765-43210', '9876543210'] as $typed) {
            $this->post(route('login.store'), ['email' => $typed, 'password' => 'password'])
                ->assertRedirect(route('dashboard', absolute: false));
            $this->assertAuthenticatedAs($user);
            $this->post(route('logout'));
        }

        $this->post(route('login.store'), ['email' => '9876543211', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_administrators_record_a_unique_mobile_number_for_staff(): void
    {
        [$owner, $organization, $branch] = $this->baseContext();
        User::factory()->create(['phone' => '9000000001']);
        $payload = [
            'name' => 'Field Tech', 'email' => 'tech@example.test', 'phone' => '+91 90000 00001',
            'password' => 'StrongPass!2026', 'password_confirmation' => 'StrongPass!2026', 'locale' => 'mr',
            'role' => 'technician', 'permissions' => ['visits.view', 'visits.execute.assigned'], 'branch_ids' => [$branch->id],
        ];

        $this->actingAs($owner)->post('/team', $payload)->assertSessionHasErrors('phone');
        $this->actingAs($owner)->post('/team', [...$payload, 'phone' => '090000 00002'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('users', ['email' => 'tech@example.test', 'phone' => '9000000002']);
    }

    public function test_visitors_can_choose_a_language_before_signing_in(): void
    {
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
        $this->from(route('login'))->patch('/locale', ['locale' => 'mr'])->assertRedirect(route('login'));
        $this->get(route('login'))->assertInertia(fn (Assert $page) => $page->where('locale', 'mr'));
        $this->patch('/locale', ['locale' => 'xx'])->assertSessionHasErrors('locale');
    }

    /** @return array{0: User, 1: Organization, 2: Branch, 3: Client, 4: ServiceSite} */
    private function baseContext(): array
    {
        $organization = Organization::create(['name' => 'Field org '.uniqid(), 'slug' => 'field-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'Field Client', 'code' => 'CLIENT', 'type' => 'commercial', 'status' => 'active']);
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

    private function issuedOrder(User $owner, Organization $organization, Branch $branch, Client $client, ServiceSite $site, User $technician, string $suffix, CarbonImmutable $start): WorkOrder
    {
        $appointment = Appointment::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id,
            'service_site_id' => $site->id, 'appointment_number' => 'APT-'.$suffix.'-'.uniqid(), 'status' => 'scheduled',
            'scheduled_start' => $start->utc(), 'scheduled_end' => $start->addHour()->utc(), 'timezone' => 'Asia/Kolkata',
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
