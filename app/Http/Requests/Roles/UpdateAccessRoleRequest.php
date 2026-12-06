<?php

namespace App\Http\Requests\Roles;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class UpdateAccessRoleRequest extends StoreAccessRoleRequest
{
    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $rules = parent::rules();
        unset($rules['key']);
        $rules['name'] = [
            'required', 'string', 'max:120',
            Rule::unique('access_roles')
                ->where('organization_id', $this->organizationId())
                ->ignore((string) $this->route('role')),
        ];

        return $rules;
    }
}
