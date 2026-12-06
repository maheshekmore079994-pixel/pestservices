<?php

namespace App\Http\Controllers;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Http\Requests\Clients\ArchiveServiceSiteRequest;
use App\Http\Requests\Clients\StoreServiceSiteRequest;
use App\Http\Requests\Clients\UpdateServiceSiteRequest;
use App\Models\Client;
use App\Models\ServiceSite;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ServiceSiteController extends Controller
{
    public function index(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'clients.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $isAdministrator = $access->isOrganizationAdministrator($user);
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive', 'archived'])],
            'branch_id' => ['nullable', Rule::in(['all', ...$branchIds])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $branchId = (string) ($filters['branch_id'] ?? 'all');
        $scopedSites = ServiceSite::query()
            ->where('organization_id', $organizationId)
            ->when(! $isAdministrator, fn ($query) => $query->whereIn('branch_id', $branchIds));
        $sites = (clone $scopedSites)
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('code', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('city', 'like', "%{$search}%")
                ->orWhere('address_line_1', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%"))))
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->when($branchId !== 'all', fn ($query) => $query->where('branch_id', $branchId))
            ->with(['client:id,code,name,status', 'branch:id,code,name'])
            ->withCount('appointments')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(20)
            ->withQueryString();
        $branches = DB::table('branches')
            ->where('organization_id', $organizationId)
            ->whereIn('id', $branchIds)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'code', 'name']);
        $clients = Client::query()
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->when(! $isAdministrator, fn ($query) => $query
                ->whereHas('sites', fn ($query) => $query->whereIn('branch_id', $branchIds)))
            ->orderBy('name')
            ->get(['id', 'code', 'name']);

        return Inertia::render('service-sites/index', [
            'sites' => [
                'data' => $sites->getCollection()->map(fn (ServiceSite $site) => [
                    'id' => $site->id,
                    'client' => [
                        'id' => $site->client->id,
                        'code' => $site->client->code,
                        'name' => $site->client->name,
                    ],
                    'branch' => $site->branch === null ? null : [
                        'id' => $site->branch->id,
                        'code' => $site->branch->code,
                        'name' => $site->branch->name,
                    ],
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
                    'latitude' => $site->latitude,
                    'longitude' => $site->longitude,
                    'timezone' => $site->timezone,
                    'accessInstructions' => $site->access_instructions,
                    'status' => $site->status,
                    'appointmentsCount' => $site->appointments_count,
                    'updatedAt' => $site->updated_at?->toIso8601String(),
                ])->values(),
                'meta' => [
                    'currentPage' => $sites->currentPage(),
                    'lastPage' => $sites->lastPage(),
                    'total' => $sites->total(),
                    'from' => $sites->firstItem(),
                    'to' => $sites->lastItem(),
                ],
            ],
            'summary' => [
                'total' => (clone $scopedSites)->count(),
                'active' => (clone $scopedSites)->where('status', 'active')->count(),
                'withoutBranch' => $isAdministrator
                    ? ServiceSite::query()
                        ->where('organization_id', $organizationId)
                        ->whereNull('branch_id')
                        ->count()
                    : 0,
            ],
            'filters' => ['search' => $search, 'status' => $status, 'branchId' => $branchId],
            'options' => ['clients' => $clients, 'branches' => $branches],
            'permissions' => [
                'create' => $access->allows($user, 'clients.sites.create'),
                'update' => $access->allows($user, 'clients.sites.update'),
                'archive' => $access->allows($user, 'clients.sites.archive'),
            ],
        ]);
    }

    public function store(
        StoreServiceSiteRequest $request,
        string $client,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $organizationId = $request->organizationId();
        $clientRecord = $this->findClient($organizationId, $client);
        $this->ensureClientIsActive($clientRecord);

        $site = DB::transaction(function () use ($request, $audit, $organizationId, $clientRecord): ServiceSite {
            $site = ServiceSite::create([
                ...$request->validated(),
                'organization_id' => $organizationId,
                'client_id' => $clientRecord->id,
            ]);
            $audit->handle($request, $organizationId, 'client.site.created', $site, [
                'client_id' => $clientRecord->id,
                'code' => $site->code,
                'status' => $site->status,
            ]);

            return $site;
        });

        $this->flashSuccess("Service site {$site->code} created.");

        return $this->redirectAfterMutation($request);
    }

    public function update(
        UpdateServiceSiteRequest $request,
        string $client,
        string $site,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $organizationId = $request->organizationId();
        $clientRecord = $this->findClient($organizationId, $client);
        $this->ensureClientIsActive($clientRecord);
        $siteRecord = $this->findSite($organizationId, $clientRecord->id, $site);

        if ($siteRecord->status === 'archived') {
            throw new ConflictHttpException('Archived service sites cannot be edited.');
        }

        DB::transaction(function () use ($request, $audit, $organizationId, $siteRecord): void {
            $siteRecord->fill($request->validated());
            $changedFields = array_keys($siteRecord->getDirty());
            $siteRecord->save();
            $audit->handle($request, $organizationId, 'client.site.updated', $siteRecord, [
                'client_id' => $siteRecord->client_id,
                'changed_fields' => $changedFields,
            ]);
        });

        $this->flashSuccess("Service site {$siteRecord->code} updated.");

        return $this->redirectAfterMutation($request);
    }

    public function archive(
        ArchiveServiceSiteRequest $request,
        string $client,
        string $site,
        RecordAuditEvent $audit,
    ): RedirectResponse {
        $organizationId = $request->organizationId();
        $clientRecord = $this->findClient($organizationId, $client);
        $siteRecord = $this->findSite($organizationId, $clientRecord->id, $site);

        if ($siteRecord->status === 'archived') {
            $this->flashSuccess("Service site {$siteRecord->code} is already archived.");

            return $this->redirectAfterMutation($request);
        }

        DB::transaction(function () use ($request, $audit, $organizationId, $siteRecord): void {
            if ($siteRecord->status !== 'archived') {
                $siteRecord->update(['status' => 'archived']);
            }

            $audit->handle($request, $organizationId, 'client.site.archived', $siteRecord, [
                'client_id' => $siteRecord->client_id,
                'cascade_from_client_archive' => false,
            ]);
        });

        $this->flashSuccess("Service site {$siteRecord->code} archived.");

        return $this->redirectAfterMutation($request);
    }

    private function findClient(string $organizationId, string $clientId): Client
    {
        return Client::query()
            ->where('organization_id', $organizationId)
            ->whereKey($clientId)
            ->firstOrFail();
    }

    private function findSite(string $organizationId, string $clientId, string $siteId): ServiceSite
    {
        return ServiceSite::query()
            ->where('organization_id', $organizationId)
            ->where('client_id', $clientId)
            ->whereKey($siteId)
            ->firstOrFail();
    }

    private function ensureClientIsActive(Client $client): void
    {
        if ($client->status === 'archived') {
            throw ValidationException::withMessages([
                'client' => 'Archived clients cannot receive service-site changes.',
            ]);
        }
    }

    private function flashSuccess(string $message): void
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);
    }

    private function redirectAfterMutation(Request $request): RedirectResponse
    {
        return $request->input('workspace') === 'service-sites'
            ? to_route('service-sites.index')
            : to_route('clients.index');
    }
}
