<?php

namespace App\Domain\Tracking\Actions;

use App\Models\AuditEvent;
use App\Models\DutySession;
use App\Models\LocationPing;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Duty sessions and location pings.
 *
 * A staff member is tracked only between an explicit clock-on and clock-off,
 * and only from the device they clocked on with. Pings are telemetry with a
 * retention period; the positions that count as evidence (visit start and
 * finish) are sealed into the visit's immutable event metadata separately.
 */
class ManageDutySessions
{
    /**
     * @param  array<string, mixed>  $data  organization_id, actor_id, optional branch_id, device_id, location
     */
    public function clockOn(array $data): DutySession
    {
        return DB::transaction(function () use ($data): DutySession {
            $open = $this->openSession($data['organization_id'], $data['actor_id'], lock: true);

            if ($open !== null) {
                return $open;
            }

            $location = $this->location(is_array($data['location'] ?? null) ? $data['location'] : null);
            $session = DutySession::create([
                'organization_id' => $data['organization_id'],
                'branch_id' => $data['branch_id'] ?? null,
                'user_id' => $data['actor_id'],
                'device_id' => $data['device_id'] ?? null,
                'status' => 'on_duty',
                'started_at' => now(),
                'start_latitude' => $location['latitude'] ?? null,
                'start_longitude' => $location['longitude'] ?? null,
            ]);

            if ($location !== null) {
                $this->ping($session, $location, 'clock_on');
            }

            $this->audit($session, 'tracking.duty.started', ['device_id' => $session->device_id, 'shared_location' => $location !== null]);

            return $session;
        });
    }

    /**
     * @param  array<string, mixed>  $data  organization_id, actor_id, optional reason, location
     */
    public function clockOff(array $data): DutySession
    {
        return DB::transaction(function () use ($data): DutySession {
            $session = $this->openSession($data['organization_id'], $data['actor_id'], lock: true);

            if ($session === null) {
                throw new DomainException('You are not on duty.');
            }

            $location = $this->location(is_array($data['location'] ?? null) ? $data['location'] : null);

            if ($location !== null) {
                $this->ping($session, $location, 'clock_off');
            }

            $session->forceFill([
                'status' => 'off_duty',
                'ended_at' => now(),
                'ended_reason' => is_string($data['reason'] ?? null) ? $data['reason'] : 'clock_off',
                'end_latitude' => $location['latitude'] ?? null,
                'end_longitude' => $location['longitude'] ?? null,
            ])->save();
            $this->audit($session, 'tracking.duty.ended', ['reason' => $session->ended_reason, 'ping_count' => $session->ping_count]);

            return $session;
        });
    }

    /**
     * Accept a batch of positions from an on-duty device. Off-duty batches are
     * refused rather than silently stored, so a phone can never report a
     * position its owner did not agree to share.
     *
     * @param  array<string, mixed>  $data  organization_id, actor_id, optional device_id, pings
     * @return array{session: DutySession, accepted: int}
     */
    public function recordPings(array $data): array
    {
        return DB::transaction(function () use ($data): array {
            $session = $this->openSession($data['organization_id'], $data['actor_id'], lock: true);

            if ($session === null) {
                throw new DomainException('You are not on duty, so this device is not sharing location.');
            }

            if ($session->device_id !== null && ($data['device_id'] ?? null) !== null && $session->device_id !== $data['device_id']) {
                throw new DomainException('Location is shared only from the device you clocked on with.');
            }

            $accepted = 0;

            foreach ((array) $data['pings'] as $raw) {
                $location = $this->location(is_array($raw) ? $raw : null);

                if ($location === null) {
                    continue;
                }

                $this->ping($session, $location, 'ping');
                $accepted++;
            }

            return ['session' => $session->refresh(), 'accepted' => $accepted];
        });
    }

    /**
     * Record where a visit was started or finished. Works whether or not the
     * technician is clocked on, because the position belongs to the visit.
     *
     * @param  array<string, mixed>|null  $raw
     */
    public function recordVisitLocation(string $organizationId, int $userId, string $visitId, ?array $raw, string $source): ?LocationPing
    {
        $location = $this->location($raw);

        if ($location === null) {
            return null;
        }

        $session = $this->openSession($organizationId, $userId, lock: false);

        return $this->ping($session, $location, $source, $organizationId, $userId, $visitId);
    }

    /** Delete pings older than the retention window. Sessions and visit events are kept. */
    public function prune(int $retentionDays): int
    {
        return LocationPing::query()
            ->where('captured_at', '<', CarbonImmutable::now()->subDays($retentionDays))
            ->delete();
    }

    public function openSession(string $organizationId, int $userId, bool $lock): ?DutySession
    {
        return DutySession::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $userId)
            ->where('status', 'on_duty')
            ->whereNull('ended_at')
            ->when($lock, fn ($query) => $query->lockForUpdate())
            ->latest('started_at')
            ->first();
    }

    /**
     * @param  array{latitude: string, longitude: string, accuracy_m: string|null, speed_mps: string|null, captured_at: CarbonImmutable}  $location
     */
    private function ping(?DutySession $session, array $location, string $source, ?string $organizationId = null, ?int $userId = null, ?string $visitId = null): LocationPing
    {
        $ping = LocationPing::create([
            'organization_id' => $session !== null ? $session->organization_id : $organizationId,
            'user_id' => $session !== null ? $session->user_id : $userId,
            'duty_session_id' => $session?->id,
            'service_visit_id' => $visitId,
            'source' => $source,
            'latitude' => $location['latitude'],
            'longitude' => $location['longitude'],
            'accuracy_m' => $location['accuracy_m'],
            'speed_mps' => $location['speed_mps'],
            'captured_at' => $location['captured_at'],
            'received_at' => now(),
        ]);

        if ($session !== null && ($session->last_ping_at === null || $location['captured_at']->greaterThanOrEqualTo($session->last_ping_at))) {
            $session->forceFill([
                'ping_count' => $session->ping_count + 1,
                'last_ping_at' => $location['captured_at'],
                'last_latitude' => $location['latitude'],
                'last_longitude' => $location['longitude'],
                'last_accuracy_m' => $location['accuracy_m'],
            ])->save();
        } elseif ($session !== null) {
            $session->forceFill(['ping_count' => $session->ping_count + 1])->save();
        }

        return $ping;
    }

    /**
     * @param  array<string, mixed>|null  $raw
     * @return array{latitude: string, longitude: string, accuracy_m: string|null, speed_mps: string|null, captured_at: CarbonImmutable}|null
     */
    private function location(?array $raw): ?array
    {
        if ($raw === null || ! is_numeric($raw['latitude'] ?? null) || ! is_numeric($raw['longitude'] ?? null)) {
            return null;
        }

        $latitude = (float) $raw['latitude'];
        $longitude = (float) $raw['longitude'];

        if ($latitude < -90 || $latitude > 90 || $longitude < -180 || $longitude > 180) {
            return null;
        }

        $captured = is_string($raw['captured_at'] ?? null) ? CarbonImmutable::parse($raw['captured_at']) : CarbonImmutable::now();

        if ($captured->greaterThan(CarbonImmutable::now()->addMinutes(5))) {
            $captured = CarbonImmutable::now();
        }

        return [
            'latitude' => number_format($latitude, 6, '.', ''),
            'longitude' => number_format($longitude, 6, '.', ''),
            'accuracy_m' => is_numeric($raw['accuracy_m'] ?? null) ? number_format(min((float) $raw['accuracy_m'], 99999), 1, '.', '') : null,
            'speed_mps' => is_numeric($raw['speed_mps'] ?? null) ? number_format(max(0, min((float) $raw['speed_mps'], 999)), 2, '.', '') : null,
            'captured_at' => $captured->utc(),
        ];
    }

    /** @param array<string, mixed> $metadata */
    private function audit(DutySession $session, string $action, array $metadata): void
    {
        AuditEvent::create([
            'organization_id' => $session->organization_id,
            'branch_id' => $session->branch_id,
            'actor_id' => $session->user_id,
            'action' => $action,
            'auditable_type' => DutySession::class,
            'auditable_id' => $session->id,
            'source' => 'service',
            'occurred_at' => now(),
            'idempotency_key' => hash('sha256', $action.'|'.$session->id),
            'metadata' => $metadata,
        ]);
    }
}
