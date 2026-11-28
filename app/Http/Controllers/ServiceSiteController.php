<?php

namespace App\Http\Controllers;

use App\Domain\Audit\Actions\RecordAuditEvent;
use App\Http\Requests\Clients\ArchiveServiceSiteRequest;
use App\Http\Requests\Clients\StoreServiceSiteRequest;
use App\Http\Requests\Clients\UpdateServiceSiteRequest;
use App\Models\Client;
use App\Models\ServiceSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class ServiceSiteController extends Controller
{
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

        return to_route('clients.index');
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

        return to_route('clients.index');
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

            return to_route('clients.index');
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

        return to_route('clients.index');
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
}
