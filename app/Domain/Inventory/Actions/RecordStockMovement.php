<?php

namespace App\Domain\Inventory\Actions;

use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockBalance;
use App\Models\StockLocation;
use App\Models\StockMovement;
use App\Models\VisitMaterialAllocation;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Support\Facades\DB;

class RecordStockMovement
{
    private const TYPES_REQUIRING_DESTINATION = ['receipt', 'transfer', 'issue', 'return'];

    private const TYPES_REQUIRING_SOURCE = ['transfer', 'issue', 'return', 'consume', 'waste', 'loss'];

    /**
     * Post one movement in the product base unit. User-entered conversions must be
     * resolved and versioned before this authoritative ledger boundary.
     *
     * @param  array{
     *   organization_id: string,
     *   product_id: string,
     *   product_batch_id?: string|null,
     *   from_location_id?: string|null,
     *   to_location_id?: string|null,
     *   movement_type: 'receipt'|'transfer'|'issue'|'return'|'consume'|'waste'|'loss',
     *   quantity: string|int,
     *   unit_code: string,
     *   idempotency_key: string,
     *   actor_id: int,
     *   source_type: string,
     *   source_id: string,
     *   reason?: string|null,
     *   metadata?: array<string, mixed>|null
     * } $data
     */
    public function record(array $data): StockMovement
    {
        return DB::transaction(function () use ($data): StockMovement {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();

            $quantity = $this->quantity($data['quantity']);
            $this->assertRequiredEvidence($data);
            $fingerprint = $this->fingerprint($data, $quantity);

            $existing = StockMovement::query()
                ->where('organization_id', $data['organization_id'])
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing !== null) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new DomainException('This idempotency key was already used for a different stock command.');
                }

                return $existing;
            }

            $this->assertActorMembership($data['organization_id'], $data['actor_id']);

            $product = Product::query()->whereKey($data['product_id'])->lockForUpdate()->firstOrFail();
            $this->assertOrganization($data['organization_id'], $product->organization_id, 'product');

            $isControlledIssuedConsumption = $this->isControlledIssuedConsumption($data, $product);

            if ($product->status !== 'active'
                && ! in_array($data['movement_type'], ['return', 'waste', 'loss'], true)
                && ! $isControlledIssuedConsumption) {
                throw new DomainException('Inactive or recalled products cannot be moved.');
            }

            if ($data['unit_code'] !== $product->base_unit) {
                throw new DomainException('Stock movements must be posted in the product base unit.');
            }

            $locations = $this->resolveLocations($data);
            $this->assertMovementShape($data, $locations);
            $batch = $this->resolveBatch($data, $product, $locations['to'], $isControlledIssuedConsumption);

            $balances = $this->lockBalances(
                $data['organization_id'],
                $product->id,
                $batch?->id,
                array_values(array_filter([$locations['from']?->id, $locations['to']?->id])),
            );

            if ($data['movement_type'] === 'issue' && $batch !== null && $locations['from'] !== null) {
                $this->assertFefo($data['organization_id'], $product->id, $batch, $locations['from']->id);
            }

            if ($locations['from'] !== null) {
                $source = $balances[$locations['from']->id];
                $available = BigDecimal::of((string) $source->quantity);

                if ($available->isLessThan($quantity)) {
                    throw new DomainException('Insufficient stock at the source location.');
                }

                $source->update(['quantity' => (string) $available->minus($quantity)]);
            }

            if ($locations['to'] !== null) {
                $destination = $balances[$locations['to']->id];
                $destination->update([
                    'quantity' => (string) BigDecimal::of((string) $destination->quantity)->plus($quantity),
                ]);
            }

            $movement = StockMovement::create([
                'organization_id' => $data['organization_id'],
                'product_id' => $product->id,
                'product_batch_id' => $batch?->id,
                'from_location_id' => $locations['from']?->id,
                'to_location_id' => $locations['to']?->id,
                'movement_type' => $data['movement_type'],
                'quantity' => (string) $quantity,
                'unit_code' => $data['unit_code'],
                'occurred_at' => now(),
                'actor_id' => $data['actor_id'],
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
                'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
                'reason' => $data['reason'] ?? null,
                'metadata' => $data['metadata'] ?? null,
            ]);

            AuditEvent::create([
                'organization_id' => $data['organization_id'],
                'actor_id' => $data['actor_id'],
                'action' => 'stock.movement.posted',
                'auditable_type' => StockMovement::class,
                'auditable_id' => $movement->id,
                'idempotency_key' => hash('sha256', 'audit:'.$data['idempotency_key']),
                'source' => 'service',
                'metadata' => [
                    'movement_type' => $data['movement_type'],
                    'product_id' => $product->id,
                    'product_batch_id' => $batch?->id,
                    'quantity' => (string) $quantity,
                    'unit_code' => $data['unit_code'],
                    'source_type' => $data['source_type'],
                    'source_id' => $data['source_id'],
                ],
            ]);

            return $movement;
        }, 3);
    }

    /**
     * Append the exact compensating entry for a posted movement. The original
     * movement remains immutable and one movement can be reversed only once.
     *
     * @param  array{
     *   organization_id: string,
     *   stock_movement_id: string,
     *   actor_id: int,
     *   source_type: string,
     *   source_id: string,
     *   idempotency_key: string,
     *   reason: string,
     *   metadata?: array<string, mixed>|null
     * } $data
     */
    public function reverse(array $data): StockMovement
    {
        return DB::transaction(function () use ($data): StockMovement {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $this->assertRequiredEvidence([...$data, 'movement_type' => 'reversal']);
            $this->assertActorMembership($data['organization_id'], $data['actor_id']);

            $original = StockMovement::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['stock_movement_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $fingerprint = hash('sha256', json_encode([
                'organization_id' => $data['organization_id'],
                'stock_movement_id' => $original->id,
                'actor_id' => $data['actor_id'],
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
                'reason' => $data['reason'],
                'metadata' => $this->canonicalize($data['metadata'] ?? null),
            ], JSON_THROW_ON_ERROR));
            $existing = StockMovement::query()
                ->where('organization_id', $data['organization_id'])
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();
            if ($existing !== null) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new DomainException('This idempotency key was already used for a different stock command.');
                }

                return $existing;
            }
            if ($original->movement_type === 'reversal') {
                throw new DomainException('A reversal entry cannot itself be reversed.');
            }
            if (StockMovement::query()->where('reversal_of_id', $original->id)->exists()) {
                throw new DomainException('This stock movement already has a compensating reversal.');
            }

            $locationIds = array_values(array_filter([$original->from_location_id, $original->to_location_id]));
            $balances = $this->lockBalances(
                $original->organization_id,
                $original->product_id,
                $original->product_batch_id,
                $locationIds,
            );
            $quantity = BigDecimal::of((string) $original->quantity);

            if ($original->to_location_id !== null) {
                $source = $balances[$original->to_location_id];
                $available = BigDecimal::of((string) $source->quantity);
                if ($available->isLessThan($quantity)) {
                    throw new DomainException('The original stock movement cannot be reversed because its destination stock is no longer available.');
                }
                $source->update(['quantity' => (string) $available->minus($quantity)]);
            }
            if ($original->from_location_id !== null) {
                $destination = $balances[$original->from_location_id];
                $destination->update([
                    'quantity' => (string) BigDecimal::of((string) $destination->quantity)->plus($quantity),
                ]);
            }

            $reversal = StockMovement::create([
                'organization_id' => $original->organization_id,
                'product_id' => $original->product_id,
                'product_batch_id' => $original->product_batch_id,
                'from_location_id' => $original->to_location_id,
                'to_location_id' => $original->from_location_id,
                'movement_type' => 'reversal',
                'quantity' => (string) $quantity,
                'unit_code' => $original->unit_code,
                'occurred_at' => now(),
                'actor_id' => $data['actor_id'],
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
                'reversal_of_id' => $original->id,
                'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
                'reason' => $data['reason'],
                'metadata' => $data['metadata'] ?? null,
            ]);
            AuditEvent::create([
                'organization_id' => $data['organization_id'],
                'actor_id' => $data['actor_id'],
                'action' => 'stock.movement.reversed',
                'auditable_type' => StockMovement::class,
                'auditable_id' => $reversal->id,
                'idempotency_key' => hash('sha256', 'audit:'.$data['idempotency_key']),
                'source' => 'service',
                'metadata' => [
                    'reversal_of_id' => $original->id,
                    'source_type' => $data['source_type'],
                    'source_id' => $data['source_id'],
                ],
            ]);

            return $reversal;
        }, 3);
    }

    private function quantity(string|int $raw): BigDecimal
    {
        $value = (string) $raw;

        if (preg_match('/^(?:0|[1-9]\d{0,11})(?:\.\d{1,4})?$/', $value) !== 1) {
            throw new DomainException('Quantity must use at most 12 integer and 4 decimal digits.');
        }

        $quantity = BigDecimal::of($value);

        if ($quantity->isLessThanOrEqualTo(0)) {
            throw new DomainException('Stock movement quantity must be greater than zero.');
        }

        return $quantity;
    }

    /** @param array<string, mixed> $data */
    private function assertRequiredEvidence(array $data): void
    {
        foreach (['idempotency_key', 'source_type', 'source_id'] as $key) {
            if (! is_string($data[$key] ?? null) || trim((string) $data[$key]) === '') {
                throw new DomainException("{$key} is required for every stock movement.");
            }
        }

        if (strlen($data['idempotency_key']) > 120) {
            throw new DomainException('The idempotency key may not exceed 120 characters.');
        }

        if (in_array($data['movement_type'], ['waste', 'loss'], true) && empty($data['reason'])) {
            throw new DomainException('Waste and loss movements require a reason.');
        }
    }

    private function assertActorMembership(string $organizationId, int $actorId): void
    {
        $belongs = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $actorId)
            ->exists();

        if (! $belongs) {
            throw new DomainException('The movement actor does not belong to this organization.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{from: StockLocation|null, to: StockLocation|null}
     */
    private function resolveLocations(array $data): array
    {
        $locations = ['from' => null, 'to' => null];

        foreach (['from' => 'from_location_id', 'to' => 'to_location_id'] as $side => $key) {
            $locationId = $data[$key] ?? null;

            if (! is_string($locationId) || $locationId === '') {
                continue;
            }

            $location = StockLocation::query()->whereKey($locationId)->firstOrFail();
            $this->assertOrganization($data['organization_id'], $location->organization_id, 'stock location');

            if (! $location->is_active) {
                throw new DomainException('Inactive stock locations cannot be used.');
            }

            $locations[$side] = $location;
        }

        return $locations;
    }

    /** @param array<string, mixed> $data */
    private function resolveBatch(array $data, Product $product, ?StockLocation $destination, bool $isControlledIssuedConsumption): ?ProductBatch
    {
        $batchId = $data['product_batch_id'] ?? null;

        if ($batchId === null) {
            if ($product->requires_batch) {
                throw new DomainException('This product requires a batch or lot.');
            }

            return null;
        }

        $batch = ProductBatch::query()->whereKey($batchId)->lockForUpdate()->firstOrFail();
        $this->assertOrganization($data['organization_id'], $batch->organization_id, 'product batch');

        if ($batch->product_id !== $product->id) {
            throw new DomainException('The batch does not belong to the selected product.');
        }

        if ($product->requires_expiry && $batch->expires_on === null) {
            throw new DomainException('This product requires a batch expiry date.');
        }

        $isExpired = $batch->expires_on !== null && $batch->expires_on->isBefore(today());

        if ($data['movement_type'] === 'receipt' && $isExpired && $destination?->type !== 'quarantine') {
            throw new DomainException('Expired stock may only be received into quarantine.');
        }

        if (in_array($data['movement_type'], ['issue', 'transfer'], true)
            || ($data['movement_type'] === 'consume' && ! $isControlledIssuedConsumption)) {
            if ($batch->status !== 'available') {
                throw new DomainException('Only available batches can be issued or consumed.');
            }

            if ($isExpired) {
                throw new DomainException('Expired stock cannot be issued or consumed.');
            }
        }

        return $batch;
    }

    /** @param array<string, mixed> $data */
    private function isControlledIssuedConsumption(array $data, Product $product): bool
    {
        if (($data['movement_type'] ?? null) !== 'consume'
            || ($data['source_type'] ?? null) !== VisitMaterialAllocation::class
            || ! is_string($data['source_id'] ?? null)
            || ! is_string($data['from_location_id'] ?? null)) {
            return false;
        }

        $allocation = VisitMaterialAllocation::query()
            ->where('organization_id', $data['organization_id'])
            ->whereKey($data['source_id'])
            ->with('workOrder')
            ->lockForUpdate()
            ->first();

        $metadata = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        $isApprovedCorrection = $allocation !== null
            && $allocation->status === 'reconciled'
            && ($metadata['approved_visit_material_correction'] ?? false) === true;

        if ($allocation === null
            || (! $isApprovedCorrection && $allocation->status !== 'open')
            || $allocation->issued_movement_id === null
            || $allocation->product_id !== $product->id
            || $allocation->product_batch_id !== ($data['product_batch_id'] ?? null)
            || $allocation->custody_location_id !== $data['from_location_id']) {
            throw new DomainException('Restricted consumption must match an open issued allocation and its assigned technician.');
        }

        if ($isApprovedCorrection) {
            $permissions = DB::table('organization_user')
                ->where('organization_id', $data['organization_id'])
                ->where('user_id', $data['actor_id'])
                ->where('status', 'active')
                ->value('permissions');
            $permissions = is_string($permissions) ? json_decode($permissions, true) : $permissions;
            if (! is_array($permissions)
                || (! in_array('*', $permissions, true)
                    && ! in_array('visit_materials.approve_correction', $permissions, true))) {
                throw new DomainException('Corrected consumption requires material-correction approval authority.');
            }
        } elseif ($allocation->workOrder->primary_technician_id !== $data['actor_id']) {
            $permissions = DB::table('organization_user')
                ->where('organization_id', $data['organization_id'])
                ->where('user_id', $data['actor_id'])
                ->where('status', 'active')
                ->value('permissions');
            $permissions = is_string($permissions) ? json_decode($permissions, true) : $permissions;

            if (($metadata['takeover_of_user_id'] ?? null) !== $allocation->workOrder->primary_technician_id
                || ! is_array($permissions)
                || (! in_array('*', $permissions, true)
                    && ! in_array('visit_materials.record_outcome.takeover', $permissions, true))) {
                throw new DomainException('Restricted consumption must match an open issued allocation and its assigned technician.');
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{from: StockLocation|null, to: StockLocation|null}  $locations
     */
    private function assertMovementShape(array $data, array $locations): void
    {
        $type = $data['movement_type'];

        if (! in_array($type, [...self::TYPES_REQUIRING_SOURCE, 'receipt'], true)) {
            throw new DomainException('Unsupported stock movement type.');
        }

        if (in_array($type, self::TYPES_REQUIRING_SOURCE, true) && $locations['from'] === null) {
            throw new DomainException("{$type} movements require a source location.");
        }

        if (in_array($type, self::TYPES_REQUIRING_DESTINATION, true) && $locations['to'] === null) {
            throw new DomainException("{$type} movements require a destination location.");
        }

        if ($locations['from']?->id === $locations['to']?->id) {
            throw new DomainException('Source and destination locations must be different.');
        }

        $fromType = $locations['from']?->type;
        $toType = $locations['to']?->type;

        if ($type === 'receipt' && ! in_array($toType, ['warehouse', 'quarantine'], true)) {
            throw new DomainException('Receipts must enter a warehouse or quarantine location.');
        }

        if ($type === 'issue' && ! in_array($fromType, ['warehouse', 'vehicle'], true)) {
            throw new DomainException('Issues must leave a warehouse or vehicle location.');
        }

        if ($type === 'issue' && ! in_array($toType, ['technician', 'vehicle'], true)) {
            throw new DomainException('Issues must enter technician or vehicle custody.');
        }

        if ($type === 'return' && ! in_array($fromType, ['technician', 'vehicle'], true)) {
            throw new DomainException('Returns must leave technician or vehicle custody.');
        }

        if ($type === 'return' && ! in_array($toType, ['warehouse', 'quarantine'], true)) {
            throw new DomainException('Returns must enter a warehouse or quarantine location.');
        }

        if (in_array($type, ['consume', 'waste', 'loss'], true) && ! in_array($fromType, ['technician', 'vehicle'], true)) {
            throw new DomainException("{$type} must be recorded from technician or vehicle custody.");
        }
    }

    /**
     * @param  list<string>  $locationIds
     * @return array<string, StockBalance>
     */
    private function lockBalances(string $organizationId, string $productId, ?string $batchId, array $locationIds): array
    {
        $batchKey = $batchId ?? 'NO_BATCH';
        sort($locationIds);
        $balances = [];

        foreach ($locationIds as $locationId) {
            StockBalance::query()->insertOrIgnore([
                'id' => (string) str()->ulid(),
                'organization_id' => $organizationId,
                'product_id' => $productId,
                'product_batch_id' => $batchId,
                'batch_key' => $batchKey,
                'stock_location_id' => $locationId,
                'quantity' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $balances[$locationId] = StockBalance::query()
                ->where('organization_id', $organizationId)
                ->where('product_id', $productId)
                ->where('batch_key', $batchKey)
                ->where('stock_location_id', $locationId)
                ->lockForUpdate()
                ->firstOrFail();
        }

        return $balances;
    }

    private function assertFefo(string $organizationId, string $productId, ProductBatch $batch, string $locationId): void
    {
        if ($batch->expires_on === null) {
            return;
        }

        $earlierBatchExists = StockBalance::query()
            ->join('product_batches', 'product_batches.id', '=', 'stock_balances.product_batch_id')
            ->where('stock_balances.organization_id', $organizationId)
            ->where('stock_balances.product_id', $productId)
            ->where('stock_balances.stock_location_id', $locationId)
            ->where('stock_balances.quantity', '>', 0)
            ->where('product_batches.status', 'available')
            ->whereDate('product_batches.expires_on', '>=', today())
            ->whereDate('product_batches.expires_on', '<', $batch->expires_on)
            ->exists();

        if ($earlierBatchExists) {
            throw new DomainException('An earlier-expiring batch must be issued first.');
        }
    }

    /** @param array<string, mixed> $data */
    private function fingerprint(array $data, BigDecimal $quantity): string
    {
        $payload = [
            'organization_id' => $data['organization_id'],
            'product_id' => $data['product_id'],
            'product_batch_id' => $data['product_batch_id'] ?? null,
            'from_location_id' => $data['from_location_id'] ?? null,
            'to_location_id' => $data['to_location_id'] ?? null,
            'movement_type' => $data['movement_type'],
            'quantity' => (string) $quantity,
            'unit_code' => $data['unit_code'],
            'actor_id' => $data['actor_id'],
            'source_type' => $data['source_type'],
            'source_id' => $data['source_id'],
            'reason' => $data['reason'] ?? null,
            'metadata' => $this->canonicalize($data['metadata'] ?? null),
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }

    private function assertOrganization(string $expected, string $actual, string $subject): void
    {
        if ($expected !== $actual) {
            throw new DomainException("The {$subject} belongs to another organization.");
        }
    }
}
