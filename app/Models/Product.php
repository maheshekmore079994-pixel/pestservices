<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Product extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'sku', 'name', 'type', 'base_unit', 'requires_batch',
        'requires_expiry', 'status', 'metadata',
    ];

    protected function casts(): array
    {
        return [
            'requires_batch' => 'boolean',
            'requires_expiry' => 'boolean',
            'metadata' => 'array',
        ];
    }

    /** @return HasMany<ProductBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(ProductBatch::class);
    }

    /** @return HasMany<BarcodeToken, $this> */
    public function barcodeTokens(): HasMany
    {
        return $this->hasMany(BarcodeToken::class);
    }
}
