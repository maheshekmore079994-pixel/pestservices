<?php

namespace App\Domain\Sync\Actions;

use App\Domain\Inventory\Actions\ManageVisitMaterialAllocation;
use App\Domain\Tracking\Actions\ManageDutySessions;
use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\WorkOrders\Support\CommandFingerprint;
use App\Http\Requests\VisitMaterials\RecordVisitMaterialOutcomeRequest;
use App\Http\Requests\Visits\StartServiceVisitRequest;
use App\Http\Requests\Visits\SubmitServiceVisitRequest;
use App\Models\AuditEvent;
use App\Models\DeviceRegistration;
use App\Models\SyncReceipt;
use App\Models\User;
use App\Support\OrganizationAccess;
use DomainException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Replays commands a device queued while offline.
 *
 * Every command is validated with the same rules and permission as its online
 * counterpart, then executed through the same domain action, so the offline
 * path can never do more than the online one. Each command yields exactly one
 * append-only receipt: `applied`, `duplicate` (same command id and payload
 * already processed), `rejected` (invalid, unauthorized, or not replayable),
 * or `conflict` (the ledger state no longer allows it and a person must
 * decide). A command id reused with a different payload is rejected.
 */
class ReplayCommandBatch
{
    /** @var array<string, array{permission: string, rules: class-string}> */
    public const COMMANDS = [
        'service_visits.start' => ['permission' => 'visits.execute.assigned', 'rules' => StartServiceVisitRequest::class],
        'service_visits.submit' => ['permission' => 'visits.execute.assigned', 'rules' => SubmitServiceVisitRequest::class],
        'visit_materials.outcome' => ['permission' => 'visit_materials.record_outcome', 'rules' => RecordVisitMaterialOutcomeRequest::class],
    ];

    public function __construct(
        private readonly OrganizationAccess $access,
        private readonly ManageServiceVisitLifecycle $visits,
        private readonly ManageVisitMaterialAllocation $materials,
    ) {}

    /**
     * @param  array{device_id: string, label?: string|null, platform?: string|null}  $device
     * @param  list<array{id: string, type: string, params?: array<string, mixed>, payload: array<string, mixed>, device_captured_at?: string|null, queued_at?: string|null}>  $commands
     * @return array{device: DeviceRegistration, receipts: list<SyncReceipt>}
     */
    public function handle(User $user, string $organizationId, array $device, array $commands, ?string $requestId = null): array
    {
        $registration = $this->registerDevice($user, $organizationId, $device);

        if ($registration->isRevoked()) {
            throw new DomainException('This device has been revoked. Sign in from an approved device and ask an administrator to restore access.');
        }

        $receipts = [];

        foreach ($commands as $command) {
            $receipts[] = $this->replay($user, $organizationId, $registration, $command, $requestId);
        }

        $registration->forceFill(['last_seen_at' => now(), 'batches_received' => $registration->batches_received + 1])->save();

        return ['device' => $registration, 'receipts' => $receipts];
    }

    /**
     * @param  array{id: string, type: string, params?: array<string, mixed>, payload: array<string, mixed>, device_captured_at?: string|null, queued_at?: string|null}  $command
     */
    private function replay(User $user, string $organizationId, DeviceRegistration $registration, array $command, ?string $requestId): SyncReceipt
    {
        $fingerprint = CommandFingerprint::make(['type' => $command['type'], 'params' => $command['params'] ?? [], 'payload' => $command['payload']]);
        $existing = SyncReceipt::query()->where('organization_id', $organizationId)->where('command_id', $command['id'])->first();

        if ($existing !== null) {
            if ($existing->request_fingerprint === $fingerprint) {
                return $existing;
            }

            // Never write a second receipt under the same command id: the original stays
            // authoritative and the tampered replay is recorded in the audit trail only.
            AuditEvent::create([
                'organization_id' => $organizationId,
                'actor_id' => $user->id,
                'action' => 'sync.command.rejected',
                'auditable_type' => $existing->getMorphClass(),
                'auditable_id' => $existing->id,
                'result' => 'denied',
                'reason' => 'Command id was already used for a different payload.',
                'request_id' => $requestId,
                'source' => 'offline_sync',
                'occurred_at' => now(),
                'metadata' => ['device_id' => $registration->device_id, 'command_id' => $existing->command_id, 'attempted_fingerprint' => $fingerprint],
            ]);

            return new SyncReceipt([
                'id' => (string) str()->ulid(),
                'organization_id' => $organizationId,
                'user_id' => $user->id,
                'device_registration_id' => $registration->id,
                'command_id' => $existing->command_id,
                'command_type' => $existing->command_type,
                'status' => 'rejected',
                'message' => 'Command id was already used for a different payload.',
                'request_fingerprint' => $fingerprint,
                'received_at' => now(),
                'processed_at' => now(),
            ]);
        }

        $definition = self::COMMANDS[$command['type']] ?? null;

        if ($definition === null) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'rejected', "Command type {$command['type']} cannot be replayed offline.", null, $requestId);
        }

        if (! $this->access->allows($user, $definition['permission'])) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'rejected', "Missing permission {$definition['permission']}.", null, $requestId);
        }

        $capturedAt = isset($command['device_captured_at']) ? Carbon::parse($command['device_captured_at']) : null;

        if ($capturedAt === null) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'rejected', 'Offline commands must carry the device capture time.', null, $requestId);
        }

        if ($capturedAt->greaterThan(now()->addMinutes((int) config('naturepest.sync.max_clock_skew_minutes')))) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'rejected', 'Device clock is ahead of the server; correct the device time and retry.', null, $requestId);
        }

        if ($capturedAt->lessThan(now()->subHours((int) config('naturepest.sync.max_age_hours')))) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'conflict', 'Command is older than the replay window; an office user must enter it with a reason.', null, $requestId);
        }

        $payload = [...$command['payload'], 'device_captured_at' => $capturedAt->toIso8601String()];
        $rules = new $definition['rules'];
        $validator = Validator::make($payload, $rules->rules());

        if ($validator->fails()) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'rejected', implode(' ', $validator->errors()->all()), null, $requestId);
        }

        $validated = $validator->validated();

        try {
            $result = match ($command['type']) {
                'service_visits.start' => $this->visits->start([...$validated, 'organization_id' => $organizationId, 'actor_id' => $user->id]),
                'service_visits.submit' => $this->visits->submit([...$validated, 'organization_id' => $organizationId, 'service_visit_id' => (string) ($command['params']['visit'] ?? ''), 'actor_id' => $user->id]),
                'visit_materials.outcome' => $this->materials->recordOutcome([...$validated, 'organization_id' => $organizationId, 'allocation_id' => (string) ($command['params']['allocation'] ?? ''), 'actor_id' => $user->id]),
                default => throw new DomainException('Unsupported command type.'),
            };
        } catch (DomainException $exception) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'conflict', $exception->getMessage(), null, $requestId);
        } catch (ModelNotFoundException) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'rejected', 'The record this command targets does not exist in your organization.', null, $requestId);
        } catch (ValidationException $exception) {
            return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'rejected', implode(' ', $exception->validator->errors()->all()), null, $requestId);
        }

        if (in_array($command['type'], ['service_visits.start', 'service_visits.submit'], true) && is_array($validated['location'] ?? null)) {
            $visitId = $command['type'] === 'service_visits.start' ? (string) $result->getKey() : (string) ($command['params']['visit'] ?? '');
            app(ManageDutySessions::class)->recordVisitLocation($organizationId, (int) $user->id, $visitId, $validated['location'], $command['type'] === 'service_visits.start' ? 'visit_start' : 'visit_submit');
        }

        return $this->receipt($user, $organizationId, $registration, $command, $fingerprint, 'applied', null, [$result->getMorphClass(), (string) $result->getKey()], $requestId);
    }

    /**
     * @param  array{id: string, type: string, params?: array<string, mixed>, payload: array<string, mixed>, device_captured_at?: string|null, queued_at?: string|null}  $command
     * @param  array{0: string, 1: string}|null  $result
     */
    private function receipt(User $user, string $organizationId, DeviceRegistration $registration, array $command, string $fingerprint, string $status, ?string $message, ?array $result, ?string $requestId): SyncReceipt
    {
        return DB::transaction(function () use ($user, $organizationId, $registration, $command, $fingerprint, $status, $message, $result, $requestId): SyncReceipt {
            $receipt = SyncReceipt::create([
                'organization_id' => $organizationId,
                'user_id' => $user->id,
                'device_registration_id' => $registration->id,
                'command_id' => mb_substr($command['id'], 0, 64),
                'command_type' => mb_substr($command['type'], 0, 64),
                'status' => $status,
                'message' => $message,
                'result_type' => $result[0] ?? null,
                'result_id' => $result[1] ?? null,
                'request_fingerprint' => $fingerprint,
                'device_captured_at' => isset($command['device_captured_at']) ? $this->safeDate($command['device_captured_at']) : null,
                'device_queued_at' => isset($command['queued_at']) ? $this->safeDate($command['queued_at']) : null,
                'received_at' => now(),
                'processed_at' => now(),
                'metadata' => ['params' => $command['params'] ?? []],
            ]);

            AuditEvent::create([
                'organization_id' => $organizationId,
                'actor_id' => $user->id,
                'action' => 'sync.command.'.$status,
                'auditable_type' => $receipt->getMorphClass(),
                'auditable_id' => $receipt->id,
                'result' => in_array($status, ['applied', 'duplicate'], true) ? 'success' : 'denied',
                'reason' => $message,
                'request_id' => $requestId,
                'source' => 'offline_sync',
                'device_captured_at' => $receipt->device_captured_at,
                'occurred_at' => now(),
                'metadata' => [
                    'device_id' => $registration->device_id, 'command_id' => $receipt->command_id, 'command_type' => $receipt->command_type,
                    'result_type' => $receipt->result_type, 'result_id' => $receipt->result_id,
                ],
            ]);

            return $receipt;
        });
    }

    /** @param array{device_id: string, label?: string|null, platform?: string|null} $device */
    private function registerDevice(User $user, string $organizationId, array $device): DeviceRegistration
    {
        $registration = DeviceRegistration::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->where('device_id', $device['device_id'])
            ->first();

        if ($registration !== null) {
            return $registration;
        }

        try {
            return DeviceRegistration::create([
                'organization_id' => $organizationId,
                'user_id' => $user->id,
                'device_id' => $device['device_id'],
                'label' => isset($device['label']) ? mb_substr((string) $device['label'], 0, 255) : null,
                'platform' => isset($device['platform']) ? mb_substr((string) $device['platform'], 0, 120) : null,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ]);
        } catch (Throwable) {
            return DeviceRegistration::query()
                ->where('organization_id', $organizationId)
                ->where('user_id', $user->id)
                ->where('device_id', $device['device_id'])
                ->firstOrFail();
        }
    }

    private function safeDate(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
