<?php

namespace App\Http\Requests\Appointments;

use App\Http\Requests\Appointments\Concerns\AuthorizesScopedAppointment;
use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Validation\Rule;

class TransitionAppointmentRequest extends OrganizationFormRequest
{
    use AuthorizesScopedAppointment;

    protected function permission(): string
    {
        return 'appointments.dispatch';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(['scheduled', 'dispatched', 'en_route', 'arrived', 'in_progress', 'completed'])],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
