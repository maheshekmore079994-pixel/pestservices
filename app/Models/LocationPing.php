<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A single device position. Telemetry, not evidence: pings expire after the
 * configured retention. The positions that matter to a visit are copied into
 * the visit's immutable event metadata when the visit starts and finishes.
 *
 * @property string $id
 * @property string $organization_id
 * @property int $user_id
 * @property string|null $duty_session_id
 * @property string|null $service_visit_id
 * @property string $source
 * @property string $latitude
 * @property string $longitude
 * @property string|null $accuracy_m
 * @property string|null $speed_mps
 * @property Carbon $captured_at
 * @property Carbon $received_at
 */
class LocationPing extends Model
{
    use HasUlids;

    public const SOURCES = ['ping', 'clock_on', 'clock_off', 'visit_start', 'visit_submit'];

    public $timestamps = false;

    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['captured_at' => 'datetime', 'received_at' => 'datetime'];
    }

    /** @return BelongsTo<DutySession, $this> */
    public function session(): BelongsTo
    {
        return $this->belongsTo(DutySession::class, 'duty_session_id');
    }
}
