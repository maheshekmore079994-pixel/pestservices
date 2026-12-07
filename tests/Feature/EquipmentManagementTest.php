<?php

namespace Tests\Feature;

use App\Domain\Equipment\Actions\RecordEquipmentTransition;
use App\Domain\Equipment\Actions\RegisterEquipmentAsset;
use App\Models\Branch;
use App\Models\EquipmentAsset;
use App\Models\EquipmentCustodyEvent;
use App\Models\EquipmentServiceEvent;
use App\Models\Organization;
use App\Models\StockLocation;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class EquipmentManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_administrator_can_register_and_inspect_equipment(): void
    {
        [$administrator, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);

        $payload = [
            'branch_id' => $branch->id,
            'stock_location_id' => $location->id,
            'asset_code' => ' eq-1001 ',
            'name' => 'Compression sprayer',
            'category' => 'sprayer',
            'manufacturer' => 'Field Tools',
            'model_number' => 'FT-8L',
            'serial_number' => 'SER-1001',
            'purchased_on' => today()->subMonth()->toDateString(),
            'warranty_expires_on' => today()->addYear()->toDateString(),
            'condition' => 'good',
            'maintenance_due_on' => today()->addMonths(3)->toDateString(),
            'calibration_due_on' => null,
            'notes' => 'Keep the nozzle set together.',
            'idempotency_key' => 'register-equipment-1001',
        ];

        $this->actingAs($administrator)->post(route('equipment.store'), $payload)->assertRedirect();
        $this->actingAs($administrator)->post(route('equipment.store'), $payload)->assertRedirect();

        $asset = EquipmentAsset::query()->sole();
        $this->assertDatabaseCount('equipment_assets', 1);
        $this->assertDatabaseCount('equipment_custody_events', 1);
        $this->assertSame('EQ-1001', $asset->asset_code);
        $this->assertSame('available', $asset->status);
        $this->assertSame($location->id, $asset->stock_location_id);
        $this->assertDatabaseHas('equipment_custody_events', [
            'equipment_asset_id' => $asset->id,
            'event_type' => 'registered',
        ]);
        $this->assertDatabaseHas('audit_events', [
            'organization_id' => $organization->id,
            'action' => 'equipment.asset.created',
            'auditable_id' => $asset->id,
        ]);

        $this->actingAs($administrator)
            ->get(route('equipment.index', ['selected' => $asset->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('equipment/index', false)
                ->has('assets.data', 1)
                ->where('assets.data.0.id', $asset->id)
                ->where('selectedAsset.assetCode', 'EQ-1001')
                ->has('selectedAsset.custodyEvents', 1)
                ->where('permissions.correct', true));
    }

    public function test_damaged_equipment_registration_enters_maintenance_immediately(): void
    {
        [$administrator, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);

        $this->actingAs($administrator)->post(route('equipment.store'), [
            'branch_id' => $branch->id,
            'stock_location_id' => $location->id,
            'asset_code' => 'EQ-DAMAGED',
            'name' => 'Damaged fogger',
            'category' => 'fogger',
            'condition' => 'damaged',
            'notes' => 'Received with a damaged power cable.',
            'idempotency_key' => 'register-damaged-equipment',
        ])->assertRedirect();

        $asset = EquipmentAsset::query()->sole();
        $this->assertSame('maintenance', $asset->status);
        $this->assertSame(1, EquipmentCustodyEvent::query()->count());
        $this->assertDatabaseHas('equipment_custody_events', [
            'equipment_asset_id' => $asset->id,
            'event_type' => 'registered',
            'condition_after' => 'damaged',
        ]);
    }

    public function test_registration_retry_is_idempotent_and_changed_payload_is_rejected(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $action = app(RegisterEquipmentAsset::class);
        $command = [
            'organization_id' => $organization->id,
            'actor_id' => $actor->id,
            'branch_id' => $branch->id,
            'stock_location_id' => $location->id,
            'asset_code' => 'EQ-RETRY-1',
            'name' => 'Retry-safe sprayer',
            'category' => 'sprayer',
            'condition' => 'good',
            'idempotency_key' => 'register-retry-safe-equipment',
        ];

        $first = $action->handle($command);
        $retry = $action->handle($command);

        $this->assertSame($first->id, $retry->id);
        $this->assertDatabaseCount('equipment_assets', 1);
        $this->assertDatabaseCount('equipment_custody_events', 1);
        $this->assertDatabaseCount('audit_events', 1);

        $this->expectException(DomainException::class);
        $action->handle([...$command, 'name' => 'Changed retry payload']);
    }

    public function test_generic_transition_command_rejects_duplicate_registration(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('dedicated registration command');
        app(RecordEquipmentTransition::class)->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'registered',
            'actor_id' => $actor->id,
            'condition_after' => 'good',
            'reason' => 'Attempted duplicate registration event.',
            'idempotency_key' => 'duplicate-registration',
        ]);
    }

    public function test_domain_commands_enforce_permission_and_branch_scope(): void
    {
        [$owner, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $technician = $this->staff($organization, $branch);
        $action = app(RecordEquipmentTransition::class);

        try {
            app(RegisterEquipmentAsset::class)->handle([
                'organization_id' => $organization->id,
                'actor_id' => $technician->id,
                'branch_id' => $branch->id,
                'stock_location_id' => $location->id,
                'asset_code' => 'EQ-UNAUTHORIZED',
                'name' => 'Unauthorized registration',
                'category' => 'sprayer',
                'condition' => 'good',
                'idempotency_key' => 'unauthorized-registration',
            ]);
            $this->fail('An actor without equipment.create registered an asset.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('not allowed', $exception->getMessage());
        }

        try {
            $action->handle([
                'organization_id' => $organization->id,
                'asset_id' => $asset->id,
                'event_type' => 'assigned',
                'actor_id' => $technician->id,
                'to_custodian_user_id' => $owner->id,
                'condition_after' => 'good',
                'reason' => 'Actor has no equipment permission.',
                'idempotency_key' => 'actor-without-permission',
            ]);
            $this->fail('An actor without equipment permission changed custody.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('not allowed', $exception->getMessage());
        }

        $otherBranch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Other branch',
            'code' => 'OTHER-AUTH',
        ]);
        $otherBranchActor = $this->staff($organization, $otherBranch);
        $organization->users()->updateExistingPivot($otherBranchActor->id, [
            'permissions' => json_encode(['equipment.assign'], JSON_THROW_ON_ERROR),
        ]);

        try {
            $action->handle([
                'organization_id' => $organization->id,
                'asset_id' => $asset->id,
                'event_type' => 'assigned',
                'actor_id' => $otherBranchActor->id,
                'to_custodian_user_id' => $owner->id,
                'condition_after' => 'good',
                'reason' => 'Actor belongs only to another branch.',
                'idempotency_key' => 'actor-from-wrong-branch',
            ]);
            $this->fail('An actor from another branch changed custody.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('not assigned to this branch', $exception->getMessage());
        }

        $this->assertSame('available', $asset->fresh()->status);
        $this->assertDatabaseCount('equipment_custody_events', 0);
    }

    public function test_assignment_is_idempotent_and_changed_retry_is_rejected(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $technician = $this->staff($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $action = app(RecordEquipmentTransition::class);
        $command = [
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'assigned',
            'actor_id' => $actor->id,
            'to_custodian_user_id' => $technician->id,
            'condition_after' => 'good',
            'reason' => 'Issued for the scheduled warehouse service.',
            'idempotency_key' => 'assign-asset-1001',
        ];

        $first = $action->handle($command);
        $retry = $action->handle($command);

        $this->assertSame($first->id, $retry->id);
        $this->assertSame(1, EquipmentCustodyEvent::query()->count());
        $this->assertSame('assigned', $asset->fresh()->status);
        $this->assertSame($technician->id, $asset->fresh()->custodian_user_id);

        $this->expectException(DomainException::class);
        $action->handle([...$command, 'reason' => 'Changed retry payload.']);
    }

    public function test_direct_custody_projection_mutation_is_rejected(): void
    {
        [, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);

        $this->expectException(LogicException::class);
        $asset->update(['status' => 'missing']);
    }

    public function test_wrong_branch_custodian_and_location_are_rejected(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $otherBranch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Other branch',
            'code' => 'OTHER',
        ]);
        $wrongStaff = $this->staff($organization, $otherBranch);
        $action = app(RecordEquipmentTransition::class);

        try {
            $action->handle([
                'organization_id' => $organization->id,
                'asset_id' => $asset->id,
                'event_type' => 'assigned',
                'actor_id' => $actor->id,
                'to_custodian_user_id' => $wrongStaff->id,
                'condition_after' => 'good',
                'reason' => 'Attempted wrong branch assignment.',
                'idempotency_key' => 'wrong-branch-assignment',
            ]);
            $this->fail('Wrong branch assignment was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('equipment branch', $exception->getMessage());
        }

        $this->assertSame('available', $asset->fresh()->status);
        $this->assertDatabaseCount('equipment_custody_events', 0);
    }

    public function test_missing_report_preserves_evidence_and_recovery_requires_verified_location(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $technician = $this->staff($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $action = app(RecordEquipmentTransition::class);
        $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'assigned',
            'actor_id' => $actor->id,
            'to_custodian_user_id' => $technician->id,
            'condition_after' => 'good',
            'reason' => 'Issued to technician.',
            'idempotency_key' => 'missing-flow-assign',
        ]);
        $missing = $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'missing_reported',
            'actor_id' => $actor->id,
            'condition_after' => 'good',
            'reason' => 'Technician reported the sprayer missing after the visit.',
            'idempotency_key' => 'missing-flow-report',
        ]);

        $asset->refresh();
        $this->assertSame('missing', $asset->status);
        $this->assertNull($asset->custodian_user_id);
        $this->assertSame($technician->id, $missing->from_custodian_user_id);

        $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'recovered',
            'actor_id' => $actor->id,
            'to_stock_location_id' => $location->id,
            'condition_after' => 'fair',
            'reason' => 'Recovered and physically verified at the main store.',
            'idempotency_key' => 'missing-flow-recovered',
        ]);

        $this->assertSame('available', $asset->fresh()->status);
        $this->assertSame('fair', $asset->fresh()->condition);
        $this->assertSame($location->id, $asset->fresh()->stock_location_id);
    }

    public function test_manager_can_return_asset_from_a_now_inactive_custodian(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $technician = $this->staff($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $action = app(RecordEquipmentTransition::class);
        $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'assigned',
            'actor_id' => $actor->id,
            'to_custodian_user_id' => $technician->id,
            'condition_after' => 'good',
            'reason' => 'Issued before the technician left the organization.',
            'idempotency_key' => 'inactive-custodian-assignment',
        ]);
        $organization->users()->updateExistingPivot($technician->id, ['status' => 'inactive']);

        $returned = $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'returned',
            'actor_id' => $actor->id,
            'to_stock_location_id' => $location->id,
            'condition_after' => 'good',
            'reason' => 'Manager recovered the asset during offboarding.',
            'idempotency_key' => 'inactive-custodian-return',
        ]);

        $this->assertSame($technician->id, $returned->from_custodian_user_id);
        $this->assertSame('available', $asset->fresh()->status);
    }

    public function test_maintenance_completion_creates_service_evidence_and_updates_due_projection(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $action = app(RecordEquipmentTransition::class);
        $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'maintenance_started',
            'actor_id' => $actor->id,
            'to_stock_location_id' => $location->id,
            'condition_after' => 'damaged',
            'reason' => 'Pressure seal requires replacement.',
            'idempotency_key' => 'maintenance-start-1',
        ]);
        $due = today()->addMonths(6)->toDateString();
        $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'maintenance_completed',
            'actor_id' => $actor->id,
            'to_stock_location_id' => $location->id,
            'condition_after' => 'good',
            'maintenance_due_on' => $due,
            'service_type' => 'repair',
            'performed_at' => now()->toIso8601String(),
            'provider' => 'Internal workshop',
            'reference_number' => 'REP-1001',
            'cost_minor' => 250000,
            'currency' => 'INR',
            'reason' => 'Replaced pressure seal and passed leak test.',
            'idempotency_key' => 'maintenance-complete-1',
        ]);

        $this->assertSame('available', $asset->fresh()->status);
        $this->assertSame($due, $asset->fresh()->maintenance_due_on?->toDateString());
        $service = EquipmentServiceEvent::query()->sole();
        $this->assertSame('repair', $service->service_type);
        $this->assertSame('REP-1001', $service->reference_number);
        $this->assertSame(250000, $service->cost_minor);
        $this->assertSame($due, $service->next_due_on?->toDateString());
        $this->assertSame(
            EquipmentCustodyEvent::query()->where('event_type', 'maintenance_completed')->sole()->id,
            $service->equipment_custody_event_id,
        );
        $this->assertDatabaseHas('audit_events', [
            'action' => 'equipment.maintenance_completed',
            'auditable_id' => $asset->id,
        ]);

        try {
            $service->update(['reason' => 'Silent service evidence edit.']);
            $this->fail('Service evidence was updated in place.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        try {
            $service->delete();
            $this->fail('Service evidence was deleted.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }

        $this->actingAs($actor)
            ->get(route('equipment.index', ['selected' => $asset->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedAsset.serviceEvents.0.costMinor', 250000)
                ->where('permissions.viewCost', true));

        $viewer = $this->staff($organization, $branch);
        $organization->users()->updateExistingPivot($viewer->id, [
            'permissions' => json_encode(['equipment.view'], JSON_THROW_ON_ERROR),
        ]);
        $this->actingAs($viewer)
            ->get(route('equipment.index', ['selected' => $asset->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('selectedAsset.serviceEvents.0.costMinor', null)
                ->has('options.staff', 0)
                ->where('permissions.viewCost', false));
    }

    public function test_administrator_can_correct_only_latest_transition_with_linked_event(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $approver = $this->administrator($organization, $branch);
        $location = $this->location($organization, $branch);
        $technician = $this->staff($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $action = app(RecordEquipmentTransition::class);
        $assigned = $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'assigned',
            'actor_id' => $actor->id,
            'to_custodian_user_id' => $technician->id,
            'condition_after' => 'good',
            'reason' => 'Incorrectly selected technician.',
            'idempotency_key' => 'correction-assignment',
        ]);
        $correction = $action->correctLatest([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'actor_id' => $approver->id,
            'reversal_of_id' => $assigned->id,
            'reason' => 'The office selected the wrong technician during issue.',
            'idempotency_key' => 'correction-assignment-reversal',
        ]);

        $this->assertSame($assigned->id, $correction->reversal_of_id);
        $this->assertSame('available', $asset->fresh()->status);
        $this->assertNull($asset->fresh()->custodian_user_id);
        $this->assertSame(2, EquipmentCustodyEvent::query()->count());
    }

    public function test_custody_correction_rejects_self_approval(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $technician = $this->staff($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $action = app(RecordEquipmentTransition::class);
        $assigned = $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'assigned',
            'actor_id' => $actor->id,
            'to_custodian_user_id' => $technician->id,
            'condition_after' => 'good',
            'reason' => 'Incorrect assignment requiring review.',
            'idempotency_key' => 'self-correction-assignment',
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('different administrator');
        $action->correctLatest([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'actor_id' => $actor->id,
            'reversal_of_id' => $assigned->id,
            'reason' => 'Attempted self-approved correction.',
            'idempotency_key' => 'self-correction-reversal',
        ]);
    }

    public function test_correction_rejects_an_unsafe_legacy_projection(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $approver = $this->administrator($organization, $branch);
        $location = $this->location($organization, $branch);
        $asset = $this->asset($organization, $branch, $location);
        $event = EquipmentCustodyEvent::create([
            'organization_id' => $organization->id,
            'equipment_asset_id' => $asset->id,
            'branch_id' => $branch->id,
            'event_type' => 'assigned',
            'from_stock_location_id' => $location->id,
            'condition_before' => 'good',
            'condition_after' => 'good',
            'actor_id' => $actor->id,
            'reason' => 'Legacy event with an unsafe historical projection.',
            'idempotency_key' => 'legacy-unsafe-projection',
            'request_fingerprint' => hash('sha256', 'legacy-unsafe-projection'),
            'occurred_at' => now(),
            'metadata' => [
                'projection_before' => [
                    'branch_id' => $branch->id,
                    'stock_location_id' => $location->id,
                    'custodian_user_id' => null,
                    'status' => 'available',
                    'condition' => 'damaged',
                    'maintenance_due_on' => null,
                    'calibration_due_on' => null,
                ],
            ],
        ]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('serviceable condition');
        app(RecordEquipmentTransition::class)->correctLatest([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'actor_id' => $approver->id,
            'reversal_of_id' => $event->id,
            'reason' => 'The unsafe legacy projection must not be restored.',
            'idempotency_key' => 'reject-legacy-unsafe-projection',
        ]);
    }

    public function test_unsafe_equipment_cannot_be_assigned_or_released_from_maintenance(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $technician = $this->staff($organization, $branch);
        $asset = $this->asset($organization, $branch, $location, ['condition' => 'damaged']);
        $action = app(RecordEquipmentTransition::class);

        try {
            $action->handle([
                'organization_id' => $organization->id,
                'asset_id' => $asset->id,
                'event_type' => 'assigned',
                'actor_id' => $actor->id,
                'to_custodian_user_id' => $technician->id,
                'condition_after' => 'damaged',
                'reason' => 'Attempted unsafe issue.',
                'idempotency_key' => 'unsafe-equipment-assignment',
            ]);
            $this->fail('Damaged equipment was assigned.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('serviceable', $exception->getMessage());
        }

        EquipmentAsset::allowProjectionUpdate(fn () => $asset->forceFill(['status' => 'maintenance'])->save());

        try {
            $action->handle([
                'organization_id' => $organization->id,
                'asset_id' => $asset->id,
                'event_type' => 'maintenance_completed',
                'actor_id' => $actor->id,
                'to_stock_location_id' => $location->id,
                'condition_after' => 'damaged',
                'maintenance_due_on' => today()->addMonth()->toDateString(),
                'service_type' => 'repair',
                'performed_at' => now()->toIso8601String(),
                'reason' => 'Repair did not restore serviceability.',
                'idempotency_key' => 'unsafe-maintenance-release',
            ]);
            $this->fail('Damaged equipment was released from maintenance.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('serviceable', $exception->getMessage());
        }

        $this->assertSame('maintenance', $asset->fresh()->status);
        $this->assertDatabaseCount('equipment_custody_events', 0);
        $this->assertDatabaseCount('equipment_service_events', 0);
    }

    public function test_maintenance_completion_rejects_future_or_incomplete_service_evidence(): void
    {
        [$actor, $organization, $branch] = $this->member('owner');
        $location = $this->location($organization, $branch);
        $asset = $this->asset($organization, $branch, $location, ['status' => 'maintenance']);
        $action = app(RecordEquipmentTransition::class);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('performed time');
        $action->handle([
            'organization_id' => $organization->id,
            'asset_id' => $asset->id,
            'event_type' => 'maintenance_completed',
            'actor_id' => $actor->id,
            'to_stock_location_id' => $location->id,
            'condition_after' => 'good',
            'maintenance_due_on' => today()->addMonths(2)->toDateString(),
            'service_type' => 'repair',
            'performed_at' => now()->addHour()->toIso8601String(),
            'reason' => 'Future service evidence must be rejected.',
            'idempotency_key' => 'future-service-evidence',
        ]);
    }

    public function test_equipment_pages_lookup_and_mutations_are_branch_and_permission_scoped(): void
    {
        [$manager, $organization, $branch] = $this->member('branch_manager', [
            'equipment.view', 'equipment.assign',
        ]);
        $location = $this->location($organization, $branch);
        $visible = $this->asset($organization, $branch, $location);
        $otherBranch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Hidden branch',
            'code' => 'HIDDEN',
        ]);
        $hiddenLocation = $this->location($organization, $otherBranch, ['code' => 'HIDDEN-STORE']);
        $hidden = $this->asset($organization, $otherBranch, $hiddenLocation, ['asset_code' => 'EQ-HIDDEN']);

        $this->actingAs($manager)
            ->get(route('equipment.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('equipment/index', false)
                ->has('assets.data', 1)
                ->where('assets.data.0.id', $visible->id));
        $this->actingAs($manager)
            ->getJson(route('equipment.barcodes.lookup', ['code' => $visible->asset_code]))
            ->assertOk()
            ->assertJsonPath('asset.id', $visible->id);
        $this->actingAs($manager)
            ->getJson(route('equipment.barcodes.lookup', ['code' => $hidden->asset_code]))
            ->assertNotFound();
        $this->actingAs($manager)
            ->post(route('equipment.transitions.store', $hidden), [
                'event_type' => 'missing_reported',
                'condition_after' => 'good',
                'reason' => 'Attempted guessed hidden-branch mutation.',
                'idempotency_key' => 'hidden-branch-transition',
            ])->assertNotFound();
        $this->actingAs($manager)
            ->patch(route('equipment.update', $visible), [
                'name' => 'Unauthorized update',
                'category' => 'sprayer',
            ])->assertForbidden();
    }

    /** @return array{User, Organization, Branch} */
    private function member(string $role, array $permissions = []): array
    {
        $organization = Organization::create([
            'name' => 'Equipment organization '.uniqid(),
            'slug' => 'equipment-'.uniqid(),
        ]);
        $branch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Head office',
            'code' => 'HO',
        ]);
        $user = User::factory()->create([
            'email_verified_at' => now(),
            'current_organization_id' => $organization->id,
        ]);
        $organization->users()->attach($user, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $branch->users()->attach($user, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ]);

        return [$user, $organization, $branch];
    }

    private function staff(Organization $organization, Branch $branch): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, [
            'role' => 'technician',
            'permissions' => '[]',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $branch->users()->attach($user, ['role' => 'technician', 'permissions' => '[]']);

        return $user;
    }

    private function administrator(Organization $organization, Branch $branch): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, [
            'role' => 'organization_admin',
            'permissions' => '[]',
            'status' => 'active',
            'joined_at' => now(),
        ]);
        $branch->users()->attach($user, ['role' => 'organization_admin', 'permissions' => '[]']);

        return $user;
    }

    /** @param array<string, mixed> $overrides */
    private function location(Organization $organization, Branch $branch, array $overrides = []): StockLocation
    {
        return StockLocation::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'type' => 'warehouse',
            'code' => 'MAIN-STORE',
            'name' => 'Main store',
            'is_active' => true,
            ...$overrides,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function asset(
        Organization $organization,
        Branch $branch,
        StockLocation $location,
        array $overrides = [],
    ): EquipmentAsset {
        return EquipmentAsset::create([
            'organization_id' => $organization->id,
            'branch_id' => $branch->id,
            'stock_location_id' => $location->id,
            'asset_code' => 'EQ-0001',
            'name' => 'Compression sprayer',
            'category' => 'sprayer',
            'status' => 'available',
            'condition' => 'good',
            ...$overrides,
        ]);
    }
}
