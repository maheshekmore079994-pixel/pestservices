<?php

namespace App\Http\Requests\Appointments;

use App\Http\Requests\OrganizationFormRequest;
use App\Support\OrganizationAccess;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

abstract class AppointmentMutationRequest extends OrganizationFormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $organizationId = $this->organizationId();

        return [
            'branch_id' => ['required', 'string', Rule::exists('branches', 'id')->where('organization_id', $organizationId)],
            'client_id' => ['required', 'string', Rule::exists('clients', 'id')->where(fn ($query) => $query->where('organization_id', $organizationId)->where('status', 'active'))],
            'service_site_id' => ['required', 'string', Rule::exists('service_sites', 'id')->where(fn ($query) => $query->where('organization_id', $organizationId)->where('status', 'active'))],
            'scheduled_start_local' => ['required', 'date_format:Y-m-d\TH:i'],
            'scheduled_end_local' => ['required', 'date_format:Y-m-d\TH:i'],
            'timezone' => ['required', 'timezone:all'],
            'service_type' => ['required', 'string', 'max:120'],
            'priority' => ['required', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'instructions' => ['nullable', 'string', 'max:10000'],
            'assigned_to' => ['nullable', 'integer', 'exists:users,id'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $organizationId = $this->organizationId();
            $branchId = (string) $this->input('branch_id');
            $clientId = (string) $this->input('client_id');
            $siteId = (string) $this->input('service_site_id');
            $allowedBranches = app(OrganizationAccess::class)->allowedBranchIds($this->user());

            if (! in_array($branchId, $allowedBranches, true)) {
                $validator->errors()->add('branch_id', 'You cannot schedule appointments for this branch.');
            }

            $siteMatches = DB::table('service_sites')
                ->where('id', $siteId)
                ->where('organization_id', $organizationId)
                ->where('client_id', $clientId)
                ->where(function ($query) use ($branchId): void {
                    $query->whereNull('branch_id')->orWhere('branch_id', $branchId);
                })
                ->exists();

            if (! $siteMatches) {
                $validator->errors()->add('service_site_id', 'The selected site does not belong to this client and branch.');
            }

            $start = CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('scheduled_start_local'), (string) $this->input('timezone'));
            $end = CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('scheduled_end_local'), (string) $this->input('timezone'));

            if ($end->lessThanOrEqualTo($start)) {
                $validator->errors()->add('scheduled_end_local', 'The end time must be after the start time.');
            }

            $assignedTo = $this->input('assigned_to');

            if ($assignedTo !== null && $assignedTo !== '') {
                $assigned = DB::table('organization_user')
                    ->where('organization_id', $organizationId)
                    ->where('user_id', $assignedTo)
                    ->exists()
                    && DB::table('branch_user')
                        ->where('branch_id', $branchId)
                        ->where('user_id', $assignedTo)
                        ->exists();

                if (! $assigned) {
                    $validator->errors()->add('assigned_to', 'The technician must belong to this organization and branch.');
                }
            }
        });
    }

    /** @return array{scheduled_start: CarbonImmutable, scheduled_end: CarbonImmutable} */
    public function utcSchedule(): array
    {
        return [
            'scheduled_start' => CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('scheduled_start_local'), (string) $this->input('timezone'))->utc(),
            'scheduled_end' => CarbonImmutable::createFromFormat('Y-m-d\TH:i', (string) $this->input('scheduled_end_local'), (string) $this->input('timezone'))->utc(),
        ];
    }

    /** @return array<string, mixed> */
    public function appointmentAttributes(): array
    {
        return [
            ...$this->safe()->except(['scheduled_start_local', 'scheduled_end_local']),
            ...$this->utcSchedule(),
        ];
    }
}
