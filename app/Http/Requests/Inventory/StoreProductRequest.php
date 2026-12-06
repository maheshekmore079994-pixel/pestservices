<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreProductRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'inventory.products.create';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sku' => Str::upper(trim((string) $this->input('sku'))),
            'base_unit' => Str::lower(trim((string) $this->input('base_unit'))),
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'sku' => ['required', 'string', 'max:64', Rule::unique('products')->where('organization_id', $this->organizationId())],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['chemical', 'consumable', 'material'])],
            'base_unit' => ['required', Rule::in(['ml', 'l', 'g', 'kg', 'unit', 'piece', 'tablet', 'sachet', 'box'])],
            'requires_batch' => ['required', 'boolean'],
            'requires_expiry' => ['required', 'boolean', 'declined_if:requires_batch,false'],
            'status' => ['required', Rule::in(['active', 'inactive', 'recalled'])],
        ];
    }
}
