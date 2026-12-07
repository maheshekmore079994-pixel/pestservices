<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * @property string $organization_id
 * @property string $equipment_asset_id
 * @property string|null $reversal_of_id
 * @property string $branch_id
 * @property string $event_type
 * @property int|null $from_custodian_user_id
 * @property int|null $to_custodian_user_id
 * @property string|null $from_stock_location_id
 * @property string|null $to_stock_location_id
 * @property string $condition_before
 * @property string $condition_after
 * @property int $actor_id
 * @property string $reason
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon|null $device_captured_at
 * @property Carbon|null $occurred_at
 * @property array<string, mixed>|null $metadata
 * @property User|null $actor
 * @property User|null $fromCustodian
 * @property User|null $toCustodian
 * @property StockLocation|null $fromLocation
 * @property StockLocation|null $toLocation
 */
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

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function fromCustodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_custodian_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function toCustodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_custodian_user_id');
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function fromLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'from_stock_location_id');
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function toLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'to_stock_location_id');
    }

    /** @return BelongsTo<EquipmentCustodyEvent, $this> */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            $assetExists = EquipmentAsset::query()
                ->where('organization_id', $event->organization_id)
                ->where('branch_id', $event->branch_id)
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
                    ->where('branch_id', $event->branch_id)
                    ->whereKey($locationId)
                    ->exists()) {
                    throw new DomainException('Equipment custody locations must belong to the same organization and branch.');
                }
            }

            $actorIsActive = DB::table('organization_user')
                ->where('organization_id', $event->organization_id)
                ->where('user_id', $event->actor_id)
                ->where('status', 'active')
                ->exists();

            if (! $actorIsActive) {
                throw new DomainException('Equipment custody actors must be active organization members.');
            }

            if ($event->from_custodian_user_id !== null && ! DB::table('organization_user')
                ->where('organization_id', $event->organization_id)
                ->where('user_id', $event->from_custodian_user_id)
                ->exists()) {
                throw new DomainException('The previous equipment custodian must belong to the same organization.');
            }

            if ($event->to_custodian_user_id !== null && ! DB::table('organization_user')
                ->join('branch_user', function ($join) use ($event): void {
                    $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                        ->where('branch_user.branch_id', '=', $event->branch_id);
                })
                ->where('organization_id', $event->organization_id)
                ->where('organization_user.user_id', $event->to_custodian_user_id)
                ->where('status', 'active')
                ->exists()) {
                throw new DomainException('The destination equipment custodian must be active in the same organization and branch.');
            }

            if ($event->reversal_of_id !== null && ! self::query()
                ->where('organization_id', $event->organization_id)
                ->where('equipment_asset_id', $event->equipment_asset_id)
                ->where('branch_id', $event->branch_id)
                ->whereKey($event->reversal_of_id)
                ->exists()) {
                throw new DomainException('A custody correction must link to an event for the same asset and organization.');
            }
        });
        static::updating(fn () => throw new LogicException('Equipment custody events are append-only.'));
        static::deleting(fn () => throw new LogicException('Equipment custody events are append-only.'));
    }
}
