<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class StockLocation extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'branch_id', 'type', 'code', 'name', 'custodian_user_id', 'is_active',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
