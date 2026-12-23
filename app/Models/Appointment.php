<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property Carbon $scheduled_start
 * @property Carbon $scheduled_end
 * @property Carbon|null $cancelled_at
 * @property int|null $route_sequence
 * @property Carbon|null $route_planned_at
 * @property-read Client $client
 * @property-read ServiceSite $site
 * @property-read Branch $branch
 * @property-read User|null $assignee
 */
class Appointment extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id', 'branch_id', 'client_id', 'service_site_id', 'appointment_number',
        'status', 'scheduled_start', 'scheduled_end', 'timezone', 'service_type', 'priority',
        'instructions', 'assigned_to', 'created_by', 'cancelled_at',
        'route_sequence', 'route_planned_at', 'route_planned_by',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start' => 'datetime',
            'scheduled_end' => 'datetime',
            'cancelled_at' => 'datetime',
            'route_planned_at' => 'datetime',
            'route_sequence' => 'integer',
        ];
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

    /** @return BelongsTo<ServiceSite, $this> */
    public function site(): BelongsTo
    {
        return $this->belongsTo(ServiceSite::class, 'service_site_id');
    }

    /** @return BelongsTo<User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return HasMany<WorkOrder, $this> */
    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class);
    }
}
