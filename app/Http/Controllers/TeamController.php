<?php

namespace App\Http\Controllers;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Http\Requests\Team\StoreTeamMemberRequest;
use App\Http\Requests\Team\UpdateTeamMemberRequest;
use App\Models\Organization;
use App\Models\User;
use App\Support\OrganizationAccess;
use App\Support\RoleCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class TeamController extends Controller
{
    public function index(Request $request, OrganizationAccess $access, RoleCatalog $catalog): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->organizations()->doesntExist()) {
            return to_route('organization.setup');
        }

        abort_unless($access->allows($user, 'team.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $isAdministrator = $access->isOrganizationAdministrator($user);
        $organization = Organization::query()->findOrFail($organizationId);
        $members = $organization->users()
            ->when(! $isAdministrator, fn ($query) => $query->whereHas('branches', fn ($query) => $query
                ->where('branches.organization_id', $organizationId)
                ->whereIn('branches.id', $branchIds)))
            ->with(['branches' => fn ($query) => $query
                ->where('branches.organization_id', $organizationId)
                ->whereIn('branches.id', $branchIds)
                ->orderBy('branches.name')])
            ->orderBy('users.name')
            ->get();
        $roleDefinitions = $catalog->definitions($organizationId);
        /** @var array<string, string> $permissionLabels */
        $permissionLabels = config('naturepest_access.permissions', []);
        $roles = collect($roleDefinitions);
        $memberships = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->get(['user_id', 'role', 'permissions', 'status', 'joined_at'])
            ->keyBy('user_id');

        return Inertia::render('team/index', [
            'members' => $members->map(function (User $member) use ($memberships, $roles): array {
                $membership = $memberships->get($member->id);
                abort_if($membership === null, 500, 'Organization membership could not be loaded.');

                return [
                    'id' => $member->id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'phone' => $member->phone,
                    'locale' => $member->locale,
                    'role' => (string) $membership->role,
                    'roleLabel' => $roles->get($membership->role)['label'] ?? str($membership->role)->headline()->toString(),
                    'permissions' => $this->decodePermissions($membership->permissions),
                    'status' => (string) $membership->status,
                    'joinedAt' => $membership->joined_at,
                    'isProtected' => in_array($membership->role, ['owner', 'system_administrator'], true),
                    'branches' => $member->branches->map(fn ($branch) => [
                        'id' => $branch->id,
                        'code' => $branch->code,
                        'name' => $branch->name,
                    ])->values(),
                ];
            })->values(),
            'options' => [
                'branches' => DB::table('branches')
                    ->where('organization_id', $organizationId)
                    ->whereIn('id', $branchIds)
                    ->where('is_active', true)
                    ->orderBy('name')
                    ->get(['id', 'code', 'name']),
                'roles' => $roles->map(fn (array $definition, string $key) => [
                    'key' => $key,
                    'label' => $definition['label'],
                    'permissions' => $definition['permissions'],
                    'system' => $definition['system'],
                ])->values(),
                'permissions' => collect($permissionLabels)->map(fn (string $label, string $key) => [
                    'key' => $key,
                    'label' => $label,
                    'group' => str($key)->before('.')->headline()->toString(),
                ])->values(),
                'locales' => config('naturepest.locales'),
            ],
            'permissions' => [
                'manage' => $isAdministrator,
            ],
        ]);
    }

    public function store(StoreTeamMemberRequest $request, RecordAuditEvent $audit): RedirectResponse
    {
        $validated = $request->validated();
        $organizationId = $request->organizationId();
        $role = (string) $validated['role'];
        $permissions = $this->rolePermissions($role, $validated['permissions']);

        $member = DB::transaction(function () use ($request, $audit, $validated, $organizationId, $role, $permissions): User {
            $member = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'email_verified_at' => now(),
                'password' => Hash::make($validated['password']),
                'locale' => $validated['locale'],
                'preferred_timezone' => 'Asia/Kolkata',
                'current_organization_id' => $organizationId,
            ]);
            $member->organizations()->attach($organizationId, [
                'role' => $role,
                'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                'status' => 'active',
                'joined_at' => now(),
            ]);
            $this->syncBranches($member, $organizationId, $validated['branch_ids'], $role, $permissions);
            $audit->handle($request, $organizationId, 'team.member.created', $member, [
                'role' => $role,
                'permissions' => $permissions,
                'branch_ids' => array_values($validated['branch_ids']),
            ]);

            return $member;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$member->name} can now sign in at the admin portal."]);

        return to_route('team.index');
    }

    public function update(UpdateTeamMemberRequest $request, string $user, RecordAuditEvent $audit): RedirectResponse
    {
        $validated = $request->validated();
        $organizationId = $request->organizationId();
        $member = User::query()
            ->whereHas('organizations', fn ($query) => $query->where('organizations.id', $organizationId))
            ->findOrFail($user);
        $membership = DB::table('organization_user')
            ->where('organization_id', $organizationId)
            ->where('user_id', $member->id)
            ->firstOrFail();

        if (in_array($membership->role, ['owner', 'system_administrator'], true)) {
            throw new ConflictHttpException('Protected owner accounts cannot be changed from staff management.');
        }

        if ($member->is($request->user()) && $validated['status'] !== 'active') {
            throw new ConflictHttpException('You cannot deactivate your own account.');
        }

        $role = (string) $validated['role'];
        $status = (string) $validated['status'];
        $permissions = $this->rolePermissions($role, $validated['permissions']);
        $administratorRoles = ['owner', 'system_administrator', 'organization_admin', 'administrator', 'admin'];
        $previousBranchIds = DB::table('branch_user')
            ->join('branches', 'branches.id', '=', 'branch_user.branch_id')
            ->where('branches.organization_id', $organizationId)
            ->where('branch_user.user_id', $member->id)
            ->pluck('branch_user.branch_id')
            ->all();
        $changesGlobalIdentity = $member->name !== $validated['name']
            || $member->email !== $validated['email']
            || $member->phone !== ($validated['phone'] ?? null)
            || $member->locale !== $validated['locale']
            || filled($validated['password'] ?? null);

        if ($changesGlobalIdentity && $member->organizations()->count() > 1) {
            throw new ConflictHttpException('This account belongs to multiple organizations. Only its role, status, and branch scope can be changed here.');
        }

        DB::transaction(function () use ($request, $audit, $validated, $organizationId, $member, $membership, $administratorRoles, $role, $status, $permissions, $previousBranchIds): void {
            $administratorMemberships = DB::table('organization_user')
                ->where('organization_id', $organizationId)
                ->whereIn('role', $administratorRoles)
                ->lockForUpdate()
                ->get(['user_id', 'role', 'status']);

            if (in_array($membership->role, $administratorRoles, true)
                && ($status !== 'active' || ! in_array($role, $administratorRoles, true))
                && $administratorMemberships->where('status', 'active')->count() <= 1) {
                throw new ConflictHttpException('Keep at least one active administrator for the organization.');
            }

            $member->fill([...Arr::only($validated, ['name', 'email', 'locale']), 'phone' => $validated['phone'] ?? null]);

            if (filled($validated['password'] ?? null)) {
                $member->password = Hash::make($validated['password']);
            }

            $changedFields = array_keys($member->getDirty());
            $member->save();
            DB::table('organization_user')
                ->where('organization_id', $organizationId)
                ->where('user_id', $member->id)
                ->update([
                    'role' => $role,
                    'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
                    'status' => $status,
                    'deactivated_at' => $status === 'inactive' ? now() : null,
                ]);
            $this->syncBranches($member, $organizationId, $validated['branch_ids'], $role, $permissions);
            $audit->handle($request, $organizationId, 'team.member.updated', $member, [
                'changed_fields' => $changedFields,
                'before' => [
                    'role' => $membership->role,
                    'permissions' => $this->decodePermissions($membership->permissions),
                    'status' => $membership->status,
                    'branch_ids' => array_values($previousBranchIds),
                ],
                'after' => [
                    'role' => $role,
                    'permissions' => $permissions,
                    'status' => $status,
                    'branch_ids' => array_values($validated['branch_ids']),
                ],
                'password_reset' => filled($validated['password'] ?? null),
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$member->name}'s access was updated."]);

        return to_route('team.index');
    }

    /**
     * @param  list<string>  $selected
     * @return list<string>
     */
    private function rolePermissions(string $role, array $selected): array
    {
        if ($role === 'organization_admin') {
            return ['*'];
        }

        /** @var list<string> $allowed */
        $allowed = array_keys(config('naturepest_access.permissions', []));
        $permissions = array_values(array_unique(array_intersect($allowed, $selected)));

        return $permissions;
    }

    /** @return list<string> */
    private function decodePermissions(mixed $value): array
    {
        $decoded = is_string($value) ? json_decode($value, true) : $value;

        if (! is_array($decoded)) {
            return [];
        }

        $permissions = [];

        foreach ($decoded as $key => $value) {
            if (is_int($key) && is_string($value)) {
                $permissions[] = $value;
            } elseif (is_string($key) && $value === true) {
                $permissions[] = $key;
            }
        }

        return array_values(array_unique($permissions));
    }

    /** @param list<string> $branchIds
     * @param  list<string>  $permissions
     */
    private function syncBranches(User $member, string $organizationId, array $branchIds, string $role, array $permissions): void
    {
        $organizationBranchIds = DB::table('branches')
            ->where('organization_id', $organizationId)
            ->pluck('id');

        DB::table('branch_user')
            ->where('user_id', $member->id)
            ->whereIn('branch_id', $organizationBranchIds)
            ->delete();

        $rows = collect($branchIds)->map(fn (string $branchId) => [
            'branch_id' => $branchId,
            'user_id' => $member->id,
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ])->all();

        if ($rows !== []) {
            DB::table('branch_user')->insert($rows);
        }
    }
}
