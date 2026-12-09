<?php

namespace Tests\Feature;

use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\WorkOrders\Actions\ManageJobDocumentCustody;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\JobDocument;
use App\Models\JobDocumentCustodyEvent;
use App\Models\Organization;
use App\Models\ServiceSite;
use App\Models\User;
use App\Models\WorkOrder;
use App\Models\WorkOrderEvent;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class WorkOrderManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_administrator_prepares_retry_safe_digital_work_order_with_frozen_snapshot(): void
    {
        [$owner, $organization, $branch, $appointment] = $this->context();
        $command = $this->prepareCommand($owner, $organization, $appointment);
        $action = app(ManageWorkOrderLifecycle::class);

        $first = $action->prepare($command);
        $retry = $action->prepare($command);

        $this->assertSame($first->id, $retry->id);
        $this->assertSame('draft', $first->status);
        $this->assertSame('digital', $first->document_mode);
        $this->assertSame($appointment->appointment_number, data_get($first->appointment_snapshot, 'appointment_number'));
        $this->assertSame(64, strlen($first->snapshot_hash));
        $this->assertDatabaseCount('work_orders', 1);
        $this->assertDatabaseCount('work_order_events', 1);
        $this->assertDatabaseHas('audit_events', ['action' => 'work_order.prepared', 'auditable_id' => $first->id]);

        $this->expectException(DomainException::class);
        $action->prepare([...$command, 'reason' => 'Changed retry payload.']);
    }

    public function test_physical_document_custody_must_reconcile_before_work_order_custody_closes(): void
    {
        [$owner, $organization, $branch, $appointment, $technician] = $this->context();
        $documents = app(ManageJobDocumentCustody::class);
        $jobSlip = $documents->register($this->registerDocumentCommand($owner, $organization, $branch, 'job_slip', 'NPFS-0201'));
        $signedSlip = $documents->register($this->registerDocumentCommand($owner, $organization, $branch, 'signed_slip', 'NPFS-S-0201'));
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $order = $lifecycle->prepare([
            ...$this->prepareCommand($owner, $organization, $appointment),
            'document_mode' => 'hybrid',
            'required_document_types' => ['job_slip', 'signed_slip'],
            'idempotency_key' => 'prepare-physical-order',
        ]);
        $lifecycle->transition($this->transitionCommand($owner, $organization, $order, 'issued', [
            'job_document_ids' => [$jobSlip->id, $signedSlip->id],
            'idempotency_key' => 'issue-physical-order',
        ]));

        $this->assertSame('issued', $order->fresh()->status);
        $this->assertSame('issued', $jobSlip->fresh()->status);
        $this->assertSame($technician->id, $jobSlip->fresh()->custodian_user_id);

        $visits = app(ManageServiceVisitLifecycle::class);
        $visit = $visits->start([
            'organization_id' => $organization->id,
            'work_order_id' => $order->id,
            'actor_id' => $technician->id,
            'reason' => 'Technician started the assigned physical service.',
            'idempotency_key' => 'visit-start-'.$order->id,
        ]);
        $visits->submit([
            'organization_id' => $organization->id,
            'service_visit_id' => $visit->id,
            'actor_id' => $technician->id,
            'reason' => 'Technician submitted the physical service evidence.',
            'idempotency_key' => 'visit-submit-'.$order->id,
            'evidence' => [
                'actual_ended_at' => now()->toIso8601String(),
                'areas' => ['Kitchen'],
                'pests' => ['Cockroach activity'],
                'methods' => ['Gel bait application'],
                'findings' => ['Low activity near sink'],
                'actions' => ['Applied labelled dose'],
                'recommendations' => [],
                'checklist' => [['label' => 'Site contact briefed', 'result' => 'pass']],
                'acknowledgement' => ['type' => 'typed_name', 'name' => 'Client contact', 'role' => 'Manager'],
            ],
        ]);

        try {
            $lifecycle->transition($this->transitionCommand($owner, $organization, $order, 'custody_reconciled'));
            $this->fail('Custody reconciled while slips remained issued.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('must be returned', $exception->getMessage());
        }

        $documents->transition($this->documentTransitionCommand($technician, $organization, $jobSlip, 'returned'));
        $documents->transition($this->documentTransitionCommand($technician, $organization, $signedSlip, 'returned'));
        $lifecycle->transition($this->transitionCommand($owner, $organization, $order, 'custody_reconciled'));

        $visits->review([
            'organization_id' => $organization->id,
            'service_visit_id' => $visit->id,
            'actor_id' => $owner->id,
            'decision' => 'correction_required',
            'reason' => 'Clarify the treatment finding after paper custody was reconciled.',
            'idempotency_key' => 'physical-review-correction-'.$visit->id,
        ]);
        $corrected = $visits->submit([
            'organization_id' => $organization->id,
            'service_visit_id' => $visit->id,
            'actor_id' => $technician->id,
            'reason' => 'Submitted the requested evidence clarification.',
            'idempotency_key' => 'physical-corrected-submit-'.$visit->id,
            'evidence' => [
                'actual_ended_at' => now()->toIso8601String(),
                'areas' => ['Kitchen'],
                'pests' => ['Cockroach activity'],
                'methods' => ['Gel bait application'],
                'findings' => ['Low activity confirmed behind the sink'],
                'actions' => ['Applied labelled dose'],
                'recommendations' => [],
                'checklist' => [['label' => 'Site contact briefed', 'result' => 'pass']],
                'acknowledgement' => ['type' => 'typed_name', 'name' => 'Client contact', 'role' => 'Manager'],
            ],
        ]);

        $this->assertSame('custody_reconciled', $order->fresh()->status);
        $this->assertSame(2, $corrected->revision);
        $this->assertDatabaseCount('work_order_events', 5);
        $this->assertDatabaseCount('job_document_custody_events', 6);
    }

    public function test_lost_document_can_be_recovered_but_never_reissued(): void
    {
        [$owner, $organization, $branch, $appointment, $technician] = $this->context();
        $custody = app(ManageJobDocumentCustody::class);
        $document = $custody->register($this->registerDocumentCommand($owner, $organization, $branch, 'job_slip', 'NPFS-LOST'));
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $order = $lifecycle->prepare([
            ...$this->prepareCommand($owner, $organization, $appointment),
            'document_mode' => 'physical',
            'required_document_types' => ['job_slip'],
            'idempotency_key' => 'prepare-lost-order',
        ]);
        $lifecycle->transition($this->transitionCommand($owner, $organization, $order, 'issued', [
            'job_document_ids' => [$document->id],
            'idempotency_key' => 'issue-lost-order',
        ]));
        $custody->transition($this->documentTransitionCommand($technician, $organization, $document, 'lost_reported'));
        $this->assertSame('lost', $document->fresh()->status);
        $custody->transition($this->documentTransitionCommand($technician, $organization, $document, 'recovered'));
        $this->assertSame('recovered_returned', $document->fresh()->status);

        $secondAppointment = $this->appointment($organization, $branch, $appointment->client, $appointment->site, $technician);
        $secondOrder = $lifecycle->prepare([
            ...$this->prepareCommand($owner, $organization, $secondAppointment),
            'document_mode' => 'physical',
            'required_document_types' => ['job_slip'],
            'idempotency_key' => 'prepare-reissue-attempt',
        ]);

        try {
            $lifecycle->transition($this->transitionCommand($owner, $organization, $secondOrder, 'issued', [
                'job_document_ids' => [$document->id],
                'idempotency_key' => 'attempt-reissue',
            ]));
            $this->fail('A recovered single-use document was issued to another work order.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('never previously issued', $exception->getMessage());
        }
    }

    public function test_duplicate_document_code_and_changed_registration_retry_are_rejected(): void
    {
        [$owner, $organization, $branch] = $this->context();
        $custody = app(ManageJobDocumentCustody::class);
        $command = $this->registerDocumentCommand($owner, $organization, $branch, 'job_slip', ' NPFS 0202 ');
        $first = $custody->register($command);
        $retry = $custody->register($command);

        $this->assertSame($first->id, $retry->id);
        $this->assertSame('NPFS0202', $first->code_normalized);
        $this->assertDatabaseCount('job_documents', 1);

        try {
            $custody->register([...$command, 'document_type' => 'signed_slip']);
            $this->fail('Changed retry payload was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('different job-document command', $exception->getMessage());
        }

        $this->expectException(DomainException::class);
        $custody->register([
            ...$command,
            'idempotency_key' => 'new-registration-key',
            'code' => 'NPFS0202',
        ]);
    }

    public function test_domain_commands_enforce_permission_and_branch_scope(): void
    {
        [$owner, $organization, $branch, $appointment] = $this->context();
        $unauthorized = $this->member($organization, $branch, 'sales', []);

        try {
            app(ManageWorkOrderLifecycle::class)->prepare([
                ...$this->prepareCommand($unauthorized, $organization, $appointment),
                'idempotency_key' => 'unauthorized-work-order',
            ]);
            $this->fail('Unauthorized actor prepared a work order.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('work_orders.create', $exception->getMessage());
        }

        $otherBranch = Branch::create(['organization_id' => $organization->id, 'name' => 'Other', 'code' => 'OTHER']);
        $otherBranchActor = $this->member($organization, $otherBranch, 'dispatcher', ['work_orders.create']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('work-order branch');
        app(ManageWorkOrderLifecycle::class)->prepare([
            ...$this->prepareCommand($otherBranchActor, $organization, $appointment),
            'idempotency_key' => 'wrong-branch-work-order',
        ]);
    }

    public function test_issue_rejects_a_changed_appointment_and_allows_a_cancelled_draft_replacement(): void
    {
        [$owner, $organization, , $appointment] = $this->context();
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $original = $lifecycle->prepare($this->prepareCommand($owner, $organization, $appointment));
        $appointment->forceFill(['service_type' => 'Updated service scope'])->save();

        try {
            $lifecycle->transition($this->transitionCommand($owner, $organization, $original, 'issued'));
            $this->fail('A stale work-order snapshot was issued.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('appointment changed', strtolower($exception->getMessage()));
        }

        $lifecycle->transition($this->transitionCommand($owner, $organization, $original, 'cancelled', [
            'idempotency_key' => 'cancel-stale-draft',
        ]));
        $replacement = $lifecycle->prepare([
            ...$this->prepareCommand($owner, $organization, $appointment),
            'idempotency_key' => 'prepare-replacement',
        ]);

        $this->assertNotSame($original->id, $replacement->id);
        $this->assertSame('Updated service scope', data_get($replacement->appointment_snapshot, 'service_type'));
        $this->assertDatabaseCount('work_orders', 2);
    }

    public function test_issue_rejects_a_technician_removed_from_the_work_order_branch(): void
    {
        [$owner, $organization, $branch, $appointment, $technician] = $this->context();
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $order = $lifecycle->prepare($this->prepareCommand($owner, $organization, $appointment));
        $branch->users()->detach($technician->id);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('no longer active in the work-order branch');
        $lifecycle->transition($this->transitionCommand($owner, $organization, $order, 'issued'));
    }

    public function test_changed_transition_retries_and_cross_branch_document_ids_are_rejected(): void
    {
        [$owner, $organization, $branch, $appointment, $technician] = $this->context();
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $digitalOrder = $lifecycle->prepare($this->prepareCommand($owner, $organization, $appointment));
        $issue = $this->transitionCommand($owner, $organization, $digitalOrder, 'issued');
        $first = $lifecycle->transition($issue);
        $retry = $lifecycle->transition($issue);
        $this->assertSame($first->id, $retry->id);

        try {
            $lifecycle->transition([...$issue, 'reason' => 'Changed transition retry payload.']);
            $this->fail('A changed work-order transition replay was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('different work-order command', $exception->getMessage());
        }

        $otherAppointment = $this->appointment($organization, $branch, $appointment->client, $appointment->site, $technician);
        $physicalOrder = $lifecycle->prepare([
            ...$this->prepareCommand($owner, $organization, $otherAppointment),
            'document_mode' => 'physical',
            'required_document_types' => ['job_slip'],
            'idempotency_key' => 'prepare-cross-branch-document',
        ]);
        $otherBranch = Branch::create(['organization_id' => $organization->id, 'name' => 'Other branch', 'code' => 'OB']);
        $otherDocument = app(ManageJobDocumentCustody::class)->register(
            $this->registerDocumentCommand($owner, $organization, $otherBranch, 'job_slip', 'NPFS-WRONG-BRANCH'),
        );

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Select exactly one available slip');
        $lifecycle->transition($this->transitionCommand($owner, $organization, $physicalOrder, 'issued', [
            'job_document_ids' => [$otherDocument->id],
            'idempotency_key' => 'issue-cross-branch-document',
        ]));
    }

    public function test_changed_document_transition_retry_is_rejected_without_duplicate_evidence(): void
    {
        [$owner, $organization, $branch, $appointment, $technician] = $this->context();
        $custody = app(ManageJobDocumentCustody::class);
        $document = $custody->register($this->registerDocumentCommand($owner, $organization, $branch, 'job_slip', 'NPFS-REPLAY'));
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $order = $lifecycle->prepare([
            ...$this->prepareCommand($owner, $organization, $appointment),
            'document_mode' => 'physical',
            'required_document_types' => ['job_slip'],
            'idempotency_key' => 'prepare-document-replay',
        ]);
        $lifecycle->transition($this->transitionCommand($owner, $organization, $order, 'issued', [
            'job_document_ids' => [$document->id],
            'idempotency_key' => 'issue-document-replay',
        ]));
        $command = $this->documentTransitionCommand($technician, $organization, $document, 'returned');
        $first = $custody->transition($command);
        $retry = $custody->transition($command);
        $this->assertSame($first->id, $retry->id);

        try {
            $custody->transition([...$command, 'reason' => 'Changed document replay payload.']);
            $this->fail('A changed custody transition replay was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('different job-document command', $exception->getMessage());
        }

        $this->assertDatabaseCount('job_document_custody_events', 3);
    }

    public function test_technician_sees_and_executes_only_assigned_work_orders(): void
    {
        [$owner, $organization, $branch, $appointment, $technician] = $this->context();
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $owned = $lifecycle->prepare($this->prepareCommand($owner, $organization, $appointment));
        $lifecycle->transition($this->transitionCommand($owner, $organization, $owned, 'issued'));
        $otherTechnician = $this->member($organization, $branch, 'technician', ['work_orders.view', 'work_orders.execute.assigned']);
        $otherAppointment = $this->appointment($organization, $branch, $appointment->client, $appointment->site, $otherTechnician);
        $other = $lifecycle->prepare([
            ...$this->prepareCommand($owner, $organization, $otherAppointment),
            'idempotency_key' => 'prepare-other-tech',
        ]);

        $this->actingAs($technician)->get(route('work-orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('work-orders/index', false)
                ->has('workOrders.data', 1)
                ->where('workOrders.data.0.id', $owned->id));
        $this->actingAs($technician)
            ->post(route('work-orders.transitions.store', $other), [
                'event_type' => 'started',
                'reason' => 'Attempted another technician work order.',
                'idempotency_key' => 'execute-other-tech',
            ])->assertSessionHasErrors('event_type');
    }

    public function test_technician_page_does_not_receive_office_preparation_or_available_document_options(): void
    {
        [$owner, $organization, $branch, $appointment, $technician] = $this->context();
        app(ManageJobDocumentCustody::class)->register(
            $this->registerDocumentCommand($owner, $organization, $branch, 'job_slip', 'NPFS-HIDDEN'),
        );
        app(ManageWorkOrderLifecycle::class)->prepare($this->prepareCommand($owner, $organization, $appointment));

        $this->actingAs($technician)->get(route('work-orders.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('work-orders/index', false)
                ->has('options.appointments', 0)
                ->has('options.availableDocuments', 0)
                ->where('permissions.create', false)
                ->where('permissions.registerDocument', false));
    }

    public function test_domain_rejects_field_execution_without_service_visit_evidence(): void
    {
        [$owner, $organization, , $appointment, $technician] = $this->context();
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $order = $lifecycle->prepare($this->prepareCommand($owner, $organization, $appointment));
        $lifecycle->transition($this->transitionCommand($owner, $organization, $order, 'issued'));

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Unsupported work-order transition');
        $lifecycle->transition($this->transitionCommand($technician, $organization, $order, 'started'));
    }

    public function test_guessed_cross_organization_work_order_and_document_routes_are_not_found(): void
    {
        [$firstOwner] = $this->context();
        [$otherOwner, $otherOrganization, $otherBranch, $otherAppointment] = $this->context();
        $otherOrder = app(ManageWorkOrderLifecycle::class)->prepare(
            $this->prepareCommand($otherOwner, $otherOrganization, $otherAppointment),
        );
        $otherDocument = app(ManageJobDocumentCustody::class)->register(
            $this->registerDocumentCommand($otherOwner, $otherOrganization, $otherBranch, 'job_slip', 'NPFS-OTHER-ORG'),
        );

        $this->actingAs($firstOwner)
            ->post(route('work-orders.transitions.store', $otherOrder), [
                'event_type' => 'issued',
                'reason' => 'Guessed cross-organization identifier.',
                'idempotency_key' => 'cross-org-order-route',
            ])
            ->assertNotFound();
        $this->actingAs($firstOwner)
            ->post(route('job-documents.transitions.store', $otherDocument), [
                'event_type' => 'returned',
                'reason' => 'Guessed cross-organization identifier.',
                'idempotency_key' => 'cross-org-document-route',
            ])
            ->assertNotFound();
    }

    public function test_ledger_models_reject_silent_updates_and_deletes(): void
    {
        [$owner, $organization, $branch, $appointment] = $this->context();
        $order = app(ManageWorkOrderLifecycle::class)->prepare($this->prepareCommand($owner, $organization, $appointment));
        $document = app(ManageJobDocumentCustody::class)->register($this->registerDocumentCommand($owner, $organization, $branch, 'job_slip', 'NPFS-IMMUTABLE'));
        $event = WorkOrderEvent::query()->sole();
        $documentEvent = JobDocumentCustodyEvent::query()->sole();

        foreach ([$event, $documentEvent] as $record) {
            try {
                $record->update(['reason' => 'Silent edit']);
                $this->fail('Ledger evidence was silently updated.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('append-only', $exception->getMessage());
            }
        }

        foreach ([$order, $document] as $record) {
            try {
                $record->delete();
                $this->fail('Evidence projection was hard-deleted.');
            } catch (LogicException $exception) {
                $this->assertStringContainsString('hard-deleted', $exception->getMessage());
            }
        }
    }

    public function test_generic_appointment_endpoint_cannot_claim_field_completion(): void
    {
        [$owner, , , $appointment] = $this->context();
        $appointment->forceFill(['status' => 'in_progress'])->save();

        $this->actingAs($owner)
            ->patch(route('appointments.status', $appointment), ['status' => 'completed'])
            ->assertSessionHasErrors('status');
        $this->assertSame('in_progress', $appointment->fresh()->status);
    }

    /** @return array{User, Organization, Branch, Appointment, User} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Work order org '.uniqid(), 'slug' => 'wo-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $technician = $this->member($organization, $branch, 'technician', [
            'work_orders.view', 'work_orders.execute.assigned', 'visits.execute.assigned',
            'job_documents.return', 'job_documents.report_loss',
        ]);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'Audit Client', 'code' => 'CLIENT', 'type' => 'commercial', 'status' => 'active']);
        $site = ServiceSite::create([
            'organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id,
            'name' => 'Primary Site', 'code' => 'SITE', 'address_line_1' => '1 Main Road',
            'city' => 'Mumbai', 'state' => 'Maharashtra', 'postal_code' => '400001', 'status' => 'active',
        ]);
        $appointment = $this->appointment($organization, $branch, $client, $site, $technician);

        return [$owner, $organization, $branch, $appointment, $technician];
    }

    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, [
            'role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'status' => 'active', 'joined_at' => now(),
        ]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        return $user;
    }

    private function appointment(Organization $organization, Branch $branch, Client $client, ServiceSite $site, User $technician): Appointment
    {
        return Appointment::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id,
            'client_id' => $client->id, 'service_site_id' => $site->id,
            'appointment_number' => 'APT-'.uniqid(), 'status' => 'scheduled',
            'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Kolkata', 'service_type' => 'General pest control',
            'priority' => 'normal', 'instructions' => 'Call before arrival', 'assigned_to' => $technician->id,
        ]);
    }

    /** @return array<string, mixed> */
    private function prepareCommand(User $actor, Organization $organization, Appointment $appointment): array
    {
        return [
            'organization_id' => $organization->id, 'appointment_id' => $appointment->id,
            'document_mode' => 'digital', 'required_document_types' => [],
            'actor_id' => $actor->id, 'reason' => 'Prepared for scheduled service.',
            'idempotency_key' => 'prepare-'.$appointment->id,
        ];
    }

    /** @return array<string, mixed> */
    private function registerDocumentCommand(User $actor, Organization $organization, Branch $branch, string $type, string $code): array
    {
        return [
            'organization_id' => $organization->id, 'branch_id' => $branch->id,
            'document_type' => $type, 'code' => $code, 'actor_id' => $actor->id,
            'reason' => 'Registered in office custody.', 'idempotency_key' => 'register-'.md5($code),
        ];
    }

    /** @param array<string, mixed> $overrides @return array<string, mixed> */
    private function transitionCommand(User $actor, Organization $organization, WorkOrder $order, string $event, array $overrides = []): array
    {
        return [
            'organization_id' => $organization->id, 'work_order_id' => $order->id,
            'event_type' => $event, 'actor_id' => $actor->id,
            'reason' => 'Lifecycle evidence for '.$event.'.',
            'idempotency_key' => $event.'-'.$order->id, ...$overrides,
        ];
    }

    /** @return array<string, mixed> */
    private function documentTransitionCommand(User $actor, Organization $organization, JobDocument $document, string $event): array
    {
        return [
            'organization_id' => $organization->id, 'job_document_id' => $document->id,
            'event_type' => $event, 'actor_id' => $actor->id,
            'reason' => 'Document custody evidence for '.$event.'.',
            'idempotency_key' => $event.'-'.$document->id,
        ];
    }
}
