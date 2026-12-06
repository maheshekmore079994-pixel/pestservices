<?php

namespace App\Http\Requests\Roles;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class StoreAccessRoleRequest extends OrganizationFormRequest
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

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'key' => Str::of((string) ($this->input('key') ?: $this->input('name')))
                ->lower()
                ->snake()
                ->limit(64, '')
                ->toString(),
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => [
                'required', 'string', 'max:120',
                Rule::unique('access_roles')->where('organization_id', $this->organizationId()),
            ],
            'key' => [
                'required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_]*$/',
                Rule::notIn(array_keys(config('naturepest_access.roles', []))),
                Rule::unique('access_roles')->where('organization_id', $this->organizationId()),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(config('naturepest_access.permissions', [])))],
        ];
    }
}
