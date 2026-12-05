<?php

namespace App\Domain\Inventory\Actions;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Http\Requests\Inventory\ReceiveStockRequest;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockMovement;
use DomainException;
use Illuminate\Support\Facades\DB;

class ReceiveStock
{
    public function __construct(
        private readonly RecordStockMovement $movements,
        private readonly RecordAuditEvent $audit,
    ) {}

    public function handle(ReceiveStockRequest $request): StockMovement
    {
        return DB::transaction(function () use ($request): StockMovement {
            $organizationId = $request->organizationId();
            Organization::query()->whereKey($organizationId)->lockForUpdate()->firstOrFail();
            $product = Product::query()
                ->where('organization_id', $organizationId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->findOrFail($request->string('product_id')->toString());

            $batch = ProductBatch::query()
                ->where('organization_id', $organizationId)
                ->where('product_id', $product->id)
                ->where('lot_number', $request->string('lot_number')->toString())
                ->lockForUpdate()
                ->first();

            $attributes = [
                'manufactured_on' => $request->input('manufactured_on'),
                'expires_on' => $request->input('expires_on'),
                'status' => $request->string('batch_status')->toString(),
                'unit_cost_minor' => $request->input('unit_cost_minor'),
                'currency' => $request->string('currency')->toString(),
            ];

            if ($batch === null) {
                $batch = ProductBatch::create([
                    'organization_id' => $organizationId,
                    'product_id' => $product->id,
                    'lot_number' => $request->string('lot_number')->toString(),
                    ...$attributes,
                ]);

                $this->audit->handle($request, $organizationId, 'product.batch.created', $batch, [
                    'product_id' => $product->id,
                    'lot_number' => $batch->lot_number,
                    'status' => $batch->status,
                    'expires_on' => $batch->expires_on?->toDateString(),
                ]);
            } else {
                $this->assertBatchMatches($batch, $attributes);
            }

            return $this->movements->record([
                'organization_id' => $organizationId,
                'product_id' => $product->id,
                'product_batch_id' => $batch->id,
                'to_location_id' => $request->string('destination_location_id')->toString(),
                'movement_type' => 'receipt',
                'quantity' => $request->string('quantity')->toString(),
                'unit_code' => $request->string('unit_code')->toString(),
                'idempotency_key' => $request->string('idempotency_key')->toString(),
                'actor_id' => $request->user()->id,
                'source_type' => 'inventory_receipt',
                'source_id' => $request->filled('supplier_reference')
                    ? $request->string('supplier_reference')->toString()
                    : $request->string('idempotency_key')->toString(),
                'reason' => $request->input('reason'),
                'metadata' => [
                    'lot_number' => $batch->lot_number,
                    'unit_cost_minor' => $batch->unit_cost_minor,
                    'currency' => $batch->currency,
                ],
            ]);
        }, 3);
    }

    /** @param array<string, mixed> $expected */
    private function assertBatchMatches(ProductBatch $batch, array $expected): void
    {
        $actual = [
            'manufactured_on' => $batch->manufactured_on?->toDateString(),
            'expires_on' => $batch->expires_on?->toDateString(),
            'status' => $batch->status,
            'unit_cost_minor' => $batch->unit_cost_minor,
            'currency' => $batch->currency,
        ];

        $normalized = [
            'manufactured_on' => $expected['manufactured_on'] ?: null,
            'expires_on' => $expected['expires_on'] ?: null,
            'status' => $expected['status'],
            'unit_cost_minor' => $expected['unit_cost_minor'] === null ? null : (int) $expected['unit_cost_minor'],
            'currency' => $expected['currency'],
        ];

        if ($actual !== $normalized) {
            throw new DomainException('The existing lot has different expiry, status, or cost evidence.');
        }
    }
}
