<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class CreditNoteRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'finance.invoices.manage';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            ...FinanceDocumentRequest::lineRules(),
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }
}
