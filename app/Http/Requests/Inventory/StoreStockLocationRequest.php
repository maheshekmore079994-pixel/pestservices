<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\OrganizationFormRequest;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreStockLocationRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'inventory.locations.create';
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Str::upper(trim((string) $this->input('code')))]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'string', Rule::in(app(OrganizationAccess::class)->allowedBranchIds($this->user()))],
            'type' => ['required', Rule::in(['warehouse', 'quarantine'])],
            'code' => ['required', 'string', 'max:64', Rule::unique('stock_locations')->where('organization_id', $this->organizationId())],
            'name' => ['required', 'string', 'max:255'],
        ];
    }
}
