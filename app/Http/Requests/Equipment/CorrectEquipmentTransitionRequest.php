<?php

namespace App\Http\Requests\Equipment;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class CorrectEquipmentTransitionRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'equipment.correct';
    }

    public function authorize(): bool
    {
        $user = $this->user();

        return $user instanceof User
            && app(OrganizationAccess::class)->isOrganizationAdministrator($user);
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'reversal_of_id' => [
                'required', 'string',
                Rule::exists('equipment_custody_events', 'id')
                    ->where('organization_id', $this->organizationId()),
            ],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
