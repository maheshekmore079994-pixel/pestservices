<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One SMS or WhatsApp message the system decided to send. Rows are created `queued`
 * and move to `sent`, `logged` (no gateway configured), `failed` or `skipped`.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $branch_id
 * @property string $channel
 * @property string $template
 * @property string $locale
 * @property string $recipient_type
 * @property string|null $recipient_id
 * @property string|null $recipient_name
 * @property string $to_phone
 * @property string $body
 * @property string $status
 * @property string|null $provider
 * @property string|null $provider_message_id
 * @property string|null $error
 * @property string|null $related_type
 * @property string|null $related_id
 * @property int|null $triggered_by
 * @property string $idempotency_key
 * @property int $attempts
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 */
class OutboundMessage extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'branch_id', 'channel', 'template', 'locale', 'recipient_type', 'recipient_id',
        'recipient_name', 'to_phone', 'body', 'status', 'provider', 'provider_message_id', 'error',
        'related_type', 'related_id', 'triggered_by', 'idempotency_key', 'attempts', 'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'sent_at' => 'datetime',
            'attempts' => 'integer',
            'triggered_by' => 'integer',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
