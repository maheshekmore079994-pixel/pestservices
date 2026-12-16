<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Validator;

class BuildAuditPackRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'reports.export';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'period_start' => ['required', 'date_format:Y-m-d'],
            'period_end' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_start', 'before_or_equal:today'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $start = $this->input('period_start');
            $end = $this->input('period_end');

            if (is_string($start) && is_string($end) && strtotime($start) !== false && strtotime($end) !== false
                && (strtotime($end) - strtotime($start)) > 366 * 86400) {
                $validator->errors()->add('period_end', 'An audit pack may cover at most one year.');
            }
        });
    }
}
