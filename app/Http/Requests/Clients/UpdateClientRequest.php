<?php

namespace App\Http\Requests\Clients;

use Illuminate\Validation\Rule;

class UpdateClientRequest extends StoreClientRequest
{
    protected function permission(): string
    {
        return 'clients.update';
    }

    public function rules(): array
    {
        $rules = parent::rules();
        $rules['code'] = [
            'required',
            'string',
            'max:32',
            Rule::unique('clients')
                ->where('organization_id', $this->organizationId())
                ->ignore((string) $this->route('client')),
        ];

        return $rules;
    }
}
