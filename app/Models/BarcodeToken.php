<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $organization_id
 * @property string $product_id
 * @property string|null $product_batch_id
 * @property string $status
 * @property int|null $assigned_to
 * @property Carbon|null $consumed_at
 */
class BarcodeToken extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'product_id', 'product_batch_id', 'code', 'quantity', 'unit_code',
        'status', 'assigned_to', 'source_type', 'source_id', 'last_scanned_at', 'consumed_at', 'metadata',
    ];

    protected function casts(): array
    {
        return ['last_scanned_at' => 'datetime', 'consumed_at' => 'datetime', 'metadata' => 'array'];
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
}
