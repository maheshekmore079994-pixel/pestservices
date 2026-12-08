<?php

namespace App\Http\Requests\WorkOrders;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class TransitionWorkOrderRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return match ($this->input('event_type')) {
            'issued' => 'work_orders.issue',
            'started', 'submitted' => 'work_orders.execute.assigned',
            'custody_reconciled' => 'work_orders.reconcile',
            'cancelled' => 'work_orders.cancel',
            default => 'work_orders.view',
        };
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'event_type' => ['required', Rule::in(['issued', 'started', 'submitted', 'custody_reconciled', 'cancelled'])],
            'job_document_ids' => ['array', 'max:2'],
            'job_document_ids.*' => [
                'string',
                Rule::exists('job_documents', 'id')->where('organization_id', $this->organizationId()),
            ],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
