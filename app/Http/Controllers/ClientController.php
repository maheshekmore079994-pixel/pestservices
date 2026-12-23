<?php

namespace App\Http\Controllers;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Domain\Portal\PortalLinks;
use App\Http\Requests\Clients\ArchiveClientRequest;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
use App\Models\Appointment;
use App\Models\AuditEvent;
use App\Models\Client;
use App\Models\ServiceSite;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ClientController extends Controller
{
    public function index(Request $request, OrganizationAccess $access): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->organizations()->doesntExist()) {
            return to_route('organization.setup');
        }

        abort_unless($access->allows($user, 'clients.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $isAdministrator = $access->isOrganizationAdministrator($user);

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive', 'archived'])],
            'type' => ['nullable', Rule::in(['all', 'residential', 'commercial', 'industrial', 'government'])],
            'selected' => ['nullable', 'string', 'max:26'],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $type = (string) ($filters['type'] ?? 'all');

        $scopedClients = Client::query()
            ->where('organization_id', $organizationId)
            ->when(! $isAdministrator, fn ($query) => $query->whereHas('sites', fn ($query) => $query->whereIn('branch_id', $branchIds)));
        $clients = (clone $scopedClients)
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('contact_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%");
                });
            })
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($type !== 'all', fn ($query) => $query->where('type', $type))
            ->withCount('sites')
            ->with(['sites' => fn ($query) => $query
                ->when(! $isAdministrator, fn ($query) => $query->whereIn('branch_id', $branchIds))
                ->select([
                    'id', 'client_id', 'branch_id', 'code', 'name', 'contact_name', 'phone',
                    'address_line_1', 'address_line_2', 'city', 'state', 'postal_code',
                    'country_code', 'timezone', 'access_instructions', 'status',
                ])
                ->orderBy('name')])
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();
        $selectedId = $filters['selected'] ?? null;
        $selectedClient = is_string($selectedId)
            ? (clone $scopedClients)
                ->with([
                    'sites' => fn ($query) => $query
                        ->when(! $isAdministrator, fn ($query) => $query->whereIn('branch_id', $branchIds))
                        ->with('branch:id,name,code')
                        ->orderBy('name'),
                    'appointments' => fn ($query) => $query
                        ->whereIn('branch_id', $branchIds)
                        ->with(['site:id,name,city', 'assignee:id,name'])
                        ->orderByDesc('scheduled_start')
                        ->limit(8),
                ])
                ->findOrFail($selectedId)
            : null;

        return Inertia::render('clients/index', [
            'clients' => [
                'data' => $clients->getCollection()->map(fn (Client $client) => [
                    'id' => $client->id,
                    'code' => $client->code,
                    'type' => $client->type,
                    'name' => $client->name,
                    'contactName' => $client->contact_name,
                    'email' => $client->email,
                    'phone' => $client->phone,
                    'taxId' => $client->tax_id,
                    'billingAddress' => $client->billing_address,
                    'creditTermsDays' => $client->credit_terms_days,
                    'notes' => $client->notes,
                    'status' => $client->status,
                    'sitesCount' => $client->sites_count,
                    'portalUrl' => app(PortalLinks::class)->homeUrl($client),
                    'portalIssuedAt' => $client->portal_token_issued_at?->toIso8601String(),
                    'updatedAt' => $client->updated_at?->toIso8601String(),
                    'sites' => $client->sites->map(fn (ServiceSite $site) => [
                        'id' => $site->id,
                        'branchId' => $site->branch_id,
                        'code' => $site->code,
                        'name' => $site->name,
                        'contactName' => $site->contact_name,
                        'phone' => $site->phone,
                        'addressLine1' => $site->address_line_1,
                        'addressLine2' => $site->address_line_2,
                        'city' => $site->city,
                        'state' => $site->state,
                        'postalCode' => $site->postal_code,
                        'countryCode' => $site->country_code,
                        'timezone' => $site->timezone,
                        'accessInstructions' => $site->access_instructions,
                        'status' => $site->status,
                    ])->values(),
                ])->values(),
                'meta' => [
                    'currentPage' => $clients->currentPage(),
                    'lastPage' => $clients->lastPage(),
                    'total' => $clients->total(),
                    'from' => $clients->firstItem(),
                    'to' => $clients->lastItem(),
                ],
            ],
            'summary' => [
                'totalClients' => (clone $scopedClients)->count(),
                'activeClients' => (clone $scopedClients)->where('status', 'active')->count(),
                'serviceSites' => ServiceSite::query()
                    ->where('organization_id', $organizationId)
                    ->when(! $isAdministrator, fn ($query) => $query->whereIn('branch_id', $branchIds))
                    ->count(),
            ],
            'selectedClient' => $selectedClient === null ? null : [
                'id' => $selectedClient->id,
                'code' => $selectedClient->code,
                'type' => $selectedClient->type,
                'name' => $selectedClient->name,
                'contactName' => $selectedClient->contact_name,
                'email' => $selectedClient->email,
                'phone' => $selectedClient->phone,
                'taxId' => $selectedClient->tax_id,
                'billingAddress' => $selectedClient->billing_address,
                'creditTermsDays' => $selectedClient->credit_terms_days,
                'notes' => $selectedClient->notes,
                'status' => $selectedClient->status,
                'updatedAt' => $selectedClient->updated_at?->toIso8601String(),
                'sites' => $selectedClient->sites->map(fn (ServiceSite $site) => [
                    'id' => $site->id,
                    'code' => $site->code,
                    'name' => $site->name,
                    'city' => $site->city,
                    'status' => $site->status,
                    'addressLine1' => $site->address_line_1,
                    'branch' => $site->branch === null ? null : [
                        'name' => $site->branch->name,
                        'code' => $site->branch->code,
                    ],
                ])->values(),
                'appointments' => $selectedClient->appointments->map(fn (Appointment $appointment) => [
                    'id' => $appointment->id,
                    'number' => $appointment->appointment_number,
                    'status' => $appointment->status,
                    'serviceType' => $appointment->service_type,
                    'scheduledStart' => $appointment->scheduled_start->toIso8601String(),
                    'site' => $appointment->site->name,
                    'technician' => $appointment->assignee?->name,
                ])->values(),
                'activity' => AuditEvent::query()
                    ->where('organization_id', $organizationId)
                    ->where(fn ($query) => $query
                        ->where(fn ($query) => $query
                            ->where('auditable_type', $selectedClient->getMorphClass())
                            ->where('auditable_id', $selectedClient->id))
                        ->orWhere(fn ($query) => $query
                            ->where('auditable_type', (new ServiceSite)->getMorphClass())
                            ->whereIn('auditable_id', $selectedClient->sites->pluck('id'))))
                    ->with('actor:id,name')
                    ->orderByDesc('occurred_at')
                    ->limit(8)
                    ->get()
                    ->map(fn (AuditEvent $event) => [
                        'id' => $event->id,
                        'action' => $event->action,
                        'actor' => $event->actor->name ?? 'System',
                        'occurredAt' => $event->occurred_at?->toIso8601String(),
                    ])->values(),
            ],
            'filters' => ['search' => $search, 'status' => $status, 'type' => $type],
            'permissions' => [
                'create' => $access->allows($user, 'clients.create'),
                'update' => $access->allows($user, 'clients.update'),
                'archive' => $access->allows($user, 'clients.archive'),
                'createSite' => $access->allows($user, 'clients.sites.create'),
                'updateSite' => $access->allows($user, 'clients.sites.update'),
                'archiveSite' => $access->allows($user, 'clients.sites.archive'),
            ],
        ]);
    }

    public function store(StoreClientRequest $request, RecordAuditEvent $audit): RedirectResponse
    {
        $client = DB::transaction(function () use ($request, $audit): Client {
            $client = Client::create([
                ...$request->validated(),
                'organization_id' => $request->organizationId(),
            ]);
            $audit->handle($request, $request->organizationId(), 'client.created', $client, [
                'code' => $client->code,
                'status' => $client->status,
            ]);

            return $client;
        });

        $this->flashSuccess("Client {$client->code} created.");

        return to_route('clients.index');
    }

    public function update(
        UpdateClientRequest $request,
        string $client,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $organizationId = $request->organizationId();
        $record = $this->findClient($organizationId, $client);

        if ($record->status === 'archived') {
            throw new ConflictHttpException('Archived clients cannot be edited.');
        }

        DB::transaction(function () use ($request, $audit, $organizationId, $record): void {
            $record->fill($request->validated());
            $changedFields = array_keys($record->getDirty());
            $record->save();

            $audit->handle($request, $organizationId, 'client.updated', $record, [
                'changed_fields' => $changedFields,
            ]);
        });

        $this->flashSuccess("Client {$record->code} updated.");

        return to_route('clients.index');
    }

    public function archive(
        ArchiveClientRequest $request,
        string $client,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $organizationId = $request->organizationId();
        $record = $this->findClient($organizationId, $client);

        if ($record->status === 'archived') {
            $this->flashSuccess("Client {$record->code} is already archived.");

            return to_route('clients.index');
        }

        DB::transaction(function () use ($request, $audit, $organizationId, $record): void {
            $archivedSiteIds = [];

            foreach ($record->sites()->where('status', '!=', 'archived')->lockForUpdate()->get() as $site) {
                $site->update(['status' => 'archived']);
                $archivedSiteIds[] = $site->id;
                $audit->handle($request, $organizationId, 'client.site.archived', $site, [
                    'client_id' => $record->id,
                    'cascade_from_client_archive' => true,
                ]);
            }

            if ($record->status !== 'archived') {
                $record->update(['status' => 'archived']);
            }

            $audit->handle($request, $organizationId, 'client.archived', $record, [
                'archived_site_ids' => $archivedSiteIds,
            ]);
        });

        $this->flashSuccess("Client {$record->code} archived.");

        return to_route('clients.index');
    }

    /** Creates the client's portal link, or replaces it when "rotate" is requested. */
    public function portalLink(Request $request, OrganizationAccess $access, RecordAuditEvent $audit, PortalLinks $links): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'clients.update'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $record = $this->findClient($organizationId, (string) $request->route('client'));
        $rotate = $request->boolean('rotate');
        $existed = $record->portal_token !== null;

        if ($rotate || ! $existed) {
            $rotate && $existed ? $links->rotate($record) : $links->ensureToken($record);
            $audit->handle($request, $organizationId, $existed ? 'client.portal_link.rotated' : 'client.portal_link.created', $record, ['client_code' => $record->code]);
            $this->flashSuccess($existed ? 'Portal link reset. The old link no longer works.' : 'Portal link created.');
        }

        return back();
    }

    private function findClient(string $organizationId, string $clientId): Client
    {
        return Client::query()
            ->where('organization_id', $organizationId)
            ->whereKey($clientId)
            ->firstOrFail();
    }

    private function flashSuccess(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }
}
