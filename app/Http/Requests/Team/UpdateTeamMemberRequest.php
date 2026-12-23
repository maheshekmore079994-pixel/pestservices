<?php

namespace App\Http\Requests\Team;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\User;
use App\Support\OrganizationAccess;
use App\Support\PhoneNumbers;
use App\Support\RoleCatalog;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class UpdateTeamMemberRequest extends OrganizationFormRequest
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
            'email' => Str::lower(trim((string) $this->input('email'))),
            'phone' => PhoneNumbers::normalize($this->input('phone')),
        ]);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($this->route('user'))],
            'phone' => ['nullable', 'digits_between:10,15', Rule::unique('users', 'phone')->ignore($this->route('user'))],
            'password' => ['nullable', 'confirmed', Password::defaults()],
            'locale' => ['required', Rule::in(array_keys(config('naturepest.locales', [])))],
            'role' => ['required', Rule::in(app(RoleCatalog::class)->keys($this->organizationId()))],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::in(array_keys(config('naturepest_access.permissions', [])))],
            'status' => ['required', Rule::in(['active', 'inactive'])],
            'branch_ids' => ['required', 'array', 'min:1'],
            'branch_ids.*' => [
                'required',
                'string',
                'distinct',
                Rule::exists('branches', 'id')->where('organization_id', $this->organizationId()),
            ],
        ];
    }
}
