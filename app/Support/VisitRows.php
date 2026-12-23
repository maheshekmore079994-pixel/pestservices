<?php

namespace App\Support;

use App\Models\ServiceVisit;
use App\Models\VisitAttachment;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;

/**
 * Shapes work orders and their service visits into the row the web client renders.
 * Shared by the field queue, the review queue, and the technician home so every
 * screen shows the same facts for the same visit.
 */
class VisitRows
{
    /** @return array<int|string, mixed> */
    public function visitRelations(): array
    {
        return [...$this->workOrderRelations(), 'serviceVisit.currentVersion', 'serviceVisit.attachments.uploader:id,name', 'serviceVisit.attachments.supersededBy:id,supersedes_id'];
    }

    /** @return array<int|string, mixed> */
    public function workOrderRelations(): array
    {
        return [
            'branch:id,code,name', 'primaryTechnician:id,name',
            'appointment:id,client_id,service_site_id,appointment_number,scheduled_start,scheduled_end,service_type,priority,instructions',
            'appointment.client:id,code,name,phone,contact_name', 'appointment.site:id,code,name,city,address_line_1,address_line_2,postal_code,phone,contact_name,latitude,longitude,access_instructions',
            'materialAllocations:id,work_order_id,status,issued_quantity,unit_code',
            'jobDocuments:id,work_order_id,status,document_type,code_original',
        ];
    }

    /** @return array<string, mixed> */
    public function visitRow(WorkOrder $order): array
    {
        $relation = $order->getRelationValue('serviceVisit');
        $visit = $relation instanceof ServiceVisit ? $relation : null;

        return [
            'id' => $visit?->id, 'workOrderId' => $order->id, 'number' => $order->work_order_number,
            'status' => $visit === null ? 'ready' : $visit->status, 'workOrderStatus' => $order->status,
            'branch' => ['id' => $order->branch->id, 'code' => $order->branch->code, 'name' => $order->branch->name],
            'technician' => [
                'id' => $order->primaryTechnician->id,
                'name' => $order->primaryTechnician->name,
                'active' => $this->technicianIsActive($order),
            ],
            'appointment' => [
                'id' => $order->appointment->id, 'number' => $order->appointment->appointment_number,
                'scheduledStart' => $order->appointment->scheduled_start->toIso8601String(),
                'scheduledEnd' => $order->appointment->scheduled_end->toIso8601String(),
                'serviceType' => $order->appointment->service_type, 'priority' => $order->appointment->priority,
                'instructions' => $order->appointment->instructions,
                'routeSequence' => $order->appointment->route_sequence,
            ],
            'client' => ['code' => $order->appointment->client->code, 'name' => $order->appointment->client->name, 'phone' => $order->appointment->client->phone, 'contactName' => $order->appointment->client->contact_name],
            'site' => [
                'code' => $order->appointment->site->code, 'name' => $order->appointment->site->name, 'city' => $order->appointment->site->city,
                'address' => trim(implode(', ', array_filter([$order->appointment->site->address_line_1, $order->appointment->site->address_line_2, $order->appointment->site->city, $order->appointment->site->postal_code]))),
                'phone' => $order->appointment->site->phone ?: $order->appointment->client->phone,
                'contactName' => $order->appointment->site->contact_name ?: $order->appointment->client->contact_name,
                'latitude' => $order->appointment->site->latitude === null ? null : (float) $order->appointment->site->latitude,
                'longitude' => $order->appointment->site->longitude === null ? null : (float) $order->appointment->site->longitude,
                'accessInstructions' => $order->appointment->site->access_instructions,
            ],
            'startedAt' => $visit?->started_at?->toIso8601String(), 'submittedAt' => $visit?->submitted_at?->toIso8601String(),
            'revision' => $visit?->currentVersion?->revision,
            'evidence' => $visit?->currentVersion?->evidence,
            'materials' => ['total' => $order->materialAllocations->count(), 'open' => $order->materialAllocations->where('status', '!=', 'reconciled')->count()],
            'documents' => ['total' => $order->jobDocuments->count(), 'open' => $order->jobDocuments->whereIn('status', ['issued', 'lost'])->count()],
            'attachments' => $visit === null ? [] : $visit->attachments->map(fn (VisitAttachment $attachment): array => [
                'id' => $attachment->id, 'kind' => $attachment->kind, 'name' => $attachment->original_name,
                'mimeType' => $attachment->mime_type, 'sizeBytes' => $attachment->size_bytes, 'sha256' => $attachment->sha256,
                'width' => $attachment->width, 'height' => $attachment->height, 'caption' => $attachment->caption,
                'capturedAt' => $attachment->device_captured_at?->toIso8601String(), 'uploadedAt' => $attachment->uploaded_at->toIso8601String(),
                'uploadedBy' => $attachment->uploader->name, 'scanEngine' => $attachment->scan_engine,
                'supersedesId' => $attachment->supersedes_id, 'supersededById' => $attachment->supersededBy?->id,
                'url' => "/visit-attachments/{$attachment->id}",
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function reviewRow(ServiceVisit $visit): array
    {
        $row = $this->visitRow($visit->workOrder);
        $row['id'] = $visit->id;
        $row['status'] = $visit->status;
        $row['evidenceHash'] = $visit->current_evidence_hash;
        $row['completedAt'] = $visit->completed_at?->toIso8601String();

        return $row;
    }

    private function technicianIsActive(WorkOrder $order): bool
    {
        return DB::table('organization_user')
            ->join('branch_user', function ($join) use ($order): void {
                $join->on('branch_user.user_id', '=', 'organization_user.user_id')
                    ->where('branch_user.branch_id', '=', $order->branch_id);
            })
            ->where('organization_user.organization_id', $order->organization_id)
            ->where('organization_user.user_id', $order->primary_technician_id)
            ->where('organization_user.status', 'active')
            ->exists();
    }
}
