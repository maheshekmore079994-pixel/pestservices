<?php

namespace App\Domain\Equipment\Actions;

use App\Domain\Equipment\Support\EquipmentCommandAuthorization;
use App\Models\AuditEvent;
use App\Models\EquipmentAsset;
use App\Models\EquipmentCustodyEvent;
use App\Models\EquipmentServiceEvent;
use App\Models\Organization;
use App\Models\StockLocation;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class RecordEquipmentTransition
{
    public function __construct(private EquipmentCommandAuthorization $authorization) {}

    /**
     * @param array{
     *   organization_id: string,
     *   asset_id: string,
     *   event_type: string,
     *   actor_id: int,
     *   to_custodian_user_id?: int|null,
     *   to_stock_location_id?: string|null,
     *   condition_after?: string|null,
     *   maintenance_due_on?: string|null,
     *   calibration_due_on?: string|null,
     *   service_type?: string|null,
     *   performed_at?: string|null,
     *   provider?: string|null,
     *   reference_number?: string|null,
     *   cost_minor?: int|null,
     *   currency?: string|null,
     *   reason: string,
     *   idempotency_key: string,
     *   device_captured_at?: DateTimeInterface|string|null,
     *   request_id?: string|null
     * } $data
     */
    public function handle(array $data): EquipmentCustodyEvent
    {
        if ($data['event_type'] === 'registered') {
            throw new DomainException('Equipment registration must use the dedicated registration command.');
        }

        if (! in_array($data['event_type'], [
            'assigned', 'transferred', 'returned', 'maintenance_started',
            'maintenance_completed', 'missing_reported', 'recovered',
        ], true)) {
            throw new DomainException('Unsupported equipment transition.');
        }

        return DB::transaction(function () use ($data): EquipmentCustodyEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = $this->fingerprint($data);
            $existing = EquipmentCustodyEvent::query()
                ->where('organization_id', $data['organization_id'])
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing !== null) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new DomainException('This idempotency key was already used for a different equipment command.');
                }

                return $existing;
            }

            $asset = EquipmentAsset::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['asset_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $branchId = $this->requiredBranch($asset);
            $permission = in_array($data['event_type'], ['maintenance_started', 'maintenance_completed'], true)
                ? 'equipment.maintain'
                : 'equipment.assign';
            $this->authorization->assertAllowed(
                $asset->organization_id,
                $branchId,
                $data['actor_id'],
                $permission,
            );
            $before = $this->snapshot($asset);
            $after = $this->transition($asset, $data);
            $this->assertProjectionInvariant($after);
            $event = EquipmentCustodyEvent::create([
                'organization_id' => $asset->organization_id,
                'equipment_asset_id' => $asset->id,
                'branch_id' => $asset->branch_id,
                'event_type' => $data['event_type'],
                'from_custodian_user_id' => $asset->custodian_user_id,
                'to_custodian_user_id' => $after['custodian_user_id'],
                'from_stock_location_id' => $asset->stock_location_id,
                'to_stock_location_id' => $after['stock_location_id'],
                'condition_before' => $asset->condition,
                'condition_after' => $after['condition'],
                'actor_id' => $data['actor_id'],
                'reason' => $data['reason'],
                'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'occurred_at' => now(),
                'metadata' => [
                    'projection_before' => $before,
                    'projection_after' => $after,
                ],
            ]);

            EquipmentAsset::allowProjectionUpdate(function () use ($asset, $after): void {
                $asset->forceFill($after)->save();
            });

            if ($data['event_type'] === 'maintenance_completed') {
                $this->recordServiceEvent($asset, $event, $data, $fingerprint);
            }

            $this->recordAudit($asset, $event, $data);

            return $event;
        });
    }

    /**
     * @param array{
     *   organization_id: string,
     *   asset_id: string,
     *   actor_id: int,
     *   reversal_of_id: string,
     *   reason: string,
     *   idempotency_key: string,
     *   device_captured_at?: DateTimeInterface|string|null,
     *   request_id?: string|null
     * } $data
     */
    public function correctLatest(array $data): EquipmentCustodyEvent
    {
        return DB::transaction(function () use ($data): EquipmentCustodyEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = $this->fingerprint($data);
            $existing = EquipmentCustodyEvent::query()
                ->where('organization_id', $data['organization_id'])
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing !== null) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new DomainException('This idempotency key was already used for a different equipment correction.');
                }

                return $existing;
            }

            $asset = EquipmentAsset::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['asset_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $branchId = $this->requiredBranch($asset);
            $this->authorization->assertAllowed(
                $asset->organization_id,
                $branchId,
                $data['actor_id'],
                'equipment.correct',
            );
            $target = EquipmentCustodyEvent::query()
                ->where('organization_id', $asset->organization_id)
                ->where('equipment_asset_id', $asset->id)
                ->orderByDesc('occurred_at')
                ->orderByDesc('id')
                ->firstOrFail();
            $this->assertAdministrator($data['organization_id'], $data['actor_id']);

            if ($target->actor_id === $data['actor_id']) {
                throw new DomainException('A different administrator must approve the custody correction.');
            }

            if ($target->id !== $data['reversal_of_id']) {
                throw new DomainException('Only the latest equipment transition can be corrected.');
            }

            if (in_array($target->event_type, ['registered', 'correction', 'maintenance_completed'], true)) {
                throw new DomainException('This event requires a new compensating workflow instead of a custody correction.');
            }

            if (EquipmentCustodyEvent::query()->where('reversal_of_id', $target->id)->exists()) {
                throw new DomainException('This equipment transition already has a correction.');
            }

            $corrected = data_get($target->metadata, 'projection_before');

            if (! is_array($corrected)) {
                throw new DomainException('The original equipment projection is unavailable for correction.');
            }

            $after = $this->normalizeProjection($corrected);
            $this->assertProjectionInvariant($after);
            $this->assertProjectionCanBeRestored($asset, $after);
            $before = $this->snapshot($asset);
            $event = EquipmentCustodyEvent::create([
                'organization_id' => $asset->organization_id,
                'equipment_asset_id' => $asset->id,
                'reversal_of_id' => $target->id,
                'branch_id' => $asset->branch_id,
                'event_type' => 'correction',
                'from_custodian_user_id' => $asset->custodian_user_id,
                'to_custodian_user_id' => $after['custodian_user_id'],
                'from_stock_location_id' => $asset->stock_location_id,
                'to_stock_location_id' => $after['stock_location_id'],
                'condition_before' => $asset->condition,
                'condition_after' => $after['condition'],
                'actor_id' => $data['actor_id'],
                'reason' => $data['reason'],
                'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'occurred_at' => now(),
                'metadata' => ['projection_before' => $before, 'projection_after' => $after],
            ]);

            EquipmentAsset::allowProjectionUpdate(function () use ($asset, $after): void {
                $asset->forceFill($after)->save();
            });
            $this->recordAudit($asset, $event, [
                ...$data,
                'event_type' => 'correction',
            ]);

            return $event;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function transition(EquipmentAsset $asset, array $data): array
    {
        $eventType = $data['event_type'];

        $condition = is_string($data['condition_after'] ?? null)
            ? $data['condition_after']
            : $asset->condition;
        $after = $this->snapshot($asset);
        $after['condition'] = $condition;

        if ($eventType === 'assigned') {
            $this->requireStatus($asset, ['available']);
            $userId = $this->requiredUser($asset, $data['to_custodian_user_id'] ?? null);
            $this->assertServiceable($condition);
            $after['status'] = 'assigned';
            $after['custodian_user_id'] = $userId;
            $after['stock_location_id'] = null;
        } elseif ($eventType === 'transferred') {
            $this->requireStatus($asset, ['assigned']);
            $userId = $this->requiredUser($asset, $data['to_custodian_user_id'] ?? null);

            if ($userId === $asset->custodian_user_id) {
                throw new DomainException('Choose a different custodian for the transfer.');
            }

            $this->assertServiceable($condition);
            $after['custodian_user_id'] = $userId;
            $after['stock_location_id'] = null;
        } elseif ($eventType === 'returned') {
            $this->requireStatus($asset, ['assigned']);
            $after['status'] = $this->isServiceable($condition) ? 'available' : 'maintenance';
            $after['custodian_user_id'] = null;
            $after['stock_location_id'] = $this->requiredLocation($asset, $data['to_stock_location_id'] ?? null);
        } elseif ($eventType === 'maintenance_started') {
            $this->requireStatus($asset, ['available', 'assigned']);
            $after['status'] = 'maintenance';
            $after['custodian_user_id'] = null;
            $after['stock_location_id'] = $this->requiredLocation($asset, $data['to_stock_location_id'] ?? null);
        } elseif ($eventType === 'maintenance_completed') {
            $this->requireStatus($asset, ['maintenance']);
            $this->assertMaintenanceEvidence($data);
            $this->assertServiceable($condition);
            $after['status'] = 'available';
            $after['custodian_user_id'] = null;
            $after['stock_location_id'] = $this->requiredLocation($asset, $data['to_stock_location_id'] ?? null);
            $after['maintenance_due_on'] = $data['maintenance_due_on'] ?? $asset->maintenance_due_on?->toDateString();
            $after['calibration_due_on'] = $data['calibration_due_on'] ?? $asset->calibration_due_on?->toDateString();
        } elseif ($eventType === 'missing_reported') {
            $this->requireStatus($asset, ['available', 'assigned', 'maintenance']);
            $after['status'] = 'missing';
            $after['custodian_user_id'] = null;
            $after['stock_location_id'] = null;
        } elseif ($eventType === 'recovered') {
            $this->requireStatus($asset, ['missing']);
            $after['status'] = $this->isServiceable($condition) ? 'available' : 'maintenance';
            $after['custodian_user_id'] = null;
            $after['stock_location_id'] = $this->requiredLocation($asset, $data['to_stock_location_id'] ?? null);
        } else {
            throw new DomainException('Unsupported equipment transition.');
        }

        return $after;
    }

    /** @param list<string> $allowed */
    private function requireStatus(EquipmentAsset $asset, array $allowed): void
    {
        if (! in_array($asset->status, $allowed, true)) {
            throw new DomainException("Equipment in {$asset->status} status cannot use this transition.");
        }
    }

    private function assertServiceable(string $condition): void
    {
        if (! $this->isServiceable($condition)) {
            throw new DomainException('Damaged or unserviceable equipment cannot be available or assigned.');
        }
    }

    private function isServiceable(string $condition): bool
    {
        return in_array($condition, ['good', 'fair'], true);
    }

    /** @param array<string, mixed> $data */
    private function assertMaintenanceEvidence(array $data): void
    {
        $serviceType = $data['service_type'] ?? null;
        $performedAt = $data['performed_at'] ?? null;
        $maintenanceDueOn = $data['maintenance_due_on'] ?? null;

        if (! is_string($serviceType) || ! in_array($serviceType, ['inspection', 'maintenance', 'repair', 'calibration'], true)) {
            throw new DomainException('Maintenance completion requires a valid service type.');
        }

        if (! is_string($performedAt) || strtotime($performedAt) === false || strtotime($performedAt) > now()->timestamp) {
            throw new DomainException('Maintenance completion requires a valid performed time that is not in the future.');
        }

        if (! is_string($maintenanceDueOn) || strtotime($maintenanceDueOn) === false || strtotime($maintenanceDueOn) < strtotime($performedAt)) {
            throw new DomainException('The next maintenance due date must follow the performed time.');
        }

        if ($serviceType === 'calibration') {
            $calibrationDueOn = $data['calibration_due_on'] ?? null;

            if (! is_string($calibrationDueOn) || strtotime($calibrationDueOn) === false || strtotime($calibrationDueOn) < strtotime($performedAt)) {
                throw new DomainException('Calibration completion requires a valid future calibration due date.');
            }
        }

        if (isset($data['cost_minor']) && (! is_int($data['cost_minor']) || $data['cost_minor'] < 0)) {
            throw new DomainException('Maintenance cost must be a non-negative minor-unit amount.');
        }

        if (isset($data['currency']) && (! is_string($data['currency']) || ! preg_match('/^[A-Z]{3}$/', $data['currency']))) {
            throw new DomainException('Maintenance currency must be a three-letter ISO code.');
        }
    }

    /** @param array<string, mixed> $projection */
    private function assertProjectionInvariant(array $projection): void
    {
        $status = $projection['status'];
        $condition = $projection['condition'];
        $location = $projection['stock_location_id'];
        $custodian = $projection['custodian_user_id'];

        if ($status === 'available' && ($location === null || $custodian !== null || ! $this->isServiceable((string) $condition))) {
            throw new DomainException('Available equipment requires a location, no custodian, and a serviceable condition.');
        }

        if ($status === 'assigned' && ($custodian === null || $location !== null || ! $this->isServiceable((string) $condition))) {
            throw new DomainException('Assigned equipment requires an active custodian and a serviceable condition.');
        }

        if ($status === 'maintenance' && ($location === null || $custodian !== null)) {
            throw new DomainException('Equipment in maintenance requires a verified location and no custodian.');
        }

        if ($status === 'missing' && ($location !== null || $custodian !== null)) {
            throw new DomainException('Missing equipment cannot retain current custody in the projection.');
        }
    }

    private function requiredUser(EquipmentAsset $asset, mixed $userId): int
    {
        if (! is_int($userId) && ! (is_string($userId) && ctype_digit($userId))) {
            throw new DomainException('A destination custodian is required.');
        }

        $id = (int) $userId;
        $valid = DB::table('organization_user')
            ->join('branch_user', function ($join) use ($asset): void {
                $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                    ->where('branch_user.branch_id', '=', $asset->branch_id);
            })
            ->where('organization_user.organization_id', $asset->organization_id)
            ->where('organization_user.user_id', $id)
            ->where('organization_user.status', 'active')
            ->exists();

        if (! $valid) {
            throw new DomainException('The custodian must be an active member of the equipment branch.');
        }

        return $id;
    }

    private function requiredLocation(EquipmentAsset $asset, mixed $locationId): string
    {
        if (! is_string($locationId) || $locationId === '') {
            throw new DomainException('A destination equipment location is required.');
        }

        $valid = StockLocation::query()
            ->where('organization_id', $asset->organization_id)
            ->where('branch_id', $asset->branch_id)
            ->where('is_active', true)
            ->whereKey($locationId)
            ->exists();

        if (! $valid) {
            throw new DomainException('The destination location must be active in the equipment branch.');
        }

        return $locationId;
    }

    private function requiredBranch(EquipmentAsset $asset): string
    {
        if (! is_string($asset->branch_id) || $asset->branch_id === '') {
            throw new DomainException('Equipment must be reconciled to a branch before custody can change.');
        }

        return $asset->branch_id;
    }

    private function assertAdministrator(string $organizationId, int $actorId): void
    {
        $role = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $actorId)
            ->where('status', 'active')
            ->value('role');

        if (! is_string($role) || ! in_array(strtolower($role), [
            'owner', 'system_administrator', 'organization_admin', 'administrator', 'admin',
        ], true)) {
            throw new DomainException('Equipment custody corrections require an organization administrator.');
        }
    }

    /** @param array<string, mixed> $projection */
    private function assertProjectionCanBeRestored(EquipmentAsset $asset, array $projection): void
    {
        if ($projection['status'] === 'assigned') {
            $this->requiredUser($asset, $projection['custodian_user_id']);

            return;
        }

        if (in_array($projection['status'], ['available', 'maintenance'], true)) {
            $this->requiredLocation($asset, $projection['stock_location_id']);

            return;
        }

        if ($projection['status'] !== 'missing') {
            throw new DomainException('The corrected equipment status is not restorable.');
        }
    }

    /** @return array<string, mixed> */
    private function snapshot(EquipmentAsset $asset): array
    {
        return [
            'branch_id' => $asset->branch_id,
            'stock_location_id' => $asset->stock_location_id,
            'custodian_user_id' => $asset->custodian_user_id,
            'status' => $asset->status,
            'condition' => $asset->condition,
            'maintenance_due_on' => $asset->maintenance_due_on?->toDateString(),
            'calibration_due_on' => $asset->calibration_due_on?->toDateString(),
        ];
    }

    /**
     * @param  array<mixed>  $projection
     * @return array<string, mixed>
     */
    private function normalizeProjection(array $projection): array
    {
        $required = ['branch_id', 'status', 'condition'];

        foreach ($required as $key) {
            if (! is_string($projection[$key] ?? null)) {
                throw new DomainException('The correction projection is incomplete.');
            }
        }

        return [
            'branch_id' => $projection['branch_id'],
            'stock_location_id' => is_string($projection['stock_location_id'] ?? null) ? $projection['stock_location_id'] : null,
            'custodian_user_id' => is_int($projection['custodian_user_id'] ?? null) ? $projection['custodian_user_id'] : null,
            'status' => $projection['status'],
            'condition' => $projection['condition'],
            'maintenance_due_on' => is_string($projection['maintenance_due_on'] ?? null) ? $projection['maintenance_due_on'] : null,
            'calibration_due_on' => is_string($projection['calibration_due_on'] ?? null) ? $projection['calibration_due_on'] : null,
        ];
    }

    /** @param array<string, mixed> $data */
    private function fingerprint(array $data): string
    {
        unset($data['request_id']);

        return hash('sha256', json_encode($this->canonical($data), JSON_THROW_ON_ERROR));
    }

    private function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value;
        }

        if (array_is_list($value)) {
            return array_map(fn (mixed $item): mixed => $this->canonical($item), $value);
        }

        ksort($value);

        return array_map(fn (mixed $item): mixed => $this->canonical($item), $value);
    }

    /** @param array<string, mixed> $data */
    private function recordServiceEvent(
        EquipmentAsset $asset,
        EquipmentCustodyEvent $custodyEvent,
        array $data,
        string $fingerprint,
    ): void {
        EquipmentServiceEvent::create([
            'organization_id' => $asset->organization_id,
            'equipment_asset_id' => $asset->id,
            'equipment_custody_event_id' => $custodyEvent->id,
            'branch_id' => $asset->branch_id,
            'service_type' => $data['service_type'] ?? 'maintenance',
            'performed_at' => $data['performed_at'] ?? now(),
            'provider' => $data['provider'] ?? null,
            'reference_number' => $data['reference_number'] ?? null,
            'cost_minor' => $data['cost_minor'] ?? null,
            'currency' => $data['currency'] ?? 'INR',
            'condition_before' => $custodyEvent->condition_before,
            'condition_after' => $custodyEvent->condition_after,
            'next_due_on' => ($data['service_type'] ?? null) === 'calibration'
                ? ($data['calibration_due_on'] ?? null)
                : ($data['maintenance_due_on'] ?? null),
            'actor_id' => $data['actor_id'],
            'reason' => $data['reason'],
            'idempotency_key' => $data['idempotency_key'],
            'request_fingerprint' => $fingerprint,
            'device_captured_at' => $data['device_captured_at'] ?? null,
            'metadata' => ['custody_event_id' => $custodyEvent->id],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function recordAudit(EquipmentAsset $asset, EquipmentCustodyEvent $event, array $data): void
    {
        AuditEvent::create([
            'organization_id' => $asset->organization_id,
            'actor_id' => $data['actor_id'],
            'action' => 'equipment.'.$data['event_type'],
            'auditable_type' => $asset->getMorphClass(),
            'auditable_id' => $asset->id,
            'result' => 'success',
            'request_id' => $data['request_id'] ?? null,
            'idempotency_key' => $data['idempotency_key'],
            'source' => 'web',
            'device_captured_at' => $data['device_captured_at'] ?? null,
            'occurred_at' => now(),
            'metadata' => [
                'custody_event_id' => $event->id,
                'branch_id' => $asset->branch_id,
                'status' => $asset->status,
            ],
        ]);
    }
}
