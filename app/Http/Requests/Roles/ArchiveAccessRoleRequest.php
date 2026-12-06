<?php

namespace App\Http\Requests\Roles;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\User;
use App\Support\OrganizationAccess;

class ArchiveAccessRoleRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'team.roles.manage';
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && app(OrganizationAccess::class)->isOrganizationAdministrator($user);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [];
    }
}
