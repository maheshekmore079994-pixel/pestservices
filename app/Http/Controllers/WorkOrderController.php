<?php

namespace App\Http\Controllers;

use App\Domain\WorkOrders\Actions\ManageJobDocumentCustody;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Http\Requests\WorkOrders\StoreJobDocumentRequest;
use App\Http\Requests\WorkOrders\StoreWorkOrderRequest;
use App\Http\Requests\WorkOrders\TransitionJobDocumentRequest;
use App\Http\Requests\WorkOrders\TransitionWorkOrderRequest;
use App\Models\Appointment;
use App\Models\JobDocument;
use App\Models\JobDocumentCustodyEvent;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderEvent;
use App\Support\OrganizationAccess;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkOrderController extends Controller
{
    public function index(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'work_orders.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $assignedOnly = $access->allows($user, 'work_orders.execute.assigned')
            && ! collect(['work_orders.create', 'work_orders.issue', 'work_orders.reconcile', 'work_orders.cancel'])
                ->contains(fn (string $permission): bool => $access->allows($user, $permission));
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['all', 'draft', 'issued', 'in_progress', 'submitted', 'custody_reconciled', 'completed', 'cancelled'])],
            'branch_id' => ['nullable', Rule::in(['all', ...$branchIds])],
            'attention' => ['nullable', Rule::in(['all', 'open_custody', 'lost', 'ready'])],
            'selected' => ['nullable', 'string', 'max:26'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $branchId = (string) ($filters['branch_id'] ?? 'all');
        $attention = (string) ($filters['attention'] ?? 'all');
        $canCreate = $access->allows($user, 'work_orders.create');
        $canIssueDocuments = $access->allows($user, 'job_documents.issue');
        $scope = WorkOrder::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->when($assignedOnly, fn ($query) => $query->where('primary_technician_id', $user->id));
        $orders = (clone $scope)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('work_order_number', 'like', "%{$search}%")
                ->orWhereHas('appointment', fn ($query) => $query
                    ->where('appointment_number', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('site', fn ($query) => $query->where('name', 'like', "%{$search}%")))))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($branchId !== 'all', fn ($query) => $query->where('branch_id', $branchId))
            ->when($attention === 'open_custody', fn ($query) => $query->whereHas('jobDocuments', fn ($query) => $query->whereIn('status', ['issued', 'lost'])))
            ->when($attention === 'lost', fn ($query) => $query->whereHas('jobDocuments', fn ($query) => $query->where('status', 'lost')))
            ->when($attention === 'ready', fn ($query) => $query->where('status', 'draft'))
            ->with([
                'branch:id,code,name',
                'primaryTechnician:id,name',
                'appointment:id,client_id,service_site_id,appointment_number,scheduled_start,service_type',
                'appointment.client:id,code,name',
                'appointment.site:id,code,name,city',
                'jobDocuments:id,work_order_id,document_type,code_original,status,custodian_user_id',
                'jobDocuments.custodian:id,name',
            ])
            ->orderByRaw("case status when 'issued' then 0 when 'in_progress' then 1 when 'submitted' then 2 when 'draft' then 3 else 4 end")
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();
        $selected = null;

        if (is_string($filters['selected'] ?? null)) {
            $record = (clone $scope)
                ->whereKey($filters['selected'])
                ->with([
                    'branch:id,code,name', 'primaryTechnician:id,name',
                    'appointment.client:id,code,name', 'appointment.site:id,code,name,city',
                    'events' => fn ($query) => $query->with('actor:id,name')->latest('occurred_at')->limit(40),
                    'jobDocuments' => fn ($query) => $query->with([
                        'custodian:id,name',
                        'custodyEvents' => fn ($query) => $query->with('actor:id,name')->latest('occurred_at')->limit(30),
                    ]),
                ])
                ->first();

            if ($record !== null) {
                $selected = [
                    ...$this->orderRow($record),
                    'snapshot' => $record->appointment_snapshot,
                    'snapshotHash' => $record->snapshot_hash,
                    'events' => $record->events->map(fn (WorkOrderEvent $event) => [
                        'id' => $event->id, 'type' => $event->event_type,
                        'fromStatus' => $event->from_status, 'toStatus' => $event->to_status,
                        'actor' => $event->actor->name, 'reason' => $event->reason,
                        'occurredAt' => $event->occurred_at?->toIso8601String(),
                        'deviceCapturedAt' => $event->device_captured_at?->toIso8601String(),
                    ])->values(),
                    'documents' => $record->jobDocuments->map(fn (JobDocument $document) => $this->documentRow($document, true))->values(),
                ];
            }
        }

        $availableAppointments = $canCreate
            ? Appointment::query()
                ->where('organization_id', $organizationId)
                ->whereIn('branch_id', $branchIds)
                ->whereNotNull('assigned_to')
                ->whereNotIn('status', ['completed', 'cancelled'])
                ->whereDoesntHave('workOrders', fn ($query) => $query->where('status', '!=', 'cancelled'))
                ->with(['branch:id,code,name', 'client:id,code,name', 'site:id,code,name,city', 'assignee:id,name'])
                ->orderBy('scheduled_start')
                ->limit(100)
                ->get()
            : collect();
        $availableDocuments = $canIssueDocuments
            ? JobDocument::query()
                ->where('organization_id', $organizationId)
                ->whereIn('branch_id', $branchIds)
                ->where('status', 'available')
                ->whereNull('work_order_id')
                ->with('custodian:id,name')
                ->orderBy('code_normalized')
                ->get()
            : collect();
        $documentScope = JobDocument::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->when($assignedOnly, fn ($query) => $query->whereHas('workOrder', fn ($query) => $query->where('primary_technician_id', $user->id)));
        $branches = DB::table('branches')
            ->where('organization_id', $organizationId)
            ->whereIn('id', $branchIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return Inertia::render('work-orders/index', [
            'workOrders' => [
                'data' => $orders->getCollection()->map(fn (WorkOrder $order) => $this->orderRow($order))->values(),
                'meta' => [
                    'currentPage' => $orders->currentPage(), 'lastPage' => $orders->lastPage(),
                    'total' => $orders->total(), 'from' => $orders->firstItem(), 'to' => $orders->lastItem(),
                ],
            ],
            'selectedWorkOrder' => $selected,
            'summary' => [
                'total' => (clone $scope)->count(),
                'draft' => (clone $scope)->where('status', 'draft')->count(),
                'active' => (clone $scope)->whereIn('status', ['issued', 'in_progress', 'submitted'])->count(),
                'openCustody' => (clone $documentScope)->whereIn('status', ['issued', 'lost'])->count(),
                'lost' => (clone $documentScope)->where('status', 'lost')->count(),
            ],
            'filters' => ['search' => $search, 'status' => $status, 'branchId' => $branchId, 'attention' => $attention],
            'options' => [
                'branches' => $branches,
                'appointments' => $availableAppointments->map(fn (Appointment $appointment) => [
                    'id' => $appointment->id, 'number' => $appointment->appointment_number,
                    'scheduledStart' => $appointment->scheduled_start->toIso8601String(),
                    'serviceType' => $appointment->service_type,
                    'branch' => ['id' => $appointment->branch->id, 'code' => $appointment->branch->code, 'name' => $appointment->branch->name],
                    'client' => ['code' => $appointment->client->code, 'name' => $appointment->client->name],
                    'site' => ['code' => $appointment->site->code, 'name' => $appointment->site->name, 'city' => $appointment->site->city],
                    'technician' => ['id' => $appointment->assignee->id, 'name' => $appointment->assignee->name],
                ])->values(),
                'availableDocuments' => $availableDocuments->map(fn (JobDocument $document) => $this->documentRow($document))->values(),
            ],
            'permissions' => [
                'create' => $canCreate,
                'issue' => $access->allows($user, 'work_orders.issue'),
                'execute' => $access->allows($user, 'work_orders.execute.assigned'),
                'reconcile' => $access->allows($user, 'work_orders.reconcile'),
                'cancel' => $access->allows($user, 'work_orders.cancel'),
                'registerDocument' => $access->allows($user, 'job_documents.register'),
                'returnDocument' => $access->allows($user, 'job_documents.return'),
                'reportLoss' => $access->allows($user, 'job_documents.report_loss'),
            ],
        ]);
    }

    public function store(StoreWorkOrderRequest $request, ManageWorkOrderLifecycle $lifecycle): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $order = $lifecycle->prepare([
                'organization_id' => $request->organizationId(),
                'appointment_id' => (string) $validated['appointment_id'],
                'document_mode' => (string) $validated['document_mode'],
                'required_document_types' => $validated['required_document_types'] ?? [],
                'actor_id' => (int) $request->user()->id,
                'reason' => (string) $validated['reason'],
                'idempotency_key' => (string) $validated['idempotency_key'],
                'device_captured_at' => $validated['device_captured_at'] ?? null,
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['work_order' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Work order {$order->work_order_number} prepared."]);

        return to_route('work-orders.index', ['selected' => $order->id]);
    }

    public function transition(TransitionWorkOrderRequest $request, string $workOrder, ManageWorkOrderLifecycle $lifecycle): RedirectResponse
    {
        $record = $this->findScopedOrder($request, $workOrder);
        $validated = $request->validated();

        try {
            $lifecycle->transition([
                'organization_id' => $record->organization_id,
                'work_order_id' => $record->id,
                'event_type' => (string) $validated['event_type'],
                'job_document_ids' => $validated['job_document_ids'] ?? [],
                'actor_id' => (int) $request->user()->id,
                'reason' => (string) $validated['reason'],
                'idempotency_key' => (string) $validated['idempotency_key'],
                'device_captured_at' => $validated['device_captured_at'] ?? null,
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['transition' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Work-order evidence updated.']);

        return to_route('work-orders.index', ['selected' => $record->id]);
    }

    public function storeDocument(StoreJobDocumentRequest $request, ManageJobDocumentCustody $custody): RedirectResponse
    {
        $validated = $request->validated();

        try {
            $document = $custody->register([
                'organization_id' => $request->organizationId(),
                'branch_id' => (string) $validated['branch_id'],
                'document_type' => (string) $validated['document_type'],
                'code' => (string) $validated['code'],
                'actor_id' => (int) $request->user()->id,
                'reason' => (string) $validated['reason'],
                'idempotency_key' => (string) $validated['idempotency_key'],
                'device_captured_at' => $validated['device_captured_at'] ?? null,
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['document' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Document {$document->code_original} registered."]);

        return to_route('work-orders.index');
    }

    public function transitionDocument(TransitionJobDocumentRequest $request, string $document, ManageJobDocumentCustody $custody): RedirectResponse
    {
        $record = $this->findScopedDocument($request, $document);
        $validated = $request->validated();

        try {
            $custody->transition([
                'organization_id' => $record->organization_id,
                'job_document_id' => $record->id,
                'event_type' => (string) $validated['event_type'],
                'actor_id' => (int) $request->user()->id,
                'reason' => (string) $validated['reason'],
                'idempotency_key' => (string) $validated['idempotency_key'],
                'device_captured_at' => $validated['device_captured_at'] ?? null,
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['document_transition' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Document {$record->code_original} updated."]);

        return to_route('work-orders.index', $record->work_order_id === null ? [] : ['selected' => $record->work_order_id]);
    }

    private function findScopedOrder(Request $request, string $id): WorkOrder
    {
        /** @var User $user */
        $user = $request->user();
        $access = app(OrganizationAccess::class);

        return WorkOrder::query()
            ->where('organization_id', $access->currentOrganizationId($user))
            ->whereIn('branch_id', $access->allowedBranchIds($user))
            ->when($access->currentRole($user) === 'technician', fn ($query) => $query->where('primary_technician_id', $user->id))
            ->whereKey($id)
            ->firstOrFail();
    }

    private function findScopedDocument(Request $request, string $id): JobDocument
    {
        /** @var User $user */
        $user = $request->user();
        $access = app(OrganizationAccess::class);

        return JobDocument::query()
            ->where('organization_id', $access->currentOrganizationId($user))
            ->whereIn('branch_id', $access->allowedBranchIds($user))
            ->when($access->currentRole($user) === 'technician', fn ($query) => $query->where(fn ($query) => $query
                ->where('custodian_user_id', $user->id)
                ->orWhereHas('custodyEvents', fn ($query) => $query->where('from_custodian_user_id', $user->id))))
            ->whereKey($id)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function orderRow(WorkOrder $order): array
    {
        return [
            'id' => $order->id, 'number' => $order->work_order_number,
            'status' => $order->status, 'documentMode' => $order->document_mode,
            'requiredDocumentTypes' => $order->required_document_types,
            'branch' => ['id' => $order->branch->id, 'code' => $order->branch->code, 'name' => $order->branch->name],
            'technician' => ['id' => $order->primaryTechnician->id, 'name' => $order->primaryTechnician->name],
            'appointment' => [
                'id' => $order->appointment->id, 'number' => $order->appointment->appointment_number,
                'scheduledStart' => $order->appointment->scheduled_start->toIso8601String(),
                'serviceType' => $order->appointment->service_type,
            ],
            'client' => ['code' => $order->appointment->client->code, 'name' => $order->appointment->client->name],
            'site' => ['code' => $order->appointment->site->code, 'name' => $order->appointment->site->name, 'city' => $order->appointment->site->city],
            'documents' => $order->jobDocuments->map(fn (JobDocument $document) => $this->documentRow($document))->values(),
            'issuedAt' => $order->issued_at?->toIso8601String(),
            'startedAt' => $order->started_at?->toIso8601String(),
            'submittedAt' => $order->submitted_at?->toIso8601String(),
            'reconciledAt' => $order->custody_reconciled_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function documentRow(JobDocument $document, bool $withEvents = false): array
    {
        $row = [
            'id' => $document->id, 'type' => $document->document_type,
            'code' => $document->code_original, 'status' => $document->status,
            'branchId' => $document->branch_id, 'workOrderId' => $document->work_order_id,
            'custodian' => $document->custodian === null ? null : ['id' => $document->custodian->id, 'name' => $document->custodian->name],
        ];

        if ($withEvents) {
            $row['events'] = $document->custodyEvents->map(fn (JobDocumentCustodyEvent $event) => [
                'id' => $event->id, 'type' => $event->event_type,
                'fromStatus' => $event->from_status, 'toStatus' => $event->to_status,
                'actor' => $event->actor->name, 'reason' => $event->reason,
                'occurredAt' => $event->occurred_at?->toIso8601String(),
                'deviceCapturedAt' => $event->device_captured_at?->toIso8601String(),
            ])->values();
        }

        return $row;
    }
}
