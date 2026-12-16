<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property string $product_id
 * @property string|null $product_batch_id
 * @property string|null $from_location_id
 * @property string|null $to_location_id
 * @property string $movement_type
 * @property numeric-string $quantity
 * @property string $unit_code
 * @property string|null $reversal_of_id
 * @property Carbon $occurred_at
 */
class StockMovement extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Posted stock movements are append-only.'));
        static::deleting(fn () => throw new LogicException('Posted stock movements are append-only.'));
    }
}
