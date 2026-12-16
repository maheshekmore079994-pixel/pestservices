<?php

namespace App\Http\Controllers;

use App\Domain\Inventory\Actions\ManageVisitMaterialAllocation;
use App\Http\Requests\VisitMaterials\DecideVisitMaterialAdjustmentRequest;
use App\Http\Requests\VisitMaterials\DecideVisitMaterialCorrectionRequest;
use App\Http\Requests\VisitMaterials\DecideVisitMaterialLossRequest;
use App\Http\Requests\VisitMaterials\IssueVisitMaterialRequest;
use App\Http\Requests\VisitMaterials\ReceiveVisitMaterialReturnRequest;
use App\Http\Requests\VisitMaterials\ReconcileVisitMaterialRequest;
use App\Http\Requests\VisitMaterials\RecordVisitMaterialOutcomeRequest;
use App\Http\Requests\VisitMaterials\RequestVisitMaterialCorrectionRequest;
use App\Models\BarcodeToken;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\StockLocation;
use App\Models\User;
use App\Models\VisitMaterialAllocation;
use App\Models\VisitMaterialEvent;
use App\Models\WorkOrder;
use App\Support\OrganizationAccess;
use Brick\Math\BigDecimal;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class VisitMaterialController extends Controller
{
    public function index(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'visit_materials.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $assignedOnly = ! $access->isOrganizationAdministrator($user)
            && $access->allows($user, 'visit_materials.record_outcome')
            && ! $access->allows($user, 'visit_materials.record_outcome.takeover')
            && ! $access->allows($user, 'visit_materials.issue')
            && ! $access->allows($user, 'visit_materials.receive_return')
            && ! $access->allows($user, 'visit_materials.approve_adjustment')
            && ! $access->allows($user, 'visit_materials.approve_loss')
            && ! $access->allows($user, 'visit_materials.reconcile')
            && ! $access->allows($user, 'visit_materials.request_correction')
            && ! $access->allows($user, 'visit_materials.approve_correction');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['all', 'open', 'reconciled', 'exceptions'])],
            'branch_id' => ['nullable', Rule::in(['all', ...$branchIds])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $branchId = (string) ($filters['branch_id'] ?? 'all');
        $scope = VisitMaterialAllocation::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->when($assignedOnly, fn ($query) => $query->whereHas('workOrder', fn ($query) => $query->where('primary_technician_id', $user->id)));
        $allocations = (clone $scope)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->whereHas('workOrder', fn ($query) => $query->where('work_order_number', 'like', "%{$search}%")
                    ->orWhereHas('appointment.client', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('appointment.site', fn ($query) => $query->where('name', 'like', "%{$search}%")))
                ->orWhereHas('product', fn ($query) => $query->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                ->orWhereHas('batch', fn ($query) => $query->where('lot_number', 'like', "%{$search}%"))))
            ->when($branchId !== 'all', fn ($query) => $query->where('branch_id', $branchId))
            ->when(in_array($status, ['open', 'reconciled'], true), fn ($query) => $query->where('status', $status))
            ->when($status === 'exceptions', fn ($query) => $query->where('status', 'open')->whereHas('events', fn ($query) => $query
                ->whereIn('event_type', ['return_reported', 'loss_reported', 'waste_reported', 'damage_reported'])
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('visit_material_events as decisions')
                    ->whereColumn('decisions.decision_of_id', 'visit_material_events.id'))))
            ->with([
                'product:id,sku,name,base_unit', 'batch:id,lot_number,expires_on,status',
                'sourceLocation:id,code,name,type', 'custodyLocation:id,code,name,type,custodian_user_id',
                'barcodeToken:id,code,status',
                'workOrder' => fn ($query) => $query->with([
                    'branch:id,code,name', 'primaryTechnician:id,name',
                    'appointment:id,client_id,service_site_id,appointment_number,scheduled_start,service_type',
                    'appointment.client:id,code,name', 'appointment.site:id,code,name,city',
                ]),
                'events' => fn ($query) => $query->with('actor:id,name')->orderBy('occurred_at'),
            ])
            ->orderByRaw("case status when 'open' then 0 else 1 end")
            ->orderByDesc('issued_at')
            ->paginate(20)
            ->withQueryString();
        $canIssue = $access->allows($user, 'visit_materials.issue');
        $canReceiveReturn = $access->allows($user, 'visit_materials.receive_return');
        $options = [
            'branches' => DB::table('branches')
                ->where('organization_id', $organizationId)
                ->whereIn('id', $branchIds)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'code', 'name']),
            'workOrders' => [], 'products' => [], 'batches' => [], 'sourceLocations' => [],
            'custodyLocations' => [], 'destinationLocations' => [], 'barcodes' => [],
        ];

        if ($canIssue) {
            $options['workOrders'] = WorkOrder::query()->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds)
                ->whereIn('status', ['issued', 'in_progress'])
                ->with(['primaryTechnician:id,name', 'appointment.client:id,code,name', 'appointment.site:id,code,name'])
                ->orderByDesc('created_at')->limit(150)->get()
                ->map(fn (WorkOrder $order) => [
                    'id' => $order->id, 'name' => $order->appointment->client->name, 'code' => $order->work_order_number,
                    'branchId' => $order->branch_id, 'technician' => $order->primaryTechnician->name,
                    'technicianId' => $order->primary_technician_id,
                ])->values();
            $options['products'] = Product::query()->where('organization_id', $organizationId)->where('status', 'active')
                ->orderBy('name')->get(['id', 'sku', 'name', 'base_unit'])
                ->map(fn (Product $product) => ['id' => $product->id, 'name' => $product->name, 'code' => $product->sku, 'baseUnit' => $product->base_unit])->values();
            $options['batches'] = ProductBatch::query()->where('organization_id', $organizationId)->where('status', 'available')
                ->where(fn ($query) => $query->whereNull('expires_on')->orWhereDate('expires_on', '>=', today()))
                ->orderBy('expires_on')->get(['id', 'product_id', 'lot_number', 'expires_on'])
                ->map(fn (ProductBatch $batch) => [
                    'id' => $batch->id, 'name' => $batch->lot_number, 'productId' => $batch->product_id,
                    'lotNumber' => $batch->lot_number, 'expiresOn' => $batch->expires_on?->toDateString(),
                ])->values();
            $locations = StockLocation::query()->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds)
                ->where('is_active', true)->whereIn('type', ['warehouse', 'quarantine', 'technician'])
                ->orderBy('name')->get(['id', 'branch_id', 'type', 'code', 'name', 'custodian_user_id']);
            $locationOption = fn (StockLocation $location) => [
                'id' => $location->id, 'name' => $location->name, 'code' => $location->code,
                'branchId' => $location->branch_id, 'custodianUserId' => $location->custodian_user_id,
            ];
            $options['sourceLocations'] = $locations->where('type', 'warehouse')->map($locationOption)->values();
            $options['custodyLocations'] = $locations->where('type', 'technician')->map($locationOption)->values();
            $options['destinationLocations'] = $locations->whereIn('type', ['warehouse', 'quarantine'])->map($locationOption)->values();
            $options['barcodes'] = BarcodeToken::query()->where('organization_id', $organizationId)->where('status', 'available')
                ->orderBy('code')->limit(300)->get(['id', 'product_id', 'code'])
                ->map(fn (BarcodeToken $token) => ['id' => $token->id, 'name' => $token->code, 'code' => $token->code, 'productId' => $token->product_id])->values();
        }

        if (($canReceiveReturn || $access->allows($user, 'visit_materials.request_correction')) && ! $canIssue) {
            $options['destinationLocations'] = StockLocation::query()
                ->where('organization_id', $organizationId)
                ->whereIn('branch_id', $branchIds)
                ->where('is_active', true)
                ->whereIn('type', ['warehouse', 'quarantine'])
                ->orderBy('name')
                ->get(['id', 'branch_id', 'code', 'name'])
                ->map(fn (StockLocation $location) => [
                    'id' => $location->id, 'name' => $location->name,
                    'code' => $location->code, 'branchId' => $location->branch_id,
                ])->values();
        }

        $readyToReconcile = (clone $scope)
            ->where('status', 'open')
            ->whereDoesntHave('events', fn ($query) => $query
                ->whereIn('event_type', ['return_reported', 'loss_reported', 'waste_reported', 'damage_reported'])
                ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('visit_material_events as decisions')
                    ->whereColumn('decisions.decision_of_id', 'visit_material_events.id')))
            ->whereRaw("visit_material_allocations.issued_quantity = coalesce((select sum(accounted.quantity) from visit_material_events as accounted where accounted.visit_material_allocation_id = visit_material_allocations.id and accounted.event_type in ('consumed', 'return_received', 'waste_approved', 'damage_approved', 'loss_approved') and not exists (select 1 from visit_material_events as corrections where corrections.reversal_of_id = accounted.id)), 0)")
            ->count();

        return Inertia::render('visit-materials/index', [
            'allocations' => [
                'data' => $allocations->getCollection()->map(fn (VisitMaterialAllocation $allocation) => $this->allocationRow($allocation))->values(),
                'meta' => [
                    'currentPage' => $allocations->currentPage(), 'lastPage' => $allocations->lastPage(),
                    'total' => $allocations->total(), 'from' => $allocations->firstItem(), 'to' => $allocations->lastItem(),
                ],
            ],
            'summary' => [
                'total' => (clone $scope)->count(), 'open' => (clone $scope)->where('status', 'open')->count(),
                'readyToReconcile' => $readyToReconcile, 'reconciled' => (clone $scope)->where('status', 'reconciled')->count(),
                'exceptions' => (clone $scope)->where('status', 'open')->whereHas('events', fn ($query) => $query
                    ->whereIn('event_type', ['return_reported', 'loss_reported', 'waste_reported', 'damage_reported'])
                    ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('visit_material_events as decisions')
                        ->whereColumn('decisions.decision_of_id', 'visit_material_events.id')))->count(),
            ],
            'filters' => ['search' => $search, 'status' => $status, 'branchId' => $branchId],
            'options' => $options,
            'permissions' => [
                'issue' => $canIssue, 'recordOutcome' => $access->allows($user, 'visit_materials.record_outcome'),
                'recordOutcomeTakeover' => $access->allows($user, 'visit_materials.record_outcome.takeover'),
                'receiveReturn' => $canReceiveReturn,
                'approveAdjustment' => $access->allows($user, 'visit_materials.approve_adjustment'),
                'approveLoss' => $access->allows($user, 'visit_materials.approve_loss'),
                'reconcile' => $access->allows($user, 'visit_materials.reconcile'),
                'requestCorrection' => $access->allows($user, 'visit_materials.request_correction'),
                'approveCorrection' => $access->allows($user, 'visit_materials.approve_correction'),
            ],
        ]);
    }

    public function issue(IssueVisitMaterialRequest $request, ManageVisitMaterialAllocation $action): RedirectResponse
    {
        $data = $request->validated();
        try {
            $allocation = $action->issue([...$data, 'organization_id' => $request->organizationId(), 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['allocation' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Visit material issued with linked stock evidence.')]);

        return back()->with('visit_material_allocation_id', $allocation->id);
    }

    public function outcome(RecordVisitMaterialOutcomeRequest $request, string $allocation, ManageVisitMaterialAllocation $action): RedirectResponse
    {
        try {
            $action->recordOutcome([...$request->validated(), 'organization_id' => $request->organizationId(), 'allocation_id' => $allocation, 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['outcome' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Material outcome recorded.')]);

        return back();
    }

    public function decideLoss(DecideVisitMaterialLossRequest $request, string $lossReport, ManageVisitMaterialAllocation $action): RedirectResponse
    {
        try {
            $action->decideException([...$request->validated(), 'organization_id' => $request->organizationId(), 'exception_report_event_id' => $lossReport, 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['loss_decision' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Material loss decision recorded.')]);

        return back();
    }

    public function decideAdjustment(DecideVisitMaterialAdjustmentRequest $request, string $adjustmentReport, ManageVisitMaterialAllocation $action): RedirectResponse
    {
        try {
            $action->decideException([...$request->validated(), 'organization_id' => $request->organizationId(), 'exception_report_event_id' => $adjustmentReport, 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['adjustment_decision' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Material adjustment decision recorded.')]);

        return back();
    }

    public function receiveReturn(ReceiveVisitMaterialReturnRequest $request, string $returnReport, ManageVisitMaterialAllocation $action): RedirectResponse
    {
        try {
            $action->receiveReturn([...$request->validated(), 'organization_id' => $request->organizationId(), 'return_report_event_id' => $returnReport, 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['return_receipt' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Physical return confirmed in office custody.')]);

        return back();
    }

    public function reconcile(ReconcileVisitMaterialRequest $request, string $allocation, ManageVisitMaterialAllocation $action): RedirectResponse
    {
        try {
            $action->reconcile([...$request->validated(), 'organization_id' => $request->organizationId(), 'allocation_id' => $allocation, 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['reconciliation' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Material allocation reconciled.')]);

        return back();
    }

    public function requestCorrection(RequestVisitMaterialCorrectionRequest $request, string $outcome, ManageVisitMaterialAllocation $action): RedirectResponse
    {
        try {
            $action->requestCorrection([
                ...$request->validated(),
                'organization_id' => $request->organizationId(),
                'outcome_event_id' => $outcome,
                'actor_id' => (int) $request->user()->id,
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['correction' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Material correction sent for independent approval.')]);

        return back();
    }

    public function decideCorrection(DecideVisitMaterialCorrectionRequest $request, string $correctionRequest, ManageVisitMaterialAllocation $action): RedirectResponse
    {
        try {
            $action->decideCorrection([
                ...$request->validated(),
                'organization_id' => $request->organizationId(),
                'correction_request_event_id' => $correctionRequest,
                'actor_id' => (int) $request->user()->id,
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['correction_decision' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Material correction decision recorded.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function allocationRow(VisitMaterialAllocation $allocation): array
    {
        $accounting = $this->allocationAccounting($allocation);
        $resolved = $allocation->events->pluck('decision_of_id')->filter()->all();
        $superseded = $allocation->events->pluck('reversal_of_id')->filter()->all();

        return [
            'id' => $allocation->id, 'status' => $allocation->status,
            'workOrder' => [
                'id' => $allocation->workOrder->id, 'number' => $allocation->workOrder->work_order_number, 'status' => $allocation->workOrder->status,
                'branchId' => $allocation->branch_id,
                'client' => ['code' => $allocation->workOrder->appointment->client->code, 'name' => $allocation->workOrder->appointment->client->name],
                'site' => ['name' => $allocation->workOrder->appointment->site->name, 'city' => $allocation->workOrder->appointment->site->city],
                'technician' => [
                    'id' => $allocation->workOrder->primaryTechnician->id,
                    'name' => $allocation->workOrder->primaryTechnician->name,
                    'active' => $this->technicianIsActive($allocation->workOrder),
                ],
            ],
            'product' => ['id' => $allocation->product->id, 'sku' => $allocation->product->sku, 'name' => $allocation->product->name, 'baseUnit' => $allocation->product->base_unit],
            'batch' => $allocation->batch === null ? null : ['id' => $allocation->batch->id, 'lotNumber' => $allocation->batch->lot_number, 'expiresOn' => $allocation->batch->expires_on?->toDateString()],
            'sourceLocation' => ['id' => $allocation->sourceLocation->id, 'code' => $allocation->sourceLocation->code, 'name' => $allocation->sourceLocation->name],
            'custodyLocation' => ['id' => $allocation->custodyLocation->id, 'code' => $allocation->custodyLocation->code, 'name' => $allocation->custodyLocation->name],
            'barcode' => $allocation->barcodeToken === null ? null : ['id' => $allocation->barcodeToken->id, 'code' => $allocation->barcodeToken->code, 'status' => $allocation->barcodeToken->status],
            'issuedQuantity' => (string) $allocation->issued_quantity, 'unitCode' => $allocation->unit_code,
            'issuedAt' => $allocation->issued_at->toIso8601String(), 'reconciledAt' => $allocation->reconciled_at?->toIso8601String(),
            'accountedQuantity' => (string) $accounting['accounted'],
            'remainingQuantity' => (string) BigDecimal::of((string) $allocation->issued_quantity)->minus($accounting['accounted']),
            'events' => $allocation->events->map(fn (VisitMaterialEvent $event) => [
                'id' => $event->id, 'type' => $event->event_type, 'quantity' => $event->quantity === null ? '' : (string) $event->quantity,
                'unitCode' => $event->unit_code ?? $allocation->unit_code, 'reason' => $event->reason, 'actor' => $event->actor->name,
                'occurredAt' => $event->occurred_at->toIso8601String(),
                'resolved' => ! in_array($event->event_type, ['return_reported', 'loss_reported', 'waste_reported', 'damage_reported', 'correction_requested'], true) || in_array($event->id, $resolved, true),
                'effective' => ! in_array($event->id, $superseded, true),
                'correctionOfId' => $event->correction_of_id,
                'correctionTargetType' => $event->event_type === 'correction_requested' ? ($event->metadata['corrected_event_type'] ?? null) : null,
                'destinationLocationId' => $event->destination_location_id,
            ])->values(),
        ];
    }

    /** @return array{accounted: BigDecimal, pending: int} */
    private function allocationAccounting(VisitMaterialAllocation $allocation): array
    {
        $accounted = BigDecimal::zero();
        $resolved = $allocation->events->pluck('decision_of_id')->filter()->all();
        $superseded = $allocation->events->pluck('reversal_of_id')->filter()->all();
        $pending = 0;

        foreach ($allocation->events as $event) {
            if (in_array($event->event_type, ['consumed', 'return_received', 'waste_approved', 'damage_approved', 'loss_approved'], true)
                && ! in_array($event->id, $superseded, true)) {
                $accounted = $accounted->plus((string) $event->quantity);
            }
            if (in_array($event->event_type, ['return_reported', 'loss_reported', 'waste_reported', 'damage_reported'], true) && ! in_array($event->id, $resolved, true)) {
                $pending++;
            }
        }

        return ['accounted' => $accounted, 'pending' => $pending];
    }

    private function technicianIsActive(WorkOrder $order): bool
    {
        return DB::table('organization_user')
            ->join('branch_user', function ($join) use ($order): void {
                $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                    ->where('branch_user.branch_id', '=', $order->branch_id);
            })
            ->where('organization_user.organization_id', $order->organization_id)
            ->where('organization_user.user_id', $order->primary_technician_id)
            ->where('organization_user.status', 'active')
            ->exists();
    }
}
