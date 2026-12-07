<?php

namespace App\Http\Requests\Equipment;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class RecordEquipmentTransitionRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return in_array($this->input('event_type'), ['maintenance_started', 'maintenance_completed'], true)
            ? 'equipment.maintain'
            : 'equipment.assign';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'event_type' => ['required', Rule::in([
                'assigned', 'transferred', 'returned', 'maintenance_started',
                'maintenance_completed', 'missing_reported', 'recovered',
            ])],
            'to_custodian_user_id' => [
                'nullable', 'integer',
                Rule::exists('organization_user', 'user_id')
                    ->where('organization_id', $this->organizationId())
                    ->where('status', 'active'),
                'required_if:event_type,assigned,transferred',
            ],
            'to_stock_location_id' => [
                'nullable', 'string',
                Rule::exists('stock_locations', 'id')
                    ->where('organization_id', $this->organizationId())
                    ->where('is_active', true),
                'required_if:event_type,returned,maintenance_started,maintenance_completed,recovered',
            ],
            'condition_after' => ['required', Rule::in(['good', 'fair', 'damaged', 'unserviceable'])],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
            'maintenance_due_on' => ['nullable', 'date', 'required_if:event_type,maintenance_completed'],
            'calibration_due_on' => ['nullable', 'date'],
            'service_type' => ['nullable', Rule::in(['inspection', 'maintenance', 'repair', 'calibration']), 'required_if:event_type,maintenance_completed'],
            'performed_at' => ['nullable', 'date', 'before_or_equal:now', 'required_if:event_type,maintenance_completed'],
            'provider' => ['nullable', 'string', 'max:255'],
            'reference_number' => ['nullable', 'string', 'max:120'],
            'cost_minor' => ['nullable', 'integer', 'min:0'],
            'currency' => ['nullable', 'string', 'size:3'],
        ];
    }
}
