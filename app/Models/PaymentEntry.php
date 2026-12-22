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
 * Append-only payment and refund ledger. A refund never edits the payment it
 * reverses; it is a new row that points at the original.
 *
 * @property string $organization_id
 * @property string $branch_id
 * @property string $client_id
 * @property string $finance_document_id
 * @property string|null $reverses_payment_id
 * @property string $kind
 * @property string $receipt_number
 * @property int $amount_minor
 * @property string $currency
 * @property string $method
 * @property string|null $reference
 * @property string|null $reason
 * @property Carbon $received_at
 * @property int $received_by
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property array<string, mixed>|null $metadata
 * @property Carbon $created_at
 * @property FinanceDocument $document
 * @property User $receiver
 * @property PaymentEntry|null $reverses
 * @property Collection<int, PaymentEntry> $refunds
 * @property CashDeclarationPayment|null $cashDeclaration
 */
class PaymentEntry extends Model
{
    use HasUlids;

    public const METHODS = ['cash', 'upi', 'bank_transfer', 'card', 'cheque'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'received_at' => 'datetime', 'created_at' => 'datetime', 'metadata' => 'array'];
    }

    /** @return BelongsTo<FinanceDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(FinanceDocument::class, 'finance_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** @return BelongsTo<PaymentEntry, $this> */
    public function reverses(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reverses_payment_id');
    }

    /** @return HasMany<PaymentEntry, $this> */
    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'reverses_payment_id');
    }

    /** @return HasOne<CashDeclarationPayment, $this> */
    public function cashDeclaration(): HasOne
    {
        return $this->hasOne(CashDeclarationPayment::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $entry): void {
            $entry->created_at ??= Carbon::now();
        });
        static::updating(fn () => throw new LogicException('Payment entries are append-only; record a refund instead.'));
        static::deleting(fn () => throw new LogicException('Payment entries are append-only.'));
    }
}
