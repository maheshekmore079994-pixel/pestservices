<?php

namespace App\Http\Requests\WorkOrders;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class StoreWorkOrderRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'work_orders.create';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();
        $branchIds = app(OrganizationAccess::class)->allowedBranchIds($user);

        return [
            'appointment_id' => [
                'required', 'string',
                Rule::exists('appointments', 'id')
                    ->where('organization_id', $this->organizationId())
                    ->whereIn('branch_id', $branchIds),
            ],
            'document_mode' => ['required', Rule::in(['digital', 'physical', 'hybrid'])],
            'required_document_types' => ['array', 'max:2'],
            'required_document_types.*' => [Rule::in(['job_slip', 'signed_slip'])],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
