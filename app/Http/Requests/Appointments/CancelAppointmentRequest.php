<?php

namespace App\Http\Requests\Appointments;

use App\Http\Requests\Appointments\Concerns\AuthorizesScopedAppointment;
use App\Http\Requests\OrganizationFormRequest;

class CancelAppointmentRequest extends OrganizationFormRequest
{
    use AuthorizesScopedAppointment;

    protected function permission(): string
    {
        return 'appointments.cancel';
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:2000']];
    }
}
