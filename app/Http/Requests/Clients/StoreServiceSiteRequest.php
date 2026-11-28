<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreServiceSiteRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'clients.sites.create';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Str::upper(trim((string) $this->input('code'))),
            'country_code' => Str::upper(trim((string) $this->input('country_code', 'IN'))),
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'branch_id' => [
                'nullable',
                'string',
                Rule::exists('branches', 'id')->where('organization_id', $this->organizationId()),
            ],
            'code' => ['required', 'string', 'max:32', Rule::unique('service_sites')->where('organization_id', $this->organizationId())],
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'address_line_1' => ['required', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            'city' => ['required', 'string', 'max:120'],
            'state' => ['nullable', 'string', 'max:120'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['required', 'string', 'size:2'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'timezone' => ['required', 'timezone:all'],
            'access_instructions' => ['nullable', 'string', 'max:10000'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
        ];
    }
}
