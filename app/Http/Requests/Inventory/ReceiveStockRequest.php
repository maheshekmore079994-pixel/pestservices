<?php

namespace App\Http\Requests\Inventory;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\Product;
use App\Models\StockLocation;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ReceiveStockRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'inventory.receive';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'lot_number' => Str::upper(trim((string) $this->input('lot_number'))),
            'unit_code' => Str::lower(trim((string) $this->input('unit_code'))),
            'currency' => Str::upper(trim((string) $this->input('currency', 'INR'))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = $this->organizationId();
        $branchIds = app(OrganizationAccess::class)->allowedBranchIds($this->user());

        return [
            'product_id' => ['required', 'string', Rule::exists('products', 'id')->where(fn ($query) => $query->where('organization_id', $organizationId)->where('status', 'active'))],
            'destination_location_id' => ['required', 'string', Rule::exists('stock_locations', 'id')->where(fn ($query) => $query->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds)->where('is_active', true)->whereIn('type', ['warehouse', 'quarantine']))],
            'lot_number' => ['required', 'string', 'max:120'],
            'manufactured_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:manufactured_on'],
            'batch_status' => ['required', Rule::in(['available', 'quarantined'])],
            'quantity' => ['required', 'regex:/^(?:0|[1-9]\d{0,11})(?:\.\d{1,4})?$/', 'not_in:0,0.0,0.00,0.000,0.0000'],
            'unit_code' => ['required', 'string', 'max:16'],
            'unit_cost_minor' => ['nullable', 'integer', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'supplier_reference' => ['nullable', 'string', 'max:120'],
            'reason' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $product = Product::query()
                ->where('organization_id', $this->organizationId())
                ->whereKey($this->string('product_id')->toString())
                ->first();
            $location = StockLocation::query()
                ->where('organization_id', $this->organizationId())
                ->whereKey($this->string('destination_location_id')->toString())
                ->first();

            if ($product === null || $location === null) {
                return;
            }

            if ($product->requires_expiry && ! is_string($this->input('expires_on'))) {
                $validator->errors()->add('expires_on', 'An expiry date is required for this product.');
            }

            if ($this->input('unit_code') !== $product->base_unit) {
                $validator->errors()->add('unit_code', 'Receipts must use the product base unit.');
            }

            $isExpired = is_string($this->input('expires_on')) && $this->date('expires_on')?->isBefore(today());

            if ($isExpired && ($location->type !== 'quarantine' || $this->input('batch_status') !== 'quarantined')) {
                $validator->errors()->add('expires_on', 'Expired stock must be received as quarantined stock into a quarantine location.');
            }
        });
    }
}
