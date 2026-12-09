<?php

namespace App\Http\Requests\VisitMaterials;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class DecideVisitMaterialAdjustmentRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visit_materials.approve_adjustment';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
