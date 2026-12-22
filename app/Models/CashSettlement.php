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
 * @property int $settled_by
 * @property int $counted_minor
 * @property int $variance_minor
 * @property string $currency
 * @property string|null $note
 * @property Carbon $settled_at
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon $created_at
 * @property CashDeclaration $declaration
 * @property User $settler
 */
class CashSettlement extends Model
{
    use HasUlids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['counted_minor' => 'integer', 'variance_minor' => 'integer', 'settled_at' => 'datetime', 'created_at' => 'datetime'];
    }

    /** @return BelongsTo<CashDeclaration, $this> */
    public function declaration(): BelongsTo
    {
        return $this->belongsTo(CashDeclaration::class, 'cash_declaration_id');
    }

    /** @return BelongsTo<User, $this> */
    public function settler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'settled_by');
    }

    protected static function booted(): void
    {
        static::creating(function (self $settlement): void {
            $settlement->created_at ??= Carbon::now();
        });
        static::updating(fn () => throw new LogicException('Cash settlements are append-only.'));
        static::deleting(fn () => throw new LogicException('Cash settlements are append-only.'));
    }
}
