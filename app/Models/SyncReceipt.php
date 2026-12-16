<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only record of every offline command a device replayed, whatever
 * the outcome. The same command id always yields the same receipt.
 *
 * @property string $organization_id
 * @property int $user_id
 * @property string $device_registration_id
 * @property string $command_id
 * @property string $command_type
 * @property string $status
 * @property string|null $message
 * @property string|null $result_type
 * @property string|null $result_id
 * @property string $request_fingerprint
 * @property Carbon|null $device_captured_at
 * @property Carbon|null $device_queued_at
 * @property Carbon $received_at
 * @property Carbon $processed_at
 * @property array<string, mixed>|null $metadata
 */
class SyncReceipt extends Model
{
    use HasUlids;

    public const STATUSES = ['applied', 'duplicate', 'rejected', 'conflict'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'device_captured_at' => 'datetime',
            'device_queued_at' => 'datetime',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /** @return BelongsTo<DeviceRegistration, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(DeviceRegistration::class, 'device_registration_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Sync receipts are append-only.'));
        static::deleting(fn () => throw new LogicException('Sync receipts are append-only.'));
    }
}
