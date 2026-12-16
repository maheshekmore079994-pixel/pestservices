<?php

namespace App\Models;

use App\Domain\Inventory\Support\MaterialAccounting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $event_type
 * @property numeric-string|null $quantity
 * @property string|null $unit_code
 * @property int $actor_id
 * @property string $reason
 * @property string|null $decision_of_id
 * @property string|null $correction_of_id
 * @property string|null $reversal_of_id
 * @property array<string, mixed>|null $metadata
 * @property Carbon $occurred_at
 * @property User $actor
 */
class VisitMaterialEvent extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['device_captured_at' => 'datetime', 'occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    /**
     * @param  Builder<VisitMaterialEvent>  $query
     * @return Builder<VisitMaterialEvent>
     */
    public function scopeEffectiveFinal(Builder $query): Builder
    {
        return MaterialAccounting::effectiveFinal($query);
    }

    /**
     * @param  Builder<VisitMaterialEvent>  $query
     * @return Builder<VisitMaterialEvent>
     */
    public function scopeUnresolvedException(Builder $query): Builder
    {
        return MaterialAccounting::unresolvedException($query);
    }

    /** @return BelongsTo<VisitMaterialAllocation, $this> */
    public function allocation(): BelongsTo
    {
        return $this->belongsTo(VisitMaterialAllocation::class, 'visit_material_allocation_id');
    }

    /** @return BelongsTo<VisitMaterialEvent, $this> */
    public function decisionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'decision_of_id');
    }

    /** @return BelongsTo<VisitMaterialEvent, $this> */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    /** @return BelongsTo<VisitMaterialEvent, $this> */
    public function correctionOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'correction_of_id');
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Visit-material events are append-only.'));
        static::deleting(fn () => throw new LogicException('Visit-material events are append-only.'));
    }
}
