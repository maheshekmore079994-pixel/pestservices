<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property array<string, mixed>|null $evidence
 */
class ServiceVisitVersion extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'device_captured_at' => 'datetime', 'submitted_at' => 'datetime'];
    }

    /** @return BelongsTo<ServiceVisit, $this> */
    public function visit(): BelongsTo
    {
        return $this->belongsTo(ServiceVisit::class, 'service_visit_id');
    }

    /** @return BelongsTo<ServiceVisitVersion, $this> */
    public function previousVersion(): BelongsTo
    {
        return $this->belongsTo(self::class, 'previous_version_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Submitted service-visit versions are immutable.'));
        static::deleting(fn () => throw new LogicException('Submitted service-visit versions are immutable.'));
    }
}
