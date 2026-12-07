<?php

namespace App\Http\Controllers;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Domain\Equipment\Actions\RecordEquipmentTransition;
use App\Domain\Equipment\Actions\RegisterEquipmentAsset;
use App\Http\Requests\Equipment\CorrectEquipmentTransitionRequest;
use App\Http\Requests\Equipment\RecordEquipmentTransitionRequest;
use App\Http\Requests\Equipment\StoreEquipmentAssetRequest;
use App\Http\Requests\Equipment\UpdateEquipmentAssetRequest;
use App\Models\EquipmentAsset;
use App\Models\EquipmentCustodyEvent;
use App\Models\EquipmentServiceEvent;
use App\Models\User;
use App\Support\OrganizationAccess;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class EquipmentController extends Controller
{
    public function index(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'equipment.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $canAssign = $access->allows($user, 'equipment.assign');
        $canViewCost = $access->allows($user, 'equipment.cost.view');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['all', 'available', 'assigned', 'maintenance', 'missing'])],
            'condition' => ['nullable', Rule::in(['all', 'good', 'fair', 'damaged', 'unserviceable'])],
            'branch_id' => ['nullable', Rule::in(['all', ...$branchIds])],
            'attention' => ['nullable', Rule::in(['all', 'due', 'missing', 'condition'])],
            'selected' => ['nullable', 'string', 'max:26'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $condition = (string) ($filters['condition'] ?? 'all');
        $branchId = (string) ($filters['branch_id'] ?? 'all');
        $attention = (string) ($filters['attention'] ?? 'all');
        $scope = EquipmentAsset::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds);
        $assets = (clone $scope)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('asset_code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('category', 'like', "%{$search}%")
                ->orWhere('serial_number', 'like', "%{$search}%")
                ->orWhere('manufacturer', 'like', "%{$search}%")
                ->orWhere('model_number', 'like', "%{$search}%")))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($condition !== 'all', fn ($query) => $query->where('condition', $condition))
            ->when($branchId !== 'all', fn ($query) => $query->where('branch_id', $branchId))
            ->when($attention === 'due', fn ($query) => $query->where(fn ($query) => $query
                ->whereDate('maintenance_due_on', '<=', today()->addDays(30))
                ->orWhereDate('calibration_due_on', '<=', today()->addDays(30))))
            ->when($attention === 'missing', fn ($query) => $query->where('status', 'missing'))
            ->when($attention === 'condition', fn ($query) => $query->whereIn('condition', ['damaged', 'unserviceable']))
            ->with([
                'branch:id,code,name',
                'stockLocation:id,code,name,type',
                'custodian:id,name',
            ])
            ->orderByRaw("case status when 'missing' then 0 when 'maintenance' then 1 else 2 end")
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();
        $assetRows = $assets->getCollection()->map(fn (EquipmentAsset $asset) => $this->assetRow($asset))->values();
        $selectedAsset = null;
        $selectedId = $filters['selected'] ?? null;

        if (is_string($selectedId)) {
            $selected = (clone $scope)
                ->whereKey($selectedId)
                ->with([
                    'branch:id,code,name',
                    'stockLocation:id,code,name,type',
                    'custodian:id,name',
                    'custodyEvents' => fn ($query) => $query
                        ->with([
                            'actor:id,name', 'fromCustodian:id,name', 'toCustodian:id,name',
                            'fromLocation:id,code,name', 'toLocation:id,code,name',
                        ])
                        ->orderByDesc('occurred_at')
                        ->orderByDesc('id')
                        ->limit(30),
                    'serviceEvents' => fn ($query) => $query
                        ->with('actor:id,name')
                        ->orderByDesc('performed_at')
                        ->limit(20),
                ])
                ->first();

            if ($selected !== null) {
                $selectedAsset = [
                    ...$this->assetRow($selected),
                    'custodyEvents' => $selected->custodyEvents
                        ->map(fn (EquipmentCustodyEvent $event) => $this->custodyRow($event))
                        ->values(),
                    'serviceEvents' => $selected->serviceEvents
                        ->map(fn (EquipmentServiceEvent $event) => $this->serviceRow($event, $canViewCost))
                        ->values(),
                ];
            }
        }

        $branches = DB::table('branches')
            ->where('organization_id', $organizationId)
            ->whereIn('id', $branchIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
        $locations = DB::table('stock_locations')
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'branch_id', 'code', 'name', 'type']);
        $staff = $canAssign
            ? DB::table('users')
                ->join('organization_user', 'organization_user.user_id', '=', 'users.id')
                ->where('organization_user.organization_id', $organizationId)
                ->where('organization_user.status', 'active')
                ->whereIn('users.id', DB::table('branch_user')->whereIn('branch_id', $branchIds)->select('user_id'))
                ->orderBy('users.name')
                ->get(['users.id', 'users.name'])
            : collect();
        $staffBranches = DB::table('branch_user')
            ->whereIn('branch_id', $branchIds)
            ->whereIn('user_id', $staff->pluck('id'))
            ->get(['user_id', 'branch_id'])
            ->groupBy('user_id');

        return Inertia::render('equipment/index', [
            'assets' => [
                'data' => $assetRows,
                'meta' => [
                    'currentPage' => $assets->currentPage(), 'lastPage' => $assets->lastPage(),
                    'total' => $assets->total(), 'from' => $assets->firstItem(), 'to' => $assets->lastItem(),
                ],
            ],
            'selectedAsset' => $selectedAsset,
            'summary' => [
                'total' => (clone $scope)->count(),
                'assigned' => (clone $scope)->where('status', 'assigned')->count(),
                'maintenance' => (clone $scope)->where('status', 'maintenance')->count(),
                'missing' => (clone $scope)->where('status', 'missing')->count(),
                'dueSoon' => (clone $scope)->where(fn ($query) => $query
                    ->whereDate('maintenance_due_on', '<=', today()->addDays(30))
                    ->orWhereDate('calibration_due_on', '<=', today()->addDays(30)))
                    ->count(),
            ],
            'filters' => [
                'search' => $search, 'status' => $status, 'condition' => $condition,
                'branchId' => $branchId, 'attention' => $attention,
            ],
            'options' => [
                'branches' => $branches,
                'locations' => $locations,
                'staff' => $staff->map(fn ($member) => [
                    'id' => $member->id,
                    'name' => $member->name,
                    'branchIds' => ($staffBranches->get($member->id) ?? collect())->pluck('branch_id')->values(),
                ])->values(),
                'conditions' => ['good', 'fair', 'damaged', 'unserviceable'],
                'serviceTypes' => ['inspection', 'maintenance', 'repair', 'calibration'],
            ],
            'permissions' => [
                'create' => $access->allows($user, 'equipment.create'),
                'update' => $access->allows($user, 'equipment.update'),
                'assign' => $canAssign,
                'maintain' => $access->allows($user, 'equipment.maintain'),
                'viewCost' => $canViewCost,
                'correct' => $access->isOrganizationAdministrator($user),
            ],
        ]);
    }

    public function store(
        StoreEquipmentAssetRequest $request,
        RegisterEquipmentAsset $register,
    ): RedirectResponse {
        $validated = $request->validated();

        try {
            $asset = $register->handle([
                'organization_id' => $request->organizationId(),
                'actor_id' => (int) $request->user()->id,
                'branch_id' => (string) $validated['branch_id'],
                'stock_location_id' => (string) $validated['stock_location_id'],
                'asset_code' => (string) $validated['asset_code'],
                'name' => (string) $validated['name'],
                'category' => (string) $validated['category'],
                'manufacturer' => isset($validated['manufacturer']) ? (string) $validated['manufacturer'] : null,
                'model_number' => isset($validated['model_number']) ? (string) $validated['model_number'] : null,
                'serial_number' => isset($validated['serial_number']) ? (string) $validated['serial_number'] : null,
                'purchased_on' => isset($validated['purchased_on']) ? (string) $validated['purchased_on'] : null,
                'warranty_expires_on' => isset($validated['warranty_expires_on']) ? (string) $validated['warranty_expires_on'] : null,
                'condition' => (string) $validated['condition'],
                'maintenance_due_on' => isset($validated['maintenance_due_on']) ? (string) $validated['maintenance_due_on'] : null,
                'calibration_due_on' => isset($validated['calibration_due_on']) ? (string) $validated['calibration_due_on'] : null,
                'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
                'idempotency_key' => (string) $validated['idempotency_key'],
                'request_id' => $request->header('X-Request-ID'),
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['asset_code' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => "Equipment {$asset->asset_code} registered."]);

        return to_route('equipment.index', ['selected' => $asset->id]);
    }

    public function update(
        UpdateEquipmentAssetRequest $request,
        string $asset,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $record = $this->findScopedAsset($request, $asset);

        DB::transaction(function () use ($request, $record, $audit): void {
            $record->fill($request->validated());
            $changed = array_keys($record->getDirty());
            $record->save();
            $audit->handle($request, $record->organization_id, 'equipment.asset.updated', $record, [
                'changed_fields' => $changed,
            ]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Equipment {$record->asset_code} updated."]);

        return to_route('equipment.index', ['selected' => $record->id]);
    }

    public function transition(
        RecordEquipmentTransitionRequest $request,
        string $asset,
        RecordEquipmentTransition $transition,
    ): RedirectResponse {
        $record = $this->findScopedAsset($request, $asset);
        $validated = $request->validated();
        $eventType = match ($validated['event_type']) {
            'assigned' => 'assigned',
            'transferred' => 'transferred',
            'returned' => 'returned',
            'maintenance_started' => 'maintenance_started',
            'maintenance_completed' => 'maintenance_completed',
            'missing_reported' => 'missing_reported',
            'recovered' => 'recovered',
            default => throw new DomainException('Unsupported equipment transition.'),
        };

        try {
            $event = $transition->handle([
                'organization_id' => $record->organization_id,
                'asset_id' => $record->id,
                'event_type' => $eventType,
                'actor_id' => (int) $request->user()->id,
                'to_custodian_user_id' => isset($validated['to_custodian_user_id'])
                    ? (int) $validated['to_custodian_user_id']
                    : null,
                'to_stock_location_id' => isset($validated['to_stock_location_id'])
                    ? (string) $validated['to_stock_location_id']
                    : null,
                'condition_after' => (string) $validated['condition_after'],
                'maintenance_due_on' => isset($validated['maintenance_due_on']) ? (string) $validated['maintenance_due_on'] : null,
                'calibration_due_on' => isset($validated['calibration_due_on']) ? (string) $validated['calibration_due_on'] : null,
                'service_type' => isset($validated['service_type']) ? (string) $validated['service_type'] : null,
                'performed_at' => isset($validated['performed_at']) ? (string) $validated['performed_at'] : null,
                'provider' => isset($validated['provider']) ? (string) $validated['provider'] : null,
                'reference_number' => isset($validated['reference_number']) ? (string) $validated['reference_number'] : null,
                'cost_minor' => isset($validated['cost_minor']) ? (int) $validated['cost_minor'] : null,
                'currency' => isset($validated['currency']) ? (string) $validated['currency'] : 'INR',
                'reason' => (string) $validated['reason'],
                'idempotency_key' => (string) $validated['idempotency_key'],
                'device_captured_at' => isset($validated['device_captured_at']) ? (string) $validated['device_captured_at'] : null,
                'request_id' => $request->header('X-Request-ID'),
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['transition' => $exception->getMessage()]);
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => "Equipment transition {$event->event_type} recorded.",
        ]);

        return to_route('equipment.index', ['selected' => $record->id]);
    }

    public function correct(
        CorrectEquipmentTransitionRequest $request,
        string $asset,
        RecordEquipmentTransition $transition,
    ): RedirectResponse {
        $record = $this->findScopedAsset($request, $asset);

        try {
            $transition->correctLatest([
                'organization_id' => $record->organization_id,
                'asset_id' => $record->id,
                'actor_id' => (int) $request->user()->id,
                'reversal_of_id' => (string) $request->validated('reversal_of_id'),
                'reason' => (string) $request->validated('reason'),
                'idempotency_key' => (string) $request->validated('idempotency_key'),
                'device_captured_at' => $request->validated('device_captured_at'),
                'request_id' => $request->header('X-Request-ID'),
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['correction' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'The latest custody transition was corrected with linked evidence.']);

        return to_route('equipment.index', ['selected' => $record->id]);
    }

    public function lookup(Request $request, OrganizationAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'equipment.view'), 403);
        $validated = $request->validate(['code' => ['required', 'string', 'max:80']]);
        $asset = EquipmentAsset::query()
            ->where('organization_id', $access->currentOrganizationId($user))
            ->whereIn('branch_id', $access->allowedBranchIds($user))
            ->where('asset_code', mb_strtoupper(trim($validated['code'])))
            ->with(['branch:id,code,name', 'stockLocation:id,code,name', 'custodian:id,name'])
            ->firstOrFail();

        return response()->json(['asset' => $this->assetRow($asset)]);
    }

    private function findScopedAsset(Request $request, string $assetId): EquipmentAsset
    {
        /** @var User $user */
        $user = $request->user();
        $access = app(OrganizationAccess::class);

        return EquipmentAsset::query()
            ->where('organization_id', $access->currentOrganizationId($user))
            ->whereIn('branch_id', $access->allowedBranchIds($user))
            ->whereKey($assetId)
            ->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function assetRow(EquipmentAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'assetCode' => $asset->asset_code,
            'name' => $asset->name,
            'category' => $asset->category,
            'manufacturer' => $asset->manufacturer,
            'modelNumber' => $asset->model_number,
            'serialNumber' => $asset->serial_number,
            'purchasedOn' => $asset->purchased_on?->toDateString(),
            'warrantyExpiresOn' => $asset->warranty_expires_on?->toDateString(),
            'status' => $asset->status,
            'condition' => $asset->condition,
            'maintenanceDueOn' => $asset->maintenance_due_on?->toDateString(),
            'calibrationDueOn' => $asset->calibration_due_on?->toDateString(),
            'notes' => $asset->notes,
            'branch' => $asset->branch === null ? null : [
                'id' => $asset->branch->id, 'code' => $asset->branch->code, 'name' => $asset->branch->name,
            ],
            'location' => $asset->stockLocation === null ? null : [
                'id' => $asset->stockLocation->id, 'code' => $asset->stockLocation->code,
                'name' => $asset->stockLocation->name, 'type' => $asset->stockLocation->type,
            ],
            'custodian' => $asset->custodian === null ? null : [
                'id' => $asset->custodian->id, 'name' => $asset->custodian->name,
            ],
            'updatedAt' => $asset->updated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function custodyRow(EquipmentCustodyEvent $event): array
    {
        return [
            'id' => $event->id,
            'type' => $event->event_type,
            'conditionBefore' => $event->condition_before,
            'conditionAfter' => $event->condition_after,
            'fromCustodian' => $event->fromCustodian?->name,
            'toCustodian' => $event->toCustodian?->name,
            'fromLocation' => $event->fromLocation?->name,
            'toLocation' => $event->toLocation?->name,
            'actor' => $event->actor->name ?? 'System',
            'reason' => $event->reason,
            'reversalOfId' => $event->reversal_of_id,
            'occurredAt' => $event->occurred_at?->toIso8601String(),
            'deviceCapturedAt' => $event->device_captured_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function serviceRow(EquipmentServiceEvent $event, bool $canViewCost): array
    {
        return [
            'id' => $event->id,
            'type' => $event->service_type,
            'performedAt' => $event->performed_at?->toIso8601String(),
            'provider' => $event->provider,
            'referenceNumber' => $event->reference_number,
            'costMinor' => $canViewCost ? $event->cost_minor : null,
            'currency' => $event->currency,
            'conditionBefore' => $event->condition_before,
            'conditionAfter' => $event->condition_after,
            'nextDueOn' => $event->next_due_on?->toDateString(),
            'actor' => $event->actor->name ?? 'System',
            'reason' => $event->reason,
        ];
    }
}
