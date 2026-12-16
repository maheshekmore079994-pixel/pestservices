<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property string $branch_id
 * @property string $work_order_id
 * @property string $status
 * @property Carbon $started_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $completed_at
 * @property string|null $current_evidence_hash
 * @property WorkOrder $workOrder
 * @property ServiceVisitVersion|null $currentVersion
 */
class ServiceVisit extends Model
{
    use HasUlids;

    private static int $projectionUpdateDepth = 0;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'submitted_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public static function allowProjectionUpdate(Closure $callback): mixed
    {
        self::$projectionUpdateDepth++;

        try {
            return $callback();
        } finally {
            self::$projectionUpdateDepth--;
        }
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** @return BelongsTo<ServiceVisitVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(ServiceVisitVersion::class, 'current_version_id');
    }

    /** @return HasMany<ServiceVisitVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(ServiceVisitVersion::class);
    }

    /** @return HasMany<ServiceVisitEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(ServiceVisitEvent::class);
    }

    /** @return HasMany<VisitAttachment, $this> */
    public function attachments(): HasMany
    {
        return $this->hasMany(VisitAttachment::class)->orderBy('uploaded_at');
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            if (self::$projectionUpdateDepth === 0) {
                throw new LogicException('Service-visit projections can change only through lifecycle commands.');
            }
        });
        static::deleting(fn () => throw new LogicException('Service visits cannot be hard-deleted.'));
    }
}
