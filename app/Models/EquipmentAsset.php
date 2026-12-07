<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property string|null $branch_id
 * @property string|null $stock_location_id
 * @property string $asset_code
 * @property string $name
 * @property string $category
 * @property string|null $manufacturer
 * @property string|null $model_number
 * @property string|null $serial_number
 * @property Carbon|null $purchased_on
 * @property Carbon|null $warranty_expires_on
 * @property string $status
 * @property string $condition
 * @property int|null $custodian_user_id
 * @property Carbon|null $maintenance_due_on
 * @property Carbon|null $calibration_due_on
 * @property string|null $notes
 * @property Branch|null $branch
 * @property StockLocation|null $stockLocation
 * @property User|null $custodian
 */
class EquipmentAsset extends Model
{
    use HasUlids;

    private static int $projectionUpdateDepth = 0;

    protected $fillable = [
        'organization_id', 'branch_id', 'stock_location_id', 'asset_code', 'name', 'category',
        'manufacturer', 'model_number', 'serial_number', 'purchased_on', 'warranty_expires_on',
        'status', 'condition', 'custodian_user_id', 'maintenance_due_on',
        'calibration_due_on', 'notes', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'purchased_on' => 'date',
            'warranty_expires_on' => 'date',
            'maintenance_due_on' => 'date',
            'calibration_due_on' => 'date',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<StockLocation, $this> */
    public function stockLocation(): BelongsTo
    {
        return $this->belongsTo(StockLocation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_user_id');
    }

    /** @return HasMany<EquipmentCustodyEvent, $this> */
    public function custodyEvents(): HasMany
    {
        return $this->hasMany(EquipmentCustodyEvent::class);
    }

    /** @return HasMany<EquipmentServiceEvent, $this> */
    public function serviceEvents(): HasMany
    {
        return $this->hasMany(EquipmentServiceEvent::class);
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function allowProjectionUpdate(callable $callback): mixed
    {
        self::$projectionUpdateDepth++;

        try {
            return $callback();
        } finally {
            self::$projectionUpdateDepth--;
        }
    }

    protected static function booted(): void
    {
        static::updating(function (self $asset): void {
            $protected = [
                'asset_code', 'branch_id', 'stock_location_id', 'custodian_user_id', 'status',
                'condition', 'maintenance_due_on', 'calibration_due_on',
            ];

            if (self::$projectionUpdateDepth === 0 && $asset->isDirty($protected)) {
                throw new LogicException('Equipment identity and custody projection require a ledger transition.');
            }
        });
        static::deleting(fn () => throw new LogicException('Equipment assets with evidence cannot be deleted.'));
    }
}
