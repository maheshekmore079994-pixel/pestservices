<?php

namespace App\Http\Requests\VisitMaterials;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class RecordVisitMaterialOutcomeRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visit_materials.record_outcome';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'event_type' => ['required', Rule::in(['consumed', 'waste_reported', 'damage_reported', 'return_reported', 'loss_reported'])],
            'quantity' => ['required', 'decimal:0,4', 'gt:0'], 'unit_code' => ['required', 'string', 'max:16'],
            'destination_location_id' => ['nullable', 'string', 'max:26'], 'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'takeover_reason' => ['nullable', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'], 'device_captured_at' => ['nullable', 'date'], 'metadata' => ['nullable', 'array'],
        ];
    }
}
