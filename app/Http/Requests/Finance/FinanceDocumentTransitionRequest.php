<?php

namespace App\Http\Requests\Finance;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/** Issue, discard, decline, or convert a document. */
class FinanceDocumentTransitionRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'finance.invoices.manage';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $needsReason = in_array($this->route('transition'), ['discard', 'decline'], true);

        return [
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'reason' => [$needsReason ? 'required' : 'nullable', 'string', 'min:5', 'max:2000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }
}
