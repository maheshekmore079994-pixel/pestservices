<?php

namespace App\Http\Controllers;

use App\Domain\Reports\Actions\BuildAuditPack;
use App\Domain\Reports\Support\OperationalReports;
use App\Http\Requests\Reports\BuildAuditPackRequest;
use App\Models\AuditEvent;
use App\Models\ExportJob;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request, OrganizationAccess $access, OperationalReports $reports, BuildAuditPack $packs): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'reports.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $filters = $request->validate([
            'period_start' => ['nullable', 'date_format:Y-m-d'],
            'period_end' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $start = isset($filters['period_start']) ? Carbon::parse($filters['period_start'])->startOfDay() : Carbon::now()->startOfMonth();
        $end = isset($filters['period_end']) ? Carbon::parse($filters['period_end'])->endOfDay() : Carbon::now()->endOfDay();

        if ($end->lessThan($start)) {
            [$start, $end] = [$end->copy()->startOfDay(), $start->copy()->endOfDay()];
        }

        $outcomes = $reports->materialOutcomes($organizationId, $branchIds, $start, $end);
        $canExport = $access->allows($user, 'reports.export');
        $exports = ExportJob::query()
            ->where('organization_id', $organizationId)
            ->with('requester:id,name')
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (ExportJob $job): array => [
                'id' => $job->id,
                'fileName' => $job->file_name,
                'periodStart' => $job->period_start->toDateString(),
                'periodEnd' => $job->period_end->toDateString(),
                'sizeBytes' => $job->size_bytes,
                'sha256' => $job->sha256,
                'requestedBy' => $job->requester->name,
                'createdAt' => $job->created_at->toIso8601String(),
                'expiresAt' => $job->expires_at->toIso8601String(),
                'expired' => $job->isExpired(),
                'healthy' => (bool) data_get($job->manifest, 'integrity.healthy', false),
                'files' => count((array) data_get($job->manifest, 'files', [])),
                'rows' => array_sum(array_map(fn (mixed $file): int => (int) (is_array($file) ? ($file['rows'] ?? 0) : 0), (array) data_get($job->manifest, 'files', []))),
                'downloadUrl' => $canExport && ! $job->isExpired() ? "/reports/exports/{$job->id}" : null,
            ])
            ->values();

        return Inertia::render('reports/index', [
            'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'integrity' => $packs->integrity(),
            'queues' => $reports->exceptionQueues($organizationId, $branchIds),
            'expiryWatch' => $reports->expiryWatch($organizationId, $branchIds),
            'technicians' => $outcomes['technicians'],
            'batches' => $outcomes['batches'],
            'totals' => $outcomes['totals'],
            'exports' => $exports,
            'can' => ['export' => $canExport],
            'retentionDays' => BuildAuditPack::RETENTION_DAYS,
        ]);
    }

    public function export(BuildAuditPackRequest $request, BuildAuditPack $action): RedirectResponse
    {
        $data = $request->validated();
        $requestId = $request->header('X-Request-ID');

        try {
            $job = $action->handle([
                'organization_id' => $request->organizationId(),
                'requested_by' => (int) $request->user()->id,
                'period_start' => $data['period_start'],
                'period_end' => $data['period_end'],
                'request_id' => is_string($requestId) ? mb_substr($requestId, 0, 120) : null,
            ]);
        } catch (RuntimeException $exception) {
            throw ValidationException::withMessages(['period_end' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Audit pack :name generated and sealed.', ['name' => $job->file_name])]);

        return back()->with('export_job_id', $job->id);
    }

    public function download(Request $request, OrganizationAccess $access, string $exportJob): StreamedResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'reports.export'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $job = ExportJob::query()->where('organization_id', $organizationId)->whereKey($exportJob)->firstOrFail();
        abort_if($job->isExpired(), 410, 'This audit pack has expired. Generate a fresh pack for the period.');
        $disk = Storage::disk($job->disk);
        abort_unless($disk->exists($job->storage_path), 404);
        $requestId = $request->header('X-Request-ID');

        AuditEvent::create([
            'organization_id' => $organizationId,
            'actor_id' => $user->id,
            'action' => 'reports.audit_pack.downloaded',
            'auditable_type' => $job->getMorphClass(),
            'auditable_id' => $job->id,
            'result' => 'success',
            'request_id' => is_string($requestId) ? mb_substr($requestId, 0, 120) : null,
            'source' => 'web',
            'occurred_at' => now(),
            'metadata' => ['sha256' => $job->sha256, 'file_name' => $job->file_name],
        ]);

        return $disk->download($job->storage_path, $job->file_name, [
            'Content-Type' => 'application/zip',
            'X-Content-SHA256' => $job->sha256,
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
