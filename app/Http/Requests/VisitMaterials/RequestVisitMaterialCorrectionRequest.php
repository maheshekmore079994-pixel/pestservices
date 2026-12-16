<?php

namespace App\Http\Requests\VisitMaterials;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class RequestVisitMaterialCorrectionRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visit_materials.request_correction';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'corrected_event_type' => ['required', Rule::in(['consumed', 'return_received', 'waste_approved', 'damage_approved', 'loss_approved'])],
            'destination_location_id' => ['nullable', 'ulid'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
