<?php

namespace Tests\Feature;

use App\Domain\Portal\PortalLinks;
use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\OutboundMessage;
use App\Models\ServiceSite;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\WorkOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set('queue.default', 'sync');
        config()->set('naturepest.messaging.driver', 'log');
    }

    public function test_office_creates_and_resets_the_portal_link_with_audit(): void
    {
        [$owner, $organization, $branch, $client] = $this->context();

        $this->actingAs($owner)->post(route('clients.portal-link', $client))->assertRedirect();
        $first = $client->refresh()->portal_token;
        $this->assertNotNull($first);
        $this->assertDatabaseHas('audit_events', ['action' => 'client.portal_link.created', 'auditable_id' => $client->id]);

        $this->actingAs($owner)->post(route('clients.portal-link', $client))->assertRedirect();
        $this->assertSame($first, $client->refresh()->portal_token, 'Posting again without rotate keeps the link.');

        $this->actingAs($owner)->post(route('clients.portal-link', $client), ['rotate' => true])->assertRedirect();
        $this->assertNotSame($first, $client->refresh()->portal_token);
        $this->assertDatabaseHas('audit_events', ['action' => 'client.portal_link.rotated', 'auditable_id' => $client->id]);
        $this->get('/portal/'.$first)->assertNotFound();

        $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($viewer->id, ['role' => 'auditor', 'permissions' => json_encode(['clients.view'])]);
        $branch->users()->attach($viewer->id, ['role' => 'auditor', 'permissions' => json_encode(['clients.view'])]);
        $this->actingAs($viewer)->post(route('clients.portal-link', $client))->assertForbidden();

        $this->actingAs($owner)->get(route('clients.index'))
            ->assertInertia(fn (Assert $page) => $page->where('clients.data.0.portalUrl', url('/portal/'.$client->portal_token)));
    }

    public function test_portal_home_shows_only_that_clients_visits_and_reports(): void
    {
        [$owner, $organization, $branch, $client, $site, $technician] = $this->context();
        $other = Client::create(['organization_id' => $organization->id, 'name' => 'Other', 'code' => 'OTHER', 'type' => 'commercial', 'status' => 'active']);
        $otherSite = $this->site($organization, $other, $branch, 'OTHER-SITE');
        $this->appointment($organization, $branch, $other, $otherSite, $technician, ['appointment_number' => 'APT-OTHER']);
        $upcoming = $this->appointment($organization, $branch, $client, $site, $technician, ['scheduled_start' => now()->addDays(2), 'scheduled_end' => now()->addDays(2)->addHour()]);
        $token = app(PortalLinks::class)->ensureToken($client);

        $this->get('/portal/'.$token)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('portal/home')
                ->where('client.name', $client->name)
                ->has('upcoming', 1)
                ->where('upcoming.0.id', $upcoming->id)
                ->has('visits', 0)
                ->has('sites', 1));

        $this->get('/portal/'.str_repeat('x', 48))->assertNotFound();
        $this->get('/portal/short')->assertNotFound();
    }

    public function test_completed_visit_report_is_readable_and_the_client_is_messaged_with_the_link(): void
    {
        [$owner, $organization, $branch, $client, $site, $technician] = $this->context();
        $appointment = $this->appointment($organization, $branch, $client, $site, $technician);
        [$visit, $order] = $this->completeVisit($owner, $technician, $organization, $branch, $appointment);

        $message = OutboundMessage::query()->where('template', 'visit.completed')->sole();
        $client->refresh();
        $this->assertNotNull($client->portal_token);
        $url = url('/portal/'.$client->portal_token.'/visits/'.$visit->id);
        $this->assertStringContainsString($url, $message->body);
        $this->assertSame('+919820110001', $message->to_phone);

        $this->get($url)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('portal/visit')
                ->where('visit.status', 'report_ready')
                ->where('visit.number', $order->work_order_number)
                ->where('visit.technician', $technician->name)
                ->where('report.pests.0', 'Cockroach activity')
                ->where('report.actions.0', 'Applied labelled dose and cleaned monitoring point')
                ->where('report.recommendations.0', 'Seal the pipe opening')
                ->where('report.checklist.0.result', 'pass')
                ->where('report.acknowledgedBy', 'Client Contact, Facility manager')
                ->whereNot('visit.evidenceHash', null));

        $this->get('/portal/'.$client->portal_token)
            ->assertInertia(fn (Assert $page) => $page->has('visits', 1)->where('visits.0.status', 'report_ready')->where('visits.0.url', $url));

        // Another client's link cannot read this report.
        $other = Client::create(['organization_id' => $organization->id, 'name' => 'Other', 'code' => 'OTHER', 'type' => 'commercial', 'status' => 'active']);
        $otherToken = app(PortalLinks::class)->ensureToken($other);
        $this->get('/portal/'.$otherToken.'/visits/'.$visit->id)->assertNotFound();
    }

    public function test_unchecked_reports_show_a_waiting_state_without_evidence(): void
    {
        [$owner, $organization, $branch, $client, $site, $technician] = $this->context();
        $appointment = $this->appointment($organization, $branch, $client, $site, $technician);
        $order = $this->issuedOrder($owner, $organization, $appointment);
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->command($technician, $organization, ['work_order_id' => $order->id, 'reason' => 'Technician arrived and began the assigned service.', 'idempotency_key' => 'start-'.$order->id]));
        $action->submit($this->command($technician, $organization, ['service_visit_id' => $visit->id, 'reason' => 'Submitted complete field evidence for independent review.', 'idempotency_key' => 'submit-'.$visit->id, 'evidence' => $this->evidence()]));
        $token = app(PortalLinks::class)->ensureToken($client);

        $this->get('/portal/'.$token.'/visits/'.$visit->id)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('visit.status', 'being_checked')
                ->where('report', null)
                ->where('visit.evidenceHash', null));
        $this->assertSame(0, OutboundMessage::query()->where('template', 'visit.completed')->count());
    }

    /** @return array{0: User, 1: Organization, 2: Branch, 3: Client, 4: ServiceSite, 5: User} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Nature Pest '.uniqid(), 'slug' => 'nature-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'HO', 'code' => 'HO', 'phone' => '02212345678']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'GreenLeaf Foods', 'code' => 'GLF', 'type' => 'commercial', 'status' => 'active', 'phone' => '+91 98201 10001', 'contact_name' => 'Priya Shah']);
        $site = $this->site($organization, $client, $branch, 'SITE');
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $technician = $this->member($organization, $branch, 'technician', ['work_orders.execute.assigned', 'visits.execute.assigned']);

        return [$owner, $organization, $branch, $client, $site, $technician];
    }

    /** @param list<string> $permissions */
    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'status' => 'active', 'joined_at' => now()]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        return $user;
    }

    private function site(Organization $organization, Client $client, Branch $branch, string $code): ServiceSite
    {
        return ServiceSite::create(['organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id, 'name' => $code.' site', 'code' => $code, 'address_line_1' => '1 Main Road', 'city' => 'Mumbai', 'status' => 'active']);
    }

    /** @param array<string, mixed> $overrides */
    private function appointment(Organization $organization, Branch $branch, Client $client, ServiceSite $site, User $technician, array $overrides = []): Appointment
    {
        return Appointment::create([...[
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id, 'service_site_id' => $site->id,
            'appointment_number' => 'APT-'.uniqid(), 'status' => 'scheduled', 'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Kolkata', 'service_type' => 'General pest control', 'priority' => 'normal', 'assigned_to' => $technician->id,
        ], ...$overrides]);
    }

    private function issuedOrder(User $owner, Organization $organization, Appointment $appointment): WorkOrder
    {
        $lifecycle = app(ManageWorkOrderLifecycle::class);
        $order = $lifecycle->prepare(['organization_id' => $organization->id, 'appointment_id' => $appointment->id, 'document_mode' => 'digital', 'required_document_types' => [], 'actor_id' => $owner->id, 'reason' => 'Prepared for portal test.', 'idempotency_key' => 'prepare-'.$appointment->id]);
        $lifecycle->transition(['organization_id' => $organization->id, 'work_order_id' => $order->id, 'event_type' => 'issued', 'actor_id' => $owner->id, 'reason' => 'Issued for portal test.', 'idempotency_key' => 'issue-'.$order->id]);

        return $order;
    }

    /** @return array{0: ServiceVisit, 1: WorkOrder} */
    private function completeVisit(User $owner, User $technician, Organization $organization, Branch $branch, Appointment $appointment): array
    {
        $order = $this->issuedOrder($owner, $organization, $appointment);
        $reviewer = $this->member($organization, $branch, 'branch_manager', ['visits.review', 'visits.complete']);
        $action = app(ManageServiceVisitLifecycle::class);
        $visit = $action->start($this->command($technician, $organization, ['work_order_id' => $order->id, 'reason' => 'Technician arrived and began the assigned service.', 'idempotency_key' => 'start-'.$order->id]));
        $action->submit($this->command($technician, $organization, ['service_visit_id' => $visit->id, 'reason' => 'Submitted complete field evidence for independent review.', 'idempotency_key' => 'submit-'.$visit->id, 'evidence' => $this->evidence()]));
        $action->review($this->command($reviewer, $organization, ['service_visit_id' => $visit->id, 'decision' => 'approved', 'reason' => 'Evidence independently verified.', 'idempotency_key' => 'review-'.$visit->id]));
        $action->complete($this->command($reviewer, $organization, ['service_visit_id' => $visit->id, 'reason' => 'Evidence and material reconciliation independently verified.', 'idempotency_key' => 'complete-'.$visit->id]));

        return [$visit->fresh(), $order->fresh()];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    private function command(User $actor, Organization $organization, array $extra): array
    {
        return ['organization_id' => $organization->id, 'actor_id' => $actor->id, 'device_captured_at' => now()->toIso8601String(), ...$extra];
    }

    /** @return array<string, mixed> */
    private function evidence(): array
    {
        return [
            'actual_ended_at' => now()->addMinute()->toIso8601String(),
            'areas' => ['Production floor'],
            'pests' => ['Cockroach activity'],
            'methods' => ['Gel bait application'],
            'findings' => ['Low activity near the wash area'],
            'actions' => ['Applied labelled dose and cleaned monitoring point'],
            'recommendations' => ['Seal the pipe opening'],
            'checklist' => [['label' => 'Site contact briefed', 'result' => 'pass']],
            'acknowledgement' => ['type' => 'typed_name', 'name' => 'Client Contact', 'role' => 'Facility manager'],
        ];
    }
}
