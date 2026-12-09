<?php

namespace App\Http\Requests\VisitMaterials;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class ReconcileVisitMaterialRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visit_materials.reconcile';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:5', 'max:2000'], 'idempotency_key' => ['required', 'string', 'max:120'], 'device_captured_at' => ['nullable', 'date']];
    }
}
