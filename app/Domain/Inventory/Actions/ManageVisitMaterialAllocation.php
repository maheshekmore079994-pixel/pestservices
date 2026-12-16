<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\WorkOrders\Support\CommandFingerprint;
use App\Domain\WorkOrders\Support\WorkOrderCommandAuthorization;
use App\Models\AuditEvent;
use App\Models\BarcodeToken;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockLocation;
use App\Models\VisitMaterialAllocation;
use App\Models\VisitMaterialEvent;
use App\Models\WorkOrder;
use Brick\Math\BigDecimal;
use DateTimeInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class ManageVisitMaterialAllocation
{
    public function __construct(
        private readonly WorkOrderCommandAuthorization $authorization,
        private readonly RecordStockMovement $movements,
        private readonly ApplyBarcodeScan $scans,
    ) {}

    /** @param array<string, mixed> $data */
    public function issue(array $data): VisitMaterialAllocation
    {
        return DB::transaction(function () use ($data): VisitMaterialAllocation {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $quantity = $this->quantity($data['quantity']);
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data, $quantity));
            $existing = VisitMaterialAllocation::query()->where('organization_id', $data['organization_id'])
                ->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new DomainException('This idempotency key was already used for a different material-allocation command.');
                }

                $this->authorization->assertAllowed($existing->organization_id, $existing->branch_id, $data['actor_id'], 'visit_materials.issue');

                return $existing;
            }
            $order = WorkOrder::query()->where('organization_id', $data['organization_id'])->whereKey($data['work_order_id'])->lockForUpdate()->firstOrFail();
            $this->authorization->assertAllowed($order->organization_id, $order->branch_id, $data['actor_id'], 'visit_materials.issue');
            if (! in_array($order->status, ['issued', 'in_progress'], true)) {
                throw new DomainException('Materials may be issued only to an issued or in-progress work order.');
            }
            $product = Product::query()->where('organization_id', $order->organization_id)->whereKey($data['product_id'])->firstOrFail();
            if ($product->status !== 'active' || $data['unit_code'] !== $product->base_unit) {
                throw new DomainException('Allocation must use an active product in its base unit.');
            }
            $batch = $this->batch($order, $product, $data['product_batch_id'] ?? null);
            $source = $this->location($order, (string) $data['source_location_id']);
            $custody = $this->location($order, (string) $data['custody_location_id']);
            if ($source->type !== 'warehouse') {
                throw new DomainException('Visit materials must be issued from a branch warehouse.');
            }
            if ($custody->type !== 'technician' || $custody->custodian_user_id !== $order->primary_technician_id) {
                throw new DomainException('The destination must be the assigned technician custody location.');
            }
            $technicianIsActive = DB::table('organization_user')
                ->join('branch_user', function ($join) use ($order): void {
                    $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                        ->where('branch_user.branch_id', '=', $order->branch_id);
                })
                ->where('organization_user.organization_id', $order->organization_id)
                ->where('organization_user.user_id', $order->primary_technician_id)
                ->where('organization_user.status', 'active')
                ->exists();
            if (! $technicianIsActive) {
                throw new DomainException('Materials cannot be issued because the assigned technician is no longer active in this branch.');
            }
            $token = $this->token($order, $product, $batch, $data['barcode_token_id'] ?? null, $quantity);
            $allocation = VisitMaterialAllocation::create([
                'organization_id' => $order->organization_id, 'branch_id' => $order->branch_id,
                'work_order_id' => $order->id, 'product_id' => $product->id, 'product_batch_id' => $batch?->id,
                'source_location_id' => $source->id, 'custody_location_id' => $custody->id, 'barcode_token_id' => $token?->id,
                'issued_quantity' => (string) $quantity, 'unit_code' => $product->base_unit, 'status' => 'open',
                'issued_by' => $data['actor_id'], 'issued_at' => now(), 'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
            ]);
            $movement = $this->movements->record([
                'organization_id' => $order->organization_id, 'product_id' => $product->id, 'product_batch_id' => $batch?->id,
                'from_location_id' => $source->id, 'to_location_id' => $custody->id, 'movement_type' => 'issue',
                'quantity' => (string) $quantity, 'unit_code' => $product->base_unit,
                'idempotency_key' => hash('sha256', 'visit-allocation-issue|'.$data['idempotency_key']),
                'actor_id' => $data['actor_id'], 'source_type' => VisitMaterialAllocation::class, 'source_id' => $allocation->id,
                'reason' => $data['reason'], 'metadata' => ['work_order_id' => $order->id, 'barcode_token_id' => $token?->id],
            ]);
            VisitMaterialAllocation::allowProjectionUpdate(fn () => $allocation->forceFill(['issued_movement_id' => $movement->id])->save());
            if ($token !== null) {
                $this->scans->apply([
                    'organization_id' => $order->organization_id, 'code' => $token->code, 'to_status' => 'issued',
                    'actor_id' => $data['actor_id'], 'assigned_to' => $order->primary_technician_id,
                    'source_type' => VisitMaterialAllocation::class, 'source_id' => $allocation->id,
                    'idempotency_key' => hash('sha256', 'visit-allocation-token|'.$data['idempotency_key']),
                    'device_captured_at' => $data['device_captured_at'] ?? null, 'metadata' => ['work_order_id' => $order->id],
                ]);
            }
            $this->audit($allocation, $data['actor_id'], 'visit_material.issued', $data['idempotency_key']);

            return $allocation;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function recordOutcome(array $data): VisitMaterialEvent
    {
        return DB::transaction(function () use ($data): VisitMaterialEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $quantity = $this->quantity($data['quantity']);
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data, $quantity));
            if ($event = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint)) {
                $this->authorization->assertAllowed($event->organization_id, $event->branch_id, $data['actor_id'], 'visit_materials.record_outcome');
                if (is_array($event->metadata) && array_key_exists('takeover_of_user_id', $event->metadata)) {
                    $this->authorization->assertAllowed(
                        $event->organization_id,
                        $event->branch_id,
                        $data['actor_id'],
                        'visit_materials.record_outcome.takeover',
                    );
                }

                return $event;
            }
            $allocation = $this->lockedAllocation($data['organization_id'], $data['allocation_id']);
            $this->authorization->assertAllowed($allocation->organization_id, $allocation->branch_id, $data['actor_id'], 'visit_materials.record_outcome');
            $takeover = $this->assertOutcomeActor($allocation, $data['actor_id'], $data['takeover_reason'] ?? null);
            $type = (string) $data['event_type'];
            if (! in_array($type, ['consumed', 'waste_reported', 'damage_reported', 'return_reported', 'loss_reported'], true)) {
                throw new DomainException('Unsupported material outcome.');
            }
            if ($data['unit_code'] !== $allocation->unit_code) {
                throw new DomainException('Material outcomes must use the allocation base unit.');
            }
            $this->assertCapacity($allocation, $quantity);
            if (! empty($data['destination_location_id'])) {
                throw new DomainException('A return destination is selected only when office custody is confirmed.');
            }
            $this->assertTokenOutcome($allocation, $quantity);
            $eventId = (string) str()->ulid();
            $movement = null;
            if ($type === 'consumed') {
                $movement = $this->movements->record([
                    'organization_id' => $allocation->organization_id, 'product_id' => $allocation->product_id,
                    'product_batch_id' => $allocation->product_batch_id, 'from_location_id' => $allocation->custody_location_id,
                    'to_location_id' => null,
                    'movement_type' => 'consume',
                    'quantity' => (string) $quantity, 'unit_code' => $allocation->unit_code,
                    'idempotency_key' => hash('sha256', 'visit-material-outcome|'.$data['idempotency_key']),
                    'actor_id' => $data['actor_id'], 'source_type' => VisitMaterialAllocation::class, 'source_id' => $allocation->id,
                    'reason' => $data['reason'], 'metadata' => [
                        'work_order_id' => $allocation->work_order_id,
                        'visit_material_event_id' => $eventId,
                        'outcome' => $type,
                        'device_captured_at' => $data['device_captured_at'] ?? null,
                        ...($takeover ?? []),
                    ],
                ]);
                $this->transitionToken($allocation, $type, $data, $eventId);
            }
            $event = VisitMaterialEvent::create([
                'id' => $eventId, 'organization_id' => $allocation->organization_id, 'branch_id' => $allocation->branch_id,
                'work_order_id' => $allocation->work_order_id, 'visit_material_allocation_id' => $allocation->id,
                'event_type' => $type, 'quantity' => (string) $quantity, 'unit_code' => $allocation->unit_code,
                'stock_movement_id' => $movement?->id,
                'actor_id' => $data['actor_id'], 'reason' => $data['reason'], 'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint, 'device_captured_at' => $data['device_captured_at'] ?? null,
                'occurred_at' => now(), 'metadata' => [
                    ...($data['metadata'] ?? []),
                    ...($takeover ?? []),
                ],
            ]);
            $this->audit($allocation, $data['actor_id'], 'visit_material.'.$type, $data['idempotency_key'], $event->id);

            return $event;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function receiveReturn(array $data): VisitMaterialEvent
    {
        return DB::transaction(function () use ($data): VisitMaterialEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $receivedQuantity = $this->nonNegativeQuantity($data['received_quantity']);
            $data['received_quantity'] = (string) $receivedQuantity;
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            if ($event = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint)) {
                $this->authorization->assertAllowed($event->organization_id, $event->branch_id, $data['actor_id'], 'visit_materials.receive_return');

                return $event;
            }
            $report = VisitMaterialEvent::query()->where('organization_id', $data['organization_id'])
                ->whereKey($data['return_report_event_id'])->lockForUpdate()->firstOrFail();
            if ($report->event_type !== 'return_reported' || VisitMaterialEvent::query()->where('decision_of_id', $report->id)->exists()) {
                throw new DomainException('This material return is not pending office receipt.');
            }
            $allocation = $this->lockedAllocation($report->organization_id, $report->visit_material_allocation_id);
            $this->authorization->assertAllowed($allocation->organization_id, $allocation->branch_id, $data['actor_id'], 'visit_materials.receive_return');
            if ($data['actor_id'] === $report->actor_id) {
                throw new DomainException('The person reporting a return cannot confirm office receipt.');
            }
            if ($allocation->status !== 'open') {
                throw new DomainException('A reconciled allocation cannot receive a return.');
            }
            $destination = $this->location($allocation->workOrder, (string) $data['destination_location_id']);
            if (! in_array($destination->type, ['warehouse', 'quarantine'], true)) {
                throw new DomainException('Returned stock must enter a warehouse or quarantine location.');
            }
            if ($this->batchIsUnusable($allocation) && $destination->type !== 'quarantine') {
                throw new DomainException('Expired, recalled, or quarantined stock must return to quarantine.');
            }
            $reportedQuantity = BigDecimal::of((string) $report->quantity);
            if ($receivedQuantity->isGreaterThan($reportedQuantity)) {
                throw new DomainException('Office receipt cannot exceed the technician-reported return quantity.');
            }
            $eventId = (string) str()->ulid();
            if (! $receivedQuantity->isEqualTo($reportedQuantity)) {
                $event = VisitMaterialEvent::create([
                    'id' => $eventId, 'organization_id' => $allocation->organization_id, 'branch_id' => $allocation->branch_id,
                    'work_order_id' => $allocation->work_order_id, 'visit_material_allocation_id' => $allocation->id,
                    'event_type' => 'return_rejected', 'quantity' => (string) $receivedQuantity, 'unit_code' => $allocation->unit_code,
                    'destination_location_id' => $destination->id, 'decision_of_id' => $report->id,
                    'actor_id' => $data['actor_id'], 'reason' => $data['reason'],
                    'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
                    'device_captured_at' => $data['device_captured_at'] ?? null, 'occurred_at' => now(),
                    'metadata' => ['reported_quantity' => (string) $reportedQuantity, 'received_quantity' => (string) $receivedQuantity],
                ]);
                $this->audit($allocation, $data['actor_id'], 'visit_material.return_rejected', $data['idempotency_key'], $event->id);

                return $event;
            }
            $movement = $this->movements->record([
                'organization_id' => $allocation->organization_id, 'product_id' => $allocation->product_id,
                'product_batch_id' => $allocation->product_batch_id, 'from_location_id' => $allocation->custody_location_id,
                'to_location_id' => $destination->id, 'movement_type' => 'return', 'quantity' => (string) $receivedQuantity,
                'unit_code' => $allocation->unit_code,
                'idempotency_key' => hash('sha256', 'visit-material-return|'.$data['idempotency_key']),
                'actor_id' => $data['actor_id'], 'source_type' => VisitMaterialEvent::class, 'source_id' => $eventId,
                'reason' => $data['reason'], 'metadata' => ['work_order_id' => $allocation->work_order_id, 'return_report_event_id' => $report->id],
            ]);
            $this->transitionToken($allocation, 'returned', $data, $eventId);
            $event = VisitMaterialEvent::create([
                'id' => $eventId, 'organization_id' => $allocation->organization_id, 'branch_id' => $allocation->branch_id,
                'work_order_id' => $allocation->work_order_id, 'visit_material_allocation_id' => $allocation->id,
                'event_type' => 'return_received', 'quantity' => (string) $receivedQuantity, 'unit_code' => $allocation->unit_code,
                'destination_location_id' => $destination->id, 'stock_movement_id' => $movement->id,
                'decision_of_id' => $report->id, 'actor_id' => $data['actor_id'], 'reason' => $data['reason'],
                'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null, 'occurred_at' => now(),
            ]);
            $this->audit($allocation, $data['actor_id'], 'visit_material.return_received', $data['idempotency_key'], $event->id);

            return $event;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function decideException(array $data): VisitMaterialEvent
    {
        return DB::transaction(function () use ($data): VisitMaterialEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            if ($event = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint)) {
                $permission = str_starts_with($event->event_type, 'loss_')
                    ? 'visit_materials.approve_loss'
                    : 'visit_materials.approve_adjustment';
                $this->authorization->assertAllowed($event->organization_id, $event->branch_id, $data['actor_id'], $permission);

                return $event;
            }
            $report = VisitMaterialEvent::query()->where('organization_id', $data['organization_id'])->whereKey($data['exception_report_event_id'])->lockForUpdate()->firstOrFail();
            if (! in_array($report->event_type, ['loss_reported', 'waste_reported', 'damage_reported'], true)
                || VisitMaterialEvent::query()->where('decision_of_id', $report->id)->exists()) {
                throw new DomainException('This material exception report is not pending a decision.');
            }
            $allocation = $this->lockedAllocation($report->organization_id, $report->visit_material_allocation_id);
            $exception = match ($report->event_type) {
                'loss_reported' => 'loss',
                'waste_reported' => 'waste',
                'damage_reported' => 'damage',
            };
            $permission = $exception === 'loss' ? 'visit_materials.approve_loss' : 'visit_materials.approve_adjustment';
            $this->authorization->assertAllowed($allocation->organization_id, $allocation->branch_id, $data['actor_id'], $permission);
            if ($data['actor_id'] === $report->actor_id) {
                throw new DomainException('A material exception cannot be decided by its reporter.');
            }
            if ($allocation->status !== 'open') {
                throw new DomainException('A reconciled allocation cannot receive a loss decision.');
            }
            $decision = (string) $data['decision'];
            if (! in_array($decision, ['approved', 'rejected'], true)) {
                throw new DomainException('Unsupported loss decision.');
            }
            $eventId = (string) str()->ulid();
            $movement = null;
            if ($decision === 'approved') {
                $movement = $this->movements->record([
                    'organization_id' => $allocation->organization_id, 'product_id' => $allocation->product_id,
                    'product_batch_id' => $allocation->product_batch_id, 'from_location_id' => $allocation->custody_location_id,
                    'movement_type' => $exception === 'loss' ? 'loss' : 'waste', 'quantity' => (string) $report->quantity, 'unit_code' => $allocation->unit_code,
                    'idempotency_key' => hash('sha256', 'visit-material-loss|'.$data['idempotency_key']),
                    'actor_id' => $data['actor_id'], 'source_type' => VisitMaterialEvent::class, 'source_id' => $eventId,
                    'reason' => $data['reason'], 'metadata' => ['work_order_id' => $allocation->work_order_id, 'exception_report_event_id' => $report->id, 'exception_type' => $exception, 'approved_by' => $data['actor_id']],
                ]);
                $this->transitionToken($allocation, $exception === 'loss' ? 'lost' : 'damaged', $data, $eventId);
            }
            $event = VisitMaterialEvent::create([
                'id' => $eventId, 'organization_id' => $allocation->organization_id, 'branch_id' => $allocation->branch_id,
                'work_order_id' => $allocation->work_order_id, 'visit_material_allocation_id' => $allocation->id,
                'event_type' => $exception.'_'.$decision, 'quantity' => $report->quantity, 'unit_code' => $allocation->unit_code,
                'stock_movement_id' => $movement?->id, 'decision_of_id' => $report->id, 'actor_id' => $data['actor_id'],
                'reason' => $data['reason'], 'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null, 'occurred_at' => now(),
            ]);
            $this->audit($allocation, $data['actor_id'], 'visit_material.'.$exception.'_'.$decision, $data['idempotency_key'], $event->id);

            return $event;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function reconcile(array $data): VisitMaterialEvent
    {
        return DB::transaction(function () use ($data): VisitMaterialEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            if ($event = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint)) {
                $this->authorization->assertAllowed($event->organization_id, $event->branch_id, $data['actor_id'], 'visit_materials.reconcile');

                return $event;
            }
            $allocation = $this->lockedAllocation($data['organization_id'], $data['allocation_id']);
            $this->authorization->assertAllowed($allocation->organization_id, $allocation->branch_id, $data['actor_id'], 'visit_materials.reconcile');
            if ($allocation->status !== 'open') {
                throw new DomainException('This material allocation is already reconciled.');
            }
            if ($this->pendingExceptions($allocation) > 0) {
                throw new DomainException('Every reported return or loss requires independent office resolution before reconciliation.');
            }
            if (! $this->finalTotal($allocation)->isEqualTo(BigDecimal::of((string) $allocation->issued_quantity))) {
                throw new DomainException('Reconciliation requires issued = consumed + returned + approved waste/damage/loss.');
            }
            $event = VisitMaterialEvent::create([
                'organization_id' => $allocation->organization_id, 'branch_id' => $allocation->branch_id,
                'work_order_id' => $allocation->work_order_id, 'visit_material_allocation_id' => $allocation->id,
                'event_type' => 'reconciled', 'actor_id' => $data['actor_id'], 'reason' => $data['reason'],
                'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null, 'occurred_at' => now(),
            ]);
            VisitMaterialAllocation::allowProjectionUpdate(fn () => $allocation->forceFill(['status' => 'reconciled', 'reconciled_at' => now()])->save());
            $this->audit($allocation, $data['actor_id'], 'visit_material.reconciled', $data['idempotency_key'], $event->id);

            return $event;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function requestCorrection(array $data): VisitMaterialEvent
    {
        return DB::transaction(function () use ($data): VisitMaterialEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            if ($event = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint)) {
                $this->authorization->assertAllowed($event->organization_id, $event->branch_id, $data['actor_id'], 'visit_materials.request_correction');

                return $event;
            }
            $original = VisitMaterialEvent::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['outcome_event_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $allocation = $this->lockedAllocation($original->organization_id, $original->visit_material_allocation_id);
            $this->authorization->assertAllowed($allocation->organization_id, $allocation->branch_id, $data['actor_id'], 'visit_materials.request_correction');
            $finalTypes = ['consumed', 'return_received', 'waste_approved', 'damage_approved', 'loss_approved'];
            if ($allocation->status !== 'reconciled' || ! in_array($original->event_type, $finalTypes, true)
                || $original->stock_movement_id === null) {
                throw new DomainException('Only a posted final outcome on a reconciled allocation can be corrected.');
            }
            if (VisitMaterialEvent::query()->where('reversal_of_id', $original->id)->exists()) {
                throw new DomainException('Only the current effective material outcome can be corrected.');
            }
            $correctedType = (string) $data['corrected_event_type'];
            if (! in_array($correctedType, $finalTypes, true) || $correctedType === $original->event_type) {
                throw new DomainException('A correction must select a different final outcome.');
            }
            $destination = null;
            if ($correctedType === 'return_received') {
                $destination = $this->location($allocation->workOrder, (string) ($data['destination_location_id'] ?? ''));
                if (! in_array($destination->type, ['warehouse', 'quarantine'], true)) {
                    throw new DomainException('Corrected returns must enter a warehouse or quarantine location.');
                }
                if ($this->batchIsUnusable($allocation) && $destination->type !== 'quarantine') {
                    throw new DomainException('Expired, recalled, or quarantined stock must return to quarantine.');
                }
            } elseif (! empty($data['destination_location_id'])) {
                throw new DomainException('Only a corrected return accepts a destination location.');
            }
            $request = VisitMaterialEvent::create([
                'organization_id' => $allocation->organization_id,
                'branch_id' => $allocation->branch_id,
                'work_order_id' => $allocation->work_order_id,
                'visit_material_allocation_id' => $allocation->id,
                'event_type' => 'correction_requested',
                'quantity' => $original->quantity,
                'unit_code' => $allocation->unit_code,
                'destination_location_id' => $destination?->id,
                'correction_of_id' => $original->id,
                'actor_id' => $data['actor_id'],
                'reason' => $data['reason'],
                'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'occurred_at' => now(),
                'metadata' => ['corrected_event_type' => $correctedType],
            ]);
            $this->audit($allocation, $data['actor_id'], 'visit_material.correction_requested', $data['idempotency_key'], $request->id);

            return $request;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function decideCorrection(array $data): VisitMaterialEvent
    {
        return DB::transaction(function () use ($data): VisitMaterialEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            if ($event = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint)) {
                $this->authorization->assertAllowed($event->organization_id, $event->branch_id, $data['actor_id'], 'visit_materials.approve_correction');

                return $event;
            }
            $request = VisitMaterialEvent::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['correction_request_event_id'])
                ->lockForUpdate()
                ->firstOrFail();
            if ($request->event_type !== 'correction_requested'
                || $request->correction_of_id === null
                || VisitMaterialEvent::query()->where('decision_of_id', $request->id)->exists()) {
                throw new DomainException('This material correction request is not pending a decision.');
            }
            $original = VisitMaterialEvent::query()
                ->where('organization_id', $request->organization_id)
                ->whereKey($request->correction_of_id)
                ->lockForUpdate()
                ->firstOrFail();
            $allocation = $this->lockedAllocation($request->organization_id, $request->visit_material_allocation_id);
            $this->authorization->assertAllowed($allocation->organization_id, $allocation->branch_id, $data['actor_id'], 'visit_materials.approve_correction');
            if ($data['actor_id'] === $request->actor_id || $data['actor_id'] === $original->actor_id) {
                throw new DomainException('A correction must be approved by someone other than its requester and original outcome actor.');
            }
            if ($original->decision_of_id !== null) {
                $reportedBy = VisitMaterialEvent::query()->whereKey($original->decision_of_id)->value('actor_id');
                if ((int) $reportedBy === $data['actor_id']) {
                    throw new DomainException('The original exception reporter cannot approve its correction.');
                }
            }
            if ((string) $data['decision'] === 'rejected') {
                $rejected = VisitMaterialEvent::create([
                    'organization_id' => $allocation->organization_id,
                    'branch_id' => $allocation->branch_id,
                    'work_order_id' => $allocation->work_order_id,
                    'visit_material_allocation_id' => $allocation->id,
                    'event_type' => 'correction_rejected',
                    'quantity' => $original->quantity,
                    'unit_code' => $allocation->unit_code,
                    'decision_of_id' => $request->id,
                    'actor_id' => $data['actor_id'],
                    'reason' => $data['reason'],
                    'idempotency_key' => $data['idempotency_key'],
                    'request_fingerprint' => $fingerprint,
                    'device_captured_at' => $data['device_captured_at'] ?? null,
                    'occurred_at' => now(),
                ]);
                $this->audit($allocation, $data['actor_id'], 'visit_material.correction_rejected', $data['idempotency_key'], $rejected->id);

                return $rejected;
            }
            if ($allocation->status !== 'reconciled' || $original->stock_movement_id === null
                || VisitMaterialEvent::query()->where('reversal_of_id', $original->id)->exists()) {
                throw new DomainException('The material outcome is no longer an effective reconciled outcome.');
            }

            $correctedType = (string) ($request->metadata['corrected_event_type'] ?? '');
            $replacementId = (string) str()->ulid();
            $reversal = $this->movements->reverse([
                'organization_id' => $allocation->organization_id,
                'stock_movement_id' => $original->stock_movement_id,
                'actor_id' => $data['actor_id'],
                'source_type' => VisitMaterialEvent::class,
                'source_id' => $replacementId,
                'idempotency_key' => hash('sha256', 'visit-material-correction-reverse|'.$data['idempotency_key']),
                'reason' => $data['reason'],
                'metadata' => ['correction_request_event_id' => $request->id, 'original_event_id' => $original->id],
            ]);
            $movementType = match ($correctedType) {
                'consumed' => 'consume',
                'return_received' => 'return',
                'waste_approved', 'damage_approved' => 'waste',
                'loss_approved' => 'loss',
                default => throw new DomainException('The correction request has an unsupported final outcome.'),
            };
            $replacementMovement = $this->movements->record([
                'organization_id' => $allocation->organization_id,
                'product_id' => $allocation->product_id,
                'product_batch_id' => $allocation->product_batch_id,
                'from_location_id' => $allocation->custody_location_id,
                'to_location_id' => $correctedType === 'return_received' ? $request->destination_location_id : null,
                'movement_type' => $movementType,
                'quantity' => (string) $original->quantity,
                'unit_code' => $allocation->unit_code,
                'idempotency_key' => hash('sha256', 'visit-material-correction-repost|'.$data['idempotency_key']),
                'actor_id' => $data['actor_id'],
                'source_type' => VisitMaterialAllocation::class,
                'source_id' => $allocation->id,
                'reason' => $data['reason'],
                'metadata' => [
                    'approved_visit_material_correction' => true,
                    'correction_request_event_id' => $request->id,
                    'original_event_id' => $original->id,
                    'reversal_movement_id' => $reversal->id,
                    'replacement_event_id' => $replacementId,
                ],
            ]);

            if ($allocation->barcode_token_id !== null) {
                $originalScan = DB::table('barcode_scan_events')
                    ->where('organization_id', $allocation->organization_id)
                    ->where('barcode_token_id', $allocation->barcode_token_id)
                    ->where('source_id', $original->id)
                    ->orderByDesc('occurred_at')
                    ->first();
                if ($originalScan === null) {
                    throw new DomainException('The original barcode outcome evidence could not be found.');
                }
                $barcodeStatus = match ($correctedType) {
                    'consumed' => 'consumed',
                    'return_received' => 'returned',
                    'loss_approved' => 'lost',
                    'waste_approved', 'damage_approved' => 'damaged',
                };
                $this->scans->correctTerminal([
                    'organization_id' => $allocation->organization_id,
                    'original_scan_event_id' => $originalScan->id,
                    'to_status' => $barcodeStatus,
                    'actor_id' => $data['actor_id'],
                    'assigned_to' => $allocation->workOrder->primary_technician_id,
                    'source_type' => VisitMaterialEvent::class,
                    'source_id' => $replacementId,
                    'idempotency_key' => hash('sha256', 'visit-material-correction-token|'.$data['idempotency_key']),
                    'reason' => $data['reason'],
                    'device_captured_at' => $data['device_captured_at'] ?? null,
                    'metadata' => ['correction_request_event_id' => $request->id, 'original_event_id' => $original->id],
                ]);
            }

            $replacement = VisitMaterialEvent::create([
                'id' => $replacementId,
                'organization_id' => $allocation->organization_id,
                'branch_id' => $allocation->branch_id,
                'work_order_id' => $allocation->work_order_id,
                'visit_material_allocation_id' => $allocation->id,
                'event_type' => $correctedType,
                'quantity' => $original->quantity,
                'unit_code' => $allocation->unit_code,
                'destination_location_id' => $correctedType === 'return_received' ? $request->destination_location_id : null,
                'stock_movement_id' => $replacementMovement->id,
                'decision_of_id' => $request->id,
                'reversal_of_id' => $original->id,
                'actor_id' => $data['actor_id'],
                'reason' => $data['reason'],
                'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'occurred_at' => now(),
                'metadata' => ['reversal_movement_id' => $reversal->id, 'correction_request_event_id' => $request->id],
            ]);
            if (! $this->finalTotal($allocation)->isEqualTo(BigDecimal::of((string) $allocation->issued_quantity))) {
                throw new DomainException('The corrected material outcomes no longer reconcile to the issued quantity.');
            }
            VisitMaterialEvent::create([
                'organization_id' => $allocation->organization_id,
                'branch_id' => $allocation->branch_id,
                'work_order_id' => $allocation->work_order_id,
                'visit_material_allocation_id' => $allocation->id,
                'event_type' => 'reconciliation_reaffirmed',
                'actor_id' => $data['actor_id'],
                'reason' => $data['reason'],
                'idempotency_key' => hash('sha256', 'visit-material-reaffirmed|'.$data['idempotency_key']),
                'request_fingerprint' => CommandFingerprint::make(['replacement_event_id' => $replacement->id, 'issued_quantity' => (string) $allocation->issued_quantity]),
                'occurred_at' => now(),
                'metadata' => ['replacement_event_id' => $replacement->id, 'original_event_id' => $original->id, 'effective_total' => (string) $this->finalTotal($allocation)],
            ]);
            $this->audit($allocation, $data['actor_id'], 'visit_material.correction_applied', $data['idempotency_key'], $replacement->id);

            return $replacement;
        }, 3);
    }

    private function lockedAllocation(string $organizationId, string $id): VisitMaterialAllocation
    {
        return VisitMaterialAllocation::query()->where('organization_id', $organizationId)->whereKey($id)
            ->with(['workOrder.serviceVisit', 'product', 'batch', 'barcodeToken'])->lockForUpdate()->firstOrFail();
    }

    /** @return array<string, mixed>|null */
    private function assertOutcomeActor(VisitMaterialAllocation $allocation, int $actorId, mixed $takeoverReason): ?array
    {
        if ($allocation->status !== 'open') {
            throw new DomainException('A reconciled allocation cannot receive more outcomes.');
        }
        if (! in_array($allocation->workOrder->status, ['in_progress', 'submitted', 'custody_reconciled'], true)
            || $allocation->workOrder->serviceVisit?->status === 'completed') {
            throw new DomainException('Material outcomes may be recorded only before the assigned visit is completed.');
        }
        if ($actorId === $allocation->workOrder->primary_technician_id) {
            if (! $this->assignedTechnicianIsActive($allocation)) {
                throw new DomainException('The assigned technician is no longer active in this branch.');
            }

            return null;
        }

        if ($this->assignedTechnicianIsActive($allocation)) {
            throw new DomainException('Office takeover is allowed only when the assigned technician is unavailable.');
        }

        $this->authorization->assertAllowed(
            $allocation->organization_id,
            $allocation->branch_id,
            $actorId,
            'visit_materials.record_outcome.takeover',
        );

        if (! is_string($takeoverReason) || mb_strlen(trim($takeoverReason)) < 5) {
            throw new DomainException('Office takeover requires a meaningful reason.');
        }

        return [
            'takeover_of_user_id' => $allocation->workOrder->primary_technician_id,
            'takeover_reason' => trim($takeoverReason),
        ];
    }

    private function assignedTechnicianIsActive(VisitMaterialAllocation $allocation): bool
    {
        return DB::table('organization_user')
            ->join('branch_user', function ($join) use ($allocation): void {
                $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                    ->where('branch_user.branch_id', '=', $allocation->branch_id);
            })
            ->where('organization_user.organization_id', $allocation->organization_id)
            ->where('organization_user.user_id', $allocation->workOrder->primary_technician_id)
            ->where('organization_user.status', 'active')
            ->exists();
    }

    private function assertCapacity(VisitMaterialAllocation $allocation, BigDecimal $quantity): void
    {
        if ($this->finalTotal($allocation)->plus($this->openExceptionTotal($allocation))->plus($quantity)
            ->isGreaterThan(BigDecimal::of((string) $allocation->issued_quantity))) {
            throw new DomainException('Material outcomes cannot exceed the issued quantity.');
        }
    }

    private function finalTotal(VisitMaterialAllocation $allocation): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach (VisitMaterialEvent::query()->where('visit_material_allocation_id', $allocation->id)
            ->whereIn('event_type', ['consumed', 'return_received', 'waste_approved', 'damage_approved', 'loss_approved'])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('visit_material_events as corrections')
                ->whereColumn('corrections.reversal_of_id', 'visit_material_events.id'))
            ->pluck('quantity') as $quantity) {
            $total = $total->plus((string) $quantity);
        }

        return $total;
    }

    private function openExceptionTotal(VisitMaterialAllocation $allocation): BigDecimal
    {
        $total = BigDecimal::zero();
        foreach ($this->openExceptionQuery($allocation)->pluck('quantity') as $quantity) {
            $total = $total->plus((string) $quantity);
        }

        return $total;
    }

    private function pendingExceptions(VisitMaterialAllocation $allocation): int
    {
        return $this->openExceptionQuery($allocation)->count();
    }

    /** @return Builder<VisitMaterialEvent> */
    private function openExceptionQuery(VisitMaterialAllocation $allocation): Builder
    {
        return VisitMaterialEvent::query()->where('visit_material_allocation_id', $allocation->id)
            ->whereIn('event_type', ['return_reported', 'loss_reported', 'waste_reported', 'damage_reported'])
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('visit_material_events as decisions')->whereColumn('decisions.decision_of_id', 'visit_material_events.id'));
    }

    private function assertTokenOutcome(VisitMaterialAllocation $allocation, BigDecimal $quantity): void
    {
        $hasActiveOutcome = VisitMaterialEvent::query()
            ->where('visit_material_allocation_id', $allocation->id)
            ->whereIn('event_type', ['consumed', 'waste_reported', 'damage_reported', 'return_reported', 'loss_reported'])
            ->where(function (Builder $query): void {
                $query->where('event_type', 'consumed')
                    ->orWhere(function (Builder $report): void {
                        $report->whereIn('event_type', ['waste_reported', 'damage_reported', 'return_reported', 'loss_reported'])
                            ->whereNotExists(fn ($decision) => $decision->selectRaw('1')
                                ->from('visit_material_events as token_decisions')
                                ->whereColumn('token_decisions.decision_of_id', 'visit_material_events.id')
                                ->whereIn('token_decisions.event_type', ['return_rejected', 'loss_rejected', 'waste_rejected', 'damage_rejected']));
                    });
            })
            ->exists();

        if ($allocation->barcode_token_id !== null && (! $quantity->isEqualTo(BigDecimal::of((string) $allocation->issued_quantity))
            || $hasActiveOutcome)) {
            throw new DomainException('A single-use barcode allocation requires one full-quantity outcome.');
        }
    }

    /** @param array<string, mixed> $data */
    private function transitionToken(VisitMaterialAllocation $allocation, string $outcome, array $data, string $eventId): void
    {
        if ($allocation->barcodeToken === null) {
            return;
        }
        $status = match ($outcome) {
            'consumed' => 'consumed', 'returned' => 'returned', 'waste', 'damaged' => 'damaged', 'lost' => 'lost', default => null
        };
        if ($status === null) {
            return;
        }
        $this->scans->apply([
            'organization_id' => $allocation->organization_id, 'code' => $allocation->barcodeToken->code,
            'to_status' => $status, 'actor_id' => $data['actor_id'], 'source_type' => VisitMaterialEvent::class,
            'source_id' => $eventId, 'idempotency_key' => hash('sha256', 'visit-material-token|'.$data['idempotency_key']),
            'device_captured_at' => $data['device_captured_at'] ?? null, 'metadata' => ['work_order_id' => $allocation->work_order_id],
        ]);
    }

    private function batch(WorkOrder $order, Product $product, mixed $id): ?ProductBatch
    {
        if (! is_string($id) || $id === '') {
            if ($product->requires_batch) {
                throw new DomainException('This product requires a batch or lot.');
            }

            return null;
        }
        $batch = ProductBatch::query()->where('organization_id', $order->organization_id)->where('product_id', $product->id)->whereKey($id)->firstOrFail();
        if ($batch->status !== 'available' || ($product->requires_expiry && $batch->expires_on === null)
            || ($batch->expires_on !== null && $batch->expires_on->isBefore(today()))) {
            throw new DomainException('Only an available, unexpired batch may be issued.');
        }

        return $batch;
    }

    private function location(WorkOrder $order, string $id): StockLocation
    {
        $location = StockLocation::query()->where('organization_id', $order->organization_id)
            ->whereNotNull('branch_id')->where('branch_id', $order->branch_id)->whereKey($id)->firstOrFail();
        if (! $location->is_active) {
            throw new DomainException('Inactive stock locations cannot be used.');
        }

        return $location;
    }

    private function token(WorkOrder $order, Product $product, ?ProductBatch $batch, mixed $id, BigDecimal $quantity): ?BarcodeToken
    {
        if (! is_string($id) || $id === '') {
            return null;
        }
        $token = BarcodeToken::query()->where('organization_id', $order->organization_id)->whereKey($id)->lockForUpdate()->firstOrFail();
        if ($token->status !== 'available' || $token->product_id !== $product->id || $token->product_batch_id !== $batch?->id
            || $token->unit_code !== $product->base_unit || ! BigDecimal::of((string) $token->quantity)->isEqualTo($quantity)) {
            throw new DomainException('The barcode token must be available and exactly match the allocation product, batch, unit, and quantity.');
        }

        return $token;
    }

    private function batchIsUnusable(VisitMaterialAllocation $allocation): bool
    {
        return $allocation->product->status !== 'active'
            || ($allocation->batch !== null && ($allocation->batch->status !== 'available'
                || ($allocation->batch->expires_on !== null && $allocation->batch->expires_on->isBefore(today()))));
    }

    private function quantity(mixed $raw): BigDecimal
    {
        $value = (string) $raw;
        if (preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,4})?$/', $value) !== 1 || BigDecimal::of($value)->isLessThanOrEqualTo(0)) {
            throw new DomainException('Quantity must be greater than zero with at most four decimal places.');
        }

        return BigDecimal::of($value);
    }

    private function nonNegativeQuantity(mixed $raw): BigDecimal
    {
        $value = (string) $raw;
        if (preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,4})?$/', $value) !== 1) {
            throw new DomainException('Received quantity must be zero or greater with at most four decimal places.');
        }

        return BigDecimal::of($value);
    }

    private function existingEvent(string $organizationId, string $key, string $fingerprint): ?VisitMaterialEvent
    {
        $event = VisitMaterialEvent::query()->where('organization_id', $organizationId)->where('idempotency_key', $key)->first();
        if ($event !== null && $event->request_fingerprint !== $fingerprint) {
            throw new DomainException('This idempotency key was already used for a different material-event command.');
        }

        return $event;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fingerprintData(array $data, ?BigDecimal $quantity = null): array
    {
        unset($data['request_id']);
        if ($quantity !== null) {
            $data['quantity'] = (string) $quantity;
        }

        return collect($data)->map(fn ($value) => $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value)->all();
    }

    private function audit(VisitMaterialAllocation $allocation, int $actorId, string $action, string $key, ?string $eventId = null): void
    {
        AuditEvent::create([
            'organization_id' => $allocation->organization_id, 'branch_id' => $allocation->branch_id, 'actor_id' => $actorId,
            'action' => $action, 'auditable_type' => VisitMaterialAllocation::class, 'auditable_id' => $allocation->id,
            'source' => 'service', 'occurred_at' => now(), 'idempotency_key' => hash('sha256', 'visit-material-audit|'.$key),
            'metadata' => ['work_order_id' => $allocation->work_order_id, 'visit_material_event_id' => $eventId],
        ]);
    }
}
