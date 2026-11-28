<?php

namespace App\Http\Requests;

use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Foundation\Http\FormRequest;

abstract class OrganizationFormRequest extends FormRequest
{
    abstract protected function permission(): string;

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && app(OrganizationAccess::class)->allows($user, $this->permission());
    }

    public function organizationId(): string
    {
        /** @var User $user */
        $user = $this->user();

        return app(OrganizationAccess::class)->currentOrganizationId($user);
    }
}
