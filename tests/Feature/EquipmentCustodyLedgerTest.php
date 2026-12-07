<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\EquipmentAsset;
use App\Models\EquipmentCustodyEvent;
use App\Models\Organization;
use App\Models\StockLocation;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class EquipmentCustodyLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_equipment_custody_events_are_append_only_evidence(): void
    {
        $organization = Organization::create(['name' => 'Equipment Org', 'slug' => 'equipment-org']);
        $branch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Head office',
            'code' => 'HO',
        ]);
        $actor = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($actor->id, [
            'role' => 'inventory_storekeeper',
            'permissions' => '[]',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $branch->users()->attach($actor->id, [
            'role' => 'inventory_storekeeper',
            'permissions' => '[]',
        ]);
        $location = StockLocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'type' => 'warehouse',
            'code' => 'STORE',
            'name' => 'Main store',
        ]);
        $asset = EquipmentAsset::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'stock_location_id' => $location->id,
            'asset_code' => 'EQ-0001',
            'name' => 'Compression sprayer',
            'category' => 'sprayer',
            'status' => 'available',
            'condition' => 'good',
        ]);
        $event = EquipmentCustodyEvent::create([
            'organization_id' => $organization->id,
            'equipment_asset_id' => $asset->id,
            'branch_id' => $branch->id,
            'event_type' => 'assigned',
            'from_stock_location_id' => $location->id,
            'to_custodian_user_id' => $actor->id,
            'condition_before' => 'good',
            'condition_after' => 'good',
            'actor_id' => $actor->id,
            'reason' => 'Issued for a scheduled service visit.',
            'idempotency_key' => 'equipment-assignment-1',
            'request_fingerprint' => hash('sha256', 'equipment-assignment-1'),
            'occurred_at' => now(),
        ]);

        $this->assertDatabaseHas('equipment_custody_events', [
            'id' => $event->id,
            'equipment_asset_id' => $asset->id,
            'to_custodian_user_id' => $actor->id,
        ]);

        $this->expectException(LogicException::class);
        $event->update(['reason' => 'Silent correction']);
    }

    public function test_cross_organization_custody_references_are_rejected(): void
    {
        $organization = Organization::create(['name' => 'Asset owner', 'slug' => 'asset-owner']);
        $otherOrganization = Organization::create(['name' => 'Other owner', 'slug' => 'other-owner']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Owner branch', 'code' => 'OWNER']);
        $otherBranch = Branch::create(['organization_id' => $otherOrganization->id, 'name' => 'Other branch', 'code' => 'OTHER']);
        $actor = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($actor->id, [
            'role' => 'owner',
            'permissions' => '["*"]',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $asset = EquipmentAsset::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'asset_code' => 'EQ-CROSS',
            'name' => 'Cross-scope asset',
            'category' => 'sprayer',
        ]);

        $this->expectException(DomainException::class);
        EquipmentCustodyEvent::create([
            'organization_id' => $organization->id,
            'equipment_asset_id' => $asset->id,
            'branch_id' => $otherBranch->id,
            'event_type' => 'assigned',
            'condition_before' => 'good',
            'condition_after' => 'good',
            'actor_id' => $actor->id,
            'reason' => 'Invalid cross-organization assignment.',
            'idempotency_key' => 'cross-scope-event',
            'request_fingerprint' => hash('sha256', 'cross-scope-event'),
            'occurred_at' => now(),
        ]);
    }

    public function test_equipment_assets_cannot_be_hard_deleted(): void
    {
        $organization = Organization::create(['name' => 'Asset Org', 'slug' => 'asset-org']);
        $asset = EquipmentAsset::create([
            'organization_id' => $organization->id,
            'asset_code' => 'EQ-0002',
            'name' => 'Fogging machine',
            'category' => 'fogger',
            'status' => 'available',
            'condition' => 'good',
        ]);

        $this->expectException(LogicException::class);
        $asset->delete();
    }
}
