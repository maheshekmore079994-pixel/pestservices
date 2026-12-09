<?php

namespace App\Http\Requests\VisitMaterials;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class IssueVisitMaterialRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visit_materials.issue';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'work_order_id' => ['required', 'string', 'max:26'], 'product_id' => ['required', 'string', 'max:26'],
            'product_batch_id' => ['nullable', 'string', 'max:26'], 'source_location_id' => ['required', 'string', 'max:26'],
            'custody_location_id' => ['required', 'string', 'max:26'], 'barcode_token_id' => ['nullable', 'string', 'max:26'],
            'quantity' => ['required', 'decimal:0,4', 'gt:0'], 'unit_code' => ['required', 'string', 'max:16'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'], 'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
