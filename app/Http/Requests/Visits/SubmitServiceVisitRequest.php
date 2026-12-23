<?php

namespace App\Http\Requests\Visits;

use App\Http\Requests\OrganizationFormRequest;
use App\Http\Requests\Tracking\LocationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class SubmitServiceVisitRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visits.execute.assigned';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'evidence' => ['required', 'array:actual_ended_at,areas,pests,methods,findings,actions,recommendations,checklist,acknowledgement'],
            'evidence.actual_ended_at' => ['required', 'date'],
            'evidence.areas' => ['required', 'array', 'min:1', 'max:100'],
            'evidence.areas.*' => ['required', 'string', 'max:2000'],
            'evidence.pests' => ['required', 'array', 'min:1', 'max:100'],
            'evidence.pests.*' => ['required', 'string', 'max:2000'],
            'evidence.methods' => ['required', 'array', 'min:1', 'max:100'],
            'evidence.methods.*' => ['required', 'string', 'max:2000'],
            'evidence.findings' => ['required', 'array', 'min:1', 'max:100'],
            'evidence.findings.*' => ['required', 'string', 'max:2000'],
            'evidence.actions' => ['required', 'array', 'min:1', 'max:100'],
            'evidence.actions.*' => ['required', 'string', 'max:2000'],
            'evidence.recommendations' => ['sometimes', 'array', 'max:100'],
            'evidence.recommendations.*' => ['required', 'string', 'max:2000'],
            'evidence.checklist' => ['required', 'array', 'min:1', 'max:100'],
            'evidence.checklist.*' => ['required', 'array:label,result'],
            'evidence.checklist.*.label' => ['required', 'string', 'max:500'],
            'evidence.checklist.*.result' => ['required', Rule::in(['pass', 'fail', 'not_applicable'])],
            'evidence.acknowledgement' => ['required', 'array:type,name,role,reason'],
            'evidence.acknowledgement.type' => ['required', Rule::in(['typed_name', 'refused'])],
            'evidence.acknowledgement.name' => ['nullable', 'string', 'max:255'],
            'evidence.acknowledgement.role' => ['nullable', 'string', 'max:255'],
            'evidence.acknowledgement.reason' => ['nullable', 'string', 'max:2000'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'takeover_reason' => ['nullable', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
            ...LocationRules::optional(),
        ];
    }
}
