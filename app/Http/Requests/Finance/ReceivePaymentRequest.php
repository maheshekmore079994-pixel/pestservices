<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class ReceivePaymentRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'finance.payments.manage';
    }

    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }
        $access = app(OrganizationAccess::class);

        return $access->allows($user, 'finance.payments.manage') || $access->allows($user, 'finance.payments.collect');
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'method' => ['required', Rule::in(PaymentEntry::METHODS)],
            'reference' => ['nullable', 'string', 'max:120'],
            'received_at' => ['nullable', 'date'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
