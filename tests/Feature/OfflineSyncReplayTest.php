<?php

namespace Tests\Feature;

use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Client;
use App\Models\DeviceRegistration;
use App\Models\Organization;
use App\Models\ServiceSite;
use App\Models\ServiceVisit;
use App\Models\SyncReceipt;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class OfflineSyncReplayTest extends TestCase
{
    use RefreshDatabase;

    public function test_offline_batch_replays_through_domain_actions_with_one_receipt_per_command(): void
    {
        [$owner, $technician, $organization, , $order] = $this->context();
        $captured = now()->subMinutes(40)->toIso8601String();
        $batch = [
            'device' => ['device_id' => 'device-abc-123', 'label' => 'Field phone', 'platform' => 'Android'],
            'commands' => [
                [
                    'id' => 'cmd-start-0001', 'type' => 'service_visits.start', 'device_captured_at' => $captured,
                    'payload' => ['work_order_id' => $order->id, 'reason' => 'Arrived on site while offline.', 'idempotency_key' => 'off-start-1'],
                ],
                [
                    'id' => 'cmd-bogus-0002', 'type' => 'service_visits.start', 'device_captured_at' => $captured,
                    'payload' => ['work_order_id' => 'does-not-exist', 'reason' => 'Arrived at the wrong job.', 'idempotency_key' => 'off-start-2'],
                ],
            ],
        ];

        $response = $this->actingAs($technician)->postJson('/sync', $batch);
        $response->assertOk();
        $receipts = $response->json('receipts');
        $this->assertSame(['applied', 'rejected'], array_column($receipts, 'status'));
        $this->assertStringContainsString('does not exist', $receipts[1]['message']);
        $this->assertSame('ServiceVisit', $receipts[0]['resultType']);
        $visit = ServiceVisit::query()->sole();
        $this->assertSame($visit->id, $receipts[0]['resultId']);
        $this->assertSame('in_progress', $visit->status);
        $this->assertSame(1, DeviceRegistration::count());
        $this->assertSame(2, SyncReceipt::count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'sync.command.applied')->where('source', 'offline_sync')->count());

        // Replaying the identical batch is a no-op: same receipts, no second visit, no second receipt row.
        $again = $this->actingAs($technician)->postJson('/sync', $batch)->assertOk()->json('receipts');
        $this->assertSame(array_column($receipts, 'id'), array_column($again, 'id'));
        $this->assertSame(1, ServiceVisit::count());
        $this->assertSame(2, SyncReceipt::count());

        // Reusing a command id with a different payload is refused and leaves a new rejected receipt.
        $tampered = $batch;
        $tampered['commands'] = [[...$batch['commands'][0], 'payload' => [...$batch['commands'][0]['payload'], 'reason' => 'Different story.']]];
        $rejected = $this->actingAs($technician)->postJson('/sync', $tampered)->assertOk()->json('receipts.0');
        $this->assertSame('rejected', $rejected['status']);
        $this->assertStringContainsString('different payload', $rejected['message']);

        // Submission replays through the lifecycle, so the submitted evidence is a hashed version like any online one.
        $submit = [
            'device' => $batch['device'],
            'commands' => [[
                'id' => 'cmd-submit-0003', 'type' => 'service_visits.submit', 'params' => ['visit' => $visit->id],
                'device_captured_at' => now()->subMinutes(5)->toIso8601String(),
                'payload' => ['reason' => 'Submitted from the field after reconnecting.', 'idempotency_key' => 'off-submit-1', 'evidence' => $this->evidence()],
            ]],
        ];
        $submitted = $this->actingAs($technician)->postJson('/sync', $submit)->assertOk()->json('receipts.0');
        $this->assertSame('applied', $submitted['status'], $submitted['message'] ?? '');
        $this->assertSame('submitted', $visit->fresh()->status);
        $this->assertSame(1, $visit->versions()->count());

        $this->assertSame(3, SyncReceipt::count());
        $this->assertSame('applied', SyncReceipt::query()->where('command_id', 'cmd-start-0001')->sole()->status);
        $this->assertSame(1, AuditEvent::query()->where('action', 'sync.command.rejected')->where('reason', 'like', '%different payload%')->count());
    }

    public function test_capture_time_permission_and_device_controls_are_enforced(): void
    {
        [$owner, $technician, $organization, $branch, $order] = $this->context();
        $viewer = $this->member($organization, $branch, 'branch_manager', ['visits.view']);
        $device = ['device_id' => 'device-xyz-789'];
        $start = ['work_order_id' => $order->id, 'reason' => 'Arrived on site while offline.', 'idempotency_key' => 'off-start-ctl'];

        $this->actingAs($viewer)->postJson('/sync', ['device' => $device, 'commands' => [['id' => 'cmd-viewer-001', 'type' => 'service_visits.start', 'payload' => $start, 'device_captured_at' => now()->toIso8601String()]]])
            ->assertForbidden();

        $receipts = $this->actingAs($technician)->postJson('/sync', ['device' => $device, 'commands' => [
            ['id' => 'cmd-nocapture-01', 'type' => 'service_visits.start', 'payload' => $start],
            ['id' => 'cmd-future-0002', 'type' => 'service_visits.start', 'payload' => $start, 'device_captured_at' => now()->addHours(2)->toIso8601String()],
            ['id' => 'cmd-stale-00003', 'type' => 'service_visits.start', 'payload' => $start, 'device_captured_at' => now()->subDays(10)->toIso8601String()],
            ['id' => 'cmd-invalid-004', 'type' => 'service_visits.start', 'payload' => ['work_order_id' => $order->id, 'reason' => 'x', 'idempotency_key' => 'short'], 'device_captured_at' => now()->toIso8601String()],
        ]])->assertOk()->json('receipts');

        $this->assertSame(['rejected', 'rejected', 'conflict', 'rejected'], array_column($receipts, 'status'));
        $this->assertStringContainsString('capture time', $receipts[0]['message']);
        $this->assertStringContainsString('clock', $receipts[1]['message']);
        $this->assertStringContainsString('replay window', $receipts[2]['message']);
        $this->assertSame(0, ServiceVisit::count());

        $this->actingAs($technician)->postJson('/sync', ['device' => $device, 'commands' => [['id' => 'cmd-badtype-005', 'type' => 'visit_materials.reconcile', 'payload' => ['x' => 1], 'device_captured_at' => now()->toIso8601String()]]])
            ->assertUnprocessable();

        $registration = DeviceRegistration::query()->sole();
        $this->actingAs($technician)->post("/sync/devices/{$registration->id}/revoke", ['reason' => 'Trying to revoke own device.'])->assertForbidden();
        $this->actingAs($owner)->from('/team')->post("/sync/devices/{$registration->id}/revoke", ['reason' => 'Phone reported lost by technician.'])->assertRedirect('/team');
        $this->assertNotNull($registration->fresh()->revoked_at);

        $this->actingAs($technician)->postJson('/sync', ['device' => $device, 'commands' => [['id' => 'cmd-after-revoke', 'type' => 'service_visits.start', 'payload' => $start, 'device_captured_at' => now()->toIso8601String()]]])
            ->assertForbidden()
            ->assertJsonPath('device_revoked', true);
        $this->assertSame(0, ServiceVisit::count());

        $mine = $this->actingAs($technician)->getJson('/sync/receipts?device_id=device-xyz-789')->assertOk()->json('receipts');
        $this->assertCount(4, $mine);
        $this->assertSame([], $this->actingAs($viewer)->getJson('/sync/receipts')->assertOk()->json('receipts'));
    }

    public function test_receipts_are_an_append_only_trigger_protected_ledger(): void
    {
        [, $technician, , , $order] = $this->context();
        $this->actingAs($technician)->postJson('/sync', ['device' => ['device_id' => 'device-ledger-01'], 'commands' => [[
            'id' => 'cmd-ledger-0001', 'type' => 'service_visits.start', 'device_captured_at' => now()->toIso8601String(),
            'payload' => ['work_order_id' => $order->id, 'reason' => 'Arrived on site while offline.', 'idempotency_key' => 'off-ledger-1'],
        ]]])->assertOk();
        $receipt = SyncReceipt::query()->sole();

        try {
            DB::table('sync_receipts')->where('id', $receipt->id)->update(['status' => 'applied', 'message' => 'tampered']);
            $this->fail('Raw update on sync_receipts was not blocked.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('ledger_immutable:sync_receipts', $exception->getMessage());
        }

        $this->expectException(\LogicException::class);
        $receipt->forceFill(['status' => 'rejected'])->save();
    }

    /** @return array{0: User, 1: User, 2: Organization, 3: Branch, 4: WorkOrder} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Sync org '.uniqid(), 'slug' => 'sync-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $technician = $this->member($organization, $branch, 'technician', ['work_orders.execute.assigned', 'visits.execute.assigned', 'visit_materials.record_outcome']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'Audit Client', 'code' => 'CLIENT', 'type' => 'commercial', 'status' => 'active']);
        $site = ServiceSite::create([
            'organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id,
            'name' => 'Primary Site', 'code' => 'SITE', 'address_line_1' => '1 Main Road', 'city' => 'Mumbai', 'status' => 'active',
        ]);
        $appointment = Appointment::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id, 'service_site_id' => $site->id,
            'appointment_number' => 'APT-'.uniqid(), 'status' => 'scheduled', 'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Kolkata', 'service_type' => 'General pest control', 'priority' => 'normal', 'assigned_to' => $technician->id,
        ]);
        $orders = app(ManageWorkOrderLifecycle::class);
        $order = $orders->prepare([
            'organization_id' => $organization->id, 'appointment_id' => $appointment->id, 'document_mode' => 'digital', 'required_document_types' => [],
            'actor_id' => $owner->id, 'reason' => 'Prepared for sync tests.', 'idempotency_key' => 'prepare-'.$appointment->id,
        ]);
        $orders->transition([
            'organization_id' => $organization->id, 'work_order_id' => $order->id, 'event_type' => 'issued',
            'actor_id' => $owner->id, 'reason' => 'Issued for sync tests.', 'idempotency_key' => 'issue-'.$order->id,
        ]);

        return [$owner, $technician, $organization, $branch, $order];
    }

    /** @param list<string> $permissions */
    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'status' => 'active', 'joined_at' => now()]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        return $user;
    }

    /** @return array<string, mixed> */
    private function evidence(): array
    {
        return [
            'actual_ended_at' => now()->toIso8601String(),
            'areas' => ['Production floor'], 'pests' => ['Cockroach activity'], 'methods' => ['Gel bait application'],
            'findings' => ['Low activity near the wash area'], 'actions' => ['Applied labelled dose'],
            'checklist' => [['label' => 'Site contact briefed', 'result' => 'pass']],
            'acknowledgement' => ['type' => 'typed_name', 'name' => 'Client Contact', 'role' => 'Facility manager'],
        ];
    }
}
