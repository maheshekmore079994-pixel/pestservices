<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/** Draft or revise an estimate or invoice. */
class FinanceDocumentRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'finance.invoices.manage';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'kind' => ['sometimes', Rule::in(['estimate', 'invoice'])],
            'client_id' => ['sometimes', 'string', 'max:26'],
            'branch_id' => ['sometimes', 'string', 'max:26'],
            'work_order_id' => ['nullable', 'string', 'max:26'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...self::lineRules(),
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }

    /** @return array<string, array<mixed>> */
    public static function lineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.description' => ['required', 'string', 'max:500'],
            'lines.*.quantity' => ['required', 'decimal:0,4', 'gt:0'],
            'lines.*.unit_code' => ['required', 'string', 'max:16'],
            'lines.*.unit_price_minor' => ['required', 'integer', 'min:0', 'max:999999999999'],
            'lines.*.tax_rate_bp' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ];
    }
}
