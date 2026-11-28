<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $manufactured_on
 * @property Carbon|null $expires_on
 */
class ProductBatch extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'product_id', 'lot_number', 'manufactured_on', 'expires_on',
        'status', 'quantity_received', 'unit_cost_minor', 'currency', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'manufactured_on' => 'date',
            'expires_on' => 'date',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
