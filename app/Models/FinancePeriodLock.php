<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Lock and unlock events for an accounting month. The current state of a
 * period is the latest row; unlocking is itself a recorded, reasoned event.
 *
 * @property string $organization_id
 * @property string $period_key
 * @property string $action
 * @property int $actor_id
 * @property string $reason
 * @property Carbon $occurred_at
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon $created_at
 * @property User $actor
 */
class FinancePeriodLock extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $lock): void {
            $lock->created_at ??= Carbon::now();
        });
        static::updating(fn () => throw new LogicException('Period lock events are append-only.'));
        static::deleting(fn () => throw new LogicException('Period lock events are append-only.'));
    }
}
