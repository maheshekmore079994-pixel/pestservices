<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One stretch of time a staff member declared themselves on duty. Location is
 * shared only inside an open session; closing it stops sharing.
 *
 * @property string $id
 * @property string $organization_id
 * @property string|null $branch_id
 * @property int $user_id
 * @property string|null $device_id
 * @property string $status
 * @property Carbon $started_at
 * @property Carbon|null $ended_at
 * @property string|null $ended_reason
 * @property string|null $start_latitude
 * @property string|null $start_longitude
 * @property string|null $end_latitude
 * @property string|null $end_longitude
 * @property int $ping_count
 * @property Carbon|null $last_ping_at
 * @property string|null $last_latitude
 * @property string|null $last_longitude
 * @property string|null $last_accuracy_m
 */
class DutySession extends Model
{
    use HasUlids;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'last_ping_at' => 'datetime',
            'ping_count' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<LocationPing, $this> */
    public function pings(): HasMany
    {
        return $this->hasMany(LocationPing::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'on_duty' && $this->ended_at === null;
    }
}
