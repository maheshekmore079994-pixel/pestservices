<?php

namespace App\Domain\Inventory\Actions;

use App\Models\AuditEvent;
use App\Models\BarcodeScanEvent;
use App\Models\BarcodeToken;
use App\Models\Organization;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

class ApplyBarcodeScan
{
    /** @var array<string, list<string>> */
    private const TRANSITIONS = [
        'available' => ['issued', 'voided'],
        'issued' => ['consumed', 'returned', 'damaged', 'lost'],
        'returned' => ['issued', 'voided'],
    ];

    /**
     * @param  array{
     *   organization_id: string,
     *   code: string,
     *   to_status: 'issued'|'consumed'|'returned'|'damaged'|'lost'|'voided',
     *   actor_id: int,
     *   assigned_to?: int|null,
     *   source_type: string,
     *   source_id: string,
     *   idempotency_key: string,
     *   device_captured_at?: DateTimeInterface|string|null,
     *   metadata?: array<string, mixed>|null
     * } $data
     */
    public function apply(array $data): BarcodeScanEvent
    {
        return DB::transaction(function () use ($data): BarcodeScanEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $this->assertEvidence($data);
            $fingerprint = $this->fingerprint($data);

            $existing = BarcodeScanEvent::query()
                ->where('organization_id', $data['organization_id'])
                ->where('idempotency_key', $data['idempotency_key'])
                ->first();

            if ($existing !== null) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new DomainException('This idempotency key was already used for a different scan command.');
                }

                return $existing;
            }

            $this->assertMember($data['organization_id'], $data['actor_id'], 'scan actor');
            $token = BarcodeToken::query()->where('code', $data['code'])->lockForUpdate()->firstOrFail();

            if ($token->organization_id !== $data['organization_id']) {
                throw new DomainException('The barcode token belongs to another organization.');
            }

            $allowed = self::TRANSITIONS[$token->status] ?? [];

            if (! in_array($data['to_status'], $allowed, true)) {
                throw new DomainException("Barcode transition {$token->status} → {$data['to_status']} is not allowed.");
            }

            if ($data['to_status'] === 'issued') {
                $assignedTo = $data['assigned_to'] ?? null;

                if ($assignedTo === null) {
                    throw new DomainException('Issuing a barcode token requires a technician or custodian.');
                }

                $this->assertMember($data['organization_id'], $assignedTo, 'assigned custodian');
                $this->assertBatchCanBeUsed($token);
            }

            if ($data['to_status'] === 'consumed') {
                $this->assertBatchCanBeUsed($token);
            }

            $fromStatus = $token->status;
            $token->update([
                'status' => $data['to_status'],
                'assigned_to' => $data['to_status'] === 'issued'
                    ? $data['assigned_to']
                    : (in_array($data['to_status'], ['returned', 'voided'], true) ? null : $token->assigned_to),
                'last_scanned_at' => now(),
                'consumed_at' => $data['to_status'] === 'consumed' ? now() : $token->consumed_at,
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
            ]);

            $event = BarcodeScanEvent::create([
                'organization_id' => $data['organization_id'],
                'barcode_token_id' => $token->id,
                'actor_id' => $data['actor_id'],
                'from_status' => $fromStatus,
                'to_status' => $data['to_status'],
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
                'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'occurred_at' => now(),
                'metadata' => $data['metadata'] ?? null,
            ]);

            AuditEvent::create([
                'organization_id' => $data['organization_id'],
                'actor_id' => $data['actor_id'],
                'action' => 'barcode.transition.applied',
                'auditable_type' => BarcodeToken::class,
                'auditable_id' => $token->id,
                'idempotency_key' => hash('sha256', 'barcode-audit:'.$data['idempotency_key']),
                'source' => 'scanner',
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'metadata' => [
                    'from_status' => $fromStatus,
                    'to_status' => $data['to_status'],
                    'source_type' => $data['source_type'],
                    'source_id' => $data['source_id'],
                ],
            ]);

            return $event;
        }, 3);
    }

    /**
     * Correct a terminal token projection without erasing the original scan.
     * The first appended scan reverses the original terminal transition back
     * to issued custody; the second appends the corrected terminal outcome.
     *
     * @param  array{
     *   organization_id: string,
     *   original_scan_event_id: string,
     *   to_status: string,
     *   actor_id: int,
     *   assigned_to: int,
     *   source_type: string,
     *   source_id: string,
     *   idempotency_key: string,
     *   reason: string,
     *   device_captured_at?: DateTimeInterface|string|null,
     *   metadata?: array<string, mixed>|null
     * } $data
     */
    public function correctTerminal(array $data): BarcodeScanEvent
    {
        return DB::transaction(function () use ($data): BarcodeScanEvent {
            Organization::query()->whereKey($data['organization_id'])->lockForUpdate()->firstOrFail();
            $this->assertEvidence([
                'code' => 'correction',
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
                'idempotency_key' => $data['idempotency_key'],
            ]);
            $this->assertMember($data['organization_id'], $data['actor_id'], 'correction actor');
            $this->assertMember($data['organization_id'], $data['assigned_to'], 'assigned custodian');

            $original = BarcodeScanEvent::query()
                ->where('organization_id', $data['organization_id'])
                ->whereKey($data['original_scan_event_id'])
                ->lockForUpdate()
                ->firstOrFail();
            $token = BarcodeToken::query()->whereKey($original->barcode_token_id)->lockForUpdate()->firstOrFail();
            $target = (string) $data['to_status'];
            if (! in_array($original->to_status, ['consumed', 'returned', 'damaged', 'lost'], true)
                || ! in_array($target, ['consumed', 'returned', 'damaged', 'lost'], true)
                || $target === $original->to_status) {
                throw new DomainException('Barcode correction requires a different terminal outcome.');
            }
            if ($token->status !== $original->to_status) {
                throw new DomainException('The barcode projection no longer matches the outcome being corrected.');
            }
            if (BarcodeScanEvent::query()->where('reversal_of_id', $original->id)->exists()) {
                throw new DomainException('This barcode outcome already has a correction.');
            }

            $fingerprint = hash('sha256', json_encode([
                'organization_id' => $data['organization_id'],
                'original_scan_event_id' => $original->id,
                'to_status' => $target,
                'actor_id' => $data['actor_id'],
                'assigned_to' => $data['assigned_to'],
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
                'reason' => $data['reason'],
                'device_captured_at' => $this->normalizeCaptureTime($data['device_captured_at'] ?? null),
                'metadata' => $data['metadata'] ?? null,
            ], JSON_THROW_ON_ERROR));
            $finalKey = hash('sha256', 'barcode-correction-final|'.$data['idempotency_key']);
            $existing = BarcodeScanEvent::query()
                ->where('organization_id', $data['organization_id'])
                ->where('idempotency_key', $finalKey)
                ->first();
            if ($existing !== null) {
                if ($existing->request_fingerprint !== $fingerprint) {
                    throw new DomainException('This idempotency key was already used for a different barcode correction.');
                }

                return $existing;
            }

            $reverse = BarcodeScanEvent::create([
                'organization_id' => $data['organization_id'],
                'barcode_token_id' => $token->id,
                'actor_id' => $data['actor_id'],
                'from_status' => $token->status,
                'to_status' => 'issued',
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
                'reversal_of_id' => $original->id,
                'idempotency_key' => hash('sha256', 'barcode-correction-reverse|'.$data['idempotency_key']),
                'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'occurred_at' => now(),
                'metadata' => [...($data['metadata'] ?? []), 'reason' => $data['reason']],
            ]);
            $final = BarcodeScanEvent::create([
                'organization_id' => $data['organization_id'],
                'barcode_token_id' => $token->id,
                'actor_id' => $data['actor_id'],
                'from_status' => 'issued',
                'to_status' => $target,
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
                'idempotency_key' => $finalKey,
                'request_fingerprint' => $fingerprint,
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'occurred_at' => now(),
                'metadata' => [...($data['metadata'] ?? []), 'reason' => $data['reason'], 'reversal_scan_event_id' => $reverse->id],
            ]);
            $token->update([
                'status' => $target,
                'assigned_to' => $target === 'returned' ? null : $data['assigned_to'],
                'last_scanned_at' => now(),
                'consumed_at' => $target === 'consumed' ? now() : null,
                'source_type' => $data['source_type'],
                'source_id' => $data['source_id'],
            ]);
            AuditEvent::create([
                'organization_id' => $data['organization_id'],
                'actor_id' => $data['actor_id'],
                'action' => 'barcode.transition.corrected',
                'auditable_type' => BarcodeToken::class,
                'auditable_id' => $token->id,
                'idempotency_key' => hash('sha256', 'barcode-correction-audit|'.$data['idempotency_key']),
                'source' => 'service',
                'device_captured_at' => $data['device_captured_at'] ?? null,
                'metadata' => [
                    'original_scan_event_id' => $original->id,
                    'reversal_scan_event_id' => $reverse->id,
                    'replacement_scan_event_id' => $final->id,
                    'from_status' => $original->to_status,
                    'to_status' => $target,
                    'source_type' => $data['source_type'],
                    'source_id' => $data['source_id'],
                ],
            ]);

            return $final;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    private function assertEvidence(array $data): void
    {
        foreach (['code', 'source_type', 'source_id', 'idempotency_key'] as $key) {
            if (! is_string($data[$key] ?? null) || trim((string) $data[$key]) === '') {
                throw new DomainException("{$key} is required for every barcode scan.");
            }
        }

        if (strlen($data['idempotency_key']) > 120) {
            throw new DomainException('The idempotency key may not exceed 120 characters.');
        }
    }

    private function assertMember(string $organizationId, int $userId, string $subject): void
    {
        $belongs = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->exists();

        if (! $belongs) {
            throw new DomainException("The {$subject} does not belong to this organization.");
        }
    }

    private function assertBatchCanBeUsed(BarcodeToken $token): void
    {
        $batch = $token->batch;

        if ($batch === null) {
            if ($token->product->requires_batch) {
                throw new DomainException('This barcode token requires a product batch.');
            }

            return;
        }

        if ($batch->status !== 'available') {
            throw new DomainException('The barcode batch is not available for use.');
        }

        if ($token->product->requires_expiry && $batch->expires_on === null) {
            throw new DomainException('The barcode batch requires an expiry date.');
        }

        if ($batch->expires_on !== null && $batch->expires_on->isBefore(today())) {
            throw new DomainException('An expired barcode batch cannot be issued or consumed.');
        }
    }

    /** @param array<string, mixed> $data */
    private function fingerprint(array $data): string
    {
        $deviceCapturedAt = $data['device_captured_at'] ?? null;

        $payload = [
            'organization_id' => $data['organization_id'],
            'code' => $data['code'],
            'to_status' => $data['to_status'],
            'actor_id' => $data['actor_id'],
            'assigned_to' => $data['assigned_to'] ?? null,
            'source_type' => $data['source_type'],
            'source_id' => $data['source_id'],
            'device_captured_at' => $this->normalizeCaptureTime($deviceCapturedAt),
            'metadata' => $data['metadata'] ?? null,
        ];

        return hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function normalizeCaptureTime(DateTimeInterface|string|null $value): ?string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(DATE_ATOM);
        }

        if ($value === null) {
            return null;
        }

        $timestamp = strtotime($value);

        if ($timestamp === false) {
            throw new DomainException('device_captured_at must be a valid timestamp.');
        }

        return date(DATE_ATOM, $timestamp);
    }
}
