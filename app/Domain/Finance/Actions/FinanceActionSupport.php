<?php

namespace App\Domain\Finance\Actions;

use App\Domain\WorkOrders\Support\CommandFingerprint;
use App\Domain\WorkOrders\Support\WorkOrderCommandAuthorization;
use App\Models\AuditEvent;
use App\Models\Organization;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Shared controls for finance commands: tenant locking, branch-scoped
 * authorization, idempotency fingerprints, and audit events.
 */
final class FinanceActionSupport
{
    public function __construct(private readonly WorkOrderCommandAuthorization $authorization) {}

    public function lockOrganization(string $organizationId): Organization
    {
        return Organization::query()->whereKey($organizationId)->lockForUpdate()->firstOrFail();
    }

    /**
     * Allow the command when the actor holds any of the listed permissions in the branch.
     *
     * @param  list<string>  $permissions
     */
    public function authorizeAny(string $organizationId, string $branchId, int $actorId, array $permissions): string
    {
        $failure = null;

        foreach ($permissions as $permission) {
            try {
                $this->authorization->assertAllowed($organizationId, $branchId, $actorId, $permission);

                return $permission;
            } catch (DomainException $exception) {
                $failure = $exception;
            }
        }

        throw $failure ?? new DomainException('The actor is not allowed to run this finance command.');
    }

    /** Organization-wide permission check for commands that have no branch, such as period locks. */
    public function authorizeOrganization(string $organizationId, int $actorId, string $permission): void
    {
        $membership = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $actorId)
            ->where('status', 'active')
            ->first(['role', 'permissions']);

        if ($membership === null) {
            throw new DomainException('The actor must be an active organization member.');
        }

        if (in_array(strtolower((string) $membership->role), ['owner', 'system_administrator', 'organization_admin', 'administrator', 'admin'], true)) {
            return;
        }

        $decoded = is_string($membership->permissions) ? json_decode($membership->permissions, true) : $membership->permissions;
        $granted = [];

        if (is_array($decoded)) {
            foreach ($decoded as $name => $allowed) {
                if (is_int($name) && is_string($allowed)) {
                    $granted[$allowed] = true;
                } elseif (is_string($name)) {
                    $granted[$name] = $allowed === true;
                }
            }
        }

        if (($granted['*'] ?? false) || ($granted[$permission] ?? false)) {
            return;
        }

        throw new DomainException("The actor does not have the {$permission} permission.");
    }

    /** @param array<string, mixed> $data */
    public function fingerprint(array $data): string
    {
        unset($data['actor_id'], $data['idempotency_key'], $data['device_captured_at'], $data['request_id']);

        return CommandFingerprint::make($data);
    }

    public function assertSameFingerprint(Model $existing, string $fingerprint, string $what): void
    {
        if ($existing->getAttribute('request_fingerprint') !== $fingerprint) {
            throw new DomainException("This idempotency key was already used for a different {$what} command.");
        }
    }

    public function wasAudited(Model $subject, string $organizationId, string $action, string $key, string $fingerprint): bool
    {
        $event = AuditEvent::query()
            ->where('organization_id', $organizationId)
            ->where('idempotency_key', hash('sha256', 'finance-audit|'.$action.'|'.$key))
            ->first();

        if ($event === null) {
            return false;
        }

        if ($event->action !== $action
            || $event->auditable_type !== $subject->getMorphClass()
            || $event->auditable_id !== (string) $subject->getKey()
            || ($event->metadata['request_fingerprint'] ?? null) !== $fingerprint) {
            throw new DomainException('This idempotency key was already used for a different finance transition.');
        }

        return true;
    }

    /** @param array<string, mixed> $metadata */
    public function audit(Model $subject, string $organizationId, ?string $branchId, int $actorId, string $action, string $key, array $metadata = []): void
    {
        AuditEvent::create([
            'organization_id' => $organizationId, 'branch_id' => $branchId, 'actor_id' => $actorId,
            'action' => $action, 'auditable_type' => $subject->getMorphClass(), 'auditable_id' => (string) $subject->getKey(),
            'source' => 'service', 'occurred_at' => now(), 'idempotency_key' => hash('sha256', 'finance-audit|'.$action.'|'.$key),
            'metadata' => $metadata,
        ]);
    }
}
