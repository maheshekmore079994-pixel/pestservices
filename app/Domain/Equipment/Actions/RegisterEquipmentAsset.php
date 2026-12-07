<?php

namespace App\Domain\Equipment\Actions;

use App\Domain\Equipment\Support\EquipmentCommandAuthorization;
use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\EquipmentAsset;
use App\Models\EquipmentCustodyEvent;
use App\Models\Organization;
use App\Models\StockLocation;
use DomainException;
use Illuminate\Support\Facades\DB;

class RegisterEquipmentAsset
{
    public function __construct(private EquipmentCommandAuthorization $authorization) {}

    /**
     * @param array{
     *   organization_id: string,
     *   actor_id: int,
     *   branch_id: string,
     *   stock_location_id: string,
     *   asset_code: string,
     *   name: string,
     *   category: string,
     *   manufacturer?: string|null,
     *   model_number?: string|null,
     *   serial_number?: string|null,
     *   purchased_on?: string|null,
     *   warranty_expires_on?: string|null,
     *   condition: string,
     *   maintenance_due_on?: string|null,
     *   calibration_due_on?: string|null,
     *   notes?: string|null,
     *   idempotency_key: string,
     *   request_id?: string|null
     * } $data
     */
    public function handle(array $data): EquipmentAsset
    {
        return DB::transaction(function () use ($data): EquipmentAsset {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = $this->fingerprint($data);
            $existing = EquipmentCustodyEvent::query()
                ->where('organization_id', $data['organization_id'])
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing !== null) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new DomainException('This idempotency key was already used for a different equipment registration.');
                }

                return EquipmentAsset::query()
                    ->where('organization_id', $data['organization_id'])
                    ->whereKey($existing->equipment_asset_id)
                    ->firstOrFail();
            }

            $this->assertReferences($data);
            $this->authorization->assertAllowed(
                $data['organization_id'],
                $data['branch_id'],
                $data['actor_id'],
                'equipment.create',
            );

            if (EquipmentAsset::query()
                ->where('organization_id', $data['organization_id'])
                ->where('asset_code', $data['asset_code'])
                ->exists()) {
                throw new DomainException('This permanent equipment tag is already registered.');
            }

            $status = in_array($data['condition'], ['good', 'fair'], true)
                ? 'available'
                : 'maintenance';
            $asset = EquipmentAsset::create([
                'organization_id' => $data['organization_id'],
                'branch_id' => $data['branch_id'],
                'stock_location_id' => $data['stock_location_id'],
                'asset_code' => $data['asset_code'],
                'name' => $data['name'],
                'category' => $data['category'],
                'manufacturer' => $data['manufacturer'] ?? null,
                'model_number' => $data['model_number'] ?? null,
                'serial_number' => $data['serial_number'] ?? null,
                'purchased_on' => $data['purchased_on'] ?? null,
                'warranty_expires_on' => $data['warranty_expires_on'] ?? null,
                'status' => $status,
                'condition' => $data['condition'],
                'custodian_user_id' => null,
                'maintenance_due_on' => $data['maintenance_due_on'] ?? null,
                'calibration_due_on' => $data['calibration_due_on'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $projection = [
                'branch_id' => $asset->branch_id,
                'stock_location_id' => $asset->stock_location_id,
                'custodian_user_id' => null,
                'status' => $asset->status,
                'condition' => $asset->condition,
                'maintenance_due_on' => $asset->maintenance_due_on?->toDateString(),
                'calibration_due_on' => $asset->calibration_due_on?->toDateString(),
            ];
            $event = EquipmentCustodyEvent::create([
                'organization_id' => $asset->organization_id,
                'equipment_asset_id' => $asset->id,
                'branch_id' => $asset->branch_id,
                'event_type' => 'registered',
                'to_stock_location_id' => $asset->stock_location_id,
                'condition_before' => $asset->condition,
                'condition_after' => $asset->condition,
                'actor_id' => $data['actor_id'],
                'reason' => $status === 'maintenance'
                    ? 'Registered into maintenance because the initial condition is not serviceable.'
                    : 'Registered in verified office custody.',
                'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
                'occurred_at' => now(),
                'metadata' => ['projection_before' => null, 'projection_after' => $projection],
            ]);
            AuditEvent::create([
                'organization_id' => $asset->organization_id,
                'actor_id' => $data['actor_id'],
                'action' => 'equipment.asset.created',
                'auditable_type' => $asset->getMorphClass(),
                'auditable_id' => $asset->id,
                'result' => 'success',
                'request_id' => $data['request_id'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
                'source' => 'web',
                'occurred_at' => now(),
                'metadata' => [
                    'custody_event_id' => $event->id,
                    'asset_code' => $asset->asset_code,
                    'branch_id' => $asset->branch_id,
                    'status' => $asset->status,
                ],
            ]);

            return $asset;
        });
    }

    /** @param array<string, mixed> $data */
    private function assertReferences(array $data): void
    {
        $branchMatches = Branch::query()
            ->where('organization_id', $data['organization_id'])
            ->where('is_active', true)
            ->whereKey($data['branch_id'])
            ->exists();
        $locationMatches = StockLocation::query()
            ->where('organization_id', $data['organization_id'])
            ->where('branch_id', $data['branch_id'])
            ->where('is_active', true)
            ->whereKey($data['stock_location_id'])
            ->exists();
        $actorIsActive = DB::table('organization_user')
            ->where('organization_id', $data['organization_id'])
            ->where('user_id', $data['actor_id'])
            ->where('status', 'active')
            ->exists();

        if (! $branchMatches || ! $locationMatches || ! $actorIsActive) {
            throw new DomainException('Equipment registration references must be active in the same organization and branch.');
        }
    }

    /** @param array<string, mixed> $data */
    private function fingerprint(array $data): string
    {
        unset($data['request_id']);
        ksort($data);

        return hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
    }
}
