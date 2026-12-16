<?php

namespace App\Http\Requests\Visits;

use App\Http\Requests\OrganizationFormRequest;
use App\Models\VisitAttachment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class StoreVisitAttachmentRequest extends OrganizationFormRequest
{
    protected function permission(): string
    {
        return 'visits.execute.assigned';
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        $maxKilobytes = (int) ceil(((int) config('naturepest.attachments.max_bytes')) / 1024);

        return [
            'file' => ['required', 'file', "max:{$maxKilobytes}"],
            'kind' => ['required', Rule::in(VisitAttachment::KINDS)],
            'caption' => ['nullable', 'string', 'max:500'],
            'supersedes_id' => ['nullable', 'ulid'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'device_captured_at' => ['nullable', 'date'],
        ];
    }
}
