<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property string $branch_id
 * @property string|null $work_order_id
 * @property int $submitted_by
 * @property string $category
 * @property string $description
 * @property int $amount_minor
 * @property string $currency
 * @property Carbon $incurred_on
 * @property string $status
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon $created_at
 * @property User $submitter
 * @property Branch $branch
 * @property WorkOrder|null $workOrder
 * @property ExpenseDecision|null $decision
 */
class Expense extends Model
{
    use HasUlids;

    public const CATEGORIES = ['fuel', 'travel', 'materials', 'equipment', 'meals', 'tolls_parking', 'other'];

    private static int $projectionUpdateDepth = 0;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'incurred_on' => 'date'];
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

    /** @return BelongsTo<User, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<WorkOrder, $this> */
    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    /** @return HasOne<ExpenseDecision, $this> */
    public function decision(): HasOne
    {
        return $this->hasOne(ExpenseDecision::class);
    }

    protected static function booted(): void
    {
        static::updating(function (): void {
            if (self::$projectionUpdateDepth === 0) {
                throw new LogicException('Submitted expenses change only through an approval decision.');
            }
        });
        static::deleting(fn () => throw new LogicException('Expenses cannot be deleted; reject them instead.'));
    }
}
