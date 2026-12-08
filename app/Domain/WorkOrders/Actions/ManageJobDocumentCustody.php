<?php

namespace App\Domain\WorkOrders\Actions;

use App\Domain\WorkOrders\Support\CommandFingerprint;
use App\Domain\WorkOrders\Support\WorkOrderCommandAuthorization;
use App\Models\AuditEvent;
use App\Models\JobDocument;
use App\Models\JobDocumentCustodyEvent;
use App\Models\Organization;
use App\Models\WorkOrder;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManageJobDocumentCustody
{
    public function __construct(private readonly WorkOrderCommandAuthorization $authorization) {}

    /** @param array<string, mixed> $data */
    public function register(array $data): JobDocument
    {
        return DB::transaction(function () use ($data): JobDocument {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            $existing = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint);

            if ($existing !== null) {
                return $existing->jobDocument;
            }

            $this->authorization->assertAllowed($data['organization_id'], $data['branch_id'], $data['actor_id'], 'job_documents.register');
            $type = (string) $data['document_type'];

            if (! in_array($type, ['job_slip', 'signed_slip'], true)) {
                throw new DomainException('Unsupported job-document type.');
            }

            $originalCode = trim((string) $data['code']);
            $normalizedCode = $this->normalizeCode($originalCode);

            if ($normalizedCode === '') {
                throw new DomainException('A job-document code is required.');
            }

            if (JobDocument::query()->where('organization_id', $data['organization_id'])->where('code_normalized', $normalizedCode)->exists()) {
                throw new DomainException('This physical document code is already registered.');
            }

            $document = JobDocument::create([
                'organization_id' => $data['organization_id'],
                'branch_id' => $data['branch_id'],
                'document_type' => $type,
                'code_original' => $originalCode,
                'code_normalized' => $normalizedCode,
                'status' => 'available',
                'registered_by' => $data['actor_id'],
                'source_metadata' => $data['source_metadata'] ?? null,
            ]);
            $event = $this->createEvent($document, null, 'registered', null, 'available', null, null, $data, $fingerprint);
            $this->audit($event, 'job_document.registered');

            return $document;
        });
    }

    /** @param array<string, mixed> $data */
    public function transition(array $data): JobDocumentCustodyEvent
    {
        return DB::transaction(function () use ($data): JobDocumentCustodyEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            $existing = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint);

            if ($existing !== null) {
                return $existing;
            }

            $document = JobDocument::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['job_document_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $eventType = (string) $data['event_type'];
            $permission = match ($eventType) {
                'returned' => 'job_documents.return',
                'lost_reported' => 'job_documents.report_loss',
                'recovered' => 'job_documents.return',
                default => throw new DomainException('Unsupported job-document custody transition.'),
            };
            $this->authorization->assertAllowed($document->organization_id, $document->branch_id, $data['actor_id'], $permission);

            [$allowedFrom, $toStatus] = match ($eventType) {
                'returned' => [['issued'], 'returned'],
                'lost_reported' => [['issued'], 'lost'],
                'recovered' => [['lost'], 'recovered_returned'],
            };

            if (! in_array($document->status, $allowedFrom, true)) {
                throw new DomainException("A document in {$document->status} status cannot use this transition.");
            }

            if ($this->isTechnician($document->organization_id, $data['actor_id'])) {
                $ownsDocument = $eventType === 'recovered'
                    ? JobDocumentCustodyEvent::query()
                        ->where('job_document_id', $document->id)
                        ->where('event_type', 'lost_reported')
                        ->where('from_custodian_user_id', $data['actor_id'])
                        ->exists()
                    : $data['actor_id'] === $document->custodian_user_id;

                if (! $ownsDocument) {
                    throw new DomainException('Technicians may update only documents in their own custody.');
                }
            }

            $fromCustodian = $document->custodian_user_id;
            $event = $this->createEvent(
                $document,
                $document->work_order_id,
                $eventType,
                $document->status,
                $toStatus,
                $fromCustodian,
                null,
                $data,
                $fingerprint,
            );
            JobDocument::allowProjectionUpdate(fn () => $document->forceFill([
                'status' => $toStatus,
                'custodian_user_id' => null,
            ])->save());
            $this->audit($event, 'job_document.'.$eventType);

            return $event;
        });
    }

    /**
     * @param  list<string>  $documentIds
     * @return list<JobDocumentCustodyEvent>
     */
    public function issueForWorkOrder(
        WorkOrder $workOrder,
        array $documentIds,
        int $actorId,
        string $parentIdempotencyKey,
        string $reason,
        DateTimeInterface|string|null $deviceCapturedAt = null,
    ): array {
        $this->authorization->assertAllowed(
            $workOrder->organization_id,
            $workOrder->branch_id,
            $actorId,
            'job_documents.issue',
        );
        $events = [];

        foreach (array_values(array_unique($documentIds)) as $documentId) {
            $document = JobDocument::query()
                ->where('organization_id', $workOrder->organization_id)
                ->where('branch_id', $workOrder->branch_id)
                ->whereKey($documentId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($document->status !== 'available' || $document->work_order_id !== null || $document->custodian_user_id !== null) {
                throw new DomainException('Every selected physical document must be available and never previously issued.');
            }

            $idempotencyKey = hash('sha256', 'work-order-document-issue|'.$parentIdempotencyKey.'|'.$document->id);
            $payload = [
                'organization_id' => $workOrder->organization_id,
                'branch_id' => $workOrder->branch_id,
                'job_document_id' => $document->id,
                'work_order_id' => $workOrder->id,
                'event_type' => 'issued',
                'actor_id' => $actorId,
                'to_custodian_user_id' => $workOrder->primary_technician_id,
                'reason' => $reason,
                'idempotency_key' => $idempotencyKey,
                'device_captured_at' => $deviceCapturedAt,
            ];
            $fingerprint = CommandFingerprint::make($this->fingerprintData($payload));
            $event = $this->createEvent($document, $workOrder->id, 'issued', 'available', 'issued', null, $workOrder->primary_technician_id, $payload, $fingerprint);
            JobDocument::allowProjectionUpdate(fn () => $document->forceFill([
                'status' => 'issued',
                'work_order_id' => $workOrder->id,
                'custodian_user_id' => $workOrder->primary_technician_id,
            ])->save());
            $this->audit($event, 'job_document.issued');
            $events[] = $event;
        }

        return $events;
    }

    /** @param array<string, mixed> $data */
    private function createEvent(
        JobDocument $document,
        ?string $workOrderId,
        string $eventType,
        ?string $fromStatus,
        string $toStatus,
        ?int $fromCustodian,
        ?int $toCustodian,
        array $data,
        string $fingerprint,
    ): JobDocumentCustodyEvent {
        return JobDocumentCustodyEvent::create([
            'organization_id' => $document->organization_id,
            'branch_id' => $document->branch_id,
            'job_document_id' => $document->id,
            'work_order_id' => $workOrderId,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'from_custodian_user_id' => $fromCustodian,
            'to_custodian_user_id' => $toCustodian,
            'actor_id' => $data['actor_id'],
            'reason' => $data['reason'],
            'idempotency_key' => $data['idempotency_key'],
            'request_fingerprint' => $fingerprint,
            'device_captured_at' => $data['device_captured_at'] ?? null,
            'occurred_at' => now(),
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    private function existingEvent(string $organizationId, string $idempotencyKey, string $fingerprint): ?JobDocumentCustodyEvent
    {
        $existing = JobDocumentCustodyEvent::query()
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null && $existing->request_fingerprint !== $fingerprint) {
            throw new DomainException('This idempotency key was already used for a different job-document command.');
        }

        return $existing;
    }

    private function normalizeCode(string $code): string
    {
        return Str::upper((string) preg_replace('/\s+/', '', trim($code)));
    }

    private function isTechnician(string $organizationId, int $actorId): bool
    {
        $role = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $actorId)
            ->where('status', 'active')
            ->value('role');

        return is_string($role) && strtolower($role) === 'technician';
    }

    /** @param array<string, mixed> $data */
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fingerprintData(array $data): array
    {
        return collect($data)->except(['request_id'])->map(fn ($value) => $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value)->all();
    }

    private function audit(JobDocumentCustodyEvent $event, string $action): void
    {
        AuditEvent::create([
            'organization_id' => $event->organization_id,
            'branch_id' => $event->branch_id,
            'actor_id' => $event->actor_id,
            'action' => $action,
            'auditable_type' => JobDocument::class,
            'auditable_id' => $event->job_document_id,
            'source' => 'web',
            'occurred_at' => now(),
            'idempotency_key' => hash('sha256', 'audit|'.$event->organization_id.'|'.$event->idempotency_key),
            'metadata' => ['custody_event_id' => $event->id, 'work_order_id' => $event->work_order_id, 'to_status' => $event->to_status],
        ]);
    }
}
