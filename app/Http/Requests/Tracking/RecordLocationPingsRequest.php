<?php

namespace App\Http\Requests\Tracking;

use App\Http\Requests\OrganizationFormRequest;
use Illuminate\Contracts\Validation\ValidationRule;

class RecordLocationPingsRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'tracking.duty';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'device_id' => ['nullable', 'string', 'max:64'],
            'pings' => ['required', 'array', 'min:1', 'max:120'],
            'pings.*.latitude' => ['required', 'numeric', 'between:-90,90'],
            'pings.*.longitude' => ['required', 'numeric', 'between:-180,180'],
            'pings.*.accuracy_m' => ['nullable', 'numeric', 'min:0'],
            'pings.*.speed_mps' => ['nullable', 'numeric', 'min:0'],
            'pings.*.captured_at' => ['required', 'date'],
        ];
    }
}
