<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A browser or installed PWA instance that has replayed offline commands.
 * Projection record: last-seen and revocation state change; the receipts
 * it produced never do.
 *
 * @property string $organization_id
 * @property int $user_id
 * @property string $device_id
 * @property string|null $label
 * @property string|null $platform
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property int $batches_received
 * @property Carbon|null $revoked_at
 * @property int|null $revoked_by
 * @property string|null $revoked_reason
 * @property User $user
 */
class DeviceRegistration extends Model
{
    use HasUlids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
            'batches_received' => 'integer',
        ];
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SyncReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(SyncReceipt::class);
    }
}
