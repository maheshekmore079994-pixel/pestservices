<?php

namespace App\Http\Controllers;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Http\Requests\Roles\ArchiveAccessRoleRequest;
use App\Http\Requests\Roles\StoreAccessRoleRequest;
use App\Http\Requests\Roles\UpdateAccessRoleRequest;
use App\Models\AccessRole;
use App\Models\User;
use App\Support\OrganizationAccess;
use App\Support\RoleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class AccessRoleController extends Controller
{
    public function index(Request $request, OrganizationAccess $access, RoleCatalog $catalog): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'team.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $definitions = $catalog->definitions($organizationId, true);
        $assignmentCounts = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->selectRaw('role, count(*) as aggregate')
            ->groupBy('role')
            ->pluck('aggregate', 'role');
        $customRoleIds = AccessRole::query()
            ->where('organization_id', $organizationId)
            ->pluck('id', 'key');
        $roles = [];

        foreach ($definitions as $key => $definition) {
            $roles[] = [
                'id' => $definition['system'] ? null : $customRoleIds->get($key),
                'key' => $key,
                'name' => $definition['label'],
                'description' => $definition['description'],
                'permissions' => $definition['permissions'],
                'system' => $definition['system'],
                'status' => $definition['status'],
                'assignments' => (int) ($assignmentCounts[$key] ?? 0),
            ];
        }
        $permissionOptions = [];
        $configuredPermissions = config('naturepest_access.permissions', []);

        if (is_array($configuredPermissions)) {
            foreach ($configuredPermissions as $key => $label) {
                if (! is_string($key) || ! is_string($label)) {
                    continue;
                }

                $permissionOptions[] = [
                    'key' => $key,
                    'label' => $label,
                    'group' => str($key)->before('.')->headline()->toString(),
                ];
            }
        }

        return Inertia::render('roles/index', [
            'roles' => $roles,
            'permissionOptions' => $permissionOptions,
            'permissions' => ['manage' => $access->isOrganizationAdministrator($user)],
        ]);
    }

    public function store(StoreAccessRoleRequest $request, RecordAuditEvent $audit): RedirectResponse
    {
        $role = DB::transaction(function () use ($request, $audit): AccessRole {
            $role = AccessRole::create([
                ...$request->validated(),
                'organization_id' => $request->organizationId(),
                'status' => 'active',
            ]);
            $audit->handle($request, $request->organizationId(), 'access.role.created', $role, [
                'key' => $role->key,
                'permissions' => $role->permissions,
            ]);

            return $role;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Role {$role->name} created."]);

        return to_route('roles.index');
    }

    public function update(UpdateAccessRoleRequest $request, string $role, RecordAuditEvent $audit): RedirectResponse
    {
        $record = $this->findRole($request->organizationId(), $role);
        $before = $record->only(['name', 'description', 'permissions']);

        DB::transaction(function () use ($request, $audit, $record, $before): void {
            $record->update($request->validated());
            $audit->handle($request, $request->organizationId(), 'access.role.updated', $record, [
                'before' => $before,
                'after' => $record->only(['name', 'description', 'permissions']),
                'existing_assignments_keep_explicit_permissions' => true,
            ]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Role {$record->name} updated."]);

        return to_route('roles.index');
    }

    public function archive(ArchiveAccessRoleRequest $request, string $role, RecordAuditEvent $audit): RedirectResponse
    {
        $record = $this->findRole($request->organizationId(), $role);
        $assigned = DB::table('organization_user')
            ->where('organization_id', $request->organizationId())
            ->where('role', $record->key)
            ->exists();

        if ($assigned) {
            throw new ConflictHttpException('Reassign staff before archiving this role.');
        }

        DB::transaction(function () use ($request, $audit, $record): void {
            $record->update(['status' => 'inactive']);
            $audit->handle($request, $request->organizationId(), 'access.role.archived', $record, [
                'key' => $record->key,
            ]);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => "Role {$record->name} archived."]);

        return to_route('roles.index');
    }

    private function findRole(string $organizationId, string $roleId): AccessRole
    {
        return AccessRole::query()
            ->where('organization_id', $organizationId)
            ->whereKey($roleId)
            ->firstOrFail();
    }
}
