<?php

namespace App\Http\Requests\Equipment;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreEquipmentAssetRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'equipment.create';
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'asset_code' => Str::upper(trim((string) $this->input('asset_code'))),
            'serial_number' => $this->filled('serial_number')
                ? trim((string) $this->input('serial_number'))
                : null,
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $branchIds = app(OrganizationAccess::class)->allowedBranchIds($user);
        $branchId = $this->input('branch_id');

        return [
            'branch_id' => ['required', Rule::in($branchIds)],
            'stock_location_id' => [
                'required',
                Rule::exists('stock_locations', 'id')
                    ->where('organization_id', $this->organizationId())
                    ->where('branch_id', is_string($branchId) ? $branchId : '')
                    ->where('is_active', true),
            ],
            'asset_code' => [
                'required', 'string', 'max:80',
            ],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:80'],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'model_number' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'purchased_on' => ['nullable', 'date', 'before_or_equal:today'],
            'warranty_expires_on' => ['nullable', 'date', 'after_or_equal:purchased_on'],
            'condition' => ['required', Rule::in(['good', 'fair', 'damaged', 'unserviceable'])],
            'maintenance_due_on' => ['nullable', 'date'],
            'calibration_due_on' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }
}
