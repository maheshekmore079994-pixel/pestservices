<?php

namespace App\Domain\Appointments\Actions;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Orders one technician's stops for one day.
 *
 * The order is advice for the phone ("go here first"), not a schedule change: scheduled times,
 * statuses and assignments are untouched. Suggestions use straight-line nearest-neighbour from
 * the earliest stop; sites without a map pin keep their time order at the end.
 */
class PlanRoute
{
    /** Statuses that still have a stop ahead of them. */
    private const PLANNABLE = ['scheduled', 'dispatched', 'en_route', 'arrived', 'in_progress'];

    public function __construct(private readonly RecordAuditEvent $audit) {}

    /**
     * @param  list<string>  $branchIds
     * @return Collection<int, Appointment>
     */
    public function dayAppointments(string $organizationId, array $branchIds, int $technicianId, CarbonImmutable $day): Collection
    {
        return Appointment::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->where('assigned_to', $technicianId)
            ->whereBetween('scheduled_start', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])
            ->whereIn('status', self::PLANNABLE)
            ->with(['client:id,name,code,phone', 'site:id,name,code,address_line_1,address_line_2,city,postal_code,latitude,longitude,phone', 'branch:id,name,code'])
            ->orderByRaw('case when route_sequence is null then 1 else 0 end')
            ->orderBy('route_sequence')
            ->orderBy('scheduled_start')
            ->orderBy('id')
            ->get();
    }

    /**
     * Nearest-neighbour order starting from the earliest scheduled stop.
     *
     * @param  Collection<int, Appointment>  $appointments
     * @return list<string>
     */
    public function suggest(Collection $appointments): array
    {
        $byTime = $appointments->sortBy(fn (Appointment $appointment) => [$appointment->scheduled_start->getTimestamp(), $appointment->id])->values();
        $pinned = $byTime->filter(fn (Appointment $appointment): bool => $this->hasPin($appointment))->values()->all();
        $unpinned = $byTime->reject(fn (Appointment $appointment): bool => $this->hasPin($appointment))->values();

        $order = [];
        $current = array_shift($pinned);

        while ($current !== null) {
            $order[] = $current->id;
            if ($pinned === []) {
                break;
            }
            usort($pinned, fn (Appointment $a, Appointment $b): int => $this->distanceKm($current, $a) <=> $this->distanceKm($current, $b)
                ?: $a->scheduled_start->getTimestamp() <=> $b->scheduled_start->getTimestamp());
            $current = array_shift($pinned);
        }

        foreach ($unpinned as $appointment) {
            $order[] = $appointment->id;
        }

        return $order;
    }

    /**
     * Persists an order. Every plannable stop of that technician-day must appear exactly once.
     *
     * @param  list<string>  $branchIds
     * @param  list<string>  $orderedIds
     * @return Collection<int, Appointment>
     */
    public function apply(Request $request, string $organizationId, array $branchIds, User $technician, CarbonImmutable $day, array $orderedIds): Collection
    {
        return DB::transaction(function () use ($request, $organizationId, $branchIds, $technician, $day, $orderedIds): Collection {
            $appointments = $this->dayAppointments($organizationId, $branchIds, $technician->id, $day);
            $expected = $appointments->pluck('id')->sort()->values()->all();
            $given = collect($orderedIds)->unique()->sort()->values()->all();

            if ($expected !== $given) {
                throw ValidationException::withMessages(['order' => 'The stop list changed while you were planning. Reload the day and try again.']);
            }

            $now = now();
            foreach ($orderedIds as $index => $id) {
                Appointment::query()->whereKey($id)->update([
                    'route_sequence' => $index + 1,
                    'route_planned_at' => $now,
                    'route_planned_by' => $request->user()?->id,
                ]);
            }

            $this->audit->handle($request, $organizationId, 'appointments.route.planned', $technician, [
                'date' => $day->toDateString(),
                'technician_id' => $technician->id,
                'order' => $orderedIds,
            ]);

            return $this->dayAppointments($organizationId, $branchIds, $technician->id, $day);
        });
    }

    public function hasPin(Appointment $appointment): bool
    {
        return $appointment->site->latitude !== null && $appointment->site->longitude !== null;
    }

    /** Straight-line distance between two stops, or null when either has no pin. */
    public function legKm(Appointment $from, Appointment $to): ?float
    {
        if (! $this->hasPin($from) || ! $this->hasPin($to)) {
            return null;
        }

        return round($this->distanceKm($from, $to), 1);
    }

    private function distanceKm(Appointment $from, Appointment $to): float
    {
        $lat1 = deg2rad((float) $from->site->latitude);
        $lat2 = deg2rad((float) $to->site->latitude);
        $dLat = $lat2 - $lat1;
        $dLng = deg2rad((float) $to->site->longitude - (float) $from->site->longitude);
        $h = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLng / 2) ** 2;

        return 6371.0 * 2 * atan2(sqrt($h), sqrt(1 - $h));
    }
}
