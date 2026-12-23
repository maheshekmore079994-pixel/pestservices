<?php

namespace App\Domain\Visits\Actions;

use App\Domain\Inventory\Support\MaterialAccounting;
use App\Domain\Messaging\Actions\VisitNotifier;
use App\Domain\Visits\Support\VisitCommandAuthorization;
use App\Domain\WorkOrders\Support\CommandFingerprint;
use App\Models\AppointmentStatusHistory;
use App\Models\AuditEvent;
use App\Models\Organization;
use App\Models\ServiceVisit;
use App\Models\ServiceVisitEvent;
use App\Models\ServiceVisitVersion;
use App\Models\VisitAttachment;
use App\Models\VisitMaterialAllocation;
use App\Models\WorkOrder;
use App\Models\WorkOrderEvent;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class ManageServiceVisitLifecycle
{
    public function __construct(private readonly VisitCommandAuthorization $authorization, private readonly VisitNotifier $notifier) {}

    /** @param array<string, mixed> $data */
    public function start(array $data): ServiceVisit
    {
        return DB::transaction(function () use ($data): ServiceVisit {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = $this->fingerprint($data);
            $existing = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint);

            if ($existing !== null) {
                $this->authorization->assertAllowed($existing->organization_id, $existing->branch_id, $data['actor_id'], 'visits.execute.assigned');

                return $existing->visit;
            }

            $workOrder = $this->workOrder($data['organization_id'], $data['work_order_id']);
            $this->authorization->assertAllowed($workOrder->organization_id, $workOrder->branch_id, $data['actor_id'], 'visits.execute.assigned');
            $this->assertAssignedTechnician($workOrder, $data['actor_id']);

            if ($workOrder->status !== 'issued') {
                throw new DomainException('Only an issued work order can start a service visit.');
            }

            if (ServiceVisit::query()->where('work_order_id', $workOrder->id)->exists()) {
                throw new DomainException('This work order already has a service visit.');
            }

            $visit = ServiceVisit::create([
                'organization_id' => $workOrder->organization_id,
                'branch_id' => $workOrder->branch_id,
                'work_order_id' => $workOrder->id,
                'status' => 'in_progress',
                'started_by' => $data['actor_id'],
                'started_at' => now(),
            ]);
            $data = $this->withLocationMetadata($data);
            $event = $this->createEvent($visit, null, 'started', null, 'in_progress', $data, $fingerprint);
            $this->transitionWorkOrder($workOrder, 'started', 'in_progress', $data, $event->id);
            $this->updateAppointmentStatus($workOrder, 'in_progress', $data['actor_id'], (string) $data['reason'], 'visit_started');
            $this->audit($event);

            return $visit;
        });
    }

    /** @param array<string, mixed> $data */
    public function submit(array $data): ServiceVisitVersion
    {
        return DB::transaction(function () use ($data): ServiceVisitVersion {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = $this->fingerprint($data);
            $existing = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint);

            if ($existing !== null) {
                $this->authorization->assertAllowed($existing->organization_id, $existing->branch_id, $data['actor_id'], 'visits.execute.assigned');
                if (is_array($existing->metadata) && array_key_exists('takeover_of_user_id', $existing->metadata)) {
                    $this->authorization->assertAllowed(
                        $existing->organization_id,
                        $existing->branch_id,
                        $data['actor_id'],
                        'visits.execute.takeover',
                    );
                }

                return $existing->version ?? throw new DomainException('The existing submission event has no evidence version.');
            }

            $visit = $this->visit($data['organization_id'], $data['service_visit_id']);
            $workOrder = $visit->workOrder;
            $this->authorization->assertAllowed($visit->organization_id, $visit->branch_id, $data['actor_id'], 'visits.execute.assigned');
            $takeover = $this->assertSubmissionActor($workOrder, $data['actor_id'], $data['takeover_reason'] ?? null);

            if (! in_array($visit->status, ['in_progress', 'correction_required'], true)) {
                throw new DomainException("A service visit in {$visit->status} status cannot be submitted.");
            }

            $this->assertMaterialsReported($workOrder);
            $evidence = $this->validateEvidence($data['evidence'] ?? null, $visit);
            $evidence['attachments'] = $this->attachmentManifest($visit);
            $evidenceHash = CommandFingerprint::make($evidence);
            $previous = $visit->current_version_id === null ? null : ServiceVisitVersion::query()->findOrFail($visit->current_version_id);
            $revision = $previous === null ? 1 : $previous->revision + 1;
            $version = ServiceVisitVersion::create([
                'organization_id' => $visit->organization_id,
                'branch_id' => $visit->branch_id,
                'service_visit_id' => $visit->id,
                'revision' => $revision,
                'previous_version_id' => $previous?->id,
                'evidence' => $evidence,
                'evidence_hash' => $evidenceHash,
                'submitted_by' => $data['actor_id'],
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'submitted_at' => now(),
            ]);
            if ($takeover !== null) {
                $data['metadata'] = [...($data['metadata'] ?? []), ...$takeover];
            }
            $data = $this->withLocationMetadata($data);
            $event = $this->createEvent($visit, $version->id, 'submitted', $visit->status, 'submitted', $data, $fingerprint);
            ServiceVisit::allowProjectionUpdate(fn () => $visit->forceFill([
                'status' => 'submitted',
                'submitted_by' => $data['actor_id'],
                'submitted_at' => now(),
                'current_evidence_hash' => $evidenceHash,
                'current_version_id' => $version->id,
            ])->save());

            if ($workOrder->status === 'in_progress') {
                $this->transitionWorkOrder($workOrder, 'submitted', 'submitted', $data, $event->id);
            } elseif (! in_array($workOrder->status, ['submitted', 'custody_reconciled'], true)) {
                throw new DomainException('The work order is not ready for visit submission.');
            }

            $this->audit($event);

            return $version;
        });
    }

    /** @param array<string, mixed> $data */
    public function review(array $data): ServiceVisitEvent
    {
        return DB::transaction(function () use ($data): ServiceVisitEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = $this->fingerprint($data);
            $existing = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint);

            if ($existing !== null) {
                $this->authorization->assertAllowed($existing->organization_id, $existing->branch_id, $data['actor_id'], 'visits.review');

                return $existing;
            }

            $visit = $this->visit($data['organization_id'], $data['service_visit_id']);
            $this->authorization->assertAllowed($visit->organization_id, $visit->branch_id, $data['actor_id'], 'visits.review');

            if ($visit->status !== 'submitted' || $visit->currentVersion === null) {
                throw new DomainException('Only a submitted visit version can be reviewed.');
            }

            if ($data['actor_id'] === $visit->workOrder->primary_technician_id || $data['actor_id'] === $visit->currentVersion->submitted_by) {
                throw new DomainException('A technician or submitter cannot review their own visit evidence.');
            }

            $decision = (string) $data['decision'];
            $toStatus = match ($decision) {
                'approved' => 'reviewed',
                'correction_required' => 'correction_required',
                default => throw new DomainException('Unsupported visit review decision.'),
            };
            $event = $this->createEvent($visit, $visit->currentVersion->id, $decision, 'submitted', $toStatus, $data, $fingerprint);
            ServiceVisit::allowProjectionUpdate(fn () => $visit->forceFill(['status' => $toStatus])->save());
            $this->audit($event);

            return $event;
        });
    }

    /** @param array<string, mixed> $data */
    public function complete(array $data): ServiceVisitEvent
    {
        return DB::transaction(function () use ($data): ServiceVisitEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = $this->fingerprint($data);
            $existing = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint);

            if ($existing !== null) {
                $this->authorization->assertAllowed($existing->organization_id, $existing->branch_id, $data['actor_id'], 'visits.complete');

                return $existing;
            }

            $visit = $this->visit($data['organization_id'], $data['service_visit_id']);
            $workOrder = $visit->workOrder;
            $this->authorization->assertAllowed($visit->organization_id, $visit->branch_id, $data['actor_id'], 'visits.complete');

            if ($visit->status !== 'reviewed' || $visit->currentVersion === null) {
                throw new DomainException('Only independently reviewed visit evidence can be completed.');
            }

            $this->assertMaterialsReconciled($workOrder);

            if ($workOrder->document_mode === 'digital') {
                if (! in_array($workOrder->status, ['submitted', 'custody_reconciled'], true)) {
                    throw new DomainException('The digital work order is not ready for completion.');
                }
            } elseif ($workOrder->status !== 'custody_reconciled') {
                throw new DomainException('Physical document custody must be reconciled before visit completion.');
            }

            $event = $this->createEvent($visit, $visit->currentVersion->id, 'completed', 'reviewed', 'completed', $data, $fingerprint);
            ServiceVisit::allowProjectionUpdate(fn () => $visit->forceFill([
                'status' => 'completed',
                'completed_by' => $data['actor_id'],
                'completed_at' => now(),
            ])->save());
            $this->transitionWorkOrder($workOrder, 'completed', 'completed', $data, $event->id);
            $this->updateAppointmentStatus($workOrder, 'completed', $data['actor_id'], (string) $data['reason'], 'visit_completed');
            $this->audit($event);
            $this->notifier->completed($visit, (int) $data['actor_id']);

            return $event;
        });
    }

    private function workOrder(string $organizationId, string $id): WorkOrder
    {
        return WorkOrder::query()
            ->where('organization_id', $organizationId)
            ->whereKey($id)
            ->with('appointment')
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function visit(string $organizationId, string $id): ServiceVisit
    {
        return ServiceVisit::query()
            ->where('organization_id', $organizationId)
            ->whereKey($id)
            ->with(['workOrder.appointment', 'currentVersion'])
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function assertAssignedTechnician(WorkOrder $workOrder, int $actorId): void
    {
        if ($workOrder->primary_technician_id !== $actorId) {
            throw new DomainException('Only the assigned technician can execute this service visit.');
        }

        $activeInBranch = DB::table('organization_user')
            ->join('branch_user', function ($join) use ($workOrder): void {
                $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                    ->where('branch_user.branch_id', '=', $workOrder->branch_id);
            })
            ->where('organization_user.organization_id', $workOrder->organization_id)
            ->where('organization_user.user_id', $actorId)
            ->where('organization_user.status', 'active')
            ->exists();

        if (! $activeInBranch) {
            throw new DomainException('The assigned technician is no longer active in this branch.');
        }
    }

    /** @return array<string, mixed>|null */
    private function assertSubmissionActor(WorkOrder $workOrder, int $actorId, mixed $takeoverReason): ?array
    {
        if ($workOrder->primary_technician_id === $actorId) {
            $this->assertAssignedTechnician($workOrder, $actorId);

            return null;
        }

        if ($this->assignedTechnicianIsActive($workOrder)) {
            throw new DomainException('Office takeover is allowed only when the assigned technician is unavailable.');
        }

        $this->authorization->assertAllowed(
            $workOrder->organization_id,
            $workOrder->branch_id,
            $actorId,
            'visits.execute.takeover',
        );

        if (! is_string($takeoverReason) || mb_strlen(trim($takeoverReason)) < 5) {
            throw new DomainException('Office takeover requires a meaningful reason.');
        }

        return [
            'takeover_of_user_id' => $workOrder->primary_technician_id,
            'takeover_reason' => trim($takeoverReason),
        ];
    }

    private function assignedTechnicianIsActive(WorkOrder $workOrder): bool
    {
        return DB::table('organization_user')
            ->join('branch_user', function ($join) use ($workOrder): void {
                $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                    ->where('branch_user.branch_id', '=', $workOrder->branch_id);
            })
            ->where('organization_user.organization_id', $workOrder->organization_id)
            ->where('organization_user.user_id', $workOrder->primary_technician_id)
            ->where('organization_user.status', 'active')
            ->exists();
    }

    private function assertMaterialsReconciled(WorkOrder $workOrder): void
    {
        if (VisitMaterialAllocation::query()
            ->where('organization_id', $workOrder->organization_id)
            ->where('work_order_id', $workOrder->id)
            ->where('status', '!=', 'reconciled')
            ->exists()) {
            throw new DomainException('Every issued visit material must be reconciled before submission or completion.');
        }
    }

    private function assertMaterialsReported(WorkOrder $workOrder): void
    {
        $allocations = VisitMaterialAllocation::query()
            ->where('organization_id', $workOrder->organization_id)
            ->where('work_order_id', $workOrder->id)
            ->with('events')
            ->get();

        foreach ($allocations as $allocation) {
            $accounting = MaterialAccounting::fromEvents($allocation->events);
            $reported = $accounting['effective']->plus($accounting['openExceptions']);

            if (! $reported->isEqualTo(BigDecimal::of((string) $allocation->issued_quantity))) {
                throw new DomainException('Every issued material quantity needs a field outcome or exception report before visit submission.');
            }
        }
    }

    /**
     * Current (non-superseded, clean) attachments become part of the hashed evidence
     * so a later swap of a photo or signature changes the version hash.
     *
     * @return list<array{id: string, kind: string, sha256: string, mime_type: string, size_bytes: int, device_captured_at: string|null}>
     */
    private function attachmentManifest(ServiceVisit $visit): array
    {
        $manifest = $visit->attachments()
            ->where('scan_status', 'clean')
            ->whereDoesntHave('supersededBy')
            ->orderBy('uploaded_at')
            ->orderBy('id')
            ->get()
            ->map(fn (VisitAttachment $attachment): array => [
                'id' => $attachment->id,
                'kind' => $attachment->kind,
                'sha256' => $attachment->sha256,
                'mime_type' => $attachment->mime_type,
                'size_bytes' => $attachment->size_bytes,
                'device_captured_at' => $attachment->device_captured_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return array_values($manifest);
    }

    /** @return array<string, mixed> */
    private function validateEvidence(mixed $raw, ServiceVisit $visit): array
    {
        if (! is_array($raw)) {
            throw new DomainException('Structured service evidence is required.');
        }

        foreach (['areas', 'pests', 'methods', 'findings', 'actions', 'checklist'] as $field) {
            if (! is_array($raw[$field] ?? null) || $raw[$field] === []) {
                throw new DomainException("Service evidence requires at least one {$field} entry.");
            }

            if (count($raw[$field]) > 100) {
                throw new DomainException("Service evidence accepts at most 100 {$field} entries.");
            }
        }

        foreach (['areas', 'pests', 'methods', 'findings', 'actions', 'recommendations'] as $field) {
            $items = $raw[$field] ?? [];

            if (! is_array($items)) {
                throw new DomainException("{$field} must be a list.");
            }

            if (count($items) > 100) {
                throw new DomainException("Service evidence accepts at most 100 {$field} entries.");
            }

            foreach ($items as $item) {
                if (! is_string($item) || trim($item) === '' || mb_strlen($item) > 2000) {
                    throw new DomainException("Every {$field} entry must be meaningful text.");
                }
            }
        }

        $checklist = [];

        foreach ($raw['checklist'] as $item) {
            if (! is_array($item)
                || ! is_string($item['label'] ?? null)
                || trim($item['label']) === ''
                || mb_strlen($item['label']) > 500
                || ! in_array($item['result'] ?? null, ['pass', 'fail', 'not_applicable'], true)) {
                throw new DomainException('Every checklist entry requires a label and controlled result.');
            }

            $checklist[] = [
                'label' => trim($item['label']),
                'result' => $item['result'],
            ];
        }

        $acknowledgement = $raw['acknowledgement'] ?? null;

        if (! is_array($acknowledgement) || ! in_array($acknowledgement['type'] ?? null, ['typed_name', 'refused'], true)) {
            throw new DomainException('Customer acknowledgement must be a typed name or documented refusal.');
        }

        if ($acknowledgement['type'] === 'typed_name') {
            foreach (['name', 'role'] as $field) {
                if (! is_string($acknowledgement[$field] ?? null) || trim($acknowledgement[$field]) === '') {
                    throw new DomainException('Typed acknowledgement requires the customer name and role.');
                }

                if (mb_strlen($acknowledgement[$field]) > 255) {
                    throw new DomainException('Customer acknowledgement name and role may not exceed 255 characters.');
                }
            }
        } elseif (! is_string($acknowledgement['reason'] ?? null) || trim($acknowledgement['reason']) === ''
            || mb_strlen($acknowledgement['reason']) > 2000) {
            throw new DomainException('Acknowledgement refusal requires a reason.');
        }

        try {
            $endedAt = CarbonImmutable::parse((string) ($raw['actual_ended_at'] ?? ''));
        } catch (\Throwable) {
            throw new DomainException('A valid actual service end time is required.');
        }

        if ($endedAt->lessThan($visit->started_at) || $endedAt->greaterThan(now()->addMinutes(5))) {
            throw new DomainException('The actual service end time must follow the recorded start time and cannot be in the future.');
        }

        $evidence = [
            'actual_started_at' => $visit->started_at->toIso8601String(),
            'actual_ended_at' => $endedAt->utc()->toIso8601String(),
            'areas' => array_values($raw['areas']),
            'pests' => array_values($raw['pests']),
            'methods' => array_values($raw['methods']),
            'findings' => array_values($raw['findings']),
            'actions' => array_values($raw['actions']),
            'recommendations' => array_values($raw['recommendations'] ?? []),
            'checklist' => $checklist,
            'acknowledgement' => $acknowledgement['type'] === 'typed_name'
                ? [
                    'type' => 'typed_name',
                    'name' => trim($acknowledgement['name']),
                    'role' => trim($acknowledgement['role']),
                ]
                : [
                    'type' => 'refused',
                    'reason' => trim($acknowledgement['reason']),
                ],
        ];

        return $this->canonicalize($evidence);
    }

    /**
     * The device position at start and finish is part of the visit record, so it
     * lives in the immutable event metadata rather than only in expiring telemetry.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withLocationMetadata(array $data): array
    {
        $location = $data['location'] ?? null;

        if (! is_array($location) || ! is_numeric($location['latitude'] ?? null) || ! is_numeric($location['longitude'] ?? null)) {
            return $data;
        }

        $data['metadata'] = [...($data['metadata'] ?? []), 'location' => [
            'latitude' => round((float) $location['latitude'], 6),
            'longitude' => round((float) $location['longitude'], 6),
            'accuracy_m' => is_numeric($location['accuracy_m'] ?? null) ? round((float) $location['accuracy_m'], 1) : null,
            'captured_at' => is_string($location['captured_at'] ?? null) ? $location['captured_at'] : null,
        ]];

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function createEvent(ServiceVisit $visit, ?string $versionId, string $type, ?string $from, string $to, array $data, string $fingerprint): ServiceVisitEvent
    {
        return ServiceVisitEvent::create([
            'organization_id' => $visit->organization_id,
            'branch_id' => $visit->branch_id,
            'service_visit_id' => $visit->id,
            'service_visit_version_id' => $versionId,
            'event_type' => $type,
            'from_status' => $from,
            'to_status' => $to,
            'actor_id' => $data['actor_id'],
            'reason' => $data['reason'],
            'idempotency_key' => $data['idempotency_key'],
            'request_fingerprint' => $fingerprint,
            'device_captured_at' => $data['device_captured_at'] ?? null,
            'occurred_at' => now(),
            'metadata' => $data['metadata'] ?? null,
        ]);
    }

    private function existingEvent(string $organizationId, string $idempotencyKey, string $fingerprint): ?ServiceVisitEvent
    {
        $event = ServiceVisitEvent::query()
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($event !== null && $event->request_fingerprint !== $fingerprint) {
            throw new DomainException('This idempotency key was already used for a different service-visit command.');
        }

        return $event;
    }

    /** @param array<string, mixed> $data */
    private function transitionWorkOrder(WorkOrder $workOrder, string $eventType, string $toStatus, array $data, string $visitEventId): void
    {
        $fromStatus = $workOrder->status;
        $idempotencyKey = 'visit-work-order-'.hash('sha256', $visitEventId.'|'.$eventType);
        $payload = [
            'work_order_id' => $workOrder->id,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $data['actor_id'],
            'service_visit_event_id' => $visitEventId,
        ];
        WorkOrderEvent::create([
            'organization_id' => $workOrder->organization_id,
            'branch_id' => $workOrder->branch_id,
            'work_order_id' => $workOrder->id,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $data['actor_id'],
            'reason' => $data['reason'],
            'idempotency_key' => $idempotencyKey,
            'request_fingerprint' => CommandFingerprint::make($payload),
            'device_captured_at' => $data['device_captured_at'] ?? null,
            'occurred_at' => now(),
            'metadata' => ['service_visit_event_id' => $visitEventId],
        ]);
        WorkOrder::allowProjectionUpdate(fn () => $workOrder->forceFill([
            'status' => $toStatus,
            'started_at' => $eventType === 'started' ? now() : $workOrder->started_at,
            'submitted_at' => $eventType === 'submitted' ? now() : $workOrder->submitted_at,
        ])->save());
    }

    private function updateAppointmentStatus(WorkOrder $workOrder, string $status, int $actorId, string $reason, string $source): void
    {
        $appointment = $workOrder->appointment;

        if ($appointment->status === $status) {
            return;
        }

        if ($status === 'in_progress' && in_array($appointment->status, ['completed', 'cancelled'], true)) {
            throw new DomainException('A completed or cancelled appointment cannot start field work.');
        }

        if ($status === 'completed' && $appointment->status === 'cancelled') {
            throw new DomainException('A cancelled appointment cannot be completed.');
        }

        $from = $appointment->status;
        $appointment->forceFill(['status' => $status])->save();
        AppointmentStatusHistory::create([
            'organization_id' => $appointment->organization_id,
            'appointment_id' => $appointment->id,
            'from_status' => $from,
            'to_status' => $status,
            'reason' => $reason,
            'actor_id' => $actorId,
            'occurred_at' => now(),
            'metadata' => ['source' => $source, 'work_order_id' => $workOrder->id],
        ]);
    }

    /** @param array<string, mixed> $data */
    private function fingerprint(array $data): string
    {
        unset($data['request_id']);

        foreach ($data as $key => $value) {
            if ($value instanceof DateTimeInterface) {
                $data[$key] = $value->format(DATE_ATOM);
            }
        }

        return CommandFingerprint::make($data);
    }

    private function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return is_string($value) ? trim($value) : $value;
        }

        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(fn (mixed $item): mixed => $this->canonicalize($item), $value);
    }

    private function audit(ServiceVisitEvent $event): void
    {
        AuditEvent::create([
            'organization_id' => $event->organization_id,
            'branch_id' => $event->branch_id,
            'actor_id' => $event->actor_id,
            'action' => 'service_visit.'.$event->event_type,
            'auditable_type' => ServiceVisit::class,
            'auditable_id' => $event->service_visit_id,
            'source' => 'service',
            'occurred_at' => now(),
            'idempotency_key' => hash('sha256', 'visit-audit|'.$event->organization_id.'|'.$event->idempotency_key),
            'metadata' => ['service_visit_event_id' => $event->id, 'version_id' => $event->service_visit_version_id, 'to_status' => $event->to_status],
        ]);
    }
}
