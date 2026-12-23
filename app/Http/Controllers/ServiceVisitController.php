<?php

namespace App\Http\Controllers;

use App\Domain\Tracking\Actions\ManageDutySessions;
use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\Visits\Actions\StoreVisitAttachment;
use App\Http\Requests\Visits\CompleteServiceVisitRequest;
use App\Http\Requests\Visits\ReviewServiceVisitRequest;
use App\Http\Requests\Visits\StartServiceVisitRequest;
use App\Http\Requests\Visits\StoreVisitAttachmentRequest;
use App\Http\Requests\Visits\SubmitServiceVisitRequest;
use App\Models\AuditEvent;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\VisitAttachment;
use App\Models\WorkOrder;
use App\Support\OrganizationAccess;
use App\Support\VisitRows;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ServiceVisitController extends Controller
{
    public function index(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'visits.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $assignedOnly = ! $access->isOrganizationAdministrator($user)
            && $access->allows($user, 'visits.execute.assigned')
            && ! $access->allows($user, 'visits.execute.takeover')
            && ! $access->allows($user, 'visits.review')
            && ! $access->allows($user, 'visits.complete');
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['all', 'ready', 'in_progress', 'correction_required', 'submitted', 'reviewed', 'completed'])],
            'branch_id' => ['nullable', Rule::in(['all', ...$branchIds])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $branchId = (string) ($filters['branch_id'] ?? 'all');
        $scope = WorkOrder::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['issued', 'in_progress', 'submitted', 'custody_reconciled', 'completed'])
            ->when($assignedOnly, fn ($query) => $query->where('primary_technician_id', $user->id));
        $orders = (clone $scope)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('work_order_number', 'like', "%{$search}%")
                ->orWhereHas('appointment', fn ($query) => $query
                    ->where('appointment_number', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('site', fn ($query) => $query->where('name', 'like', "%{$search}%")))))
            ->when($branchId !== 'all', fn ($query) => $query->where('branch_id', $branchId))
            ->when($status === 'ready', fn ($query) => $query->where('status', 'issued')->whereDoesntHave('serviceVisit'))
            ->when(! in_array($status, ['all', 'ready'], true), fn ($query) => $query->whereHas('serviceVisit', fn ($query) => $query->where('status', $status)))
            ->with($this->visitRelations())
            ->orderByRaw("case status when 'issued' then 0 when 'in_progress' then 1 when 'submitted' then 2 else 3 end")
            ->orderByDesc('created_at')
            ->paginate(20)
            ->withQueryString();

        $branchOptions = DB::table('branches')
            ->where('organization_id', $organizationId)
            ->whereIn('id', $branchIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return Inertia::render('visits/index', [
            'visits' => [
                'data' => $orders->getCollection()->map(fn (WorkOrder $order) => $this->visitRow($order))->values(),
                'meta' => [
                    'currentPage' => $orders->currentPage(), 'lastPage' => $orders->lastPage(),
                    'total' => $orders->total(), 'from' => $orders->firstItem(), 'to' => $orders->lastItem(),
                ],
            ],
            'summary' => [
                'ready' => (clone $scope)->where('status', 'issued')->whereDoesntHave('serviceVisit')->count(),
                'inProgress' => (clone $scope)->whereHas('serviceVisit', fn ($query) => $query->where('status', 'in_progress'))->count(),
                'correctionRequired' => (clone $scope)->whereHas('serviceVisit', fn ($query) => $query->where('status', 'correction_required'))->count(),
                'submitted' => (clone $scope)->whereHas('serviceVisit', fn ($query) => $query->where('status', 'submitted'))->count(),
            ],
            'fieldMode' => $assignedOnly,
            'filters' => ['search' => $search, 'status' => $status, 'branchId' => $branchId],
            'options' => ['branches' => $branchOptions],
            'permissions' => [
                'execute' => $access->allows($user, 'visits.execute.assigned'),
                'takeover' => $access->allows($user, 'visits.execute.takeover'),
                'review' => $access->allows($user, 'visits.review'),
                'complete' => $access->allows($user, 'visits.complete'),
            ],
        ]);
    }

    public function reviews(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'visits.review') || $access->allows($user, 'visits.complete'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['all', 'submitted', 'reviewed', 'correction_required', 'completed'])],
            'branch_id' => ['nullable', Rule::in(['all', ...$branchIds])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $branchId = (string) ($filters['branch_id'] ?? 'all');
        $scope = ServiceVisit::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->whereIn('status', ['submitted', 'reviewed', 'correction_required', 'completed']);
        $visits = (clone $scope)
            ->when($search !== '', fn ($query) => $query->whereHas('workOrder', fn ($query) => $query
                ->where('work_order_number', 'like', "%{$search}%")
                ->orWhereHas('appointment', fn ($query) => $query
                    ->where('appointment_number', 'like', "%{$search}%")
                    ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('site', fn ($query) => $query->where('name', 'like', "%{$search}%")))))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($branchId !== 'all', fn ($query) => $query->where('branch_id', $branchId))
            ->with(['currentVersion', 'workOrder' => fn ($query) => $query->with($this->workOrderRelations())])
            ->orderByRaw("case status when 'submitted' then 0 when 'reviewed' then 1 when 'correction_required' then 2 else 3 end")
            ->orderByDesc('submitted_at')
            ->paginate(20)
            ->withQueryString();
        $branchOptions = DB::table('branches')
            ->where('organization_id', $organizationId)->whereIn('id', $branchIds)
            ->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']);

        return Inertia::render('visits/reviews', [
            'visits' => [
                'data' => $visits->getCollection()->map(fn (ServiceVisit $visit) => $this->reviewRow($visit))->values(),
                'meta' => [
                    'currentPage' => $visits->currentPage(), 'lastPage' => $visits->lastPage(),
                    'total' => $visits->total(), 'from' => $visits->firstItem(), 'to' => $visits->lastItem(),
                ],
            ],
            'summary' => [
                'awaitingReview' => (clone $scope)->where('status', 'submitted')->count(),
                'readyToComplete' => (clone $scope)->where('status', 'reviewed')->count(),
                'correctionRequired' => (clone $scope)->where('status', 'correction_required')->count(),
                'completed' => (clone $scope)->where('status', 'completed')->count(),
            ],
            'filters' => ['search' => $search, 'status' => $status, 'branchId' => $branchId],
            'options' => ['branches' => $branchOptions],
            'permissions' => [
                'review' => $access->allows($user, 'visits.review'),
                'complete' => $access->allows($user, 'visits.complete'),
            ],
        ]);
    }

    public function start(StartServiceVisitRequest $request, ManageServiceVisitLifecycle $lifecycle): RedirectResponse
    {
        try {
            $visit = $lifecycle->start([...$request->validated(), 'organization_id' => $request->organizationId(), 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['visit' => $exception->getMessage()]);
        }
        app(ManageDutySessions::class)->recordVisitLocation($request->organizationId(), (int) $request->user()->id, $visit->id, $request->validated('location'), 'visit_start');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Service visit started with an auditable field record.')]);

        return to_route('visits.index', ['selected' => $visit->id]);
    }

    public function submit(SubmitServiceVisitRequest $request, string $visit, ManageServiceVisitLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->submit([...$request->validated(), 'organization_id' => $request->organizationId(), 'service_visit_id' => $visit, 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['visit' => $exception->getMessage()]);
        }
        app(ManageDutySessions::class)->recordVisitLocation($request->organizationId(), (int) $request->user()->id, $visit, $request->validated('location'), 'visit_submit');
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Visit evidence submitted for independent review.')]);

        return to_route('visits.index');
    }

    public function review(ReviewServiceVisitRequest $request, string $visit, ManageServiceVisitLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->review([...$request->validated(), 'organization_id' => $request->organizationId(), 'service_visit_id' => $visit, 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['review' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Visit review decision recorded.')]);

        return to_route('visit-reviews.index');
    }

    public function complete(CompleteServiceVisitRequest $request, string $visit, ManageServiceVisitLifecycle $lifecycle): RedirectResponse
    {
        try {
            $lifecycle->complete([...$request->validated(), 'organization_id' => $request->organizationId(), 'service_visit_id' => $visit, 'actor_id' => (int) $request->user()->id]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['completion' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Reviewed service visit completed.')]);

        return to_route('visit-reviews.index');
    }

    public function storeAttachment(StoreVisitAttachmentRequest $request, string $visit, StoreVisitAttachment $action): RedirectResponse
    {
        $data = $request->validated();
        $requestId = $request->header('X-Request-ID');

        try {
            $action->handle([
                'organization_id' => $request->organizationId(),
                'service_visit_id' => $visit,
                'actor_id' => (int) $request->user()->id,
                'kind' => $data['kind'],
                'file' => $request->file('file'),
                'caption' => $data['caption'] ?? null,
                'supersedes_id' => $data['supersedes_id'] ?? null,
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'idempotency_key' => $data['idempotency_key'],
                'request_id' => is_string($requestId) ? mb_substr($requestId, 0, 120) : null,
            ]);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => __('Evidence attached and fingerprinted.')]);

        return back();
    }

    public function showAttachment(Request $request, OrganizationAccess $access, string $attachment): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'visits.view') || $access->allows($user, 'visits.execute.assigned') || $access->allows($user, 'visits.review'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $record = VisitAttachment::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $access->allowedBranchIds($user))
            ->whereKey($attachment)
            ->firstOrFail();
        $disk = Storage::disk($record->disk);
        abort_unless($disk->exists($record->storage_path), 404);

        AuditEvent::create([
            'organization_id' => $organizationId,
            'branch_id' => $record->branch_id,
            'actor_id' => $user->id,
            'action' => 'visits.attachment.viewed',
            'auditable_type' => $record->getMorphClass(),
            'auditable_id' => $record->id,
            'result' => 'success',
            'source' => 'web',
            'occurred_at' => now(),
            'metadata' => ['sha256' => $record->sha256, 'kind' => $record->kind],
        ]);

        return $disk->response($record->storage_path, $record->original_name, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'X-Content-SHA256' => $record->sha256,
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox",
            'Cache-Control' => 'private, no-store',
        ], $record->isImage() ? 'inline' : 'attachment');
    }

    /** @return array<int|string, mixed> */
    private function visitRelations(): array
    {
        return app(VisitRows::class)->visitRelations();
    }

    /** @return array<int|string, mixed> */
    private function workOrderRelations(): array
    {
        return app(VisitRows::class)->workOrderRelations();
    }

    /** @return array<string, mixed> */
    private function visitRow(WorkOrder $order): array
    {
        return app(VisitRows::class)->visitRow($order);
    }

    /** @return array<string, mixed> */
    private function reviewRow(ServiceVisit $visit): array
    {
        return app(VisitRows::class)->reviewRow($visit);
    }
}
