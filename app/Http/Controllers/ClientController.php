<?php

namespace App\Http\Controllers;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Http\Requests\Clients\ArchiveClientRequest;
use App\Http\Requests\Clients\StoreClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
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

        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'active', 'inactive', 'archived'])],
            'type' => ['nullable', Rule::in(['all', 'residential', 'commercial', 'industrial', 'government'])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $status = (string) ($filters['status'] ?? 'all');
        $type = (string) ($filters['type'] ?? 'all');

        $clients = Client::query()
            ->where('organization_id', $organizationId)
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
                    'status' => $client->status,
                    'sitesCount' => $client->sites_count,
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
