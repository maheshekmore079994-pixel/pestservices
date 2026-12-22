<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\Expense;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class SubmitExpenseRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'finance.expenses.submit';
    }

    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }
        $access = app(OrganizationAccess::class);

        return $access->allows($user, 'finance.expenses.submit') || $access->allows($user, 'finance.expenses.manage');
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'branch_id' => ['required', 'string', 'max:26'],
            'work_order_id' => ['nullable', 'string', 'max:26'],
            'category' => ['required', Rule::in(Expense::CATEGORIES)],
            'description' => ['required', 'string', 'min:3', 'max:500'],
            'amount_minor' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'incurred_on' => ['required', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
