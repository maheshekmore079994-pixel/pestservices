<?php

namespace App\Http\Requests\Appointments\Concerns;

use App\Models\Appointment;
use App\Models\User;
use App\Support\OrganizationAccess;

trait AuthorizesScopedAppointment
{
    public function authorize(): bool
    {
        if (! parent::authorize()) {
            return false;
        }

        /** @var User $user */
        $user = $this->user();
        $access = app(OrganizationAccess::class);

        abort_unless(
            Appointment::query()
                ->where('organization_id', $access->currentOrganizationId($user))
                ->whereIn('branch_id', $access->allowedBranchIds($user))
                ->whereKey((string) $this->route('appointment'))
                ->exists(),
            404,
        );

        return true;
    }
}
