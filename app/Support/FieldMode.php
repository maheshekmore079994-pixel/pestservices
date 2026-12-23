<?php

namespace App\Support;

use App\Models\User;

/**
 * Decides whether a user gets the simplified field experience.
 *
 * Field users execute their own assigned visits and hold no office authority:
 * they neither review or complete visits nor schedule appointments. (Technicians
 * do hold the dispatch permission so they can mark themselves en route or arrived.) The decision
 * is made from permissions, not from a role name, so a custom role behaves the
 * same as the technician preset.
 */
class FieldMode
{
    public function __construct(private readonly OrganizationAccess $access) {}

    public function isFieldUser(User $user): bool
    {
        if ($user->current_organization_id === null || $this->access->isOrganizationAdministrator($user)) {
            return false;
        }

        return $this->access->allows($user, 'visits.execute.assigned')
            && ! $this->access->allows($user, 'visits.review')
            && ! $this->access->allows($user, 'visits.complete')
            && ! $this->access->allows($user, 'appointments.create');
    }
}
