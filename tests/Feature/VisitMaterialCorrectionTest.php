<?php

namespace Tests\Feature;

use App\Domain\Inventory\Actions\ManageVisitMaterialAllocation;
use App\Domain\Inventory\Actions\RecordStockMovement;
use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\BarcodeScanEvent;
use App\Models\BarcodeToken;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ServiceSite;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\VisitMaterialAllocation;
use App\Models\VisitMaterialEvent;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitMaterialCorrectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_correction_reverses_and_reposts_token_outcome_without_erasing_history(): void
    {
        $context = $this->context(withToken: true);
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $consumed = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'consumed', '5'));
        $action->reconcile($this->reconcileCommand($context, $allocation));
        $movementsBefore = StockMovement::query()->count();

        $request = $action->requestCorrection($this->requestCommand($context, $consumed, 'return_received', $context['warehouse']->id));
        $this->assertSame('correction_requested', $request->event_type);
        $this->assertSame($consumed->id, $request->correction_of_id);
        $this->assertSame($movementsBefore, StockMovement::query()->count(), 'A correction request must not move stock.');

        $decision = $this->decisionCommand($context, $request, $context['supervisor']);
        $replacement = $action->decideCorrection($decision);
        $retry = $action->decideCorrection($decision);

        $this->assertSame($replacement->id, $retry->id);
        $this->assertSame('return_received', $replacement->event_type);
        $this->assertSame($consumed->id, $replacement->reversal_of_id);
        $this->assertSame($request->id, $replacement->decision_of_id);
        $this->assertNotNull($replacement->stock_movement_id);
        $this->assertSame('consumed', $consumed->fresh()->event_type, 'The original outcome remains in history.');
        $this->assertSame('reconciled', $allocation->fresh()->status);

        $reversal = StockMovement::query()->where('reversal_of_id', $consumed->stock_movement_id)->sole();
        $this->assertSame('reversal', $reversal->movement_type);
        $this->assertSame($context['custody']->id, $reversal->to_location_id);
        $this->assertSame($movementsBefore + 2, StockMovement::query()->count());
        $warehouse = StockBalance::query()->where('stock_location_id', $context['warehouse']->id)->sole();
        $custody = StockBalance::query()->where('stock_location_id', $context['custody']->id)->sole();
        $this->assertTrue(BigDecimal::of((string) $warehouse->quantity)->isEqualTo('10'));
        $this->assertTrue(BigDecimal::of((string) $custody->quantity)->isEqualTo('0'));

        $token = $context['token']->fresh();
        $this->assertSame('returned', $token->status);
        $this->assertNull($token->assigned_to);
        $originalScan = BarcodeScanEvent::query()->where('barcode_token_id', $token->id)->where('to_status', 'consumed')->sole();
        $scanReversal = BarcodeScanEvent::query()->where('reversal_of_id', $originalScan->id)->sole();
        $this->assertSame('issued', $scanReversal->to_status);
        $this->assertSame(4, BarcodeScanEvent::query()->where('barcode_token_id', $token->id)->count());
        $this->assertDatabaseHas('visit_material_events', [
            'visit_material_allocation_id' => $allocation->id, 'event_type' => 'reconciliation_reaffirmed',
        ]);
        $this->assertDatabaseHas('audit_events', ['action' => 'visit_material.correction_applied', 'auditable_id' => $allocation->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'stock.movement.reversed', 'auditable_id' => $reversal->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'barcode.transition.corrected', 'auditable_id' => $token->id]);

        try {
            $action->decideCorrection([...$decision, 'reason' => 'A different justification replayed on the same key.']);
            $this->fail('A changed replay reused an accepted correction key.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('idempotency key', $exception->getMessage());
        }

        try {
            $action->requestCorrection($this->requestCommand($context, $consumed, 'loss_approved', null, 'second'));
            $this->fail('A superseded outcome accepted a second correction.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('current effective', $exception->getMessage());
        }

        $second = $action->requestCorrection($this->requestCommand($context, $replacement, 'consumed', null, 'chain'));
        $chained = $action->decideCorrection($this->decisionCommand($context, $second, $context['owner']));
        $this->assertSame('consumed', $chained->event_type);
        $this->assertSame('consumed', $token->fresh()->status);
        $this->assertTrue(BigDecimal::of((string) $warehouse->fresh()->quantity)->isEqualTo('5'));
        $this->assertTrue(BigDecimal::of((string) $custody->fresh()->quantity)->isEqualTo('0'));
    }

    public function test_correction_requires_independent_approval_and_permission(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $action->recordOutcome($this->outcomeCommand($context, $allocation, 'consumed', '3'));
        $loss = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'loss_reported', '2', 'Container lost on site.'));
        $approvedLoss = $action->decideException([
            'organization_id' => $context['organization']->id, 'exception_report_event_id' => $loss->id,
            'decision' => 'approved', 'actor_id' => $context['storekeeper']->id, 'reason' => 'Loss evidence reviewed.',
            'idempotency_key' => 'loss-'.$loss->id,
        ]);
        $action->reconcile($this->reconcileCommand($context, $allocation));

        $request = $action->requestCorrection([
            ...$this->requestCommand($context, $approvedLoss, 'consumed'),
            'actor_id' => $context['supervisor']->id,
        ]);

        try {
            $action->decideCorrection($this->decisionCommand($context, $request, $context['supervisor']));
            $this->fail('The requester approved their own correction.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('other than its requester', $exception->getMessage());
        }

        try {
            $action->decideCorrection($this->decisionCommand($context, $request, $context['storekeeper']));
            $this->fail('An actor without correction-approval permission approved a correction.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('visit_materials.approve_correction', $exception->getMessage());
        }

        DB::table('organization_user')->where('user_id', $context['technician']->id)
            ->update(['permissions' => json_encode(['visit_materials.approve_correction'], JSON_THROW_ON_ERROR)]);

        try {
            $action->decideCorrection($this->decisionCommand($context, $request, $context['technician']));
            $this->fail('The original exception reporter approved the correction of their own report.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('reporter', $exception->getMessage());
        }

        $replacement = $action->decideCorrection($this->decisionCommand($context, $request, $context['owner']));
        $this->assertSame('consumed', $replacement->event_type);
        $this->assertSame($approvedLoss->id, $replacement->reversal_of_id);
        $consumeMovement = StockMovement::query()->whereKey($replacement->stock_movement_id)->sole();
        $this->assertSame('consume', $consumeMovement->movement_type);
        $this->assertTrue(BigDecimal::of((string) $consumeMovement->quantity)->isEqualTo('2'));
        $custody = StockBalance::query()->where('stock_location_id', $context['custody']->id)->sole();
        $this->assertTrue(BigDecimal::of((string) $custody->quantity)->isEqualTo('0'));
        $this->assertSame(1, StockMovement::query()->where('movement_type', 'loss')->count(), 'The original loss stays posted.');
        $this->assertSame(1, StockMovement::query()->where('movement_type', 'reversal')->count());
    }

    public function test_rejected_correction_changes_nothing_and_request_cannot_be_decided_twice(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $consumed = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'consumed', '5'));
        $action->reconcile($this->reconcileCommand($context, $allocation));
        $movements = StockMovement::query()->count();

        $request = $action->requestCorrection($this->requestCommand($context, $consumed, 'loss_approved'));
        $rejected = $action->decideCorrection([
            ...$this->decisionCommand($context, $request, $context['supervisor']), 'decision' => 'rejected',
        ]);

        $this->assertSame('correction_rejected', $rejected->event_type);
        $this->assertSame($request->id, $rejected->decision_of_id);
        $this->assertNull($rejected->stock_movement_id);
        $this->assertSame($movements, StockMovement::query()->count());
        $this->assertFalse(VisitMaterialEvent::query()->where('reversal_of_id', $consumed->id)->exists());

        try {
            $action->decideCorrection([...$this->decisionCommand($context, $request, $context['owner']), 'idempotency_key' => 'again']);
            $this->fail('A decided correction request accepted a second decision.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('not pending', $exception->getMessage());
        }

        $renewed = $action->requestCorrection($this->requestCommand($context, $consumed, 'loss_approved', null, 'renewed'));
        $this->assertSame('correction_requested', $renewed->event_type);
    }

    public function test_only_posted_outcomes_on_reconciled_allocations_can_be_corrected(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $consumed = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'consumed', '5'));

        try {
            $action->requestCorrection($this->requestCommand($context, $consumed, 'loss_approved'));
            $this->fail('An open allocation accepted a post-reconciliation correction.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('reconciled allocation', $exception->getMessage());
        }

        $action->reconcile($this->reconcileCommand($context, $allocation));

        try {
            $action->requestCorrection($this->requestCommand($context, $consumed, 'consumed'));
            $this->fail('A correction to the same outcome was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('different final outcome', $exception->getMessage());
        }

        try {
            $action->requestCorrection($this->requestCommand($context, $consumed, 'loss_approved', $context['warehouse']->id));
            $this->fail('A non-return correction accepted a destination location.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('corrected return', $exception->getMessage());
        }

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('different final outcome');
        $action->requestCorrection($this->requestCommand($context, $consumed, 'reconciled'));
    }

    public function test_corrected_return_of_recalled_stock_must_enter_quarantine(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $consumed = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'consumed', '5'));
        $action->reconcile($this->reconcileCommand($context, $allocation));
        DB::table('product_batches')->where('id', $context['batch']->id)->update(['status' => 'recalled']);
        $quarantine = StockLocation::create([
            'organization_id' => $context['organization']->id, 'branch_id' => $context['branch']->id,
            'type' => 'quarantine', 'code' => 'QR', 'name' => 'Quarantine',
        ]);

        try {
            $action->requestCorrection($this->requestCommand($context, $consumed, 'return_received', $context['warehouse']->id));
            $this->fail('Recalled stock was allowed back into the usable warehouse.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('quarantine', $exception->getMessage());
        }

        $request = $action->requestCorrection($this->requestCommand($context, $consumed, 'return_received', $quarantine->id, 'quarantine'));
        $replacement = $action->decideCorrection($this->decisionCommand($context, $request, $context['supervisor']));

        $this->assertSame($quarantine->id, $replacement->destination_location_id);
        $balance = StockBalance::query()->where('stock_location_id', $quarantine->id)->sole();
        $this->assertTrue(BigDecimal::of((string) $balance->quantity)->isEqualTo('5'));
    }

    public function test_http_correction_routes_enforce_permissions_and_scope(): void
    {
        $context = $this->context();
        $action = app(ManageVisitMaterialAllocation::class);
        $allocation = $action->issue($this->issueCommand($context, '5'));
        $this->startVisit($context);
        $consumed = $action->recordOutcome($this->outcomeCommand($context, $allocation, 'consumed', '5'));
        $action->reconcile($this->reconcileCommand($context, $allocation));
        $payload = [
            'corrected_event_type' => 'loss_approved', 'reason' => 'Technician confirmed the container was lost.',
            'idempotency_key' => 'http-correction-'.$consumed->id,
        ];

        $this->actingAs($context['technician'])
            ->post(route('visit-material-outcomes.corrections.store', $consumed->id), $payload)
            ->assertForbidden();

        $foreign = Organization::create(['name' => 'Other org', 'slug' => 'other-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $foreignBranch = Branch::create(['organization_id' => $foreign->id, 'name' => 'Other', 'code' => 'OT']);
        $outsider = $this->member($foreign, $foreignBranch, 'owner', ['*']);
        $this->actingAs($outsider)
            ->post(route('visit-material-outcomes.corrections.store', $consumed->id), $payload)
            ->assertNotFound();

        $this->actingAs($context['storekeeper'])
            ->from(route('visit-materials.index'))
            ->post(route('visit-material-outcomes.corrections.store', $consumed->id), $payload)
            ->assertRedirect(route('visit-materials.index'))
            ->assertSessionHasNoErrors();
        $request = VisitMaterialEvent::query()->where('correction_of_id', $consumed->id)->sole();

        $this->actingAs($context['storekeeper'])
            ->post(route('visit-material-corrections.decision', $request->id), [
                'decision' => 'approved', 'reason' => 'Approving my own request.', 'idempotency_key' => 'self-'.$request->id,
            ])
            ->assertForbidden();

        $this->actingAs($context['supervisor'])
            ->from(route('visit-materials.index'))
            ->post(route('visit-material-corrections.decision', $request->id), [
                'decision' => 'approved', 'reason' => 'Independent review confirmed the loss.', 'idempotency_key' => 'decide-'.$request->id,
            ])
            ->assertRedirect(route('visit-materials.index'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('visit_material_events', ['reversal_of_id' => $consumed->id, 'event_type' => 'loss_approved']);
        $this->assertSame(1, StockMovement::query()->where('movement_type', 'loss')->count());
    }

    /** @return array<string, mixed> */
    private function context(bool $withToken = false): array
    {
        $organization = Organization::create(['name' => 'Correction org '.uniqid(), 'slug' => 'corr-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $storekeeper = $this->member($organization, $branch, 'inventory_storekeeper', [
            'visit_materials.view', 'visit_materials.issue', 'visit_materials.receive_return', 'visit_materials.approve_adjustment',
            'visit_materials.approve_loss', 'visit_materials.reconcile', 'visit_materials.request_correction',
        ]);
        $supervisor = $this->member($organization, $branch, 'branch_manager', [
            'visit_materials.view', 'visit_materials.request_correction', 'visit_materials.approve_correction',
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
            'required_document_types' => [], 'actor_id' => $owner->id, 'reason' => 'Prepared for correction tests.',
            'idempotency_key' => 'prepare-'.$appointment->id,
        ]);
        $orders->transition([
            'organization_id' => $organization->id, 'work_order_id' => $order->id, 'event_type' => 'issued',
            'actor_id' => $owner->id, 'reason' => 'Issued for correction tests.', 'idempotency_key' => 'issue-'.$order->id,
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
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'type' => 'warehouse', 'code' => 'WH', 'name' => 'Warehouse',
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

        return compact('organization', 'branch', 'owner', 'storekeeper', 'supervisor', 'technician', 'order', 'product', 'batch', 'warehouse', 'custody', 'token');
    }

    /** @param array<int, string> $permissions */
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
    private function reconcileCommand(array $context, VisitMaterialAllocation $allocation): array
    {
        return [
            'organization_id' => $context['organization']->id, 'allocation_id' => $allocation->id,
            'actor_id' => $context['storekeeper']->id, 'reason' => 'Issued quantity fully reconciled.',
            'idempotency_key' => 'reconcile-'.$allocation->id,
        ];
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function requestCommand(array $context, VisitMaterialEvent $outcome, string $correctedType, ?string $destinationId = null, string $suffix = 'first'): array
    {
        return [
            'organization_id' => $context['organization']->id, 'outcome_event_id' => $outcome->id,
            'corrected_event_type' => $correctedType, 'destination_location_id' => $destinationId,
            'actor_id' => $context['storekeeper']->id, 'reason' => 'Later evidence proved the posted outcome wrong.',
            'idempotency_key' => 'correction-'.$suffix.'-'.$outcome->id,
        ];
    }

    /** @param array<string, mixed> $context @return array<string, mixed> */
    private function decisionCommand(array $context, VisitMaterialEvent $request, User $actor): array
    {
        return [
            'organization_id' => $context['organization']->id, 'correction_request_event_id' => $request->id,
            'decision' => 'approved', 'actor_id' => $actor->id, 'reason' => 'Independent review of the correction evidence.',
            'idempotency_key' => 'decision-'.$request->id.'-'.$actor->id,
        ];
    }
}
