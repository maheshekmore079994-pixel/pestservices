<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

class EquipmentAsset extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'branch_id', 'stock_location_id', 'asset_code', 'name', 'category',
        'serial_number', 'status', 'condition', 'custodian_user_id', 'maintenance_due_on',
        'calibration_due_on', 'metadata',
    ];

    protected function casts(): array
    {
        return ['maintenance_due_on' => 'date', 'calibration_due_on' => 'date', 'metadata' => 'array'];
    }
}
