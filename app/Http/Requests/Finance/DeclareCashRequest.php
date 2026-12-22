<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;

class DeclareCashRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'finance.payments.collect';
    }

    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }
        $access = app(OrganizationAccess::class);

        return $access->allows($user, 'finance.payments.collect') || $access->allows($user, 'finance.payments.manage');
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'payment_ids' => ['required', 'array', 'min:1', 'max:200'],
            'payment_ids.*' => ['required', 'string', 'max:26'],
            'declared_minor' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'note' => ['nullable', 'string', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }
}
