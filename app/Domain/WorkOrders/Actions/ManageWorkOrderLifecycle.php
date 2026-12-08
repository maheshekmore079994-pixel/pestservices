<?php

namespace App\Domain\WorkOrders\Actions;

use App\Domain\WorkOrders\Support\CommandFingerprint;
use App\Domain\WorkOrders\Support\WorkOrderCommandAuthorization;
use App\Models\Appointment;
use App\Models\AuditEvent;
use App\Models\JobDocument;
use App\Models\Organization;
use App\Models\WorkOrder;
use App\Models\WorkOrderEvent;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class ManageWorkOrderLifecycle
{
    public function __construct(
        private readonly WorkOrderCommandAuthorization $authorization,
        private readonly ManageJobDocumentCustody $documents,
    ) {}

    /** @param array<string, mixed> $data */
    public function prepare(array $data): WorkOrder
    {
        return DB::transaction(function () use ($data): WorkOrder {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            $existing = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint);

            if ($existing !== null) {
                return $existing->workOrder;
            }

            $appointment = Appointment::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['appointment_id'])
                ->with(['client', 'site', 'branch', 'assignee'])
                ->lockForUpdate()
                ->firstOrFail();
            $this->authorization->assertAllowed(
                $appointment->organization_id,
                $appointment->branch_id,
                $data['actor_id'],
                'work_orders.create',
            );

            if ($appointment->assigned_to === null || $appointment->assignee === null) {
                throw new DomainException('Assign an active technician before preparing a work order.');
            }

            if (in_array($appointment->status, ['completed', 'cancelled'], true)) {
                throw new DomainException('A completed or cancelled appointment cannot receive a work order.');
            }

            if (WorkOrder::query()->where('appointment_id', $appointment->id)->where('status', '!=', 'cancelled')->exists()) {
                throw new DomainException('This appointment already has an active work order.');
            }

            $mode = (string) $data['document_mode'];
            $requiredTypes = array_values(array_unique(array_map('strval', $data['required_document_types'] ?? [])));
            sort($requiredTypes);

            if (! in_array($mode, ['digital', 'physical', 'hybrid'], true)) {
                throw new DomainException('Unsupported work-order document mode.');
            }

            if (array_diff($requiredTypes, ['job_slip', 'signed_slip']) !== []) {
                throw new DomainException('Unsupported required job-document type.');
            }

            if ($mode === 'digital' && $requiredTypes !== []) {
                throw new DomainException('Digital work orders cannot require physical slips.');
            }

            if ($mode !== 'digital' && $requiredTypes === []) {
                throw new DomainException('Physical and hybrid work orders require at least one slip type.');
            }

            $snapshot = $this->snapshot($appointment);
            $workOrder = WorkOrder::create([
                'organization_id' => $appointment->organization_id,
                'branch_id' => $appointment->branch_id,
                'appointment_id' => $appointment->id,
                'work_order_number' => $this->nextNumber($appointment->organization_id),
                'status' => 'draft',
                'primary_technician_id' => $appointment->assigned_to,
                'document_mode' => $mode,
                'required_document_types' => $requiredTypes,
                'appointment_snapshot' => $snapshot,
                'snapshot_hash' => CommandFingerprint::make($snapshot),
                'created_by' => $data['actor_id'],
            ]);
            $event = $this->createEvent($workOrder, 'prepared', null, 'draft', $data, $fingerprint);
            $this->audit($event, 'work_order.prepared');

            return $workOrder;
        });
    }

    /** @param array<string, mixed> $data */
    public function transition(array $data): WorkOrderEvent
    {
        return DB::transaction(function () use ($data): WorkOrderEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $fingerprint = CommandFingerprint::make($this->fingerprintData($data));
            $existing = $this->existingEvent($data['organization_id'], $data['idempotency_key'], $fingerprint);

            if ($existing !== null) {
                return $existing;
            }

            $workOrder = WorkOrder::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['work_order_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $eventType = (string) $data['event_type'];
            $permission = match ($eventType) {
                'issued' => 'work_orders.issue',
                'started', 'submitted' => 'work_orders.execute.assigned',
                'custody_reconciled' => 'work_orders.reconcile',
                'cancelled' => 'work_orders.cancel',
                default => throw new DomainException('Unsupported work-order transition.'),
            };
            $this->authorization->assertAllowed(
                $workOrder->organization_id,
                $workOrder->branch_id,
                $data['actor_id'],
                $permission,
            );

            if (in_array($eventType, ['started', 'submitted'], true)
                && $data['actor_id'] !== $workOrder->primary_technician_id
                && ! $this->isAdministrator($workOrder->organization_id, $data['actor_id'])) {
                throw new DomainException('Only the assigned technician can execute this work order.');
            }

            $fromStatus = $workOrder->status;
            $toStatus = match ($eventType) {
                'issued' => $this->issue($workOrder, $data),
                'started' => $this->requireTransition($workOrder, ['issued'], 'in_progress'),
                'submitted' => $this->requireTransition($workOrder, ['in_progress'], 'submitted'),
                'custody_reconciled' => $this->reconcile($workOrder),
                'cancelled' => $this->requireTransition($workOrder, ['draft'], 'cancelled'),
            };
            $event = $this->createEvent($workOrder, $eventType, $fromStatus, $toStatus, $data, $fingerprint);
            WorkOrder::allowProjectionUpdate(function () use ($workOrder, $eventType, $toStatus): void {
                $workOrder->forceFill([
                    'status' => $toStatus,
                    'issued_at' => $eventType === 'issued' ? now() : $workOrder->issued_at,
                    'started_at' => $eventType === 'started' ? now() : $workOrder->started_at,
                    'submitted_at' => $eventType === 'submitted' ? now() : $workOrder->submitted_at,
                    'custody_reconciled_at' => $eventType === 'custody_reconciled' ? now() : $workOrder->custody_reconciled_at,
                ])->save();
            });
            $this->audit($event, 'work_order.'.$eventType);

            return $event;
        });
    }

    /** @param array<string, mixed> $data */
    private function issue(WorkOrder $workOrder, array $data): string
    {
        $this->requireTransition($workOrder, ['draft'], 'issued');
        $appointment = Appointment::query()
            ->where('organization_id', $workOrder->organization_id)
            ->where('branch_id', $workOrder->branch_id)
            ->whereKey($workOrder->appointment_id)
            ->with(['client', 'site', 'branch', 'assignee'])
            ->lockForUpdate()
            ->firstOrFail();

        if (in_array($appointment->status, ['completed', 'cancelled'], true)) {
            throw new DomainException('A completed or cancelled appointment cannot be issued.');
        }

        if ($appointment->assigned_to !== $workOrder->primary_technician_id
            || CommandFingerprint::make($this->snapshot($appointment)) !== $workOrder->snapshot_hash) {
            throw new DomainException('The appointment changed after preparation. Cancel this draft and prepare a replacement work order.');
        }

        $technicianInBranch = DB::table('organization_user')
            ->join('branch_user', function ($join) use ($workOrder): void {
                $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                    ->where('branch_user.branch_id', '=', $workOrder->branch_id);
            })
            ->where('organization_user.organization_id', $workOrder->organization_id)
            ->where('organization_user.user_id', $workOrder->primary_technician_id)
            ->where('organization_user.status', 'active')
            ->exists();

        if (! $technicianInBranch) {
            throw new DomainException('The assigned technician is no longer active in the work-order branch.');
        }

        $documentIds = array_values(array_unique(array_map('strval', $data['job_document_ids'] ?? [])));
        $requiredTypes = $workOrder->required_document_types ?? [];

        if ($workOrder->document_mode === 'digital') {
            if ($documentIds !== []) {
                throw new DomainException('Digital work orders do not issue physical slips.');
            }

            return 'issued';
        }

        $documents = JobDocument::query()
            ->where('organization_id', $workOrder->organization_id)
            ->where('branch_id', $workOrder->branch_id)
            ->whereIn('id', $documentIds)
            ->lockForUpdate()
            ->get();
        $selectedTypes = $documents->pluck('document_type')->map(fn ($type) => (string) $type)->all();
        sort($selectedTypes);
        $expectedTypes = $requiredTypes;
        sort($expectedTypes);

        if ($documents->count() !== count($documentIds) || $selectedTypes !== $expectedTypes) {
            throw new DomainException('Select exactly one available slip for every required document type.');
        }

        $this->documents->issueForWorkOrder(
            $workOrder,
            $documentIds,
            $data['actor_id'],
            $data['idempotency_key'],
            (string) $data['reason'],
            $data['device_captured_at'] ?? null,
        );

        return 'issued';
    }

    private function reconcile(WorkOrder $workOrder): string
    {
        $this->requireTransition($workOrder, ['submitted'], 'custody_reconciled');

        if ($workOrder->document_mode !== 'digital') {
            $documents = JobDocument::query()->where('work_order_id', $workOrder->id)->get();
            $expected = $workOrder->required_document_types ?? [];

            if ($documents->count() !== count($expected)
                || $documents->contains(fn (JobDocument $document) => ! in_array($document->status, ['returned', 'recovered_returned'], true))) {
                throw new DomainException('Every required physical slip must be returned or recovered before custody reconciliation.');
            }
        }

        return 'custody_reconciled';
    }

    /** @param list<string> $allowed */
    private function requireTransition(WorkOrder $workOrder, array $allowed, string $toStatus): string
    {
        if (! in_array($workOrder->status, $allowed, true)) {
            throw new DomainException("A work order in {$workOrder->status} status cannot move to {$toStatus}.");
        }

        return $toStatus;
    }

    /** @param array<string, mixed> $data */
    private function createEvent(
        WorkOrder $workOrder,
        string $eventType,
        ?string $fromStatus,
        string $toStatus,
        array $data,
        string $fingerprint,
    ): WorkOrderEvent {
        return WorkOrderEvent::create([
            'organization_id' => $workOrder->organization_id,
            'branch_id' => $workOrder->branch_id,
            'work_order_id' => $workOrder->id,
            'event_type' => $eventType,
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'actor_id' => $data['actor_id'],
            'reason' => $data['reason'],
            'idempotency_key' => $data['idempotency_key'],
            'request_fingerprint' => $fingerprint,
            'device_captured_at' => $data['device_captured_at'] ?? null,
            'occurred_at' => now(),
            'metadata' => ['job_document_ids' => $data['job_document_ids'] ?? []],
        ]);
    }

    private function existingEvent(string $organizationId, string $idempotencyKey, string $fingerprint): ?WorkOrderEvent
    {
        $event = WorkOrderEvent::query()
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($event !== null && $event->request_fingerprint !== $fingerprint) {
            throw new DomainException('This idempotency key was already used for a different work-order command.');
        }

        return $event;
    }

    /** @return array<string, mixed> */
    private function snapshot(Appointment $appointment): array
    {
        return [
            'appointment_id' => $appointment->id,
            'appointment_number' => $appointment->appointment_number,
            'branch' => ['id' => $appointment->branch_id, 'code' => $appointment->branch->code, 'name' => $appointment->branch->name],
            'client' => ['id' => $appointment->client_id, 'code' => $appointment->client->code, 'name' => $appointment->client->name],
            'site' => [
                'id' => $appointment->service_site_id,
                'code' => $appointment->site->code,
                'name' => $appointment->site->name,
                'address_line_1' => $appointment->site->address_line_1,
                'address_line_2' => $appointment->site->address_line_2,
                'city' => $appointment->site->city,
                'state' => $appointment->site->state,
                'postal_code' => $appointment->site->postal_code,
            ],
            'service_type' => $appointment->service_type,
            'scheduled_start' => $appointment->scheduled_start->toIso8601String(),
            'scheduled_end' => $appointment->scheduled_end->toIso8601String(),
            'timezone' => $appointment->timezone,
            'instructions' => $appointment->instructions,
            'technician' => ['id' => $appointment->assigned_to, 'name' => $appointment->assignee?->name],
        ];
    }

    private function nextNumber(string $organizationId): string
    {
        $sequence = WorkOrder::query()->where('organization_id', $organizationId)->count() + 1;

        return 'WO-'.now()->format('Ymd').'-'.str_pad((string) $sequence, 6, '0', STR_PAD_LEFT);
    }

    private function isAdministrator(string $organizationId, int $actorId): bool
    {
        $role = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $actorId)
            ->where('status', 'active')
            ->value('role');

        return is_string($role) && in_array(strtolower($role), [
            'owner', 'system_administrator', 'organization_admin', 'administrator', 'admin',
        ], true);
    }

    /** @param array<string, mixed> $data */
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function fingerprintData(array $data): array
    {
        unset($data['request_id']);

        foreach (['job_document_ids', 'required_document_types'] as $key) {
            if (is_array($data[$key] ?? null)) {
                $data[$key] = array_values(array_unique(array_map('strval', $data[$key])));
                sort($data[$key]);
            }
        }

        return collect($data)
            ->map(fn ($value) => $value instanceof DateTimeInterface ? $value->format(DATE_ATOM) : $value)
            ->all();
    }

    private function audit(WorkOrderEvent $event, string $action): void
    {
        AuditEvent::create([
            'organization_id' => $event->organization_id,
            'branch_id' => $event->branch_id,
            'actor_id' => $event->actor_id,
            'action' => $action,
            'auditable_type' => WorkOrder::class,
            'auditable_id' => $event->work_order_id,
            'source' => 'web',
            'occurred_at' => now(),
            'idempotency_key' => hash('sha256', 'audit|'.$event->organization_id.'|'.$event->idempotency_key),
            'metadata' => ['work_order_event_id' => $event->id, 'to_status' => $event->to_status],
        ]);
    }
}
