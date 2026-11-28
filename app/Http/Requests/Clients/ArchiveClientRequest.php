<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\OrganizationFormRequest;

class ArchiveClientRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'clients.archive';
    }

    /** @return array<string, never> */
    public function rules(): array
    {
        return [];
    }
}
