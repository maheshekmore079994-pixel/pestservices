<?php

namespace App\Http\Requests\VisitMaterials;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class ReceiveVisitMaterialReturnRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visit_materials.receive_return';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'destination_location_id' => ['required', 'string', 'max:26'],
            'received_quantity' => ['required', 'decimal:0,4', 'min:0'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
