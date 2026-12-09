<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** @property array<string, mixed>|null $metadata */
class ServiceVisitEvent extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['device_captured_at' => 'datetime', 'occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    /** @return BelongsTo<ServiceVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class, 'service_visit_id');
    }

    /** @return BelongsTo<ServiceVisitVersion, $this> */
    public function version(): BelongsTo
    {
        return $this->belongsTo(ServiceVisitVersion::class, 'service_visit_version_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Service-visit events are append-only.'));
        static::deleting(fn () => throw new LogicException('Service-visit events are append-only.'));
    }
}
