<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property string $branch_id
 * @property string $work_order_id
 * @property string $event_type
 * @property string|null $from_status
 * @property string $to_status
 * @property int $actor_id
 * @property string $reason
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon|null $device_captured_at
 * @property Carbon|null $occurred_at
 * @property User $actor
 * @property WorkOrder $workOrder
 */
class WorkOrderEvent extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['device_captured_at' => 'datetime', 'occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            if (! WorkOrder::query()
                ->where('organization_id', $event->organization_id)
                ->where('branch_id', $event->branch_id)
                ->whereKey($event->work_order_id)
                ->exists()) {
                throw new DomainException('Work-order events must match their organization and branch.');
            }
        });
        static::updating(fn () => throw new LogicException('Work-order events are append-only.'));
        static::deleting(fn () => throw new LogicException('Work-order events are append-only.'));
    }
}
