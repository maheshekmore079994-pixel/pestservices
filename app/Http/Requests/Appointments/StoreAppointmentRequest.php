<?php

namespace App\Http\Requests\Appointments;

class StoreAppointmentRequest extends AppointmentMutationRequest
{
    protected function permission(): string
    {
        return 'appointments.create';
    }
}
