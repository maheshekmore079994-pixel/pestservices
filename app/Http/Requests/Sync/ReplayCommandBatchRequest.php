<?php

namespace App\Http\Requests\Sync;

use App\Domain\Sync\Actions\ReplayCommandBatch;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReplayCommandBatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        if (! $user instanceof User) {
            return false;
        }

        $access = app(OrganizationAccess::class);

        foreach (ReplayCommandBatch::COMMANDS as $definition) {
            if ($access->allows($user, $definition['permission'])) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, ValidationRule|array<mixed>|string> */
    public function rules(): array
    {
        return [
            'device' => ['required', 'array:device_id,label,platform'],
            'device.device_id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'device.label' => ['nullable', 'string', 'max:255'],
            'device.platform' => ['nullable', 'string', 'max:120'],
            'commands' => ['required', 'array', 'min:1', 'max:'.(int) config('naturepest.sync.max_batch_size')],
            'commands.*.id' => ['required', 'string', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'commands.*.type' => ['required', Rule::in(array_keys(ReplayCommandBatch::COMMANDS))],
            'commands.*.params' => ['nullable', 'array'],
            'commands.*.params.*' => ['nullable', 'string', 'max:64'],
            'commands.*.payload' => ['required', 'array'],
            'commands.*.device_captured_at' => ['nullable', 'date'],
            'commands.*.queued_at' => ['nullable', 'date'],
        ];
    }
}
