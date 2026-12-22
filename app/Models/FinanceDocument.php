<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Estimates, invoices, and credit notes.
 *
 * A draft may be revised freely because nothing has been posted. Once a
 * document is issued its header and lines are frozen; only the settlement
 * projection (settled/balance/status/closed_at) moves, and only through the
 * payment and credit-note commands that write the underlying ledgers.
 *
 * @property string $organization_id
 * @property string $branch_id
 * @property string $client_id
 * @property string|null $work_order_id
 * @property string|null $reference_document_id
 * @property string $kind
 * @property string|null $number
 * @property string $status
 * @property string $currency
 * @property int $subtotal_minor
 * @property int $tax_minor
 * @property int $total_minor
 * @property int $settled_minor
 * @property int $balance_minor
 * @property string|null $notes
 * @property string|null $reason
 * @property Carbon|null $issued_on
 * @property Carbon|null $due_on
 * @property Carbon|null $valid_until
 * @property Carbon|null $issued_at
 * @property int|null $issued_by
 * @property Carbon|null $closed_at
 * @property int $created_by
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property Client $client
 * @property Branch $branch
 * @property WorkOrder|null $workOrder
 * @property FinanceDocument|null $reference
 * @property User $creator
 * @property User|null $issuer
 * @property Collection<int, FinanceDocumentLine> $lines
 * @property Collection<int, PaymentEntry> $payments
 * @property Collection<int, FinanceDocument> $creditNotes
 */
class FinanceDocument extends Model
{
    use HasUlids;

    public const KINDS = ['estimate', 'invoice', 'credit_note'];

    public const OPEN_INVOICE_STATUSES = ['issued', 'partially_paid'];

    public const POSTED_INVOICE_STATUSES = ['issued', 'partially_paid', 'paid', 'credited'];

    private static int $projectionUpdateDepth = 0;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'subtotal_minor' => 'integer', 'tax_minor' => 'integer', 'total_minor' => 'integer',
            'settled_minor' => 'integer', 'balance_minor' => 'integer',
            'issued_on' => 'date', 'due_on' => 'date', 'valid_until' => 'date',
            'issued_at' => 'datetime', 'closed_at' => 'datetime',
        ];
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

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isPosted(): bool
    {
        return ! in_array($this->status, ['draft', 'void'], true);
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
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

    /** @return BelongsTo<FinanceDocument, $this> */
    public function reference(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reference_document_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    /** @return HasMany<FinanceDocumentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(FinanceDocumentLine::class)->orderBy('position');
    }

    /** @return HasMany<PaymentEntry, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(PaymentEntry::class)->orderBy('received_at');
    }

    /** @return HasMany<FinanceDocument, $this> */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(self::class, 'reference_document_id')->where('kind', 'credit_note');
    }

    protected static function booted(): void
    {
        static::updating(function (self $document): void {
            if (self::$projectionUpdateDepth > 0) {
                return;
            }

            $original = $document->getOriginal('status');

            if ($original !== 'draft') {
                throw new LogicException('Posted finance documents are frozen; issue a credit note or a new document instead.');
            }
        });
        static::deleting(fn () => throw new LogicException('Finance documents cannot be deleted; discard a draft instead.'));
    }
}
