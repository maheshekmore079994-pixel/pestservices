<?php

namespace Database\Seeders;

use App\Domain\WorkOrders\Actions\ManageJobDocumentCustody;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Seeder;

class WorkOrderDemoSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Work-order demo data is local-only.');
        $organization = Organization::query()->where('slug', 'nature-pest-demo')->firstOrFail();
        $owner = User::query()->where('email', 'demo@naturepest.local')->firstOrFail();
        $appointments = Appointment::query()
            ->where('organization_id', $organization->id)
            ->whereNotNull('assigned_to')
            ->orderBy('scheduled_start')
            ->get();
        $custody = app(ManageJobDocumentCustody::class);
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $jobSlip = $custody->register([
            'organization_id' => $organization->id,
            'branch_id' => $appointments->firstOrFail()->branch_id,
            'document_type' => 'job_slip',
            'code' => 'DEMO-JS-001',
            'actor_id' => $owner->id,
            'reason' => 'Local demonstration slip registered in office custody.',
            'idempotency_key' => 'demo-register-job-slip-001',
        ]);

        foreach ($appointments->take(2)->values() as $index => $appointment) {
            $physical = $index === 0;
            $order = $lifecycle->prepare([
                'organization_id' => $organization->id,
                'appointment_id' => $appointment->id,
                'document_mode' => $physical ? 'physical' : 'digital',
                'required_document_types' => $physical ? ['job_slip'] : [],
                'actor_id' => $owner->id,
                'reason' => 'Prepared as local work-order demonstration data.',
                'idempotency_key' => 'demo-prepare-work-order-'.$appointment->appointment_number,
            ]);

            if ($physical) {
                $lifecycle->transition([
                    'organization_id' => $organization->id,
                    'work_order_id' => $order->id,
                    'event_type' => 'issued',
                    'job_document_ids' => [$jobSlip->id],
                    'actor_id' => $owner->id,
                    'reason' => 'Issued with the numbered demo slip to the assigned technician.',
                    'idempotency_key' => 'demo-issue-work-order-'.$appointment->appointment_number,
                ]);
            }
        }
    }
}
