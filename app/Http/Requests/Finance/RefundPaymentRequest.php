<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\PaymentEntry;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class RefundPaymentRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'finance.payments.manage';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'method' => ['nullable', Rule::in(PaymentEntry::METHODS)],
            'reference' => ['nullable', 'string', 'max:120'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }
}
