<?php

namespace App\Models;

use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class JobDocument extends Model
{
    use HasUlids;

    private static int $projectionUpdateDepth = 0;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['source_metadata' => 'array'];
    }

    public static function allowProjectionUpdate(Closure $callback): mixed
    {
        self::$projectionUpdateDepth++;

        try {
            return $callback();
        } finally {
            self::$projectionUpdateDepth--;
        }
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function custodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'custodian_user_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<JobDocumentCustodyEvent, $this> */
    public function custodyEvents(): HasMany
    {
        return $this->hasMany(JobDocumentCustodyEvent::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $document): void {
            if (! Branch::query()->where('organization_id', $document->organization_id)->whereKey($document->branch_id)->exists()) {
                throw new DomainException('Job documents must belong to a branch in the same organization.');
            }
        });
        static::updating(function (): void {
            if (self::$projectionUpdateDepth === 0) {
                throw new LogicException('Job-document projections can change only through custody commands.');
            }
        });
        static::deleting(fn () => throw new LogicException('Job documents cannot be hard-deleted.'));
    }
}
