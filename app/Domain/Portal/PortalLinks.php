<?php

namespace App\Domain\Portal;

use App\Models\Client;
use App\Models\ServiceVisit;
use Illuminate\Support\Str;

/**
 * Client portal links are capability URLs: whoever holds the link can read that client's
 * visit reports and upcoming visits, nothing else. The office can reset a link at any time.
 */
class PortalLinks
{
    public function ensureToken(Client $client): string
    {
        if ($client->portal_token === null) {
            $client->forceFill(['portal_token' => Str::random(48), 'portal_token_issued_at' => now()])->save();
        }

        return (string) $client->portal_token;
    }

    public function rotate(Client $client): string
    {
        $client->forceFill(['portal_token' => Str::random(48), 'portal_token_issued_at' => now()])->save();

        return (string) $client->portal_token;
    }

    public function homeUrl(Client $client): ?string
    {
        return $client->portal_token === null ? null : url('/portal/'.$client->portal_token);
    }

    public function visitUrl(Client $client, ServiceVisit $visit): string
    {
        return url('/portal/'.$this->ensureToken($client).'/visits/'.$visit->id);
    }
}
