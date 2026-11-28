<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Client;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $user = $request->user();
        $organizationId = $user->current_organization_id;

        $hasMembership = $organizationId !== null
            && $user->organizations()->whereKey($organizationId)->exists();

        if (! $hasMembership) {
            return Inertia::render('dashboard', $this->emptyDashboard());
        }

        $now = now();
        $appointments = Appointment::query()->where('organization_id', $organizationId);

        $upcomingVisits = (clone $appointments)
            ->with(['client:id,name', 'site:id,name,city', 'assignee:id,name'])
            ->whereIn('status', ['scheduled', 'dispatched', 'en_route', 'arrived', 'in_progress'])
            ->whereBetween('scheduled_start', [$now, $now->copy()->addDays(7)])
            ->orderBy('scheduled_start')
            ->limit(6)
            ->get()
            ->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'number' => $appointment->appointment_number,
                'client' => $appointment->client->name,
                'site' => $appointment->site->name,
                'city' => $appointment->site->city,
                'serviceType' => $appointment->service_type,
                'status' => $appointment->status,
                'scheduledStart' => $appointment->scheduled_start->toIso8601String(),
                'technician' => $appointment->assignee?->name,
            ]);

        return Inertia::render('dashboard', [
            'metrics' => [
                'activeClients' => Client::query()
                    ->where('organization_id', $organizationId)
                    ->where('status', 'active')
                    ->count(),
                'visitsToday' => (clone $appointments)
                    ->whereBetween('scheduled_start', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])
                    ->count(),
                'inProgress' => (clone $appointments)
                    ->whereIn('status', ['dispatched', 'en_route', 'arrived', 'in_progress'])
                    ->count(),
                'exceptions' => 0,
            ],
            'upcomingVisits' => $upcomingVisits,
            'hasOrganization' => true,
        ]);
    }

    /** @return array<string, mixed> */
    private function emptyDashboard(): array
    {
        return [
            'metrics' => ['activeClients' => 0, 'visitsToday' => 0, 'inProgress' => 0, 'exceptions' => 0],
            'upcomingVisits' => [],
            'hasOrganization' => false,
        ];
    }
}
