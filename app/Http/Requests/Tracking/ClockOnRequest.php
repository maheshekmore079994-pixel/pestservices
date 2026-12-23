<?php

namespace App\Http\Requests\Tracking;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class ClockOnRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'tracking.duty';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'device_id' => ['nullable', 'string', 'max:64'],
            ...LocationRules::optional(),
        ];
    }
}
