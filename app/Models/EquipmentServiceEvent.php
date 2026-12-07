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
 * @property string $equipment_custody_event_id
 * @property string $branch_id
 * @property string $service_type
 * @property Carbon|null $performed_at
 * @property string|null $provider
 * @property string|null $reference_number
 * @property int|null $cost_minor
 * @property string $currency
 * @property string $condition_before
 * @property string $condition_after
 * @property Carbon|null $next_due_on
 * @property int $actor_id
 * @property string $reason
 * @property User|null $actor
 */
class EquipmentServiceEvent extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'performed_at' => 'datetime',
            'next_due_on' => 'date',
            'device_captured_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<EquipmentAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(EquipmentAsset::class, 'equipment_asset_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            $assetMatches = EquipmentAsset::query()
                ->where('organization_id', $event->organization_id)
                ->where('branch_id', $event->branch_id)
                ->whereKey($event->equipment_asset_id)
                ->exists();
            $custodyMatches = EquipmentCustodyEvent::query()
                ->where('organization_id', $event->organization_id)
                ->where('equipment_asset_id', $event->equipment_asset_id)
                ->where('branch_id', $event->branch_id)
                ->where('event_type', 'maintenance_completed')
                ->whereKey($event->equipment_custody_event_id)
                ->exists();
            $actorIsActive = DB::table('organization_user')
                ->where('organization_id', $event->organization_id)
                ->where('user_id', $event->actor_id)
                ->where('status', 'active')
                ->exists();

            if (! $assetMatches || ! $custodyMatches || ! $actorIsActive) {
                throw new DomainException('Equipment service evidence must use the asset scope and an active actor.');
            }
        });
        static::updating(fn () => throw new LogicException('Equipment service events are append-only.'));
        static::deleting(fn () => throw new LogicException('Equipment service events are append-only.'));
    }
}
