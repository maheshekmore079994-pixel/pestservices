<?php

namespace App\Http\Middleware;

use App\Domain\Tracking\Actions\ManageDutySessions;
use App\Models\User;
use App\Support\FieldMode;
use App\Support\OrganizationAccess;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $currentOrganization = null;
        $access = app(OrganizationAccess::class);

        if ($user?->current_organization_id !== null) {
            $organization = $user->organizations()
                ->whereKey($user->current_organization_id)
                ->first(['organizations.id', 'organizations.name']);

            if ($organization !== null) {
                $currentOrganization = [
                    'id' => $organization->id,
                    'name' => $organization->name,
                ];
            }
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $user,
            ],
            'authorization' => $this->authorization($user, $access),
            'currentOrganization' => $currentOrganization,
            'locale' => ($user instanceof User ? $user->locale : null) ?? $request->session()->get('locale', config('app.locale')),
            'supportedLocales' => config('naturepest.locales'),
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'duty' => fn () => $this->duty($user, $access),
            'tracking' => ['pingIntervalSeconds' => (int) config('naturepest.tracking.ping_interval_seconds', 120)],
        ];
    }

    /** @return array{sessionId: string, startedAt: string, pingCount: int, lastPingAt: string|null}|null */
    private function duty(?User $user, OrganizationAccess $access): ?array
    {
        if ($user === null || $user->current_organization_id === null || ! $access->allows($user, 'tracking.duty')) {
            return null;
        }

        $session = app(ManageDutySessions::class)->openSession($access->currentOrganizationId($user), (int) $user->id, lock: false);

        return $session === null ? null : [
            'sessionId' => $session->id,
            'startedAt' => $session->started_at->toIso8601String(),
            'pingCount' => $session->ping_count,
            'lastPingAt' => $session->last_ping_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function authorization(?User $user, OrganizationAccess $access): array
    {
        $modulePermissions = [
            'clients' => 'clients.view',
            'appointments' => 'appointments.view',
            'workOrders' => 'work_orders.view',
            'inventory' => 'inventory.view',
            'equipment' => 'equipment.view',
            'team' => 'team.view',
            'activity' => 'activity.view',
            'messages' => 'messages.view',
            'finance' => 'finance.view',
            'reports' => 'reports.view',
        ];
        $modules = ['dashboard' => $user !== null];
        $can = fn (string $permission): bool => $user !== null && $access->allows($user, $permission);

        foreach ($modulePermissions as $module => $permission) {
            $modules[$module] = $user !== null && $access->allows($user, $permission);
        }

        $modules['workOrders'] = $modules['workOrders']
            || $can('visits.view') || $can('visits.review') || $can('visits.complete');
        $modules['appointments'] = $modules['appointments']
            || $can('visits.view') || $can('visits.review') || $can('visits.complete');
        $modules['inventory'] = $modules['inventory'] || $can('visit_materials.view');

        return [
            'role' => $user === null ? null : $access->currentRole($user),
            'isAdministrator' => $user !== null && $access->isOrganizationAdministrator($user),
            'fieldMode' => $user !== null && app(FieldMode::class)->isFieldUser($user),
            'modules' => $modules,
            'actions' => [
                'clients' => [
                    'create' => $can('clients.create'),
                    'update' => $can('clients.update'),
                    'archive' => $can('clients.archive'),
                    'sites' => [
                        'create' => $can('clients.sites.create'),
                        'update' => $can('clients.sites.update'),
                        'archive' => $can('clients.sites.archive'),
                    ],
                ],
                'appointments' => [
                    'view' => $can('appointments.view'),
                    'create' => $can('appointments.create'),
                    'update' => $can('appointments.update'),
                    'dispatch' => $can('appointments.dispatch'),
                    'cancel' => $can('appointments.cancel'),
                ],
                'inventory' => [
                    'view' => $can('inventory.view'),
                    'products' => [
                        'create' => $can('inventory.products.create'),
                        'update' => $can('inventory.products.update'),
                    ],
                    'locations' => ['create' => $can('inventory.locations.create')],
                    'receive' => $can('inventory.receive'),
                    'viewCost' => $can('inventory.cost.view'),
                    'lookupBarcode' => $can('inventory.barcodes.lookup'),
                ],
                'equipment' => [
                    'create' => $can('equipment.create'),
                    'update' => $can('equipment.update'),
                    'assign' => $can('equipment.assign'),
                    'maintain' => $can('equipment.maintain'),
                    'viewCost' => $can('equipment.cost.view'),
                    'correct' => $can('equipment.correct') && $user !== null && $access->isOrganizationAdministrator($user),
                ],
                'workOrders' => [
                    'view' => $can('work_orders.view'),
                    'create' => $can('work_orders.create'),
                    'issue' => $can('work_orders.issue'),
                    'execute' => $can('work_orders.execute.assigned'),
                    'reconcile' => $can('work_orders.reconcile'),
                    'registerDocument' => $can('job_documents.register'),
                    'returnDocument' => $can('job_documents.return'),
                ],
                'visits' => [
                    'view' => $can('visits.view'),
                    'execute' => $can('visits.execute.assigned'),
                    'takeover' => $can('visits.execute.takeover'),
                    'review' => $can('visits.review'),
                    'complete' => $can('visits.complete'),
                ],
                'visitMaterials' => [
                    'view' => $can('visit_materials.view'),
                    'issue' => $can('visit_materials.issue'),
                    'recordOutcome' => $can('visit_materials.record_outcome'),
                    'recordOutcomeTakeover' => $can('visit_materials.record_outcome.takeover'),
                    'receiveReturn' => $can('visit_materials.receive_return'),
                    'approveAdjustment' => $can('visit_materials.approve_adjustment'),
                    'approveLoss' => $can('visit_materials.approve_loss'),
                    'reconcile' => $can('visit_materials.reconcile'),
                ],
                'team' => [
                    'create' => $can('team.create'),
                    'roles' => ['manage' => $can('team.roles.manage')],
                ],
                'tracking' => [
                    'duty' => $can('tracking.duty'),
                    'view' => $can('tracking.view'),
                ],
                'finance' => [
                    'view' => $can('finance.view'),
                    'invoices' => ['manage' => $can('finance.invoices.manage')],
                    'payments' => ['manage' => $can('finance.payments.manage'), 'collect' => $can('finance.payments.collect')],
                    'expenses' => ['manage' => $can('finance.expenses.manage'), 'submit' => $can('finance.expenses.submit')],
                    'cash' => ['settle' => $can('finance.cash.settle')],
                    'periods' => ['lock' => $can('finance.periods.lock')],
                ],
                'reports' => [
                    'view' => $can('reports.view'),
                    'export' => $can('reports.export'),
                ],
            ],
        ];
    }
}
