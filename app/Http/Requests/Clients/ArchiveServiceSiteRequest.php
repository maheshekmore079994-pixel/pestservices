<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\OrganizationFormRequest;

class ArchiveServiceSiteRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'clients.sites.archive';
    }

    /** @return array<string, never> */
    public function rules(): array
    {
        return [];
    }
}
