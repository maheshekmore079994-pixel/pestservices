<?php

namespace App\Domain\Messaging\Actions;

use App\Domain\Portal\PortalLinks;
use App\Models\Organization;
use App\Models\ServiceVisit;

/**
 * Messages triggered by the visit ledger. Called inside the completing transaction;
 * delivery is queued after commit.
 */
class VisitNotifier
{
    public function __construct(private readonly QueueMessage $queue, private readonly PortalLinks $links) {}

    public function completed(ServiceVisit $visit, ?int $actorId): void
    {
        $visit->loadMissing(['workOrder.appointment.client', 'workOrder.appointment.site']);
        $appointment = $visit->workOrder->appointment;
        $client = $appointment->client;
        $organization = Organization::query()->find($visit->organization_id);
        if ($organization === null || $client->phone === null) {
            return;
        }

        $this->queue->handle(
            organization: $organization,
            template: 'visit.completed',
            phone: $client->phone,
            vars: [
                'service' => $appointment->service_type,
                'site' => $appointment->site->name,
                'client' => $client->name,
                'url' => $this->links->visitUrl($client, $visit),
            ],
            recipient: ['type' => 'client', 'id' => $client->id, 'name' => $client->contact_name ?: $client->name],
            related: $visit,
            branchId: $visit->branch_id,
            triggeredBy: $actorId,
            locale: $organization->default_locale,
        );
    }
}
