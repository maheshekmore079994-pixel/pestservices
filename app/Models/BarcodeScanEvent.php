<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class BarcodeScanEvent extends Model
{
    use HasUlids;

    protected $guarded = [];

    /** @return BelongsTo<BarcodeScanEvent, $this> */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    protected function casts(): array
    {
        return ['device_captured_at' => 'datetime', 'occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Barcode scan events are append-only.'));
        static::deleting(fn () => throw new LogicException('Barcode scan events are append-only.'));
    }
}
