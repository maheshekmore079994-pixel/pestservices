<?php

namespace Database\Seeders;

use App\Domain\Inventory\Actions\ManageVisitMaterialAllocation;
use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Organization;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\Seeder;

class VisitExecutionDemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Visit demo data is local-only.');

        $organization = Organization::query()->where('slug', 'nature-pest-demo')->firstOrFail();
        $owner = User::query()->where('email', 'demo@naturepest.local')->firstOrFail();
        $technician = User::query()->where('email', 'amit@naturepest.local')->firstOrFail();
        $warehouse = StockLocation::query()
            ->where('organization_id', $organization->id)
            ->where('type', 'warehouse')
            ->firstOrFail();
        $custody = StockLocation::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'code' => 'AMIT-CUSTODY'],
            [
                'branch_id' => $warehouse->branch_id,
                'type' => 'technician',
                'name' => 'Amit Patil field custody',
                'custodian_user_id' => $technician->id,
                'is_active' => true,
            ],
        );

        $materials = app(ManageVisitMaterialAllocation::class);
        $visits = app(ManageServiceVisitLifecycle::class);
        $workOrders = app(ManageWorkOrderLifecycle::class);

        $physicalOrder = WorkOrder::query()
            ->where('organization_id', $organization->id)
            ->where('document_mode', 'physical')
            ->where('status', 'issued')
            ->with('appointment')
            ->firstOrFail();
        $chemical = Product::query()->where('organization_id', $organization->id)->where('sku', 'CHEM-001')->firstOrFail();
        $chemicalBatch = $chemical->batches()->firstOrFail();
        $physicalAllocation = $materials->issue([
            'organization_id' => $organization->id,
            'work_order_id' => $physicalOrder->id,
            'product_id' => $chemical->id,
            'product_batch_id' => $chemicalBatch->id,
            'source_location_id' => $warehouse->id,
            'custody_location_id' => $custody->id,
            'quantity' => '500',
            'unit_code' => $chemical->base_unit,
            'actor_id' => $owner->id,
            'reason' => 'Issued for the local field-execution demonstration.',
            'idempotency_key' => 'demo-visit-material-physical',
        ]);
        $visits->start([
            'organization_id' => $organization->id,
            'work_order_id' => $physicalOrder->id,
            'actor_id' => $technician->id,
            'reason' => 'Technician arrived and started the demonstration service.',
            'idempotency_key' => 'demo-visit-start-physical',
        ]);
        $materials->recordOutcome([
            'organization_id' => $organization->id,
            'allocation_id' => $physicalAllocation->id,
            'event_type' => 'consumed',
            'quantity' => '300',
            'unit_code' => $physicalAllocation->unit_code,
            'actor_id' => $technician->id,
            'reason' => 'Applied during the demonstration treatment.',
            'idempotency_key' => 'demo-visit-physical-consumed',
        ]);
        $materials->recordOutcome([
            'organization_id' => $organization->id,
            'allocation_id' => $physicalAllocation->id,
            'event_type' => 'return_reported',
            'quantity' => '200',
            'unit_code' => $physicalAllocation->unit_code,
            'actor_id' => $technician->id,
            'reason' => 'Technician reported the unused balance for office receipt.',
            'idempotency_key' => 'demo-visit-physical-return-report',
        ]);

        $digitalOrder = WorkOrder::query()
            ->where('organization_id', $organization->id)
            ->where('document_mode', 'digital')
            ->where('status', 'draft')
            ->with('appointment')
            ->firstOrFail();
        $workOrders->transition([
            'organization_id' => $organization->id,
            'work_order_id' => $digitalOrder->id,
            'event_type' => 'issued',
            'actor_id' => $owner->id,
            'reason' => 'Digital work order issued for the review demonstration.',
            'idempotency_key' => 'demo-issue-digital-review-order',
        ]);
        $bait = Product::query()->where('organization_id', $organization->id)->where('sku', 'BAIT-014')->firstOrFail();
        $baitBatch = $bait->batches()->firstOrFail();
        $digitalAllocation = $materials->issue([
            'organization_id' => $organization->id,
            'work_order_id' => $digitalOrder->id,
            'product_id' => $bait->id,
            'product_batch_id' => $baitBatch->id,
            'source_location_id' => $warehouse->id,
            'custody_location_id' => $custody->id,
            'quantity' => '20',
            'unit_code' => $bait->base_unit,
            'actor_id' => $owner->id,
            'reason' => 'Issued for the review-ready demonstration visit.',
            'idempotency_key' => 'demo-visit-material-digital',
        ]);
        $digitalVisit = $visits->start([
            'organization_id' => $organization->id,
            'work_order_id' => $digitalOrder->id,
            'actor_id' => $technician->id,
            'reason' => 'Technician started the review-ready demonstration visit.',
            'idempotency_key' => 'demo-visit-start-digital',
        ]);
        $materials->recordOutcome([
            'organization_id' => $organization->id,
            'allocation_id' => $digitalAllocation->id,
            'event_type' => 'consumed',
            'quantity' => '20',
            'unit_code' => $digitalAllocation->unit_code,
            'actor_id' => $technician->id,
            'reason' => 'Applied the full issued quantity at the service location.',
            'idempotency_key' => 'demo-visit-digital-consumed',
        ]);
        $materials->reconcile([
            'organization_id' => $organization->id,
            'allocation_id' => $digitalAllocation->id,
            'actor_id' => $owner->id,
            'reason' => 'The issued quantity is fully accounted for.',
            'idempotency_key' => 'demo-visit-digital-reconciled',
        ]);
        $visits->submit([
            'organization_id' => $organization->id,
            'service_visit_id' => $digitalVisit->id,
            'actor_id' => $technician->id,
            'reason' => 'Submitted complete demonstration evidence for supervisor review.',
            'idempotency_key' => 'demo-visit-digital-submitted',
            'evidence' => [
                'actual_ended_at' => now()->toIso8601String(),
                'areas' => ['Warehouse loading bay', 'Rodent monitoring line'],
                'pests' => ['Cockroach activity'],
                'methods' => ['Gel bait application', 'Visual inspection'],
                'findings' => ['Low activity near the loading-bay wash area'],
                'actions' => ['Applied labelled dose and cleaned the monitoring point'],
                'recommendations' => ['Seal the pipe opening before the next service'],
                'checklist' => [
                    ['label' => 'Site contact briefed', 'result' => 'pass'],
                    ['label' => 'Treatment area left safe', 'result' => 'pass'],
                ],
                'acknowledgement' => [
                    'type' => 'typed_name',
                    'name' => 'Rahul Mehta',
                    'role' => 'Warehouse manager',
                ],
            ],
        ]);
    }
}
