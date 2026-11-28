<?php

namespace App\Http\Requests\Clients;

use Illuminate\Validation\Rule;

class UpdateServiceSiteRequest extends StoreServiceSiteRequest
{
    protected function permission(): string
    {
        return 'clients.sites.update';
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $rules['code'] = [
            'required',
            'string',
            'max:32',
            Rule::unique('service_sites')
                ->where('organization_id', $this->organizationId())
                ->ignore((string) $this->route('site')),
        ];

        return $rules;
    }
}
