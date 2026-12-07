<?php

namespace Database\Seeders;

use App\Domain\Equipment\Actions\RecordEquipmentTransition;
use App\Domain\Equipment\Actions\RegisterEquipmentAsset;
use App\Models\Organization;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Database\Seeder;

class EquipmentDemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Equipment demo data is local-only.');
        $organization = Organization::query()->where('slug', 'nature-pest-demo')->firstOrFail();
        $branch = $organization->branches()->where('code', 'MUM-HO')->firstOrFail();
        $location = StockLocation::query()
            ->where('organization_id', $organization->id)
            ->where('code', 'MUM-WH')
            ->firstOrFail();
        $owner = User::query()->where('email', 'demo@naturepest.local')->firstOrFail();
        $technician = User::query()->where('email', 'amit@naturepest.local')->firstOrFail();
        $register = app(RegisterEquipmentAsset::class);
        $transition = app(RecordEquipmentTransition::class);
        $definitions = [
            [
                'asset_code' => 'EQ-SPR-001',
                'name' => '8L compression sprayer',
                'category' => 'sprayer',
                'manufacturer' => 'FieldPro',
                'model_number' => 'FP-8L',
                'serial_number' => 'SPR-MUM-001',
                'condition' => 'good',
                'maintenance_due_on' => today()->addDays(20),
                'next' => null,
            ],
            [
                'asset_code' => 'EQ-FOG-002',
                'name' => 'Portable cold fogger',
                'category' => 'fogger',
                'manufacturer' => 'AeroMist',
                'model_number' => 'AM-500',
                'serial_number' => 'FOG-MUM-002',
                'condition' => 'fair',
                'maintenance_due_on' => today()->addMonths(2),
                'next' => 'assigned',
            ],
            [
                'asset_code' => 'EQ-MON-003',
                'name' => 'Digital inspection monitor',
                'category' => 'monitoring',
                'manufacturer' => 'PestSense',
                'model_number' => 'PS-DI2',
                'serial_number' => 'MON-MUM-003',
                'condition' => 'damaged',
                'maintenance_due_on' => today()->subDays(4),
                'next' => null,
            ],
        ];

        foreach ($definitions as $definition) {
            $asset = $register->handle([
                'organization_id' => $organization->id,
                'actor_id' => $owner->id,
                'branch_id' => $branch->id,
                'stock_location_id' => $location->id,
                'asset_code' => $definition['asset_code'],
                'name' => $definition['name'],
                'category' => $definition['category'],
                'manufacturer' => $definition['manufacturer'],
                'model_number' => $definition['model_number'],
                'serial_number' => $definition['serial_number'],
                'condition' => $definition['condition'],
                'maintenance_due_on' => $definition['maintenance_due_on']->toDateString(),
                'notes' => 'Local demo equipment for custody and maintenance verification.',
                'idempotency_key' => 'demo-equipment-register-'.$definition['asset_code'],
            ]);

            if ($definition['next'] === 'assigned') {
                $transition->handle([
                    'organization_id' => $organization->id,
                    'asset_id' => $asset->id,
                    'event_type' => 'assigned',
                    'actor_id' => $owner->id,
                    'to_custodian_user_id' => $technician->id,
                    'condition_after' => $definition['condition'],
                    'reason' => 'Issued to the demo technician for field visits.',
                    'idempotency_key' => 'demo-equipment-assign-'.$asset->asset_code,
                ]);
            }
        }
    }
}
