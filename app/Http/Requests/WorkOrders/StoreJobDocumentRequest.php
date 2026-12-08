<?php

namespace App\Http\Requests\WorkOrders;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class StoreJobDocumentRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'job_documents.register';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        /** @var User $user */
        $user = $this->user();

        return [
            'branch_id' => ['required', Rule::in(app(OrganizationAccess::class)->allowedBranchIds($user))],
            'document_type' => ['required', Rule::in(['job_slip', 'signed_slip'])],
            'code' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
