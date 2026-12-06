<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class OrganizationAccess
{
    /** @var array<string, array{role: string, permissions: array<string, bool>}> */
    private array $memberships = [];

    public function currentOrganizationId(User $user): string
    {
        $organizationId = $user->current_organization_id;

        abort_unless(is_string($organizationId) && $this->membership($user, $organizationId) !== null, 403);

        return $organizationId;
    }

    public function allows(User $user, string $permission): bool
    {
        $organizationId = $user->current_organization_id;

        if (! is_string($organizationId)) {
            return false;
        }

        $membership = $this->membership($user, $organizationId);

        if ($membership === null) {
            return false;
        }

        if (in_array($membership['role'], ['owner', 'system_administrator', 'organization_admin', 'administrator', 'admin'], true)) {
            return true;
        }

        if (($membership['permissions']['*'] ?? false) || ($membership['permissions'][$permission] ?? false)) {
            return true;
        }

        $segments = explode('.', $permission);

        while (count($segments) > 1) {
            array_pop($segments);

            if ($membership['permissions'][implode('.', $segments).'.*'] ?? false) {
                return true;
            }
        }

        return false;
    }

    public function isOrganizationAdministrator(User $user): bool
    {
        $role = $this->currentRole($user);

        return $role !== null
            && in_array($role, ['owner', 'system_administrator', 'organization_admin', 'administrator', 'admin'], true);
    }

    public function currentRole(User $user): ?string
    {
        $organizationId = $user->current_organization_id;

        if (! is_string($organizationId)) {
            return null;
        }

        return $this->membership($user, $organizationId)['role'] ?? null;
    }

    /** @return list<string> */
    public function allowedBranchIds(User $user): array
    {
        $organizationId = $this->currentOrganizationId($user);
        $query = DB::table('branches')->where('organization_id', $organizationId);

        if (! $this->isOrganizationAdministrator($user)) {
            $query->whereIn('id', DB::table('branch_user')->where('user_id', $user->id)->select('branch_id'));
        }

        /** @var list<string> $ids */
        $ids = $query->pluck('id')->all();

        return $ids;
    }

    /** @return array{role: string, permissions: array<string, bool>}|null */
    private function membership(User $user, string $organizationId): ?array
    {
        $key = $user->id.':'.$organizationId;

        if (array_key_exists($key, $this->memberships)) {
            return $this->memberships[$key];
        }

        $row = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first(['role', 'permissions']);

        if ($row === null) {
            return null;
        }

        $decoded = is_string($row->permissions) ? json_decode($row->permissions, true) : $row->permissions;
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

        return $this->memberships[$key] = [
            'role' => strtolower((string) $row->role),
            'permissions' => $permissions,
        ];
    }
}
