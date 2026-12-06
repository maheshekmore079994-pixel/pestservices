<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use LogicException;

class EquipmentCustodyEvent extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'device_captured_at' => 'datetime',
            'occurred_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<EquipmentAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(EquipmentAsset::class, 'equipment_asset_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            $assetExists = EquipmentAsset::query()
                ->where('organization_id', $event->organization_id)
                ->whereKey($event->equipment_asset_id)
                ->exists();
            $branchExists = Branch::query()
                ->where('organization_id', $event->organization_id)
                ->whereKey($event->branch_id)
                ->exists();

            if (! $assetExists || ! $branchExists) {
                throw new DomainException('Equipment custody references must belong to the same organization.');
            }

            foreach (['from_stock_location_id', 'to_stock_location_id'] as $locationField) {
                $locationId = $event->getAttribute($locationField);

                if ($locationId !== null && ! StockLocation::query()
                    ->where('organization_id', $event->organization_id)
                    ->whereKey($locationId)
                    ->exists()) {
                    throw new DomainException('Equipment custody locations must belong to the same organization.');
                }
            }

            foreach (['actor_id', 'from_custodian_user_id', 'to_custodian_user_id'] as $userField) {
                $userId = $event->getAttribute($userField);

                if ($userId !== null && ! DB::table('organization_user')
                    ->where('organization_id', $event->organization_id)
                    ->where('user_id', $userId)
                    ->where('status', 'active')
                    ->exists()) {
                    throw new DomainException('Equipment custody users must be active members of the same organization.');
                }
            }

            if ($event->reversal_of_id !== null && ! self::query()
                ->where('organization_id', $event->organization_id)
                ->where('equipment_asset_id', $event->equipment_asset_id)
                ->whereKey($event->reversal_of_id)
                ->exists()) {
                throw new DomainException('A custody correction must link to an event for the same asset and organization.');
            }
        });
        static::updating(fn () => throw new LogicException('Equipment custody events are append-only.'));
        static::deleting(fn () => throw new LogicException('Equipment custody events are append-only.'));
    }
}
