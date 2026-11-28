<?php

namespace App\Domain\Audit\Actions;

use App\Models\AuditEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class RecordAuditEvent
{
    /** @param array<string, mixed> $metadata */
    public function handle(
        Request $request,
        string $organizationId,
        string $action,
        Model $subject,
        array $metadata = [],
    ): AuditEvent {
        $requestId = $request->header('X-Request-ID');

        return AuditEvent::create([
            'organization_id' => $organizationId,
            'actor_id' => $request->user()?->id,
            'action' => $action,
            'auditable_type' => $subject->getMorphClass(),
            'auditable_id' => (string) $subject->getKey(),
            'result' => 'success',
            'request_id' => is_string($requestId) ? mb_substr($requestId, 0, 120) : null,
            'source' => 'web',
            'occurred_at' => now(),
            'metadata' => $metadata,
        ]);
    }
}
