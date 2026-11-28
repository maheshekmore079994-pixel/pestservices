<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OrganizationSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null
            && $this->user()->organizations()->doesntExist();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:200'],
            'branch_name' => ['required', 'string', 'max:160'],
            'branch_code' => ['required', 'alpha_dash:ascii', 'max:32'],
            'timezone' => ['required', 'timezone:all'],
            'currency' => ['required', Rule::in(['INR'])],
            'default_locale' => ['required', Rule::in(array_keys(config('naturepest.locales')))],
        ];
    }
}
