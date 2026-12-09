<?php

namespace Tests\Feature;

use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ServiceSite;
use App\Models\ServiceVisit;
use App\Models\ServiceVisitEvent;
use App\Models\StockLocation;
use App\Models\User;
use App\Models\VisitMaterialAllocation;
use App\Models\VisitMaterialEvent;
use App\Models\WorkOrder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class ServiceVisitLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_assigned_technician_starts_visit_with_retry_safe_evidence(): void
    {
        [$owner, $technician, $organization, $branch, , $order] = $this->context();
        $action = app(ManageServiceVisitLifecycle::class);
        $command = $this->startCommand($technician, $organization, $order);
        $first = $action->start($command);
        $retry = $action->start($command);

        $this->assertSame($first->id, $retry->id);
        $this->assertSame('in_progress', $first->fresh()->status);
        $this->assertSame('in_progress', $order->fresh()->status);
        $this->assertSame('in_progress', $order->appointment->fresh()->status);
        $this->assertDatabaseCount('service_visits', 1);
        $this->assertDatabaseCount('service_visit_events', 1);

        try {
            $action->start([...$command, 'reason' => 'Changed offline replay.']);
            $this->fail('A changed start replay was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('different service-visit command', $exception->getMessage());
        }

        $branch->users()->detach($technician->id);

        try {
            $action->start($command);
            $this->fail('A removed branch member replayed a previously accepted visit command.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('branch', $exception->getMessage());
        }

        $this->assertNotNull($owner);
    }

    public function test_unassigned_or_removed_technician_cannot_start_visit(): void
    {
        [, $technician, $organization, $branch, , $order] = $this->context();
        $other = $this->member($organization, $branch, 'technician', ['visits.execute.assigned']);

        try {
            app(ManageServiceVisitLifecycle::class)->start($this->startCommand($other, $organization, $order));
            $this->fail('An unassigned technician started the visit.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('assigned technician', $exception->getMessage());
        }

        $branch->users()->detach($technician->id);

        $this->expectException(DomainException::class);
        app(ManageServiceVisitLifecycle::class)->start([
            ...$this->startCommand($technician, $organization, $order),
            'idempotency_key' => 'start-after-branch-removal',
        ]);
    }

    public function test_submission_accepts_open_materials_but_requires_valid_acknowledgement(): void
    {
        [$owner, $technician, $organization, $branch, , $order] = $this->context();
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->startCommand($technician, $organization, $order));
        [$product, $batch, $warehouse, $custody] = $this->materialContext($organization, $branch, $technician);
        $allocation = VisitMaterialAllocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'work_order_id' => $order->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'source_location_id' => $warehouse->id,
            'custody_location_id' => $custody->id,
            'issued_quantity' => '1',
            'unit_code' => 'ml',
            'status' => 'open',
            'issued_by' => $owner->id,
            'issued_at' => now(),
            'idempotency_key' => 'open-allocation',
            'request_fingerprint' => hash('sha256', 'open-allocation'),
        ]);

        try {
            $action->submit([
                ...$this->submitCommand($technician, $organization, $visit),
                'idempotency_key' => 'submit-before-material-report',
            ]);
            $this->fail('Visit submitted before all issued material had a field outcome.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('field outcome', $exception->getMessage());
        }

        $this->reportedReturn($allocation, $technician);

        try {
            $action->submit([
                ...$this->submitCommand($technician, $organization, $visit),
                'idempotency_key' => 'submit-invalid-ack',
                'evidence' => [...$this->evidence(), 'acknowledgement' => ['type' => 'typed_name', 'name' => 'Client']],
            ]);
            $this->fail('Visit submitted with incomplete customer acknowledgement.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Typed acknowledgement requires', $exception->getMessage());
        }

        $version = $action->submit($this->submitCommand($technician, $organization, $visit));

        $this->assertSame(1, $version->revision);
        $this->assertSame('submitted', $visit->fresh()->status);
        $this->assertSame('open', VisitMaterialAllocation::query()->sole()->status);
    }

    public function test_authorized_office_takeover_submits_evidence_after_technician_becomes_unavailable(): void
    {
        [, $technician, $organization, $branch, , $order] = $this->context();
        $supervisor = $this->member($organization, $branch, 'branch_manager', [
            'visits.execute.assigned',
            'visits.execute.takeover',
        ]);
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->startCommand($technician, $organization, $order));
        $command = [
            ...$this->submitCommand($supervisor, $organization, $visit),
            'idempotency_key' => 'office-takeover-submit-'.$visit->id,
            'takeover_reason' => 'Assigned technician left before entering the signed field record.',
        ];

        try {
            $action->submit($command);
            $this->fail('An office user took over while the assigned technician was active.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('only when', $exception->getMessage());
        }

        DB::table('organization_user')
            ->where('organization_id', $organization->id)
            ->where('user_id', $technician->id)
            ->update(['status' => 'inactive']);

        $version = $action->submit($command);
        $event = ServiceVisitEvent::query()->where('event_type', 'submitted')->sole();
        DB::table('organization_user')
            ->where('organization_id', $organization->id)
            ->where('user_id', $technician->id)
            ->update(['status' => 'active']);
        $retry = $action->submit($command);

        $this->assertSame($supervisor->id, $version->submitted_by);
        $this->assertSame($technician->id, $event->metadata['takeover_of_user_id']);
        $this->assertSame('submitted', $visit->fresh()->status);
        $this->assertSame($version->id, $retry->id);
    }

    public function test_completion_remains_blocked_until_materials_are_reconciled(): void
    {
        [$owner, $technician, $organization, $branch, , $order] = $this->context();
        $reviewer = $this->member($organization, $branch, 'branch_manager', ['visits.review', 'visits.complete']);
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->startCommand($technician, $organization, $order));
        [$product, $batch, $warehouse, $custody] = $this->materialContext($organization, $branch, $technician);
        $allocation = VisitMaterialAllocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'work_order_id' => $order->id,
            'product_id' => $product->id,
            'product_batch_id' => $batch->id,
            'source_location_id' => $warehouse->id,
            'custody_location_id' => $custody->id,
            'issued_quantity' => '1',
            'unit_code' => 'ml',
            'status' => 'open',
            'issued_by' => $owner->id,
            'issued_at' => now(),
            'idempotency_key' => 'completion-open-allocation',
            'request_fingerprint' => hash('sha256', 'completion-open-allocation'),
        ]);
        $this->reportedReturn($allocation, $technician);
        $action->submit($this->submitCommand($technician, $organization, $visit));
        $action->review($this->reviewCommand($reviewer, $organization, $visit, 'approved'));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('material must be reconciled');
        $action->complete([
            'organization_id' => $organization->id,
            'service_visit_id' => $visit->id,
            'actor_id' => $reviewer->id,
            'reason' => 'Attempted close before material reconciliation.',
            'idempotency_key' => 'complete-with-open-material',
        ]);
    }

    public function test_independent_review_and_completion_are_the_only_completion_path(): void
    {
        [$owner, $technician, $organization, $branch, $appointment, $order] = $this->context();
        $reviewer = $this->member($organization, $branch, 'branch_manager', ['visits.review', 'visits.complete']);
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->startCommand($technician, $organization, $order));
        $version = $action->submit($this->submitCommand($technician, $organization, $visit));

        try {
            DB::table('organization_user')
                ->where('organization_id', $organization->id)
                ->where('user_id', $technician->id)
                ->update(['permissions' => json_encode([
                    'work_orders.execute.assigned', 'visits.execute.assigned', 'visits.review',
                ], JSON_THROW_ON_ERROR)]);
            $action->review($this->reviewCommand($technician, $organization, $visit, 'approved'));
            $this->fail('The technician reviewed their own evidence.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('cannot review their own', $exception->getMessage());
        }

        $action->review($this->reviewCommand($reviewer, $organization, $visit, 'approved'));
        $completed = $action->complete([
            'organization_id' => $organization->id,
            'service_visit_id' => $visit->id,
            'actor_id' => $reviewer->id,
            'reason' => 'Evidence and material reconciliation independently verified.',
            'idempotency_key' => 'complete-visit',
        ]);

        $this->assertSame('completed', $completed->to_status);
        $this->assertSame('completed', $visit->fresh()->status);
        $this->assertSame('completed', $order->fresh()->status);
        $this->assertSame('completed', $appointment->fresh()->status);
        $this->assertSame($version->id, $visit->fresh()->current_version_id);
        $this->assertDatabaseHas('appointment_status_history', ['appointment_id' => $appointment->id, 'to_status' => 'completed']);
        $this->assertDatabaseHas('audit_events', ['action' => 'service_visit.completed', 'auditable_id' => $visit->id]);
        $this->assertNotNull($owner);
    }

    public function test_correction_creates_a_new_immutable_evidence_revision(): void
    {
        [, $technician, $organization, $branch, , $order] = $this->context();
        $reviewer = $this->member($organization, $branch, 'branch_manager', ['visits.review']);
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->startCommand($technician, $organization, $order));
        $first = $action->submit($this->submitCommand($technician, $organization, $visit));
        $action->review($this->reviewCommand($reviewer, $organization, $visit, 'correction_required'));
        $second = $action->submit([
            ...$this->submitCommand($technician, $organization, $visit),
            'idempotency_key' => 'submit-corrected-visit',
            'reason' => 'Corrected the finding requested by the reviewer.',
            'evidence' => [...$this->evidence(), 'findings' => ['Corrected evidence detail']],
        ]);

        $this->assertSame(1, $first->revision);
        $this->assertSame(2, $second->revision);
        $this->assertSame($first->id, $second->previous_version_id);
        $this->assertNotSame($first->evidence_hash, $second->evidence_hash);
        $this->assertDatabaseCount('service_visit_versions', 2);
    }

    public function test_submission_canonicalizes_nested_evidence_keys_before_hashing(): void
    {
        [, $technician, $organization, , , $order] = $this->context();
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->startCommand($technician, $organization, $order));
        $evidence = $this->evidence();
        $evidence['unexpected_root'] = 'must not be retained';
        $evidence['checklist'][0]['unexpected_nested'] = 'must not be retained';
        $evidence['acknowledgement']['unexpected_nested'] = 'must not be retained';

        $version = $action->submit([
            ...$this->submitCommand($technician, $organization, $visit),
            'evidence' => $evidence,
        ]);

        $this->assertArrayNotHasKey('unexpected_root', $version->evidence);
        $this->assertArrayNotHasKey('unexpected_nested', $version->evidence['checklist'][0]);
        $this->assertArrayNotHasKey('unexpected_nested', $version->evidence['acknowledgement']);
        $this->assertSame(['label', 'result'], array_keys($version->evidence['checklist'][0]));
        $this->assertSame(['name', 'role', 'type'], array_keys($version->evidence['acknowledgement']));
    }

    public function test_visit_versions_events_and_completed_projection_reject_silent_changes(): void
    {
        [, $technician, $organization, , , $order] = $this->context();
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->startCommand($technician, $organization, $order));
        $version = $action->submit($this->submitCommand($technician, $organization, $visit));
        $event = ServiceVisitEvent::query()->where('event_type', 'submitted')->sole();

        foreach ([$version, $event] as $record) {
            try {
                $record->update(['reason' => 'Silent change']);
                $this->fail('Immutable visit evidence was changed.');
            } catch (LogicException $exception) {
                $this->assertMatchesRegularExpression('/immutable|append-only/', strtolower($exception->getMessage()));
            }
        }

        $this->expectException(LogicException::class);
        $visit->delete();
    }

    /** @return array{User, User, Organization, Branch, Appointment, WorkOrder} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Visit org '.uniqid(), 'slug' => 'visit-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $technician = $this->member($organization, $branch, 'technician', ['work_orders.execute.assigned', 'visits.execute.assigned']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'Audit Client', 'code' => 'CLIENT', 'type' => 'commercial', 'status' => 'active']);
        $site = ServiceSite::create([
            'organization_id' => $organization->id,
            'client_id' => $client->id,
            'branch_id' => $branch->id,
            'name' => 'Primary Site',
            'code' => 'SITE',
            'address_line_1' => '1 Main Road',
            'city' => 'Mumbai',
            'state' => 'Maharashtra',
            'postal_code' => '400001',
            'status' => 'active',
        ]);
        $appointment = Appointment::create([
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
            'instructions' => 'Call before arrival',
            'assigned_to' => $technician->id,
        ]);
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $order = $lifecycle->prepare([
            'organization_id' => $organization->id,
            'appointment_id' => $appointment->id,
            'document_mode' => 'digital',
            'required_document_types' => [],
            'actor_id' => $owner->id,
            'reason' => 'Prepared for service visit test.',
            'idempotency_key' => 'prepare-'.$appointment->id,
        ]);
        $lifecycle->transition([
            'organization_id' => $organization->id,
            'work_order_id' => $order->id,
            'event_type' => 'issued',
            'actor_id' => $owner->id,
            'reason' => 'Issued for service visit test.',
            'idempotency_key' => 'issue-'.$order->id,
        ]);

        return [$owner, $technician, $organization, $branch, $appointment, $order];
    }

    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        return $user;
    }

    /** @return array{Product, ProductBatch, StockLocation, StockLocation} */
    private function materialContext(Organization $organization, Branch $branch, User $technician): array
    {
        $product = Product::create([
            'organization_id' => $organization->id,
            'sku' => 'CHEM-TEST',
            'name' => 'Test chemical',
            'base_unit' => 'ml',
            'requires_batch' => true,
            'requires_expiry' => true,
        ]);
        $batch = ProductBatch::create([
            'organization_id' => $organization->id,
            'product_id' => $product->id,
            'lot_number' => 'LOT-TEST',
            'expires_on' => today()->addMonth(),
            'status' => 'available',
        ]);
        $warehouse = StockLocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'type' => 'warehouse',
            'code' => 'WAREHOUSE',
            'name' => 'Warehouse',
        ]);
        $custody = StockLocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'type' => 'technician',
            'code' => 'TECH-'.$technician->id,
            'name' => 'Technician custody',
            'custodian_user_id' => $technician->id,
        ]);

        return [$product, $batch, $warehouse, $custody];
    }

    /** @return array<string, mixed> */
    private function startCommand(User $actor, Organization $organization, WorkOrder $order): array
    {
        return [
            'organization_id' => $organization->id,
            'work_order_id' => $order->id,
            'actor_id' => $actor->id,
            'reason' => 'Technician arrived and began the assigned service.',
            'idempotency_key' => 'start-'.$order->id,
            'device_captured_at' => now()->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function submitCommand(User $actor, Organization $organization, ServiceVisit $visit): array
    {
        return [
            'organization_id' => $organization->id,
            'service_visit_id' => $visit->id,
            'actor_id' => $actor->id,
            'reason' => 'Submitted complete field evidence for independent review.',
            'idempotency_key' => 'submit-'.$visit->id,
            'device_captured_at' => now()->toIso8601String(),
            'evidence' => $this->evidence(),
        ];
    }

    /** @return array<string, mixed> */
    private function reviewCommand(User $actor, Organization $organization, ServiceVisit $visit, string $decision): array
    {
        return [
            'organization_id' => $organization->id,
            'service_visit_id' => $visit->id,
            'actor_id' => $actor->id,
            'decision' => $decision,
            'reason' => $decision === 'approved' ? 'Evidence independently verified.' : 'Clarify the treatment finding.',
            'idempotency_key' => 'review-'.$decision.'-'.$visit->id,
        ];
    }

    /** @return array<string, mixed> */
    private function evidence(): array
    {
        return [
            'actual_ended_at' => now()->addMinute()->toIso8601String(),
            'areas' => ['Production floor'],
            'pests' => ['Cockroach activity'],
            'methods' => ['Gel bait application'],
            'findings' => ['Low activity near the wash area'],
            'actions' => ['Applied labelled dose and cleaned monitoring point'],
            'recommendations' => ['Seal the pipe opening'],
            'checklist' => [['label' => 'Site contact briefed', 'result' => 'pass']],
            'acknowledgement' => ['type' => 'typed_name', 'name' => 'Client Contact', 'role' => 'Facility manager'],
        ];
    }

    private function reportedReturn(VisitMaterialAllocation $allocation, User $technician): void
    {
        VisitMaterialEvent::create([
            'organization_id' => $allocation->organization_id,
            'branch_id' => $allocation->branch_id,
            'work_order_id' => $allocation->work_order_id,
            'visit_material_allocation_id' => $allocation->id,
            'event_type' => 'return_reported',
            'quantity' => (string) $allocation->issued_quantity,
            'unit_code' => $allocation->unit_code,
            'actor_id' => $technician->id,
            'reason' => 'Technician reported the full unused quantity for office receipt.',
            'idempotency_key' => 'reported-return-'.$allocation->id,
            'request_fingerprint' => hash('sha256', 'reported-return-'.$allocation->id),
            'occurred_at' => now(),
        ]);
    }
}
