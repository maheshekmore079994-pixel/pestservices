<?php

namespace App\Http\Controllers;

use App\Domain\Appointments\Actions\TransitionAppointmentStatus;
use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Domain\Messaging\Actions\AppointmentNotifier;
use App\Http\Requests\Appointments\CancelAppointmentRequest;
use App\Http\Requests\Appointments\StoreAppointmentRequest;
use App\Http\Requests\Appointments\TransitionAppointmentRequest;
use App\Http\Requests\Appointments\UpdateAppointmentRequest;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\Client;
use App\Models\Organization;
use App\Models\ServiceSite;
use App\Models\User;
use App\Support\OrganizationAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AppointmentController extends Controller
{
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
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'scheduled', 'dispatched', 'en_route', 'arrived', 'in_progress', 'completed', 'cancelled'])],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'branch_id' => ['nullable', Rule::in($branchIds)],
        ]);
        $organization = Organization::query()->findOrFail($organizationId);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $dateFrom = $filters['date_from'] ?? null;
        $dateTo = $filters['date_to'] ?? null;
        $branchId = $filters['branch_id'] ?? null;

        $appointments = Appointment::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->when($search !== '', fn ($query) => $query->where(function ($query) use ($search): void {
                $query->where('appointment_number', 'like', "%{$search}%")
                    ->orWhere('service_type', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('site', fn ($query) => $query->where('name', 'like', "%{$search}%"));
            }))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when(is_string($branchId), fn ($query) => $query->where('branch_id', $branchId))
            ->when(is_string($dateFrom), fn ($query) => $query->where('scheduled_start', '>=', CarbonImmutable::parse($dateFrom, $organization->timezone)->startOfDay()->utc()))
            ->when(is_string($dateTo), fn ($query) => $query->where('scheduled_start', '<=', CarbonImmutable::parse($dateTo, $organization->timezone)->endOfDay()->utc()))
            ->with(['branch:id,name,code', 'client:id,name,code', 'site:id,name,city', 'assignee:id,name'])
            ->orderBy('scheduled_start')
            ->orderBy('id')
            ->paginate(25)
            ->withQueryString();

        $branches = DB::table('branches')->where('organization_id', $organizationId)->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(['id', 'name', 'code']);
        $clients = Client::query()->where('organization_id', $organizationId)->where('status', 'active')
            ->with(['sites' => fn ($query) => $query->where('status', 'active')->where(fn ($query) => $query->whereNull('branch_id')->orWhereIn('branch_id', $branchIds))->orderBy('name')])
            ->orderBy('name')->get(['id', 'name', 'code']);
        $technicians = User::query()
            ->whereHas('organizations', fn ($query) => $query->where('organizations.id', $organizationId))
            ->whereHas('branches', fn ($query) => $query->whereIn('branches.id', $branchIds))
            ->with(['branches' => fn ($query) => $query->whereIn('branches.id', $branchIds)->select('branches.id')])
            ->orderBy('name')->get(['users.id', 'users.name']);

        return Inertia::render('appointments/index', [
            'appointments' => [
                'data' => $appointments->getCollection()->map(fn (Appointment $appointment) => [
                    'id' => $appointment->id,
                    'number' => $appointment->appointment_number,
                    'status' => $appointment->status,
                    'scheduledStart' => $appointment->scheduled_start->toIso8601String(),
                    'scheduledEnd' => $appointment->scheduled_end->toIso8601String(),
                    'timezone' => $appointment->timezone,
                    'serviceType' => $appointment->service_type,
                    'priority' => $appointment->priority,
                    'instructions' => $appointment->instructions,
                    'routeSequence' => $appointment->route_sequence,
                    'branch' => ['id' => $appointment->branch->id, 'name' => $appointment->branch->name, 'code' => $appointment->branch->code],
                    'client' => ['id' => $appointment->client->id, 'name' => $appointment->client->name, 'code' => $appointment->client->code],
                    'site' => ['id' => $appointment->site->id, 'name' => $appointment->site->name, 'city' => $appointment->site->city],
                    'assignee' => $appointment->assignee === null ? null : ['id' => $appointment->assignee->id, 'name' => $appointment->assignee->name],
                ])->values(),
                'meta' => ['currentPage' => $appointments->currentPage(), 'lastPage' => $appointments->lastPage(), 'total' => $appointments->total(), 'from' => $appointments->firstItem(), 'to' => $appointments->lastItem()],
            ],
            'filters' => ['search' => $search, 'status' => $status, 'dateFrom' => $dateFrom, 'dateTo' => $dateTo, 'branchId' => $branchId],
            'options' => [
                'branches' => $branches->map(fn ($branch) => ['id' => $branch->id, 'name' => $branch->name, 'code' => $branch->code])->values(),
                'clients' => $clients->map(fn (Client $client) => ['id' => $client->id, 'name' => $client->name, 'code' => $client->code, 'sites' => $client->sites->map(fn (ServiceSite $site) => ['id' => $site->id, 'name' => $site->name, 'code' => $site->code, 'branchId' => $site->branch_id, 'city' => $site->city])->values()])->values(),
                'technicians' => $technicians->map(fn (User $technician) => ['id' => $technician->id, 'name' => $technician->name, 'branchIds' => $technician->branches->pluck('id')->values()])->values(),
            ],
            'permissions' => ['create' => $access->allows($user, 'appointments.create'), 'update' => $access->allows($user, 'appointments.update'), 'cancel' => $access->allows($user, 'appointments.cancel'), 'dispatch' => $access->allows($user, 'appointments.dispatch')],
        ]);
    }

    public function store(StoreAppointmentRequest $request, RecordAuditEvent $audit, AppointmentNotifier $notifier): RedirectResponse
    {
        $appointment = DB::transaction(function () use ($request, $audit, $notifier): Appointment {
            $appointment = Appointment::create([
                ...$request->appointmentAttributes(),
                'organization_id' => $request->organizationId(),
                'appointment_number' => $this->nextNumber($request->organizationId()),
                'status' => 'scheduled',
                'created_by' => $request->user()->id,
            ]);
            AppointmentStatusHistory::create(['organization_id' => $appointment->organization_id, 'appointment_id' => $appointment->id, 'from_status' => null, 'to_status' => 'scheduled', 'actor_id' => $request->user()->id, 'occurred_at' => now(), 'metadata' => ['source' => 'web']]);
            $audit->handle($request, $appointment->organization_id, 'appointment.created', $appointment, ['appointment_number' => $appointment->appointment_number, 'status' => 'scheduled']);
            $notifier->scheduled($appointment, $request->user()->id);
            if ($appointment->assigned_to !== null) {
                $notifier->assigned($appointment, $request->user()->id);
            }

            return $appointment;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Appointment {$appointment->appointment_number} scheduled."]);

        return to_route('appointments.index');
    }

    public function update(UpdateAppointmentRequest $request, string $appointment, RecordAuditEvent $audit, AppointmentNotifier $notifier): RedirectResponse
    {
        $record = $this->findScoped($request, $appointment);
        if ($record->workOrders()->where('status', '!=', 'cancelled')->exists()) {
            throw new ConflictHttpException('Cancel the active work order before changing its frozen appointment.');
        }
        if (! in_array($record->status, ['scheduled', 'dispatched'], true)) {
            throw new ConflictHttpException('An appointment cannot be edited after field work has started.');
        }
        DB::transaction(function () use ($request, $record, $audit, $notifier): void {
            $record->fill($request->appointmentAttributes());
            $changed = array_keys($record->getDirty());
            $record->save();
            $audit->handle($request, $record->organization_id, 'appointment.updated', $record, ['changed_fields' => $changed]);
            if (in_array('scheduled_start', $changed, true)) {
                $notifier->rescheduled($record, $request->user()->id);
            }
            if (in_array('assigned_to', $changed, true) && $record->assigned_to !== null) {
                $record->unsetRelation('assignee');
                $notifier->assigned($record, $request->user()->id);
            }
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Appointment {$record->appointment_number} updated."]);

        return to_route('appointments.index');
    }

    public function status(TransitionAppointmentRequest $request, string $appointment, TransitionAppointmentStatus $transition): RedirectResponse
    {
        $record = $this->findScoped($request, $appointment);
        $transition->handle($request, $record, $request->string('status')->toString(), $request->input('reason'));
        Inertia::flash('toast', ['type' => 'success', 'message' => "Appointment {$record->appointment_number} status updated."]);

        return to_route('appointments.index');
    }

    public function cancel(CancelAppointmentRequest $request, string $appointment, TransitionAppointmentStatus $transition): RedirectResponse
    {
        $record = $this->findScoped($request, $appointment);
        if ($record->workOrders()->where('status', '!=', 'cancelled')->exists()) {
            throw new ConflictHttpException('Cancel the draft work order before cancelling this appointment. Issued work orders must be reconciled instead.');
        }
        $transition->handle($request, $record, 'cancelled', $request->string('reason')->toString());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Appointment {$record->appointment_number} cancelled."]);

        return to_route('appointments.index');
    }

    private function findScoped(Request $request, string $appointmentId): Appointment
    {
        /** @var User $user */
        $user = $request->user();
        $access = app(OrganizationAccess::class);

        return Appointment::query()->where('organization_id', $access->currentOrganizationId($user))->whereIn('branch_id', $access->allowedBranchIds($user))->whereKey($appointmentId)->firstOrFail();
    }

    private function nextNumber(string $organizationId): string
    {
        do {
            $number = 'APT-'.now()->format('Ymd').'-'.Str::upper(Str::random(6));
        } while (Appointment::query()->where('organization_id', $organizationId)->where('appointment_number', $number)->exists());

        return $number;
    }
}
