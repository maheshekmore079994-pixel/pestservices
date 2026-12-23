<?php

namespace App\Http\Requests\Tracking;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ClockOffRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'tracking.duty';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'reason' => ['nullable', Rule::in(['clock_off', 'end_of_day', 'break'])],
            ...LocationRules::optional(),
        ];
    }
}
