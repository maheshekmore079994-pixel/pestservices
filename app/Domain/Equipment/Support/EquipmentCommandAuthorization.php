<?php

namespace App\Domain\Equipment\Support;

use DomainException;
use Illuminate\Support\Facades\DB;

class EquipmentCommandAuthorization
{
    public function assertAllowed(
        string $organizationId,
        string $branchId,
        int $actorId,
        string $permission,
    ): void {
        $membership = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $actorId)
            ->where('status', 'active')
            ->first(['role', 'permissions']);

        if ($membership === null) {
            throw new DomainException('The equipment actor must be an active organization member.');
        }

        $role = strtolower((string) $membership->role);
        $administrator = in_array($role, [
            'owner', 'system_administrator', 'organization_admin', 'administrator', 'admin',
        ], true);

        if (! $administrator && ! $this->hasPermission($membership->permissions, $permission)) {
            throw new DomainException("The equipment actor is not allowed to perform {$permission}.");
        }

        if (! $administrator && ! DB::table('branch_user')
            ->where('branch_id', $branchId)
            ->where('user_id', $actorId)
            ->exists()) {
            throw new DomainException('The equipment actor is not assigned to this branch.');
        }
    }

    private function hasPermission(mixed $encoded, string $permission): bool
    {
        $decoded = is_string($encoded) ? json_decode($encoded, true) : $encoded;

        if (! is_array($decoded)) {
            return false;
        }

        $permissions = [];

        foreach ($decoded as $name => $allowed) {
            if (is_int($name) && is_string($allowed)) {
                $permissions[$allowed] = true;
            } elseif (is_string($name)) {
                $permissions[$name] = $allowed === true;
            }
        }

        if (($permissions['*'] ?? false) || ($permissions[$permission] ?? false)) {
            return true;
        }

        $segments = explode('.', $permission);

        while (count($segments) > 1) {
            array_pop($segments);

            if ($permissions[implode('.', $segments).'.*'] ?? false) {
                return true;
            }
        }

        return false;
    }
}
