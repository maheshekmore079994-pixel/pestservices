<?php

namespace App\Http\Requests\Visits;

use App\Http\Requests\OrganizationFormRequest;
use App\Http\Requests\Tracking\LocationRules;
use Illuminate\Contracts\Validation\ValidationRule;

class StartServiceVisitRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visits.execute.assigned';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'work_order_id' => ['required', 'string', 'max:26'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
            ...LocationRules::optional(),
        ];
    }
}
