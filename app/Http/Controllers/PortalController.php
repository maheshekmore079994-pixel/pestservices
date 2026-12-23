<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\Client;
use App\Models\ServiceVisit;
use App\Models\VisitAttachment;
use App\Models\VisitMaterialEvent;
use App\Models\WorkOrder;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The client portal: read-only pages opened from a capability link (ADR 0012).
 * No session, no account. Everything is scoped to the one client the token names.
 */
class PortalController extends Controller
{
    private const PHOTO_KINDS = ['photo_before', 'photo_after', 'photo_issue'];

    public function home(string $token): Response
    {
        $client = $this->client($token);
        $organization = $client->organization;
        $timezone = $organization->timezone;
        $now = CarbonImmutable::now($timezone);

        $sites = $client->sites()->where('status', 'active')->with('branch:id,name,phone')->orderBy('name')->get();
        $upcoming = Appointment::query()
            ->where('client_id', $client->id)
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->where('scheduled_start', '>=', $now->startOfDay()->utc())
            ->with(['site:id,name,city', 'assignee:id,name'])
            ->orderBy('scheduled_start')
            ->limit(10)
            ->get();
        $orders = WorkOrder::query()
            ->whereHas('appointment', fn ($query) => $query->where('client_id', $client->id))
            ->whereHas('serviceVisit')
            ->with(['appointment:id,service_site_id,service_type,scheduled_start,appointment_number', 'appointment.site:id,name,city', 'serviceVisit:id,work_order_id,status,started_at,submitted_at,completed_at'])
            ->orderByDesc('created_at')
            ->limit(20)
            ->get();

        $branch = $sites->first()?->branch;

        return Inertia::render('portal/home', [
            'organization' => ['name' => $organization->name, 'phone' => $branch?->phone],
            'client' => ['name' => $client->name, 'contactName' => $client->contact_name],
            'sites' => $sites->map(fn ($site) => [
                'id' => $site->id,
                'name' => $site->name,
                'address' => trim(implode(', ', array_filter([$site->address_line_1, $site->address_line_2, $site->city, $site->postal_code]))),
            ])->values(),
            'upcoming' => $upcoming->map(fn (Appointment $appointment) => [
                'id' => $appointment->id,
                'number' => $appointment->appointment_number,
                'service' => $appointment->service_type,
                'site' => $appointment->site->name,
                'at' => $appointment->scheduled_start->setTimezone($timezone)->toIso8601String(),
                'status' => $appointment->status,
                'technician' => $appointment->assignee?->name,
            ])->values(),
            'visits' => $orders->map(function (WorkOrder $order) use ($token, $timezone) {
                /** @var ServiceVisit $visit */
                $visit = $order->serviceVisit;

                return [
                    'id' => $visit->id,
                    'service' => $order->appointment->service_type,
                    'site' => $order->appointment->site->name,
                    'at' => ($visit->completed_at ?? $visit->submitted_at ?? $visit->started_at)->setTimezone($timezone)->toIso8601String(),
                    'status' => $this->publicStatus($visit->status),
                    'url' => $visit->status === 'completed' ? url("/portal/{$token}/visits/{$visit->id}") : null,
                ];
            })->values(),
            'token' => $token,
        ]);
    }

    public function visit(string $token, string $visitId): Response
    {
        $client = $this->client($token);
        $organization = $client->organization;
        $timezone = $organization->timezone;
        $visit = $this->visitFor($client, $visitId);
        $order = $visit->workOrder;
        $appointment = $order->appointment;
        $completed = $visit->status === 'completed';
        $evidence = $completed ? ($visit->currentVersion->evidence ?? []) : [];

        $materials = $completed ? $this->materialsUsed($order) : [];
        $photos = $completed ? $visit->attachments
            ->filter(fn (VisitAttachment $attachment): bool => in_array($attachment->kind, self::PHOTO_KINDS, true)
                && $attachment->scan_status === 'clean'
                && $attachment->supersededBy === null)
            ->sortBy('uploaded_at')
            ->map(fn (VisitAttachment $attachment) => [
                'id' => $attachment->id,
                'kind' => $attachment->kind,
                'caption' => $attachment->caption,
                'url' => url("/portal/{$token}/attachments/{$attachment->id}"),
                'width' => $attachment->width,
                'height' => $attachment->height,
            ])->values()->all() : [];

        $acknowledgement = is_array($evidence['acknowledgement'] ?? null) ? $evidence['acknowledgement'] : null;

        return Inertia::render('portal/visit', [
            'organization' => ['name' => $organization->name, 'phone' => $appointment->site->branch?->phone],
            'client' => ['name' => $client->name],
            'homeUrl' => url("/portal/{$token}"),
            'visit' => [
                'id' => $visit->id,
                'number' => $order->work_order_number,
                'service' => $appointment->service_type,
                'site' => ['name' => $appointment->site->name, 'address' => trim(implode(', ', array_filter([$appointment->site->address_line_1, $appointment->site->city])))],
                'status' => $this->publicStatus($visit->status),
                'technician' => $order->primaryTechnician->name,
                'startedAt' => $visit->started_at->setTimezone($timezone)->toIso8601String(),
                'endedAt' => $completed && is_string($evidence['actual_ended_at'] ?? null)
                    ? CarbonImmutable::parse($evidence['actual_ended_at'])->setTimezone($timezone)->toIso8601String()
                    : $visit->submitted_at?->setTimezone($timezone)->toIso8601String(),
                'completedAt' => $visit->completed_at?->setTimezone($timezone)->toIso8601String(),
                'evidenceHash' => $completed ? $visit->current_evidence_hash : null,
            ],
            'report' => $completed ? [
                'areas' => $this->strings($evidence['areas'] ?? []),
                'pests' => $this->strings($evidence['pests'] ?? []),
                'methods' => $this->strings($evidence['methods'] ?? []),
                'findings' => $this->strings($evidence['findings'] ?? []),
                'actions' => $this->strings($evidence['actions'] ?? []),
                'recommendations' => $this->strings($evidence['recommendations'] ?? []),
                'checklist' => collect(is_array($evidence['checklist'] ?? null) ? $evidence['checklist'] : [])
                    ->filter(fn ($item): bool => is_array($item) && isset($item['label'], $item['result']))
                    ->map(fn (array $item) => ['label' => (string) $item['label'], 'result' => (string) $item['result']])
                    ->values()->all(),
                'acknowledgedBy' => $acknowledgement !== null && ($acknowledgement['type'] ?? null) === 'typed_name'
                    ? trim(implode(', ', array_filter([$acknowledgement['name'] ?? null, $acknowledgement['role'] ?? null])))
                    : null,
                'materials' => $materials,
                'photos' => $photos,
            ] : null,
        ]);
    }

    public function attachment(string $token, string $attachmentId): StreamedResponse
    {
        $client = $this->client($token);
        $record = VisitAttachment::query()
            ->whereKey($attachmentId)
            ->whereIn('kind', self::PHOTO_KINDS)
            ->where('scan_status', 'clean')
            ->whereHas('visit', fn ($query) => $query->where('status', 'completed')
                ->whereHas('workOrder.appointment', fn ($query) => $query->where('client_id', $client->id)))
            ->firstOrFail();
        $disk = Storage::disk($record->disk);
        abort_unless($disk->exists($record->storage_path), 404);

        return $disk->response($record->storage_path, $record->original_name, [
            'Content-Type' => $record->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=600',
        ]);
    }

    private function client(string $token): Client
    {
        abort_unless(strlen($token) >= 32, 404);

        /** @var Client $client */
        $client = Client::query()
            ->where('portal_token', $token)
            ->where('status', '!=', 'archived')
            ->with('organization')
            ->firstOrFail();

        return $client;
    }

    private function visitFor(Client $client, string $visitId): ServiceVisit
    {
        return ServiceVisit::query()
            ->whereKey($visitId)
            ->whereHas('workOrder.appointment', fn ($query) => $query->where('client_id', $client->id))
            ->with(['workOrder.appointment.site.branch:id,name,phone', 'workOrder.primaryTechnician:id,name', 'currentVersion', 'attachments.supersededBy:id,supersedes_id'])
            ->firstOrFail();
    }

    /** @return list<array{product: string, quantity: string, unit: string}> */
    private function materialsUsed(WorkOrder $order): array
    {
        $events = VisitMaterialEvent::query()
            ->where('work_order_id', $order->id)
            ->where('event_type', 'consumed')
            ->with('allocation.product:id,name')
            ->get();
        $totals = [];
        foreach ($events as $event) {
            $product = $event->allocation->product;
            $key = $product->id.'|'.($event->unit_code ?? '');
            $current = $totals[$key]['quantity'] ?? BigDecimal::zero();
            $totals[$key] = [
                'product' => $product->name,
                'quantity' => $current->plus(BigDecimal::of((string) ($event->quantity ?? '0'))),
                'unit' => (string) $event->unit_code,
            ];
        }

        return array_values(array_map(fn (array $row): array => [
            'product' => $row['product'],
            'quantity' => (string) $row['quantity']->strippedOfTrailingZeros(),
            'unit' => $row['unit'],
        ], $totals));
    }

    /** @return list<string> */
    private function strings(mixed $values): array
    {
        return is_array($values) ? array_values(array_map(fn ($value): string => (string) $value, array_filter($values, 'is_scalar'))) : [];
    }

    private function publicStatus(string $status): string
    {
        return match ($status) {
            'completed' => 'report_ready',
            'submitted', 'reviewed', 'correction_required' => 'being_checked',
            default => 'in_progress',
        };
    }
}
