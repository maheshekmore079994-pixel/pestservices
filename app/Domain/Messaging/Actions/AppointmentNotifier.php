<?php

namespace App\Domain\Messaging\Actions;

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * The messages the schedule sends. Each method is safe to call from inside a transaction:
 * delivery is queued after commit, and switched-off events are silently ignored.
 */
class AppointmentNotifier
{
    public function __construct(private readonly QueueMessage $queue) {}

    public function scheduled(Appointment $appointment, ?int $actorId): void
    {
        $this->toClient($appointment, 'appointment.scheduled', $actorId, $appointment->scheduled_start->getTimestamp());
    }

    public function rescheduled(Appointment $appointment, ?int $actorId): void
    {
        $this->toClient($appointment, 'appointment.rescheduled', $actorId, $appointment->scheduled_start->getTimestamp());
    }

    public function cancelled(Appointment $appointment, ?int $actorId): void
    {
        $this->toClient($appointment, 'appointment.cancelled', $actorId, null);
    }

    public function enRoute(Appointment $appointment, ?int $actorId): void
    {
        $appointment->loadMissing('assignee');
        $technician = $appointment->assignee;
        $this->toClient($appointment, 'appointment.en_route', $actorId, 'en-route-'.now()->toDateString(), [
            'technician' => $technician instanceof User ? $technician->name : 'Our technician',
        ]);
    }

    public function assigned(Appointment $appointment, ?int $actorId): void
    {
        $appointment->loadMissing(['assignee', 'client', 'site']);
        $technician = $appointment->assignee;
        if (! $technician instanceof User || $technician->phone === null) {
            return;
        }
        $organization = Organization::query()->find($appointment->organization_id);
        if ($organization === null) {
            return;
        }

        $this->queue->handle(
            organization: $organization,
            template: 'appointment.assigned',
            phone: $technician->phone,
            vars: [...$this->vars($appointment, $organization), 'url' => rtrim((string) config('app.url'), '/').'/dashboard'],
            recipient: ['type' => 'staff', 'id' => (string) $technician->id, 'name' => $technician->name],
            related: $appointment,
            branchId: $appointment->branch_id,
            triggeredBy: $actorId,
            locale: $technician->locale,
            variant: 'assigned-'.$technician->id.'-'.$appointment->scheduled_start->getTimestamp(),
        );
    }

    /** @param array<string, string|int|float|null> $extra */
    private function toClient(Appointment $appointment, string $template, ?int $actorId, string|int|null $variant, array $extra = []): void
    {
        $appointment->loadMissing(['client', 'site']);
        $organization = Organization::query()->find($appointment->organization_id);
        if ($organization === null) {
            return;
        }

        $this->queue->handle(
            organization: $organization,
            template: $template,
            phone: $appointment->client->phone,
            vars: [...$this->vars($appointment, $organization), ...$extra],
            recipient: ['type' => 'client', 'id' => $appointment->client->id, 'name' => $appointment->client->contact_name ?: $appointment->client->name],
            related: $appointment,
            branchId: $appointment->branch_id,
            triggeredBy: $actorId,
            locale: $organization->default_locale,
            variant: $variant === null ? null : (string) $variant,
        );
    }

    /** @return array<string, string> */
    private function vars(Appointment $appointment, Organization $organization): array
    {
        $timezone = $appointment->timezone ?: $organization->timezone;
        $start = CarbonImmutable::instance($appointment->scheduled_start)->setTimezone($timezone);

        return [
            'service' => $appointment->service_type,
            'site' => $appointment->site->name,
            'client' => $appointment->client->name,
            'date' => $start->format('D j M'),
            'time' => $start->format('g:i A'),
            'number' => $appointment->appointment_number,
        ];
    }
}
