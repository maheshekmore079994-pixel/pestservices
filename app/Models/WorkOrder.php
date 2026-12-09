<?php

namespace App\Models;

use Closure;
use DomainException;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * @property string $organization_id
 * @property string $branch_id
 * @property string $appointment_id
 * @property string $work_order_number
 * @property string $status
 * @property int $primary_technician_id
 * @property string $document_mode
 * @property list<string> $required_document_types
 * @property array<string, mixed> $appointment_snapshot
 * @property string $snapshot_hash
 * @property Carbon|null $issued_at
 * @property Carbon|null $started_at
 * @property Carbon|null $submitted_at
 * @property Carbon|null $custody_reconciled_at
 * @property Appointment $appointment
 * @property Branch $branch
 * @property User $primaryTechnician
 * @property ServiceVisit|null $serviceVisit
 */
class WorkOrder extends Model
{
    use HasUlids;

    private static int $projectionUpdateDepth = 0;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'required_document_types' => 'array',
            'appointment_snapshot' => 'array',
            'issued_at' => 'datetime',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'custody_reconciled_at' => 'datetime',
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

    /** @return BelongsTo<Appointment, $this> */
    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function primaryTechnician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'primary_technician_id');
    }

    /** @return HasMany<WorkOrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(WorkOrderEvent::class);
    }

    /** @return HasMany<JobDocument, $this> */
    public function jobDocuments(): HasMany
    {
        return $this->hasMany(JobDocument::class);
    }

    /** @return HasMany<VisitMaterialAllocation, $this> */
    public function materialAllocations(): HasMany
    {
        return $this->hasMany(VisitMaterialAllocation::class);
    }

    /** @return HasOne<ServiceVisit, $this> */
    public function serviceVisit(): HasOne
    {
        return $this->hasOne(ServiceVisit::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $workOrder): void {
            $appointment = Appointment::query()
                ->where('organization_id', $workOrder->organization_id)
                ->where('branch_id', $workOrder->branch_id)
                ->whereKey($workOrder->appointment_id)
                ->first();

            if ($appointment === null || $appointment->assigned_to !== $workOrder->primary_technician_id) {
                throw new DomainException('The work order must match its appointment, branch, and assigned technician.');
            }

            $technicianIsActive = DB::table('organization_user')
                ->join('branch_user', function ($join) use ($workOrder): void {
                    $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                        ->where('branch_user.branch_id', '=', $workOrder->branch_id);
                })
                ->where('organization_user.organization_id', $workOrder->organization_id)
                ->where('organization_user.user_id', $workOrder->primary_technician_id)
                ->where('organization_user.status', 'active')
                ->exists();

            if (! $technicianIsActive) {
                throw new DomainException('The primary technician must be active in the work-order branch.');
            }
        });
        static::updating(function (): void {
            if (self::$projectionUpdateDepth === 0) {
                throw new LogicException('Work-order projections can change only through lifecycle commands.');
            }
        });
        static::deleting(fn () => throw new LogicException('Work orders cannot be hard-deleted.'));
    }
}
