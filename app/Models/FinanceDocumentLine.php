<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property string $organization_id
 * @property string $finance_document_id
 * @property int $position
 * @property string $description
 * @property string $quantity
 * @property string $unit_code
 * @property int $unit_price_minor
 * @property int $tax_rate_bp
 * @property int $line_subtotal_minor
 * @property int $line_tax_minor
 * @property int $line_total_minor
 * @property string|null $source_type
 * @property string|null $source_id
 * @property FinanceDocument $document
 */
class FinanceDocumentLine extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'position' => 'integer', 'quantity' => 'decimal:4', 'unit_price_minor' => 'integer', 'tax_rate_bp' => 'integer',
            'line_subtotal_minor' => 'integer', 'line_tax_minor' => 'integer', 'line_total_minor' => 'integer',
        ];
    }

    /** @return BelongsTo<FinanceDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(FinanceDocument::class, 'finance_document_id');
    }

    protected static function booted(): void
    {
        $frozen = function (self $line): void {
            $status = FinanceDocument::query()->whereKey($line->finance_document_id)->value('status');

            if ($status !== null && $status !== 'draft') {
                throw new LogicException('Lines of a posted finance document are frozen.');
            }
        };
        static::creating($frozen);
        static::updating($frozen);
        static::deleting($frozen);
    }
}
