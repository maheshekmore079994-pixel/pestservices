<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\FieldMode;
use App\Support\OrganizationAccess;
use App\Support\VisitRows;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->organizations()->doesntExist()) {
            return Inertia::render('dashboard', $this->emptyDashboard());
        }

        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);

        if (app(FieldMode::class)->isFieldUser($user)) {
            return $this->fieldHome($user, $organizationId, $branchIds, $access);
        }

        $isAdministrator = $access->isOrganizationAdministrator($user);
        $now = now();
        $appointments = Appointment::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds);
        $startOfTrend = $now->copy()->subDays(6)->startOfDay();
        $endOfTrend = $now->copy()->endOfDay();
        $trendAppointments = (clone $appointments)
            ->whereBetween('scheduled_start', [$startOfTrend, $endOfTrend])
            ->get(['scheduled_start', 'status'])
            ->groupBy(fn (Appointment $appointment): string => $appointment->scheduled_start->format('Y-m-d'));
        $visitTrend = collect(range(0, 6))->map(function (int $offset) use ($startOfTrend, $trendAppointments): array {
            $date = CarbonImmutable::instance($startOfTrend)->addDays($offset);
            $visits = $trendAppointments->get($date->format('Y-m-d'), collect());

            return [
                'date' => $date->toDateString(),
                'scheduled' => $visits->count(),
                'completed' => $visits->where('status', 'completed')->count(),
            ];
        })->values();
        $statusBreakdown = (clone $appointments)
            ->selectRaw('status, count(*) as aggregate')
            ->whereBetween('scheduled_start', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
            ->groupBy('status')
            ->orderByDesc('aggregate')
            ->get()
            ->map(fn (Appointment $appointment) => [
                'status' => $appointment->status,
                'count' => (int) $appointment->getAttribute('aggregate'),
            ])->values();

        $overdueVisits = (clone $appointments)
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->where('scheduled_end', '<', $now)
            ->count();
        $unassignedVisits = (clone $appointments)
            ->whereNull('assigned_to')
            ->whereNotIn('status', ['completed', 'cancelled'])
            ->whereBetween('scheduled_start', [$now, $now->copy()->addDays(7)])
            ->count();
        $expiredBatches = $access->allows($user, 'inventory.view')
            ? DB::table('product_batches')
                ->join('stock_balances', 'stock_balances.product_batch_id', '=', 'product_batches.id')
                ->join('stock_locations', 'stock_locations.id', '=', 'stock_balances.stock_location_id')
                ->where('product_batches.organization_id', $organizationId)
                ->whereIn('stock_locations.branch_id', $branchIds)
                ->where('stock_balances.quantity', '>', 0)
                ->whereDate('product_batches.expires_on', '<', $now->toDateString())
                ->distinct()
                ->count('product_batches.id')
            : 0;
        $legacyReview = $isAdministrator
            ? DB::table('barcode_tokens')
                ->where('organization_id', $organizationId)
                ->where('source_type', 'legacy_workbook')
                ->where('status', 'consumed')
                ->count()
            : 0;

        $attention = collect([
            ['key' => 'overdue', 'label' => 'Overdue visits', 'count' => $overdueVisits, 'href' => '/schedule?view=overdue', 'tone' => 'critical'],
            ['key' => 'unassigned', 'label' => 'Unassigned next 7 days', 'count' => $unassignedVisits, 'href' => '/schedule?view=unassigned', 'tone' => 'warning'],
            ['key' => 'expired', 'label' => 'Expired stock batches', 'count' => $expiredBatches, 'href' => '/inventory?expiry=expired', 'tone' => 'critical'],
        ])->filter(fn (array $item): bool => $item['count'] > 0)->values();
        $setupTasks = collect([
            ['key' => 'legacy-review', 'label' => 'Imported stickers to reconcile', 'count' => $legacyReview, 'href' => '/inventory?search=LEGACY-'],
        ])->filter(fn (array $item): bool => $item['count'] > 0)->values();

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
                    ->when(! $isAdministrator, fn ($query) => $query->whereHas('sites', fn ($query) => $query->whereIn('branch_id', $branchIds)))
                    ->count(),
                'visitsToday' => (clone $appointments)
                    ->whereBetween('scheduled_start', [$now->copy()->startOfDay(), $now->copy()->endOfDay()])
                    ->count(),
                'inProgress' => (clone $appointments)
                    ->whereIn('status', ['dispatched', 'en_route', 'arrived', 'in_progress'])
                    ->count(),
                'exceptions' => $overdueVisits + $unassignedVisits + $expiredBatches,
                'completedThisMonth' => (clone $appointments)
                    ->where('status', 'completed')
                    ->whereBetween('scheduled_start', [$now->copy()->startOfMonth(), $now->copy()->endOfMonth()])
                    ->count(),
                'unassignedNextSevenDays' => $unassignedVisits,
            ],
            'visitTrend' => $visitTrend,
            'statusBreakdown' => $statusBreakdown,
            'attention' => $attention,
            'team' => $access->allows($user, 'tracking.view') ? [
                'onDuty' => DB::table('duty_sessions')->where('organization_id', $organizationId)->where('status', 'on_duty')->whereNull('ended_at')
                    ->when(! $isAdministrator, fn ($query) => $query->whereIn('user_id', fn ($sub) => $sub->select('user_id')->from('branch_user')->whereIn('branch_id', $branchIds)))
                    ->distinct()->count('user_id'),
                'onVisit' => DB::table('service_visits')->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds)->where('status', 'in_progress')->distinct()->count('started_by'),
            ] : null,
            'setupTasks' => $setupTasks,
            'upcomingVisits' => $upcomingVisits,
            'hasOrganization' => true,
        ]);
    }

    /**
     * The technician home: today's assigned work first, then anything carried over,
     * then a quiet look at the week. No office metrics.
     *
     * @param  list<string>  $branchIds
     */
    private function fieldHome(User $user, string $organizationId, array $branchIds, OrganizationAccess $access): Response
    {
        $rows = app(VisitRows::class);
        $timezone = $user->preferred_timezone ?: config('app.timezone');
        $today = CarbonImmutable::now($timezone);
        $scope = WorkOrder::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->where('primary_technician_id', $user->id)
            ->whereIn('status', ['issued', 'in_progress', 'submitted', 'custody_reconciled', 'completed'])
            ->with($rows->visitRelations());
        $openStatuses = fn ($query) => $query->whereDoesntHave('serviceVisit')
            ->orWhereHas('serviceVisit', fn ($visit) => $visit->whereIn('status', ['in_progress', 'correction_required']));
        $todayOrders = (clone $scope)
            ->whereHas('appointment', fn ($query) => $query->whereBetween('scheduled_start', [$today->startOfDay()->utc(), $today->endOfDay()->utc()]))
            ->get()
            // Planned route order first (Day plan), then scheduled time for anything unplanned.
            ->sortBy(fn (WorkOrder $order) => [$order->appointment->route_sequence ?? PHP_INT_MAX, $order->appointment->scheduled_start->getTimestamp()])
            ->values();
        $carriedOver = (clone $scope)
            ->where($openStatuses)
            ->whereHas('appointment', fn ($query) => $query->where('scheduled_start', '<', $today->startOfDay()->utc()))
            ->get()
            ->sortBy(fn (WorkOrder $order) => $order->appointment->scheduled_start)
            ->values();
        $upcoming = (clone $scope)
            ->where($openStatuses)
            ->whereHas('appointment', fn ($query) => $query->whereBetween('scheduled_start', [$today->addDay()->startOfDay()->utc(), $today->addDays(7)->endOfDay()->utc()]))
            ->get()
            ->groupBy(fn (WorkOrder $order): string => $order->appointment->scheduled_start->setTimezone($timezone)->toDateString())
            ->map(fn ($orders, string $date): array => ['date' => $date, 'count' => $orders->count()])
            ->sortKeys()
            ->values();
        $openMaterials = DB::table('visit_material_allocations')
            ->join('work_orders', 'work_orders.id', '=', 'visit_material_allocations.work_order_id')
            ->where('work_orders.organization_id', $organizationId)
            ->where('work_orders.primary_technician_id', $user->id)
            ->whereIn('visit_material_allocations.status', ['open', 'issued'])
            ->count();

        return Inertia::render('dashboard/field', [
            'today' => $todayOrders->map(fn (WorkOrder $order) => $rows->visitRow($order))->values(),
            'carriedOver' => $carriedOver->map(fn (WorkOrder $order) => $rows->visitRow($order))->values(),
            'upcoming' => $upcoming,
            'counts' => [
                'done' => $todayOrders->filter(fn (WorkOrder $order) => in_array($order->getRelationValue('serviceVisit')?->status, ['submitted', 'reviewed', 'completed'], true))->count(),
                'total' => $todayOrders->count(),
                'openMaterials' => $openMaterials,
            ],
            'date' => $today->toDateString(),
            'permissions' => [
                'execute' => $access->allows($user, 'visits.execute.assigned'),
                'takeover' => $access->allows($user, 'visits.execute.takeover'),
                'review' => false,
                'complete' => false,
                'materials' => $access->allows($user, 'visit_materials.view'),
            ],
        ]);
    }

    /** @return array<string, mixed> */
    private function emptyDashboard(): array
    {
        return [
            'metrics' => [
                'activeClients' => 0,
                'visitsToday' => 0,
                'inProgress' => 0,
                'exceptions' => 0,
                'completedThisMonth' => 0,
                'unassignedNextSevenDays' => 0,
            ],
            'visitTrend' => [],
            'statusBreakdown' => [],
            'attention' => [],
            'team' => null,
            'setupTasks' => [],
            'upcomingVisits' => [],
            'hasOrganization' => false,
        ];
    }
}
