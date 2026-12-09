<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Collection;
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
 * @property numeric-string $issued_quantity
 * @property string $unit_code
 * @property Carbon $issued_at
 * @property Carbon|null $reconciled_at
 * @property WorkOrder $workOrder
 * @property Product $product
 * @property ProductBatch|null $batch
 * @property StockLocation $sourceLocation
 * @property StockLocation $custodyLocation
 * @property BarcodeToken|null $barcodeToken
 * @property Collection<int, VisitMaterialEvent> $events
 */
class VisitMaterialAllocation extends Model
{
    use HasUlids;

    private static int $projectionUpdateDepth = 0;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'reconciled_at' => 'datetime'];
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

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<ProductBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductBatch::class, 'product_batch_id');
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function sourceLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'source_location_id');
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function custodyLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class, 'custody_location_id');
    }

    /** @return BelongsTo<BarcodeToken, $this> */
    public function barcodeToken(): BelongsTo
    {
        return $this->belongsTo(BarcodeToken::class);
    }

    /** @return HasMany<VisitMaterialEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(VisitMaterialEvent::class);
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            if (self::$projectionUpdateDepth === 0) {
                throw new LogicException('Visit-material allocation projections can change only through ledger commands.');
            }
        });
        static::deleting(fn () => throw new LogicException('Visit-material allocations cannot be hard-deleted.'));
    }
}
