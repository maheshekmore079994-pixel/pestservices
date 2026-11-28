<?php

namespace App\Http\Requests\Appointments;

use App\Http\Requests\Appointments\Concerns\AuthorizesScopedAppointment;

class UpdateAppointmentRequest extends AppointmentMutationRequest
{
    use AuthorizesScopedAppointment;

    protected function permission(): string
    {
        return 'appointments.update';
    }
}
