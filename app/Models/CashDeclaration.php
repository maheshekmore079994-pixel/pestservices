<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A technician's declaration of the cash they are handing in. The cashier's
 * count is a separate ledger row so neither side can rewrite the other.
 *
 * @property string $organization_id
 * @property string $branch_id
 * @property int $declared_by
 * @property int $expected_minor
 * @property int $declared_minor
 * @property string $currency
 * @property int $payment_count
 * @property string|null $note
 * @property Carbon $declared_at
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon $created_at
 * @property User $declarer
 * @property Branch $branch
 * @property CashSettlement|null $settlement
 * @property Collection<int, CashDeclarationPayment> $payments
 */
class CashDeclaration extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expected_minor' => 'integer', 'declared_minor' => 'integer', 'payment_count' => 'integer', 'declared_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<User, $this> */
    public function declarer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'declared_by');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasOne<CashSettlement, $this> */
    public function settlement(): HasOne
    {
        return $this->hasOne(CashSettlement::class);
    }

    /** @return HasMany<CashDeclarationPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(CashDeclarationPayment::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $declaration): void {
            $declaration->created_at ??= Carbon::now();
        });
        static::updating(fn () => throw new LogicException('Cash declarations are append-only.'));
        static::deleting(fn () => throw new LogicException('Cash declarations are append-only.'));
    }
}
