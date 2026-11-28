<?php

namespace App\Http\Requests\Clients;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreClientRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'clients.create';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'code' => Str::upper(trim((string) $this->input('code'))),
            'email' => is_string($this->input('email')) ? Str::lower(trim($this->input('email'))) : null,
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:32', Rule::unique('clients')->where('organization_id', $this->organizationId())],
            'type' => ['required', Rule::in(['residential', 'commercial', 'industrial', 'government'])],
            'name' => ['required', 'string', 'max:255'],
            'contact_name' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email:rfc', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'tax_id' => ['nullable', 'string', 'max:64'],
            'billing_address' => ['nullable', 'array'],
            'billing_address.line_1' => ['nullable', 'string', 'max:255'],
            'billing_address.line_2' => ['nullable', 'string', 'max:255'],
            'billing_address.city' => ['nullable', 'string', 'max:120'],
            'billing_address.state' => ['nullable', 'string', 'max:120'],
            'billing_address.postal_code' => ['nullable', 'string', 'max:20'],
            'billing_address.country_code' => ['nullable', 'string', 'size:2'],
            'credit_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'notes' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
