<?php

namespace App\Domain\Visits\Support;

use DomainException;
use Illuminate\Support\Facades\DB;

class VisitCommandAuthorization
{
    public function assertAllowed(string $organizationId, string $branchId, int $actorId, string $permission): void
    {
        $membership = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $actorId)
            ->where('status', 'active')
            ->first(['role', 'permissions']);

        if ($membership === null) {
            throw new DomainException('The visit actor must be an active organization member.');
        }

        $role = strtolower((string) $membership->role);
        $administrator = in_array($role, ['owner', 'system_administrator', 'organization_admin', 'administrator', 'admin'], true);

        if (! $administrator && ! DB::table('branch_user')->where('branch_id', $branchId)->where('user_id', $actorId)->exists()) {
            throw new DomainException('The visit actor is not assigned to this branch.');
        }

        if ($administrator) {
            return;
        }

        $decoded = is_string($membership->permissions) ? json_decode($membership->permissions, true) : $membership->permissions;
        $permissions = [];

        if (is_array($decoded)) {
            foreach ($decoded as $name => $allowed) {
                if (is_int($name) && is_string($allowed)) {
                    $permissions[$allowed] = true;
                } elseif (is_string($name)) {
                    $permissions[$name] = $allowed === true;
                }
            }
        }

        if (($permissions['*'] ?? false) || ($permissions[$permission] ?? false)) {
            return;
        }

        throw new DomainException("The visit actor does not have the {$permission} permission.");
    }
}
