<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\ServiceSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ClientManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_owner_sees_only_current_organization_clients_with_expected_props(): void
    {
        [$user, $organization] = $this->member('owner');
        $visible = $this->client($organization, ['name' => 'Acme Foods']);
        $this->site($organization, $visible);
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $this->client($other, ['code' => 'OTHER-1', 'name' => 'Hidden Client']);

        $this->actingAs($user)
            ->get(route('clients.index', ['search' => 'Acme', 'status' => 'active', 'type' => 'commercial']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('clients/index')
                ->has('clients.data', 1)
                ->where('clients.data.0.id', $visible->id)
                ->where('clients.data.0.sitesCount', 1)
                ->where('clients.data.0.sites.0.code', 'SITE-1')
                ->where('clients.data.0.sites.0.addressLine1', '1 Main Road')
                ->where('clients.data.0.sites.0.timezone', 'Asia/Kolkata')
                ->where('clients.meta.total', 1)
                ->where('filters.search', 'Acme')
                ->where('permissions.create', true)
                ->where('permissions.createSite', true));
    }

    public function test_new_user_is_sent_to_setup_and_view_permission_is_enforced(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('clients.index'))
            ->assertRedirect(route('organization.setup'));

        [$restricted] = $this->member('auditor', []);
        $this->actingAs($restricted)->get(route('clients.index'))->assertForbidden();
    }

    public function test_explicit_permissions_are_enforced_per_action(): void
    {
        [$user] = $this->member('sales', ['clients.view']);

        $this->actingAs($user)->get(route('clients.index'))->assertOk();
        $this->actingAs($user)
            ->post(route('clients.store'), $this->validClientPayload())
            ->assertForbidden();
    }

    public function test_owner_can_create_client_and_audit_event(): void
    {
        [$user, $organization] = $this->member('owner');

        $this->actingAs($user)
            ->post(route('clients.store'), $this->validClientPayload(['code' => ' nps-100 ']))
            ->assertRedirect(route('clients.index'));

        $client = Client::query()->sole();
        $this->assertSame($organization->id, $client->organization_id);
        $this->assertSame('NPS-100', $client->code);
        $this->assertDatabaseHas('audit_events', [
            'organization_id' => $organization->id,
            'actor_id' => $user->id,
            'action' => 'client.created',
            'auditable_id' => $client->id,
        ]);
    }

    public function test_client_code_is_unique_only_within_organization(): void
    {
        [$user, $organization] = $this->member('owner');
        $this->client($organization, ['code' => 'NPS-100']);
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $this->client($other, ['code' => 'SHARED']);

        $this->actingAs($user)
            ->post(route('clients.store'), $this->validClientPayload(['code' => 'NPS-100']))
            ->assertSessionHasErrors('code');

        $this->actingAs($user)
            ->post(route('clients.store'), $this->validClientPayload(['code' => 'SHARED']))
            ->assertRedirect(route('clients.index'));
    }

    public function test_client_update_is_scoped_and_audited_without_pii_values(): void
    {
        [$user, $organization] = $this->member('owner');
        $client = $this->client($organization);

        $this->actingAs($user)
            ->put(route('clients.update', $client), $this->validClientPayload([
                'code' => $client->code,
                'name' => 'Updated Account',
                'email' => 'private@example.com',
            ]))
            ->assertRedirect(route('clients.index'));

        $this->assertSame('Updated Account', $client->fresh()->name);
        $event = AuditEvent::query()->where('action', 'client.updated')->sole();
        $this->assertContains('name', $event->metadata['changed_fields']);
        $this->assertStringNotContainsString('private@example.com', json_encode($event->metadata, JSON_THROW_ON_ERROR));
    }

    public function test_guessed_cross_tenant_client_ids_cannot_be_updated_or_archived(): void
    {
        [$user] = $this->member('owner');
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $foreign = $this->client($other, ['code' => 'OTHER-1']);

        $this->actingAs($user)
            ->put(route('clients.update', $foreign), $this->validClientPayload(['code' => 'OTHER-1']))
            ->assertNotFound();
        $this->actingAs($user)
            ->patch(route('clients.archive', $foreign))
            ->assertNotFound();

        $this->assertSame('active', $foreign->fresh()->status);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_archiving_client_archives_sites_and_records_each_transition(): void
    {
        [$user, $organization] = $this->member('owner');
        $client = $this->client($organization);
        $site = $this->site($organization, $client);

        $this->actingAs($user)
            ->patch(route('clients.archive', $client))
            ->assertRedirect(route('clients.index'));

        $this->assertSame('archived', $client->fresh()->status);
        $this->assertSame('archived', $site->fresh()->status);
        $this->assertDatabaseHas('audit_events', ['action' => 'client.archived', 'auditable_id' => $client->id]);
        $this->assertDatabaseHas('audit_events', ['action' => 'client.site.archived', 'auditable_id' => $site->id]);

        $this->actingAs($user)->patch(route('clients.archive', $client))->assertRedirect(route('clients.index'));
        $this->assertSame(1, AuditEvent::query()->where('action', 'client.archived')->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'client.site.archived')->count());
    }

    public function test_owner_can_create_update_and_archive_service_site(): void
    {
        [$user, $organization] = $this->member('owner');
        $client = $this->client($organization);

        $this->actingAs($user)
            ->post(route('clients.sites.store', $client), $this->validSitePayload())
            ->assertRedirect(route('clients.index'));

        $site = ServiceSite::query()->sole();
        $this->actingAs($user)
            ->put(route('clients.sites.update', [$client, $site]), $this->validSitePayload([
                'code' => $site->code,
                'name' => 'Updated Site',
            ]))
            ->assertRedirect(route('clients.index'));
        $this->actingAs($user)
            ->patch(route('clients.sites.archive', [$client, $site]))
            ->assertRedirect(route('clients.index'));
        $this->actingAs($user)
            ->patch(route('clients.sites.archive', [$client, $site]))
            ->assertRedirect(route('clients.index'));

        $this->assertSame('Updated Site', $site->fresh()->name);
        $this->assertSame('archived', $site->fresh()->status);
        $this->assertSame(1, AuditEvent::query()->where('action', 'client.site.created')->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'client.site.updated')->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'client.site.archived')->count());
    }

    public function test_service_site_rejects_foreign_branch_and_cross_tenant_parent_or_site_ids(): void
    {
        [$user, $organization] = $this->member('owner');
        $client = $this->client($organization);
        $other = Organization::create(['name' => 'Other', 'slug' => 'other']);
        $foreignClient = $this->client($other, ['code' => 'OTHER-1']);
        $foreignSite = $this->site($other, $foreignClient, ['code' => 'OTHER-SITE']);
        $foreignBranch = Branch::create([
            'organization_id' => $other->id,
            'name' => 'Foreign Branch',
            'code' => 'FB',
        ]);

        $this->actingAs($user)
            ->post(route('clients.sites.store', $client), $this->validSitePayload(['branch_id' => $foreignBranch->id]))
            ->assertSessionHasErrors('branch_id');
        $this->actingAs($user)
            ->post(route('clients.sites.store', $foreignClient), $this->validSitePayload())
            ->assertNotFound();
        $this->actingAs($user)
            ->put(route('clients.sites.update', [$client, $foreignSite]), $this->validSitePayload(['code' => 'OTHER-SITE']))
            ->assertNotFound();

        $this->assertSame('Foreign Site', $foreignSite->fresh()->name);
    }

    public function test_service_site_workspace_is_separate_and_branch_scoped(): void
    {
        [$manager, $organization] = $this->member('branch_manager', ['clients.view']);
        $allowedBranch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Allowed branch',
            'code' => 'ALLOW',
        ]);
        $hiddenBranch = Branch::create([
            'organization_id' => $organization->id,
            'name' => 'Hidden branch',
            'code' => 'HIDE',
        ]);
        $allowedClient = $this->client($organization, ['code' => 'ALLOWED']);
        $hiddenClient = $this->client($organization, ['code' => 'HIDDEN']);
        $visibleSite = $this->site($organization, $allowedClient, [
            'branch_id' => $allowedBranch->id,
            'code' => 'VISIBLE-SITE',
        ]);
        $this->site($organization, $hiddenClient, [
            'branch_id' => $hiddenBranch->id,
            'code' => 'HIDDEN-SITE',
        ]);
        $allowedBranch->users()->attach($manager, [
            'role' => 'branch_manager',
            'permissions' => json_encode(['clients.view'], JSON_THROW_ON_ERROR),
        ]);

        $this->actingAs($manager)
            ->get(route('service-sites.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('service-sites/index', false)
                ->has('sites.data', 1)
                ->where('sites.data.0.id', $visibleSite->id)
                ->has('options.branches', 1)
                ->where('options.branches.0.id', $allowedBranch->id));
    }

    /** @return array{User, Organization} */
    private function member(string $role, array $permissions = []): array
    {
        $user = User::factory()->create();
        $organization = Organization::create([
            'name' => 'Nature Pest Services',
            'slug' => 'nature-pest-'.strtolower((string) $user->id),
        ]);
        $organization->users()->attach($user, [
            'role' => $role,
            'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR),
        ]);
        $user->update(['current_organization_id' => $organization->id]);

        return [$user, $organization];
    }

    /** @param array<string, mixed> $overrides */
    private function client(Organization $organization, array $overrides = []): Client
    {
        return Client::create([
            'organization_id' => $organization->id,
            'code' => 'NPS-1',
            'type' => 'commercial',
            'name' => 'Acme Client',
            'status' => 'active',
            ...$overrides,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function site(Organization $organization, Client $client, array $overrides = []): ServiceSite
    {
        return ServiceSite::create([
            'organization_id' => $organization->id,
            'client_id' => $client->id,
            'code' => 'SITE-1',
            'name' => 'Foreign Site',
            'address_line_1' => '1 Main Road',
            'city' => 'Pune',
            'status' => 'active',
            ...$overrides,
        ]);
    }

    /** @param array<string, mixed> $overrides */
    private function validClientPayload(array $overrides = []): array
    {
        return [
            'code' => 'NPS-100',
            'type' => 'commercial',
            'name' => 'Acme Foods',
            'contact_name' => 'Anita',
            'email' => 'anita@example.com',
            'phone' => '+91 99999 99999',
            'tax_id' => 'GST-123',
            'billing_address' => ['line_1' => '1 Market Road', 'city' => 'Pune', 'country_code' => 'IN'],
            'credit_terms_days' => 30,
            'status' => 'active',
            'notes' => 'Original language note.',
            ...$overrides,
        ];
    }

    /** @param array<string, mixed> $overrides */
    private function validSitePayload(array $overrides = []): array
    {
        return [
            'branch_id' => null,
            'code' => 'SITE-100',
            'name' => 'Warehouse',
            'contact_name' => 'Anita',
            'phone' => '+91 99999 99999',
            'address_line_1' => '1 Market Road',
            'address_line_2' => null,
            'city' => 'Pune',
            'state' => 'Maharashtra',
            'postal_code' => '411001',
            'country_code' => 'IN',
            'latitude' => 18.5204,
            'longitude' => 73.8567,
            'timezone' => 'Asia/Kolkata',
            'access_instructions' => 'Use gate two.',
            'status' => 'active',
            ...$overrides,
        ];
    }
}
