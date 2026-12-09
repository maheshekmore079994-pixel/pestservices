<?php

namespace Tests\Feature;

use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ServiceSite;
use App\Models\ServiceVisit;
use App\Models\StockLocation;
use App\Models\User;
use App\Models\VisitMaterialAllocation;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ServiceVisitHttpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_custom_field_role_sees_only_assigned_visits_and_materials(): void
    {
        [$owner, $organization, $branch, $client, $site] = $this->baseContext();
        $fieldUser = $this->member($organization, $branch, 'field_operator', [
            'visits.view', 'visits.execute.assigned', 'visit_materials.view', 'visit_materials.record_outcome',
        ]);
        $otherTechnician = $this->member($organization, $branch, 'technician', [
            'visits.view', 'visits.execute.assigned', 'visit_materials.view', 'visit_materials.record_outcome',
        ]);
        $owned = $this->issuedOrder($owner, $organization, $branch, $client, $site, $fieldUser, 'OWNED');
        $other = $this->issuedOrder($owner, $organization, $branch, $client, $site, $otherTechnician, 'OTHER');
        $product = Product::create([
            'organization_id' => $organization->id, 'sku' => 'CHEM-1', 'name' => 'Audit chemical',
            'type' => 'chemical', 'base_unit' => 'ml', 'requires_batch' => false, 'requires_expiry' => false, 'status' => 'active',
        ]);
        $warehouse = StockLocation::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'type' => 'warehouse',
            'code' => 'WH', 'name' => 'Warehouse', 'is_active' => true,
        ]);
        $ownedCustody = $this->custody($organization, $branch, $fieldUser, 'FIELD');
        $otherCustody = $this->custody($organization, $branch, $otherTechnician, 'OTHER');
        $ownedAllocation = $this->allocation($organization, $branch, $owned, $product, $warehouse, $ownedCustody, $owner, 'owned');
        $this->allocation($organization, $branch, $other, $product, $warehouse, $otherCustody, $owner, 'other');

        $this->actingAs($fieldUser)->get(route('visits.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('visits/index', false)
                ->has('visits.data', 1)
                ->where('visits.data.0.workOrderId', $owned->id));
        $this->actingAs($fieldUser)->get(route('visit-materials.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('visit-materials/index', false)
                ->has('allocations.data', 1)
                ->where('allocations.data.0.id', $ownedAllocation->id)
                ->has('options.workOrders', 0));
    }

    public function test_visit_lists_respect_branch_scope_and_direct_work_order_execution_is_rejected(): void
    {
        [$owner, $organization, $branch, $client, $site] = $this->baseContext();
        $reviewer = $this->member($organization, $branch, 'reviewer', ['visits.review', 'visits.complete']);
        $technician = $this->member($organization, $branch, 'technician', ['visits.view', 'visits.execute.assigned', 'work_orders.view']);
        $visible = $this->issuedOrder($owner, $organization, $branch, $client, $site, $technician, 'VISIBLE');
        $otherBranch = Branch::create(['organization_id' => $organization->id, 'name' => 'Restricted', 'code' => 'R']);
        $otherSite = ServiceSite::create([
            'organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $otherBranch->id,
            'name' => 'Restricted site', 'code' => 'SITE-R', 'address_line_1' => '2 Main Road', 'city' => 'Mumbai',
            'state' => 'Maharashtra', 'postal_code' => '400002', 'status' => 'active',
        ]);
        $otherTechnician = $this->member($organization, $otherBranch, 'technician', ['visits.view', 'visits.execute.assigned']);
        $hidden = $this->issuedOrder($owner, $organization, $otherBranch, $client, $otherSite, $otherTechnician, 'HIDDEN');
        $visibleVisit = ServiceVisit::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'work_order_id' => $visible->id,
            'status' => 'submitted', 'started_by' => $technician->id, 'started_at' => now()->subHour(),
            'submitted_by' => $technician->id, 'submitted_at' => now(),
        ]);
        ServiceVisit::create([
            'organization_id' => $organization->id, 'branch_id' => $otherBranch->id, 'work_order_id' => $hidden->id,
            'status' => 'submitted', 'started_by' => $otherTechnician->id, 'started_at' => now()->subHour(),
            'submitted_by' => $otherTechnician->id, 'submitted_at' => now(),
        ]);

        $this->actingAs($reviewer)->get(route('visit-reviews.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('visits/reviews', false)
                ->has('visits.data', 1)
                ->where('visits.data.0.id', $visibleVisit->id));
        $this->actingAs($technician)->post(route('work-orders.transitions.store', $visible), [
            'event_type' => 'started', 'reason' => 'Bypass structured evidence.', 'idempotency_key' => 'bypass-start',
        ])->assertSessionHasErrors('event_type');
        $this->assertSame('issued', $visible->fresh()->status);
    }

    public function test_guessed_cross_organization_visit_start_is_not_found(): void
    {
        [, $organization, $branch] = $this->baseContext();
        $attacker = $this->member($organization, $branch, 'field_operator', ['visits.view', 'visits.execute.assigned']);
        [$otherOwner, $otherOrganization, $otherBranch, $otherClient, $otherSite] = $this->baseContext();
        $otherTechnician = $this->member($otherOrganization, $otherBranch, 'technician', ['visits.view', 'visits.execute.assigned']);
        $otherOrder = $this->issuedOrder($otherOwner, $otherOrganization, $otherBranch, $otherClient, $otherSite, $otherTechnician, 'FOREIGN');

        $this->actingAs($attacker)->post(route('service-visits.start'), [
            'work_order_id' => $otherOrder->id, 'reason' => 'Guessed foreign work order.', 'idempotency_key' => 'foreign-start',
        ])->assertNotFound();
    }

    public function test_return_receiver_gets_branch_destinations_without_issue_options(): void
    {
        [, $organization, $branch] = $this->baseContext();
        $receiver = $this->member($organization, $branch, 'return_receiver', [
            'visit_materials.view', 'visit_materials.receive_return',
        ]);
        StockLocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'type' => 'warehouse',
            'code' => 'RETURN-WH',
            'name' => 'Return warehouse',
            'is_active' => true,
        ]);

        $this->actingAs($receiver)->get(route('visit-materials.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('visit-materials/index', false)
                ->has('options.destinationLocations', 1)
                ->has('options.sourceLocations', 0)
                ->has('options.workOrders', 0));
    }

    /** @return array{User, Organization, Branch, Client, ServiceSite} */
    private function baseContext(): array
    {
        $organization = Organization::create(['name' => 'Visit org '.uniqid(), 'slug' => 'visit-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'Audit Client', 'code' => 'CLIENT', 'type' => 'commercial', 'status' => 'active']);
        $site = ServiceSite::create([
            'organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id,
            'name' => 'Primary Site', 'code' => 'SITE', 'address_line_1' => '1 Main Road', 'city' => 'Mumbai',
            'state' => 'Maharashtra', 'postal_code' => '400001', 'status' => 'active',
        ]);

        return [$owner, $organization, $branch, $client, $site];
    }

    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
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
            'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHour(), 'timezone' => 'Asia/Kolkata',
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

    private function custody(Organization $organization, Branch $branch, User $user, string $suffix): StockLocation
    {
        return StockLocation::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'type' => 'technician',
            'code' => 'TECH-'.$suffix, 'name' => $user->name.' custody', 'custodian_user_id' => $user->id, 'is_active' => true,
        ]);
    }

    private function allocation(Organization $organization, Branch $branch, WorkOrder $order, Product $product, StockLocation $warehouse, StockLocation $custody, User $owner, string $suffix): VisitMaterialAllocation
    {
        return VisitMaterialAllocation::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'work_order_id' => $order->id,
            'product_id' => $product->id, 'source_location_id' => $warehouse->id, 'custody_location_id' => $custody->id,
            'issued_quantity' => '5', 'unit_code' => 'ml', 'status' => 'open', 'issued_by' => $owner->id,
            'issued_at' => now(), 'idempotency_key' => 'allocation-'.$suffix, 'request_fingerprint' => hash('sha256', $suffix),
        ]);
    }
}
