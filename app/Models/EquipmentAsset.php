<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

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

    /** @return HasMany<EquipmentCustodyEvent, $this> */
    public function custodyEvents(): HasMany
    {
        return $this->hasMany(EquipmentCustodyEvent::class);
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Equipment assets with evidence cannot be deleted.'));
    }
}
