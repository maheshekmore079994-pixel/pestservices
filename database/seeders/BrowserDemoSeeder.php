<?php

namespace Database\Seeders;

use App\Domain\Inventory\Actions\RecordStockMovement;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ServiceSite;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class BrowserDemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment('local'), 403, 'Browser demo data is local-only.');

        $organization = Organization::create([
            'name' => 'Nature Pest Services',
            'legal_name' => 'Nature Pest Services',
            'slug' => 'nature-pest-demo',
            'timezone' => 'Asia/Kolkata',
            'currency' => 'INR',
            'default_locale' => 'en',
        ]);

        $branch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Mumbai Head Office',
            'code' => 'MUM-HO',
            'timezone' => 'Asia/Kolkata',
            'is_active' => true,
        ]);

        $owner = User::factory()->create([
            'name' => 'Mahesh More',
            'email' => 'demo@naturepest.local',
            'email_verified_at' => now(),
            'password' => Hash::make('NaturePest!2026'),
            'current_organization_id' => $organization->id,
            'locale' => 'en',
            'preferred_timezone' => 'Asia/Kolkata',
        ]);

        $technician = User::factory()->create([
            'name' => 'Amit Patil',
            'email' => 'amit@naturepest.local',
            'phone' => '9876543210',
            'email_verified_at' => now(),
            'current_organization_id' => $organization->id,
        ]);

        $organization->users()->attach($owner->id, ['role' => 'owner', 'permissions' => json_encode(['*']), 'joined_at' => now()]);
        $technicianPermissions = [
            'appointments.view' => true,
            'work_orders.view' => true,
            'work_orders.execute.assigned' => true,
            'visits.view' => true,
            'visits.execute.assigned' => true,
            'visit_materials.view' => true,
            'visit_materials.record_outcome' => true,
            'tracking.duty' => true,
        ];
        $organization->users()->attach($technician->id, ['role' => 'technician', 'permissions' => json_encode($technicianPermissions), 'joined_at' => now()]);
        $branch->users()->attach($owner->id, ['role' => 'branch_manager', 'permissions' => json_encode(['*'])]);
        $branch->users()->attach($technician->id, ['role' => 'technician', 'permissions' => json_encode($technicianPermissions)]);

        $clients = [
            ['code' => 'NPS-1001', 'type' => 'commercial', 'name' => 'GreenLeaf Foods', 'contact_name' => 'Priya Shah', 'phone' => '+91 98201 10001'],
            ['code' => 'NPS-1002', 'type' => 'industrial', 'name' => 'Westline Logistics', 'contact_name' => 'Rahul Mehta', 'phone' => '+91 98201 10002'],
            ['code' => 'NPS-1003', 'type' => 'residential', 'name' => 'Lakeview Residency', 'contact_name' => 'Neha Kulkarni', 'phone' => '+91 98201 10003'],
        ];

        foreach ($clients as $index => $attributes) {
            $client = Client::create([
                'organization_id' => $organization->id,
                ...$attributes,
                'credit_terms_days' => 30,
                'status' => 'active',
            ]);

            $site = ServiceSite::create([
                'organization_id' => $organization->id,
                'client_id' => $client->id,
                'branch_id' => $branch->id,
                'code' => 'SITE-'.($index + 1),
                'name' => $index === 0 ? 'Andheri Production Unit' : ($index === 1 ? 'Bhiwandi Warehouse' : 'Powai Towers'),
                'contact_name' => $attributes['contact_name'],
                'phone' => $attributes['phone'],
                'address_line_1' => ($index + 1).' Service Road',
                'city' => $index === 1 ? 'Bhiwandi' : 'Mumbai',
                'state' => 'Maharashtra',
                'postal_code' => '4000'.($index + 1),
                'country_code' => 'IN',
                'timezone' => 'Asia/Kolkata',
                'status' => 'active',
            ]);

            Appointment::create([
                'organization_id' => $organization->id,
                'branch_id' => $branch->id,
                'client_id' => $client->id,
                'service_site_id' => $site->id,
                'appointment_number' => 'APT-DEMO-'.($index + 1),
                'status' => ['scheduled', 'dispatched', 'in_progress'][$index],
                'scheduled_start' => now()->addHours(($index + 1) * 3),
                'scheduled_end' => now()->addHours(($index + 1) * 3 + 2),
                'timezone' => 'Asia/Kolkata',
                'service_type' => ['General pest control', 'Warehouse rodent inspection', 'Termite monitoring'][$index],
                'priority' => ['normal', 'high', 'normal'][$index],
                'instructions' => 'Demo visit for visual verification.',
                'assigned_to' => $technician->id,
                'created_by' => $owner->id,
            ]);
        }

        $warehouse = StockLocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'type' => 'warehouse',
            'code' => 'MUM-WH',
            'name' => 'Mumbai Central Store',
            'is_active' => true,
        ]);
        StockLocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'type' => 'quarantine',
            'code' => 'MUM-QA',
            'name' => 'Mumbai Quarantine',
            'is_active' => true,
        ]);

        $inventory = [
            ['sku' => 'CHEM-001', 'name' => 'Residual Insecticide Concentrate', 'type' => 'chemical', 'unit' => 'ml', 'lot' => 'RIC-2611', 'expires' => today()->addMonths(11), 'quantity' => '12500'],
            ['sku' => 'BAIT-014', 'name' => 'Cockroach Gel Bait', 'type' => 'consumable', 'unit' => 'g', 'lot' => 'CGB-2608', 'expires' => today()->addDays(24), 'quantity' => '2400'],
            ['sku' => 'TRAP-008', 'name' => 'Rodent Monitoring Trap', 'type' => 'material', 'unit' => 'piece', 'lot' => 'RMT-2601', 'expires' => null, 'quantity' => '86'],
        ];
        $movements = app(RecordStockMovement::class);

        foreach ($inventory as $item) {
            $product = Product::create([
                'organization_id' => $organization->id,
                'sku' => $item['sku'],
                'name' => $item['name'],
                'type' => $item['type'],
                'base_unit' => $item['unit'],
                'requires_batch' => true,
                'requires_expiry' => $item['expires'] !== null,
                'status' => 'active',
            ]);
            $batch = ProductBatch::create([
                'organization_id' => $organization->id,
                'product_id' => $product->id,
                'lot_number' => $item['lot'],
                'manufactured_on' => today()->subMonths(2),
                'expires_on' => $item['expires'],
                'status' => 'available',
                'unit_cost_minor' => 1250,
                'currency' => 'INR',
            ]);
            $movements->record([
                'organization_id' => $organization->id,
                'product_id' => $product->id,
                'product_batch_id' => $batch->id,
                'to_location_id' => $warehouse->id,
                'movement_type' => 'receipt',
                'quantity' => $item['quantity'],
                'unit_code' => $item['unit'],
                'idempotency_key' => 'demo-receipt-'.$item['sku'],
                'actor_id' => $owner->id,
                'source_type' => 'demo_seed',
                'source_id' => 'OPENING-'.$item['sku'],
                'reason' => 'Opening balance for visual demonstration',
            ]);
        }

        $this->call(EquipmentDemoSeeder::class);
        $this->call(WorkOrderDemoSeeder::class);
        $this->call(VisitExecutionDemoSeeder::class);
        $this->call(ExistingSystemSeeder::class);
    }
}
