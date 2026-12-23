<?php

namespace App\Http\Requests\Appointments;

use App\Http\Requests\OrganizationFormRequest;

class PlanRouteRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'appointments.update';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'technician_id' => ['required', 'integer', 'exists:users,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            // Omitted for "suggest"; required for a manual order.
            'order' => ['sometimes', 'array', 'min:1', 'max:200'],
            'order.*' => ['string', 'size:26', 'distinct'],
        ];
    }
}
