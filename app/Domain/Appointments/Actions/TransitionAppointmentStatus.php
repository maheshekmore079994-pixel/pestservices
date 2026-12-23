<?php

namespace App\Domain\Appointments\Actions;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Domain\Messaging\Actions\AppointmentNotifier;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransitionAppointmentStatus
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'scheduled' => ['dispatched', 'cancelled'],
        'dispatched' => ['scheduled', 'en_route', 'cancelled'],
        'en_route' => ['arrived', 'cancelled'],
        'arrived' => ['in_progress', 'cancelled'],
        'in_progress' => ['cancelled'],
        'completed' => [],
        'cancelled' => [],
    ];

    public function __construct(private readonly RecordAuditEvent $audit, private readonly AppointmentNotifier $notifier) {}

    public function handle(Request $request, Appointment $appointment, string $toStatus, ?string $reason = null): Appointment
    {
        return DB::transaction(function () use ($request, $appointment, $toStatus, $reason): Appointment {
            /** @var Appointment $locked */
            $locked = Appointment::query()->lockForUpdate()->findOrFail($appointment->id);
            $fromStatus = $locked->status;

            if ($fromStatus === $toStatus) {
                return $locked;
            }

            if (! in_array($toStatus, self::TRANSITIONS[$fromStatus] ?? [], true)) {
                throw ValidationException::withMessages(['status' => "Cannot move an appointment from {$fromStatus} to {$toStatus}."]);
            }

            $locked->forceFill([
                'status' => $toStatus,
                'cancelled_at' => $toStatus === 'cancelled' ? now() : null,
            ])->save();

            AppointmentStatusHistory::create([
                'organization_id' => $locked->organization_id,
                'appointment_id' => $locked->id,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'reason' => $reason,
                'actor_id' => $request->user()?->id,
                'occurred_at' => now(),
                'metadata' => ['source' => 'web'],
            ]);

            $this->audit->handle($request, $locked->organization_id, 'appointment.status_changed', $locked, [
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'reason' => $reason,
            ]);

            if ($toStatus === 'en_route') {
                $this->notifier->enRoute($locked, $request->user()?->id);
            } elseif ($toStatus === 'cancelled') {
                $this->notifier->cancelled($locked, $request->user()?->id);
            }

            return $locked;
        });
    }
}
