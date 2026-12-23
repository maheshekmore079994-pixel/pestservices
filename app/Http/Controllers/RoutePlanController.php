<?php

namespace App\Http\Controllers;

use App\Domain\Appointments\Actions\PlanRoute;
use App\Http\Requests\Appointments\PlanRouteRequest;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Day plan": the order in which one technician should take the day's stops.
 */
class RoutePlanController extends Controller
{
    public function __construct(private readonly PlanRoute $planner) {}

    public function index(Request $request, OrganizationAccess $access): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->organizations()->doesntExist()) {
            return to_route('organization.setup');
        }

        abort_unless($access->allows($user, 'appointments.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $organization = Organization::query()->findOrFail($organizationId);
        $timezone = $organization->timezone;

        $technicians = User::query()
            ->whereHas('organizations', fn ($query) => $query->where('organizations.id', $organizationId))
            ->whereHas('branches', fn ($query) => $query->whereIn('branches.id', $branchIds))
            ->orderBy('name')
            ->get(['users.id', 'users.name']);
        $technicianIds = $technicians->pluck('id')->map(fn ($id): int => (int) $id)->all();

        $filters = $request->validate([
            'technician_id' => ['nullable', 'integer', Rule::in($technicianIds)],
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $day = CarbonImmutable::parse($filters['date'] ?? CarbonImmutable::now($timezone)->toDateString(), $timezone);
        $technicianId = isset($filters['technician_id']) ? (int) $filters['technician_id'] : null;

        $counts = Appointment::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->whereIn('assigned_to', $technicianIds)
            ->whereBetween('scheduled_start', [$day->startOfDay()->utc(), $day->endOfDay()->utc()])
            ->whereIn('status', ['scheduled', 'dispatched', 'en_route', 'arrived', 'in_progress'])
            ->select('assigned_to', DB::raw('count(*) as aggregate'))
            ->groupBy('assigned_to')
            ->pluck('aggregate', 'assigned_to');

        if ($technicianId === null) {
            $fallback = $technicians->first();
            $technicianId = (int) ($counts->keys()->first() ?? ($fallback instanceof User ? $fallback->id : 0));
        }

        $stops = $technicianId > 0
            ? $this->planner->dayAppointments($organizationId, $branchIds, $technicianId, $day)
            : new Collection;
        $planned = $stops->every(fn (Appointment $appointment): bool => $appointment->route_sequence !== null) && $stops->isNotEmpty();

        $rows = [];
        $totalKm = 0.0;
        $unknownLegs = 0;
        foreach ($stops->values() as $index => $appointment) {
            $next = $stops->get($index + 1);
            $leg = $next === null ? null : $this->planner->legKm($appointment, $next);
            if ($next !== null && $leg === null) {
                $unknownLegs++;
            }
            $totalKm += $leg ?? 0.0;
            $site = $appointment->site;
            $rows[] = [
                'id' => $appointment->id,
                'number' => $appointment->appointment_number,
                'status' => $appointment->status,
                'sequence' => $appointment->route_sequence,
                'position' => $index + 1,
                'scheduledStart' => $appointment->scheduled_start->toIso8601String(),
                'scheduledEnd' => $appointment->scheduled_end->toIso8601String(),
                'serviceType' => $appointment->service_type,
                'priority' => $appointment->priority,
                'client' => ['name' => $appointment->client->name, 'phone' => $appointment->client->phone],
                'site' => [
                    'name' => $site->name,
                    'address' => implode(', ', array_filter([$site->address_line_1, $site->address_line_2, $site->city, $site->postal_code])),
                    'latitude' => $site->latitude === null ? null : (float) $site->latitude,
                    'longitude' => $site->longitude === null ? null : (float) $site->longitude,
                ],
                'legKm' => $leg,
            ];
        }

        return Inertia::render('appointments/route', [
            'date' => $day->toDateString(),
            'technicianId' => $technicianId > 0 ? $technicianId : null,
            'technicians' => $technicians->map(fn (User $technician) => [
                'id' => $technician->id,
                'name' => $technician->name,
                'stops' => (int) ($counts->get($technician->id) ?? 0),
            ])->values(),
            'stops' => $rows,
            'summary' => [
                'stops' => count($rows),
                'planned' => $planned,
                'approxKm' => round($totalKm, 1),
                'unknownLegs' => $unknownLegs,
                'withoutPin' => $stops->reject(fn (Appointment $appointment): bool => $this->planner->hasPin($appointment))->count(),
            ],
            'permissions' => ['plan' => $access->allows($user, 'appointments.update')],
        ]);
    }

    public function suggest(PlanRouteRequest $request, OrganizationAccess $access): RedirectResponse
    {
        [$technician, $day, $organizationId, $branchIds] = $this->context($request, $access);
        $order = $this->planner->suggest($this->planner->dayAppointments($organizationId, $branchIds, $technician->id, $day));

        if ($order !== []) {
            $this->planner->apply($request, $organizationId, $branchIds, $technician, $day, $order);
        }

        return $this->back($technician, $day)->with('success', 'Stops ordered by nearest site. Adjust with the arrows if the technician knows better.');
    }

    public function update(PlanRouteRequest $request, OrganizationAccess $access): RedirectResponse
    {
        [$technician, $day, $organizationId, $branchIds] = $this->context($request, $access);
        /** @var list<string> $order */
        $order = $request->validated('order', []);
        $this->planner->apply($request, $organizationId, $branchIds, $technician, $day, $order);

        return $this->back($technician, $day)->with('success', 'Order saved. The technician sees it on My day.');
    }

    /** @return array{0: User, 1: CarbonImmutable, 2: string, 3: list<string>} */
    private function context(PlanRouteRequest $request, OrganizationAccess $access): array
    {
        /** @var User $user */
        $user = $request->user();
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $organization = Organization::query()->findOrFail($organizationId);

        $technician = User::query()
            ->whereKey((int) $request->validated('technician_id'))
            ->whereHas('organizations', fn ($query) => $query->where('organizations.id', $organizationId))
            ->whereHas('branches', fn ($query) => $query->whereIn('branches.id', $branchIds))
            ->firstOrFail();
        $day = CarbonImmutable::parse((string) $request->validated('date'), $organization->timezone);

        return [$technician, $day, $organizationId, $branchIds];
    }

    private function back(User $technician, CarbonImmutable $day): RedirectResponse
    {
        return to_route('appointments.route', ['technician_id' => $technician->id, 'date' => $day->toDateString()]);
    }
}
