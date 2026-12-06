<?php

namespace App\Http\Controllers;

use App\Models\AuditEvent;
use App\Models\User;
use App\Support\OrganizationAccess;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ActivityController extends Controller
{
    public function __invoke(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'activity.view'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $availableActions = AuditEvent::query()
            ->where('organization_id', $organizationId)
            ->distinct()
            ->orderBy('action')
            ->pluck('action')
            ->map(static fn (mixed $action): string => (string) $action)
            ->all();
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'action' => ['nullable', Rule::in(['all', ...$availableActions])],
            'result' => ['nullable', Rule::in(['all', 'success', 'failed', 'denied'])],
        ]);
        $search = trim((string) ($filters['search'] ?? ''));
        $action = (string) ($filters['action'] ?? 'all');
        $result = (string) ($filters['result'] ?? 'all');
        $events = AuditEvent::query()
            ->where('organization_id', $organizationId)
            ->with('actor:id,name,email')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('action', 'like', "%{$search}%")
                ->orWhere('auditable_id', 'like', "%{$search}%")
                ->orWhereHas('actor', fn ($query) => $query
                    ->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%"))))
            ->when($action !== 'all', fn ($query) => $query->where('action', $action))
            ->when($result !== 'all', fn ($query) => $query->where('result', $result))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString();
        $eventRows = [];

        foreach ($events->getCollection() as $event) {
            $eventRows[] = [
                'id' => $event->id,
                'action' => $event->action,
                'result' => $event->result,
                'source' => $event->source,
                'subjectType' => $event->auditable_type === null
                    ? null
                    : class_basename($event->auditable_type),
                'subjectId' => $event->auditable_id,
                'actor' => $event->actor === null ? null : [
                    'name' => $event->actor->name,
                    'email' => $event->actor->email,
                ],
                'occurredAt' => $event->occurred_at?->toIso8601String(),
                'requestId' => $event->request_id,
                'metadata' => $event->metadata,
            ];
        }

        return Inertia::render('activity/index', [
            'events' => [
                'data' => $eventRows,
                'meta' => [
                    'currentPage' => $events->currentPage(),
                    'lastPage' => $events->lastPage(),
                    'total' => $events->total(),
                    'from' => $events->firstItem(),
                    'to' => $events->lastItem(),
                ],
            ],
            'filters' => ['search' => $search, 'action' => $action, 'result' => $result],
            'options' => ['actions' => $availableActions],
        ]);
    }
}
