<?php

namespace App\Http\Controllers;

use App\Domain\Sync\Actions\ReplayCommandBatch;
use App\Http\Requests\Sync\ReplayCommandBatchRequest;
use App\Models\AuditEvent;
use App\Models\DeviceRegistration;
use App\Models\SyncReceipt;
use App\Models\User;
use App\Support\OrganizationAccess;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SyncController extends Controller
{
    public function replay(ReplayCommandBatchRequest $request, OrganizationAccess $access, ReplayCommandBatch $action): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $organizationId = $access->currentOrganizationId($user);
        $data = $request->validated();
        $requestId = $request->header('X-Request-ID');

        try {
            $result = $action->handle(
                $user,
                $organizationId,
                $data['device'],
                array_values($data['commands']),
                is_string($requestId) ? mb_substr($requestId, 0, 120) : null,
            );
        } catch (DomainException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'device_revoked' => true], 403);
        }

        return response()->json([
            'device' => ['id' => $result['device']->id, 'device_id' => $result['device']->device_id, 'batches_received' => $result['device']->batches_received],
            'server_time' => now()->toIso8601String(),
            'receipts' => array_map(fn (SyncReceipt $receipt): array => $this->receiptRow($receipt), $result['receipts']),
        ]);
    }

    public function receipts(Request $request, OrganizationAccess $access): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $organizationId = $access->currentOrganizationId($user);
        $filters = $request->validate(['device_id' => ['nullable', 'string', 'max:64'], 'limit' => ['nullable', 'integer', 'min:1', 'max:200']]);
        $receipts = SyncReceipt::query()
            ->where('organization_id', $organizationId)
            ->where('user_id', $user->id)
            ->when(isset($filters['device_id']), fn ($query) => $query->whereHas('device', fn ($query) => $query->where('device_id', $filters['device_id'])))
            ->orderByDesc('processed_at')
            ->limit((int) ($filters['limit'] ?? 50))
            ->get();

        return response()->json(['receipts' => $receipts->map(fn (SyncReceipt $receipt): array => $this->receiptRow($receipt))->values()]);
    }

    public function revokeDevice(Request $request, OrganizationAccess $access, string $device): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'team.roles.manage'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);
        $registration = DeviceRegistration::query()->where('organization_id', $organizationId)->whereKey($device)->firstOrFail();

        if (! $registration->isRevoked()) {
            $registration->forceFill(['revoked_at' => now(), 'revoked_by' => $user->id, 'revoked_reason' => $data['reason']])->save();
            AuditEvent::create([
                'organization_id' => $organizationId,
                'actor_id' => $user->id,
                'action' => 'sync.device.revoked',
                'auditable_type' => $registration->getMorphClass(),
                'auditable_id' => $registration->id,
                'result' => 'success',
                'reason' => $data['reason'],
                'source' => 'web',
                'occurred_at' => now(),
                'metadata' => ['device_id' => $registration->device_id, 'user_id' => $registration->user_id],
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Device revoked; its queued commands will be refused.')]);

        return back();
    }

    /** @return array<string, mixed> */
    private function receiptRow(SyncReceipt $receipt): array
    {
        return [
            'id' => $receipt->id,
            'commandId' => $receipt->command_id,
            'type' => $receipt->command_type,
            'status' => $receipt->status,
            'message' => $receipt->message,
            'resultType' => $receipt->result_type === null ? null : class_basename($receipt->result_type),
            'resultId' => $receipt->result_id,
            'deviceCapturedAt' => $receipt->device_captured_at?->toIso8601String(),
            'processedAt' => $receipt->processed_at->toIso8601String(),
        ];
    }
}
