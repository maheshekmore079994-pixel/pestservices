<?php

namespace App\Http\Controllers;

use App\Domain\Tracking\Actions\ManageDutySessions;
use App\Http\Requests\Tracking\ClockOffRequest;
use App\Http\Requests\Tracking\ClockOnRequest;
use App\Http\Requests\Tracking\RecordLocationPingsRequest;
use App\Models\DutySession;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Support\OrganizationAccess;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TrackingController extends Controller
{
    public function clockOn(ClockOnRequest $request, ManageDutySessions $sessions, OrganizationAccess $access): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $branchIds = $access->allowedBranchIds($user);
        $sessions->clockOn([
            ...$request->validated(),
            'organization_id' => $request->organizationId(),
            'actor_id' => (int) $user->id,
            'branch_id' => count($branchIds) === 1 ? $branchIds[0] : null,
        ]);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('You are on duty. Location is shared with the office until you end duty.')]);

        return back();
    }

    public function clockOff(ClockOffRequest $request, ManageDutySessions $sessions): RedirectResponse
    {
        try {
            $sessions->clockOff([...$request->validated(), 'organization_id' => $request->organizationId(), 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['duty' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Duty ended. Location sharing has stopped.')]);

        return back();
    }

    public function pings(RecordLocationPingsRequest $request, ManageDutySessions $sessions): JsonResponse
    {
        try {
            $result = $sessions->recordPings([...$request->validated(), 'organization_id' => $request->organizationId(), 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            return response()->json(['accepted' => 0, 'onDuty' => false, 'message' => $exception->getMessage()], 409);
        }

        return response()->json([
            'accepted' => $result['accepted'],
            'onDuty' => true,
            'session' => ['id' => $result['session']->id, 'pingCount' => $result['session']->ping_count, 'lastPingAt' => $result['session']->last_ping_at?->toIso8601String()],
        ]);
    }

    /** The office view: who is on duty, where they were last seen, and today's duty hours. */
    public function live(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'tracking.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $isAdministrator = $access->isOrganizationAdministrator($user);
        $timezone = $user->preferred_timezone ?: config('app.timezone');
        $startOfDay = CarbonImmutable::now($timezone)->startOfDay()->utc();
        $staleAfter = (int) config('naturepest.tracking.stale_after_minutes', 15);

        $memberIds = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->when(! $isAdministrator, fn ($query) => $query->whereIn('user_id', fn ($sub) => $sub
                ->select('user_id')->from('branch_user')->whereIn('branch_id', $branchIds)))
            ->pluck('user_id');
        $members = User::query()->whereIn('id', $memberIds)->orderBy('name')->get(['id', 'name', 'phone']);
        $sessions = DutySession::query()
            ->where('organization_id', $organizationId)
            ->whereIn('user_id', $memberIds)
            ->where(fn ($query) => $query->whereNull('ended_at')->orWhere('started_at', '>=', $startOfDay))
            ->orderByDesc('started_at')
            ->get()
            ->groupBy('user_id');
        $activeVisits = ServiceVisit::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'in_progress')
            ->whereIn('started_by', $memberIds)
            ->with(['workOrder:id,work_order_number,appointment_id', 'workOrder.appointment:id,client_id,service_site_id', 'workOrder.appointment.client:id,name', 'workOrder.appointment.site:id,name,city'])
            ->get()
            ->keyBy('started_by');

        $rows = $members->map(function (User $member) use ($sessions, $activeVisits, $staleAfter): array {
            /** @var Collection<int, DutySession> $own */
            $own = $sessions->get($member->id, collect());
            $open = $own->first(fn (DutySession $session) => $session->isOpen());
            $todayMinutes = (int) $own->sum(fn (DutySession $session): int => (int) $session->started_at->diffInMinutes($session->ended_at ?? now()));
            $visit = $activeVisits->get($member->id);
            $lastPing = $open?->last_ping_at;

            return [
                'id' => $member->id,
                'name' => $member->name,
                'phone' => $member->phone,
                'onDuty' => $open !== null,
                'since' => $open?->started_at->toIso8601String(),
                'lastSeenAt' => $lastPing?->toIso8601String(),
                'stale' => $lastPing !== null && $lastPing->lessThan(now()->subMinutes($staleAfter)),
                'latitude' => $open?->last_latitude === null ? null : (float) $open->last_latitude,
                'longitude' => $open?->last_longitude === null ? null : (float) $open->last_longitude,
                'accuracyM' => $open?->last_accuracy_m === null ? null : (float) $open->last_accuracy_m,
                'pingCount' => $open === null ? 0 : $open->ping_count,
                'todayMinutes' => $todayMinutes,
                'sessions' => $own->map(fn (DutySession $session): array => [
                    'id' => $session->id,
                    'startedAt' => $session->started_at->toIso8601String(),
                    'endedAt' => $session->ended_at?->toIso8601String(),
                    'pingCount' => $session->ping_count,
                ])->values()->all(),
                'currentVisit' => $visit === null ? null : [
                    'id' => $visit->id,
                    'number' => $visit->workOrder->work_order_number,
                    'client' => $visit->workOrder->appointment->client->name,
                    'site' => $visit->workOrder->appointment->site->name,
                    'city' => $visit->workOrder->appointment->site->city,
                    'startedAt' => $visit->started_at->toIso8601String(),
                ],
            ];
        })->sortBy([['onDuty', 'desc'], ['name', 'asc']])->values();

        return Inertia::render('team/live', [
            'staff' => $rows,
            'summary' => [
                'onDuty' => $rows->where('onDuty', true)->count(),
                'total' => $rows->count(),
                'onVisit' => $rows->whereNotNull('currentVisit')->count(),
                'staleAfterMinutes' => $staleAfter,
            ],
            'generatedAt' => now()->toIso8601String(),
        ]);
    }
}
