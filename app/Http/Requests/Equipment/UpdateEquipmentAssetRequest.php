<?php

namespace App\Http\Requests\Equipment;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class UpdateEquipmentAssetRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'equipment.update';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:80'],
            'manufacturer' => ['nullable', 'string', 'max:255'],
            'model_number' => ['nullable', 'string', 'max:120'],
            'serial_number' => ['nullable', 'string', 'max:120'],
            'purchased_on' => ['nullable', 'date', 'before_or_equal:today'],
            'warranty_expires_on' => ['nullable', 'date', 'after_or_equal:purchased_on'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
