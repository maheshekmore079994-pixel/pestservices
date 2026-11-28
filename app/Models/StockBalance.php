<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/** @property string $quantity */
class StockBalance extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'product_id', 'product_batch_id', 'batch_key', 'stock_location_id', 'quantity',
    ];
}
