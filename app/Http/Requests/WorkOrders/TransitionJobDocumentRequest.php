<?php

namespace App\Http\Requests\WorkOrders;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class TransitionJobDocumentRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return match ($this->input('event_type')) {
            'lost_reported' => 'job_documents.report_loss',
            'returned', 'recovered' => 'job_documents.return',
            default => 'job_documents.view',
        };
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'event_type' => ['required', Rule::in(['returned', 'lost_reported', 'recovered'])],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
