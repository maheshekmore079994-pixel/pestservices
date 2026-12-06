<?php

namespace App\Support;

use App\Models\AccessRole;

class RoleCatalog
{
    /**
     * @return array<string, array{label: string, description: string|null, permissions: list<string>, system: bool, status: string}>
     */
    public function definitions(string $organizationId, bool $includeInactive = false): array
    {
        /** @var array<string, array{label: string, permissions: list<string>}> $configured */
        $configured = config('naturepest_access.roles', []);
        $definitions = [];

        foreach ($configured as $key => $definition) {
            $definitions[$key] = [
                'label' => $definition['label'],
                'description' => null,
                'permissions' => $definition['permissions'],
                'system' => true,
                'status' => 'active',
            ];
        }

        $customRoles = AccessRole::query()
            ->where('organization_id', $organizationId)
            ->when(! $includeInactive, fn ($query) => $query->where('status', 'active'))
            ->orderBy('name')
            ->get();

        foreach ($customRoles as $role) {
            $definitions[$role->key] = [
                'label' => $role->name,
                'description' => $role->description,
                'permissions' => $role->permissions,
                'system' => false,
                'status' => $role->status,
            ];
        }

        return $definitions;
    }

    /** @return list<string> */
    public function keys(string $organizationId): array
    {
        return array_keys($this->definitions($organizationId));
    }
}
