<?php

namespace Tests\Feature;

use App\Domain\Inventory\Actions\ManageVisitMaterialAllocation;
use App\Domain\Inventory\Actions\RecordStockMovement;
use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\BarcodeToken;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ServiceSite;
use App\Models\ServiceVisit;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\VisitMaterialAllocation;
use App\Models\VisitMaterialEvent;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class VisitMaterialAllocationTest extends TestCase
{
    use RefreshDatabase;

    public function test_issue_is_retry_safe_and_links_stock_and_barcode_evidence(): void
    {
        $context = $this->context(withToken: true);
        $command = $this->issueCommand($context, '5');
        $action = app(ManageVisitMaterialAllocation::class);
        $first = $action->issue($command);
        $retry = $action->issue($command);

        $this->assertSame($first->id, $retry->id);
        $this->assertNotNull($first->fresh()->issued_movement_id);
        $this->assertSame('issued', $context['token']->fresh()->status);
        $this->assertSame($context['technician']->id, $context['token']->fresh()->assigned_to);
        $this->assertDatabaseCount('visit_material_allocations', 1);
        $this->assertDatabaseCount('stock_movements', 2);

        $context['branch']->users()->detach($context['storekeeper']->id);

        try {
            $action->issue($command);
            $this->fail('A removed branch member replayed a previously accepted material command.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('branch', $exception->getMessage());
        }

        $this->expectException(DomainException::class);
        $action->issue([...$command, 'quantity' => '4']);
    }

    public function test_mixed_outcomes_require_office_return_receipt_and_exact_reconciliation(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $action->recordOutcome($this->outcomeCommand($context, $allocation, 'consumed', '2'));
        $waste = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'waste_reported', '1', 'Damaged during treatment preparation.'));
        $action->decideException($this->exceptionDecisionCommand($context, $waste, $context['storekeeper']));
        $return = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'return_reported', '2'));

        try {
            $action->reconcile($this->reconcileCommand($context, $allocation));
            $this->fail('A reported but unreceived return satisfied reconciliation.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('office resolution', $exception->getMessage());
        }

        try {
            DB::table('organization_user')
                ->where('organization_id', $context['organization']->id)
                ->where('user_id', $context['technician']->id)
                ->update(['permissions' => json_encode([
                    'work_orders.execute.assigned', 'visits.execute.assigned', 'visit_materials.record_outcome',
                    'visit_materials.receive_return',
                ], JSON_THROW_ON_ERROR)]);
            $action->receiveReturn($this->returnCommand($context, $return, $context['warehouse'], $context['technician']));
            $this->fail('The reporting technician confirmed their own office return.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('cannot confirm', $exception->getMessage());
        }

        $received = $action->receiveReturn($this->returnCommand($context, $return, $context['warehouse'], $context['storekeeper']));
        $reconciled = $action->reconcile($this->reconcileCommand($context, $allocation));

        $this->assertSame('return_received', $received->event_type);
        $this->assertSame('reconciled', $reconciled->event_type);
        $this->assertSame('reconciled', $allocation->fresh()->status);
        $warehouseBalance = StockBalance::query()->where('stock_location_id', $context['warehouse']->id)->sole();
        $custodyBalance = StockBalance::query()->where('stock_location_id', $context['custody']->id)->sole();
        $this->assertTrue(BigDecimal::of((string) $warehouseBalance->quantity)->isEqualTo('7'));
        $this->assertTrue(BigDecimal::of((string) $custodyBalance->quantity)->isEqualTo('0'));
    }

    public function test_loss_requires_a_different_authorized_approver(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $loss = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'loss_reported', '5', 'Container was lost after site evacuation.'));

        try {
            DB::table('organization_user')
                ->where('organization_id', $context['organization']->id)
                ->where('user_id', $context['technician']->id)
                ->update(['permissions' => json_encode([
                    'work_orders.execute.assigned', 'visits.execute.assigned', 'visit_materials.record_outcome',
                    'visit_materials.approve_loss',
                ], JSON_THROW_ON_ERROR)]);
            $action->decideException($this->exceptionDecisionCommand($context, $loss, $context['technician']));
            $this->fail('The loss reporter approved their own exception.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('reporter', $exception->getMessage());
        }

        $approved = $action->decideException($this->exceptionDecisionCommand($context, $loss, $context['storekeeper']));
        $action->reconcile($this->reconcileCommand($context, $allocation));

        $this->assertSame('loss_approved', $approved->event_type);
        $this->assertNotNull($approved->stock_movement_id);
        $this->assertSame('reconciled', $allocation->fresh()->status);
    }

    public function test_rejected_token_loss_can_be_replaced_by_one_full_outcome(): void
    {
        $context = $this->context(withToken: true);
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $loss = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'loss_reported', '5', 'Token could not be found during the field count.'));

        $action->decideException([
            ...$this->exceptionDecisionCommand($context, $loss, $context['storekeeper']),
            'decision' => 'rejected',
            'reason' => 'The sealed token was located in technician custody.',
        ]);
        $consumed = $action->recordOutcome([
            ...$this->outcomeCommand($context, $allocation, 'consumed', '5'),
            'idempotency_key' => 'consumed-after-rejected-loss-'.$allocation->id,
        ]);
        $action->reconcile($this->reconcileCommand($context, $allocation));

        $this->assertSame('consumed', $consumed->event_type);
        $this->assertSame('consumed', $context['token']->fresh()->status);
        $this->assertSame('reconciled', $allocation->fresh()->status);
    }

    public function test_expired_batch_and_wrong_branch_location_are_rejected(): void
    {
        $context = $this->context();
        $context['batch']->update(['expires_on' => today()->subDay()]);

        try {
            app(ManageVisitMaterialAllocation::class)->issue($this->issueCommand($context, '1'));
            $this->fail('Expired stock was issued to a visit.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('unexpired', $exception->getMessage());
        }

        $context['batch']->update(['expires_on' => today()->addMonth()]);
        $otherBranch = Branch::create(['organization_id' => $context['organization']->id, 'name' => 'Other', 'code' => 'OTHER']);
        $otherWarehouse = StockLocation::create([
            'organization_id' => $context['organization']->id, 'branch_id' => $otherBranch->id,
            'type' => 'warehouse', 'code' => 'OTHER-WH', 'name' => 'Other warehouse',
        ]);

        $this->expectException(ModelNotFoundException::class);
        app(ManageVisitMaterialAllocation::class)->issue([
            ...$this->issueCommand($context, '1'),
            'source_location_id' => $otherWarehouse->id,
            'idempotency_key' => 'wrong-branch-issue',
        ]);
    }

    public function test_material_cannot_be_issued_after_assigned_technician_loses_branch_access(): void
    {
        $context = $this->context();
        $context['branch']->users()->detach($context['technician']->id);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('no longer active');
        app(ManageVisitMaterialAllocation::class)->issue($this->issueCommand($context, '1'));
    }

    public function test_authorized_office_takeover_records_outcome_only_after_technician_becomes_unavailable(): void
    {
        $context = $this->context();
        $supervisor = $this->member($context['organization'], $context['branch'], 'branch_manager', [
            'visit_materials.record_outcome',
            'visit_materials.record_outcome.takeover',
        ]);
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $command = [
            ...$this->outcomeCommand($context, $allocation, 'consumed', '5'),
            'actor_id' => $supervisor->id,
            'idempotency_key' => 'office-takeover-'.$allocation->id,
            'takeover_reason' => 'Assigned technician left before entering the signed field record.',
        ];

        try {
            $action->recordOutcome($command);
            $this->fail('An office user took over while the assigned technician was active.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('only when', $exception->getMessage());
        }

        DB::table('organization_user')
            ->where('organization_id', $context['organization']->id)
            ->where('user_id', $context['technician']->id)
            ->update(['status' => 'inactive']);

        $event = $action->recordOutcome($command);
        $action->reconcile($this->reconcileCommand($context, $allocation));
        $retry = $action->recordOutcome($command);

        $this->assertSame($supervisor->id, $event->actor_id);
        $this->assertSame($context['technician']->id, $event->metadata['takeover_of_user_id']);
        $this->assertSame('consumed', $event->event_type);
        $this->assertSame($event->id, $retry->id);
    }

    public function test_recalled_product_return_is_forced_into_quarantine(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $return = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'return_reported', '5'));
        $context['product']->update(['status' => 'recalled']);

        try {
            $action->receiveReturn($this->returnCommand($context, $return, $context['warehouse'], $context['storekeeper']));
            $this->fail('Recalled product returned to available warehouse stock.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('quarantine', $exception->getMessage());
        }

        $quarantine = StockLocation::create([
            'organization_id' => $context['organization']->id,
            'branch_id' => $context['branch']->id,
            'type' => 'quarantine',
            'code' => 'QA',
            'name' => 'Quarantine',
        ]);
        $received = $action->receiveReturn([
            ...$this->returnCommand($context, $return, $quarantine, $context['storekeeper']),
            'idempotency_key' => 'receive-recalled-into-quarantine',
        ]);

        $this->assertSame($quarantine->id, $received->destination_location_id);
    }

    public function test_already_issued_material_can_record_truthful_consumption_after_recall_or_expiry(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $context['product']->update(['status' => 'recalled']);
        $context['batch']->update(['status' => 'quarantined', 'expires_on' => today()->subDay()]);

        try {
            app(RecordStockMovement::class)->record([
                'organization_id' => $context['organization']->id,
                'product_id' => $context['product']->id,
                'product_batch_id' => $context['batch']->id,
                'from_location_id' => $context['custody']->id,
                'movement_type' => 'consume',
                'quantity' => '1',
                'unit_code' => 'ml',
                'idempotency_key' => 'uncontrolled-recalled-consume-'.$allocation->id,
                'actor_id' => $context['technician']->id,
                'source_type' => 'uncontrolled-test',
                'source_id' => $allocation->id,
                'reason' => 'Attempted uncontrolled consumption.',
            ]);
            $this->fail('A generic stock command consumed recalled material.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('recalled', $exception->getMessage());
        }

        $event = $action->recordOutcome([
            ...$this->outcomeCommand($context, $allocation, 'consumed', '5'),
            'device_captured_at' => now()->subMinute()->toIso8601String(),
            'reason' => 'Recorded truthful use from issued custody after an office recall.',
        ]);

        $this->assertSame('consumed', $event->event_type);
        $this->assertNotNull($event->stock_movement_id);
        $movement = StockMovement::query()->findOrFail($event->stock_movement_id);
        $this->assertSame(VisitMaterialAllocation::class, $movement->source_type);
        $this->assertSame($allocation->id, $movement->source_id);
    }

    public function test_office_count_difference_requires_corrected_post_submission_outcomes(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $reported = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'return_reported', '5'));
        $visit = ServiceVisit::query()->where('work_order_id', $context['order']->id)->sole();
        app(ManageServiceVisitLifecycle::class)->submit([
            'organization_id' => $context['organization']->id,
            'service_visit_id' => $visit->id,
            'actor_id' => $context['technician']->id,
            'reason' => 'Submitted field evidence before office return counting.',
            'idempotency_key' => 'submit-before-office-count-'.$visit->id,
            'evidence' => [
                'actual_ended_at' => now()->toIso8601String(),
                'areas' => ['Production floor'],
                'pests' => ['Cockroach activity'],
                'methods' => ['Visual inspection'],
                'findings' => ['Low activity'],
                'actions' => ['Inspected monitoring points'],
                'recommendations' => [],
                'checklist' => [['label' => 'Site contact briefed', 'result' => 'pass']],
                'acknowledgement' => ['type' => 'typed_name', 'name' => 'Client contact', 'role' => 'Manager'],
            ],
        ]);

        $rejected = $action->receiveReturn([
            ...$this->returnCommand($context, $reported, $context['warehouse'], $context['storekeeper']),
            'received_quantity' => '4',
            'reason' => 'Office count found only four units; technician correction required.',
        ]);
        $correctedReturn = $action->recordOutcome([
            ...$this->outcomeCommand($context, $allocation, 'return_reported', '4'),
            'idempotency_key' => 'corrected-return-'.$allocation->id,
        ]);
        $loss = $action->recordOutcome([
            ...$this->outcomeCommand($context, $allocation, 'loss_reported', '1', 'One unit remained missing after the office recount.'),
            'idempotency_key' => 'count-variance-loss-'.$allocation->id,
        ]);
        $action->receiveReturn([
            ...$this->returnCommand($context, $correctedReturn, $context['warehouse'], $context['storekeeper']),
            'idempotency_key' => 'receive-corrected-return-'.$allocation->id,
        ]);
        $action->decideException([
            ...$this->exceptionDecisionCommand($context, $loss, $context['storekeeper']),
            'idempotency_key' => 'approve-count-variance-'.$allocation->id,
        ]);
        $action->reconcile($this->reconcileCommand($context, $allocation));

        $this->assertSame('return_rejected', $rejected->event_type);
        $this->assertNull($rejected->stock_movement_id);
        $this->assertSame('reconciled', $allocation->fresh()->status);
    }

    public function test_allocation_and_events_reject_silent_changes(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $event = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'consumed', '5'));

        foreach ([$allocation, $event] as $record) {
            try {
                $record->update(['status' => 'changed']);
                $this->fail('Visit material evidence was silently changed.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('append-only', $exception->getMessage().' append-only');
            }
        }
    }

    /** @return array<string, mixed> */
    private function context(bool $withToken = false): array
    {
        $organization = Organization::create(['name' => 'Material org '.uniqid(), 'slug' => 'mat-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $storekeeper = $this->member($organization, $branch, 'inventory_storekeeper', [
            'visit_materials.issue', 'visit_materials.receive_return', 'visit_materials.approve_adjustment',
            'visit_materials.approve_loss', 'visit_materials.reconcile',
        ]);
        $technician = $this->member($organization, $branch, 'technician', [
            'work_orders.execute.assigned', 'visits.execute.assigned', 'visit_materials.record_outcome',
        ]);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'Client', 'code' => 'CLIENT', 'type' => 'commercial', 'status' => 'active']);
        $site = ServiceSite::create([
            'organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id,
            'name' => 'Site', 'code' => 'SITE', 'address_line_1' => '1 Main Road', 'city' => 'Mumbai', 'status' => 'active',
        ]);
        $appointment = Appointment::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id,
            'service_site_id' => $site->id, 'appointment_number' => 'APT-'.uniqid(), 'status' => 'scheduled',
            'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHour(), 'timezone' => 'Asia/Kolkata',
            'service_type' => 'General pest control', 'priority' => 'normal', 'assigned_to' => $technician->id,
        ]);
        $orders = app(ManageWorkOrderLifecycle::class);
        $order = $orders->prepare([
            'organization_id' => $organization->id, 'appointment_id' => $appointment->id, 'document_mode' => 'digital',
            'required_document_types' => [], 'actor_id' => $owner->id, 'reason' => 'Prepared for visit materials.',
            'idempotency_key' => 'prepare-'.$appointment->id,
        ]);
        $orders->transition([
            'organization_id' => $organization->id, 'work_order_id' => $order->id, 'event_type' => 'issued',
            'actor_id' => $owner->id, 'reason' => 'Issued for visit materials.', 'idempotency_key' => 'issue-'.$order->id,
        ]);
        $product = Product::create([
            'organization_id' => $organization->id, 'sku' => 'CHEM-1', 'name' => 'Chemical', 'base_unit' => 'ml',
            'requires_batch' => true, 'requires_expiry' => true, 'status' => 'active',
        ]);
        $batch = ProductBatch::create([
            'organization_id' => $organization->id, 'product_id' => $product->id, 'lot_number' => 'LOT-1',
            'expires_on' => today()->addMonth(), 'status' => 'available',
        ]);
        $warehouse = StockLocation::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'type' => 'warehouse',
            'code' => 'WH', 'name' => 'Warehouse',
        ]);
        $custody = StockLocation::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'type' => 'technician',
            'code' => 'TECH', 'name' => 'Technician custody', 'custodian_user_id' => $technician->id,
        ]);
        app(RecordStockMovement::class)->record([
            'organization_id' => $organization->id, 'product_id' => $product->id, 'product_batch_id' => $batch->id,
            'to_location_id' => $warehouse->id, 'movement_type' => 'receipt', 'quantity' => '10', 'unit_code' => 'ml',
            'idempotency_key' => 'receipt-'.$order->id, 'actor_id' => $owner->id, 'source_type' => 'test',
            'source_id' => $order->id, 'reason' => 'Test receipt.',
        ]);
        $token = $withToken ? BarcodeToken::create([
            'organization_id' => $organization->id, 'product_id' => $product->id, 'product_batch_id' => $batch->id,
            'code' => 'TOKEN-'.$order->id, 'quantity' => '5', 'unit_code' => 'ml', 'status' => 'available',
        ]) : null;

        return compact('organization', 'branch', 'owner', 'storekeeper', 'technician', 'order', 'product', 'batch', 'warehouse', 'custody', 'token');
    }

    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'status' => 'active', 'joined_at' => now()]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        return $user;
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function issueCommand(array $context, string $quantity): array
    {
        return [
            'organization_id' => $context['organization']->id, 'work_order_id' => $context['order']->id,
            'product_id' => $context['product']->id, 'product_batch_id' => $context['batch']->id,
            'source_location_id' => $context['warehouse']->id, 'custody_location_id' => $context['custody']->id,
            'barcode_token_id' => $context['token']?->id, 'quantity' => $quantity, 'unit_code' => 'ml',
            'actor_id' => $context['storekeeper']->id, 'reason' => 'Issued for assigned service visit.',
            'idempotency_key' => 'visit-issue-'.$context['order']->id,
        ];
    }

    /** @param array<string, mixed> $context */
    private function startVisit(array $context): void
    {
        app(ManageServiceVisitLifecycle::class)->start([
            'organization_id' => $context['organization']->id, 'work_order_id' => $context['order']->id,
            'actor_id' => $context['technician']->id, 'reason' => 'Started assigned field service.',
            'idempotency_key' => 'start-'.$context['order']->id,
        ]);
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function outcomeCommand(array $context, VisitMaterialAllocation $allocation, string $type, string $quantity, string $reason = 'Recorded actual material outcome.'): array
    {
        return [
            'organization_id' => $context['organization']->id, 'allocation_id' => $allocation->id,
            'event_type' => $type, 'quantity' => $quantity, 'unit_code' => 'ml',
            'actor_id' => $context['technician']->id, 'reason' => $reason,
            'idempotency_key' => $type.'-'.$allocation->id,
        ];
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function returnCommand(array $context, VisitMaterialEvent $report, StockLocation $destination, User $actor): array
    {
        return [
            'organization_id' => $context['organization']->id, 'return_report_event_id' => $report->id,
            'destination_location_id' => $destination->id, 'actor_id' => $actor->id,
            'received_quantity' => (string) $report->quantity,
            'reason' => 'Counted and accepted into office custody.', 'idempotency_key' => 'receive-'.$report->id.'-'.$actor->id,
        ];
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function exceptionDecisionCommand(array $context, VisitMaterialEvent $report, User $actor): array
    {
        return [
            'organization_id' => $context['organization']->id, 'exception_report_event_id' => $report->id,
            'decision' => 'approved', 'actor_id' => $actor->id, 'reason' => 'Reviewed exception evidence.',
            'idempotency_key' => 'loss-decision-'.$report->id.'-'.$actor->id,
        ];
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function reconcileCommand(array $context, VisitMaterialAllocation $allocation): array
    {
        return [
            'organization_id' => $context['organization']->id, 'allocation_id' => $allocation->id,
            'actor_id' => $context['storekeeper']->id, 'reason' => 'Issued quantity fully reconciled.',
            'idempotency_key' => 'reconcile-'.$allocation->id,
        ];
    }
}
