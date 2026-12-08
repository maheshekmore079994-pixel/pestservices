<?php

namespace App\Models;

use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * @property string $organization_id
 * @property string $branch_id
 * @property string $job_document_id
 * @property string|null $work_order_id
 * @property string $event_type
 * @property string|null $from_status
 * @property string $to_status
 * @property int|null $from_custodian_user_id
 * @property int|null $to_custodian_user_id
 * @property int $actor_id
 * @property string $reason
 * @property string $idempotency_key
 * @property string $request_fingerprint
 * @property Carbon|null $device_captured_at
 * @property Carbon|null $occurred_at
 * @property User $actor
 */
class JobDocumentCustodyEvent extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['device_captured_at' => 'datetime', 'occurred_at' => 'datetime', 'metadata' => 'array'];
    }

    /** @return BelongsTo<JobDocument, $this> */
    public function jobDocument(): BelongsTo
    {
        return $this->belongsTo(JobDocument::class);
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function fromCustodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'from_custodian_user_id');
    }

    /** @return BelongsTo<User, $this> */
    public function toCustodian(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_custodian_user_id');
    }

    protected static function booted(): void
    {
        static::creating(function (self $event): void {
            $document = JobDocument::query()
                ->where('organization_id', $event->organization_id)
                ->where('branch_id', $event->branch_id)
                ->whereKey($event->job_document_id)
                ->first();

            if ($document === null || ($event->work_order_id !== null && ! WorkOrder::query()
                ->where('organization_id', $event->organization_id)
                ->where('branch_id', $event->branch_id)
                ->whereKey($event->work_order_id)
                ->exists())) {
                throw new DomainException('Job-document custody references must match the organization and branch.');
            }

            foreach (['actor_id', 'from_custodian_user_id', 'to_custodian_user_id'] as $field) {
                $userId = $event->getAttribute($field);

                if ($userId !== null && ! DB::table('organization_user')
                    ->where('organization_id', $event->organization_id)
                    ->where('user_id', $userId)
                    ->when($field !== 'from_custodian_user_id', fn ($query) => $query->where('status', 'active'))
                    ->exists()) {
                    throw new DomainException('Job-document custody actors must belong to the same organization.');
                }
            }

            if ($event->to_custodian_user_id !== null && ! DB::table('branch_user')
                ->where('branch_id', $event->branch_id)
                ->where('user_id', $event->to_custodian_user_id)
                ->exists()) {
                throw new DomainException('The receiving custodian must belong to the same branch.');
            }
        });
        static::updating(fn () => throw new LogicException('Job-document custody events are append-only.'));
        static::deleting(fn () => throw new LogicException('Job-document custody events are append-only.'));
    }
}
