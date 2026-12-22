<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * @property string $organization_id
 * @property string $cash_declaration_id
 * @property string $payment_entry_id
 * @property Carbon $created_at
 * @property CashDeclaration $declaration
 * @property PaymentEntry $payment
 */
class CashDeclarationPayment extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    /** @return BelongsTo<CashDeclaration, $this> */
    public function declaration(): BelongsTo
    {
        return $this->belongsTo(CashDeclaration::class, 'cash_declaration_id');
    }

    /** @return BelongsTo<PaymentEntry, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(PaymentEntry::class, 'payment_entry_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $row): void {
            $row->created_at ??= Carbon::now();
        });
        static::updating(fn () => throw new LogicException('Cash declaration links are append-only.'));
        static::deleting(fn () => throw new LogicException('Cash declaration links are append-only.'));
    }
}
