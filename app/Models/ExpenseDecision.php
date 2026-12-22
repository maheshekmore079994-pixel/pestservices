<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property string $expense_id
 * @property string $decision
 * @property int $decided_by
 * @property string $reason
 * @property Carbon $decided_at
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon $created_at
 * @property Expense $expense
 * @property User $decider
 */
class ExpenseDecision extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<Expense, $this> */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    protected static function booted(): void
    {
        static::creating(function (self $decision): void {
            $decision->created_at ??= Carbon::now();
        });
        static::updating(fn () => throw new LogicException('Expense decisions are append-only.'));
        static::deleting(fn () => throw new LogicException('Expense decisions are append-only.'));
    }
}
