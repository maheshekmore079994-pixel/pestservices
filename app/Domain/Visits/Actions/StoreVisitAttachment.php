<?php

namespace App\Domain\Visits\Actions;

use App\Domain\Visits\Contracts\AttachmentScanner;
use App\Domain\WorkOrders\Support\CommandFingerprint;
use App\Domain\WorkOrders\Support\WorkOrderCommandAuthorization;
use App\Models\AuditEvent;
use App\Models\ServiceVisit;
use App\Models\VisitAttachment;
use DomainException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Stores one piece of field evidence (photo, signature, document) against an
 * in-progress visit as an append-only, content-addressed record.
 *
 * Controls applied to every upload: server-side MIME sniffing, size and
 * per-visit count limits, pluggable malware/content scanning, SHA-256 of the
 * stored bytes, idempotent replay, and an audit event for both accepted and
 * refused files. A refused file is never written to the evidence disk.
 */
class StoreVisitAttachment
{
    public function __construct(
        private readonly AttachmentScanner $scanner,
        private readonly WorkOrderCommandAuthorization $authorization,
    ) {}

    /**
     * @param  array{organization_id: string, service_visit_id: string, actor_id: int, kind: string, file: UploadedFile, caption?: string|null, supersedes_id?: string|null, device_captured_at?: string|null, idempotency_key: string, request_id?: string|null}  $data
     */
    public function handle(array $data): VisitAttachment
    {
        $file = $data['file'];
        $sha256 = hash_file('sha256', $file->getRealPath());

        if ($sha256 === false) {
            throw new RuntimeException('Unable to fingerprint the uploaded file.');
        }

        $fingerprint = CommandFingerprint::make([
            'service_visit_id' => $data['service_visit_id'], 'kind' => $data['kind'], 'sha256' => $sha256,
            'caption' => $data['caption'] ?? null, 'supersedes_id' => $data['supersedes_id'] ?? null,
        ]);
        $existing = VisitAttachment::query()
            ->where('organization_id', $data['organization_id'])
            ->where('idempotency_key', $data['idempotency_key'])
            ->first();

        if ($existing !== null) {
            if ($existing->request_fingerprint !== $fingerprint) {
                throw new DomainException('This idempotency key was already used for a different attachment.');
            }

            return $existing;
        }

        $visit = ServiceVisit::query()
            ->where('organization_id', $data['organization_id'])
            ->whereKey($data['service_visit_id'])
            ->with('workOrder')
            ->firstOrFail();

        if (! in_array($visit->status, ['in_progress', 'correction_required'], true)) {
            throw new DomainException("Evidence cannot be attached to a visit in {$visit->status} status.");
        }

        $this->assertActor($visit, $data['actor_id']);

        if (! in_array($data['kind'], VisitAttachment::KINDS, true)) {
            throw new DomainException('Unknown attachment kind.');
        }

        $maxBytes = (int) config('naturepest.attachments.max_bytes');

        if ($file->getSize() === 0 || $file->getSize() > $maxBytes) {
            throw new DomainException('Attachment size must be between 1 byte and '.round($maxBytes / 1048576).' MB.');
        }

        $count = $visit->attachments()->count();

        if ($count >= (int) config('naturepest.attachments.max_per_visit')) {
            throw new DomainException('This visit already holds the maximum number of attachments.');
        }

        $supersedes = null;

        if (! empty($data['supersedes_id'])) {
            $supersedes = $visit->attachments()->whereKey($data['supersedes_id'])->first();

            if ($supersedes === null) {
                throw new DomainException('The attachment being replaced does not belong to this visit.');
            }

            if ($supersedes->supersededBy()->exists()) {
                throw new DomainException('That attachment has already been replaced.');
            }
        }

        $sniffed = (string) (new \finfo(FILEINFO_MIME_TYPE))->file($file->getRealPath());
        $scan = $this->scanner->scan($file->getRealPath(), $sniffed);

        if (! $scan->clean) {
            AuditEvent::create([
                'organization_id' => $visit->organization_id,
                'branch_id' => $visit->branch_id,
                'actor_id' => $data['actor_id'],
                'action' => 'visits.attachment.refused',
                'auditable_type' => $visit->getMorphClass(),
                'auditable_id' => $visit->id,
                'result' => 'denied',
                'reason' => implode(' ', $scan->findings),
                'request_id' => $data['request_id'] ?? null,
                'source' => 'web',
                'occurred_at' => now(),
                'metadata' => [
                    'kind' => $data['kind'], 'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'sniffed_mime_type' => $sniffed, 'size_bytes' => $file->getSize(), 'sha256' => $sha256,
                    'scan_engine' => $scan->engine, 'scan_findings' => $scan->findings,
                ],
            ]);

            throw new DomainException('The file was refused by evidence content controls: '.implode(' ', $scan->findings));
        }

        $extension = match ($sniffed) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf',
            default => throw new DomainException("Unsupported attachment type {$sniffed}."),
        };
        $dimensions = str_starts_with($sniffed, 'image/') ? @getimagesize($file->getRealPath()) : false;
        $id = (string) str()->ulid();
        $disk = (string) config('naturepest.attachments.disk');
        $path = "visit-attachments/{$visit->organization_id}/{$visit->id}/{$id}.{$extension}";
        $capturedAt = isset($data['device_captured_at'])
            ? Carbon::parse($data['device_captured_at'])->utc()
            : null;

        Storage::disk($disk)->putFileAs(dirname($path), $file, basename($path));

        if (hash_file('sha256', Storage::disk($disk)->path($path)) !== $sha256) {
            Storage::disk($disk)->delete($path);

            throw new RuntimeException('Stored attachment bytes do not match the uploaded fingerprint.');
        }

        try {
            return DB::transaction(function () use ($id, $visit, $data, $file, $sniffed, $extension, $sha256, $disk, $path, $dimensions, $scan, $capturedAt, $fingerprint, $supersedes): VisitAttachment {
                $attachment = VisitAttachment::create([
                    'id' => $id,
                    'organization_id' => $visit->organization_id,
                    'branch_id' => $visit->branch_id,
                    'service_visit_id' => $visit->id,
                    'work_order_id' => $visit->work_order_id,
                    'uploaded_by' => $data['actor_id'],
                    'kind' => $data['kind'],
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                    'mime_type' => $sniffed,
                    'extension' => $extension,
                    'size_bytes' => (int) $file->getSize(),
                    'sha256' => $sha256,
                    'disk' => $disk,
                    'storage_path' => $path,
                    'width' => $dimensions === false ? null : $dimensions[0],
                    'height' => $dimensions === false ? null : $dimensions[1],
                    'caption' => isset($data['caption']) ? mb_substr(trim((string) $data['caption']), 0, 500) : null,
                    'supersedes_id' => $supersedes?->id,
                    'scan_status' => 'clean',
                    'scan_engine' => $scan->engine,
                    'scan_findings' => $scan->findings === [] ? null : $scan->findings,
                    'device_captured_at' => $capturedAt,
                    'uploaded_at' => now(),
                    'idempotency_key' => $data['idempotency_key'],
                    'request_fingerprint' => $fingerprint,
                ]);

                AuditEvent::create([
                    'organization_id' => $visit->organization_id,
                    'branch_id' => $visit->branch_id,
                    'actor_id' => $data['actor_id'],
                    'action' => 'visits.attachment.uploaded',
                    'auditable_type' => $attachment->getMorphClass(),
                    'auditable_id' => $attachment->id,
                    'result' => 'success',
                    'request_id' => $data['request_id'] ?? null,
                    'idempotency_key' => 'attachment:'.$data['idempotency_key'],
                    'source' => 'web',
                    'device_captured_at' => $capturedAt,
                    'occurred_at' => now(),
                    'metadata' => [
                        'service_visit_id' => $visit->id, 'kind' => $attachment->kind, 'sha256' => $sha256,
                        'mime_type' => $sniffed, 'size_bytes' => $attachment->size_bytes, 'supersedes_id' => $supersedes?->id,
                        'scan_engine' => $scan->engine,
                    ],
                ]);

                return $attachment;
            });
        } catch (\Throwable $exception) {
            Storage::disk($disk)->delete($path);

            throw $exception;
        }
    }

    private function assertActor(ServiceVisit $visit, int $actorId): void
    {
        $workOrder = $visit->workOrder;

        if ($workOrder->primary_technician_id === $actorId) {
            $this->authorization->assertAllowed($workOrder->organization_id, $workOrder->branch_id, $actorId, 'visits.execute.assigned');

            return;
        }

        $this->authorization->assertAllowed($workOrder->organization_id, $workOrder->branch_id, $actorId, 'visits.execute.takeover');
    }
}
