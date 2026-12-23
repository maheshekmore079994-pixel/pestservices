<?php

namespace Tests\Feature;

use App\Domain\Messaging\MessagingSettings;
use App\Jobs\SendOutboundMessage;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\OutboundMessage;
use App\Models\ServiceSite;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config()->set('queue.default', 'sync');
        config()->set('naturepest.messaging.driver', 'log');
    }

    public function test_scheduling_a_visit_messages_the_client_and_the_assigned_technician(): void
    {
        [$owner, $organization, $branch, $client, $site] = $this->context();
        $technician = User::factory()->create(['phone' => '9876543210', 'locale' => 'hi']);
        $organization->users()->attach($technician->id, ['role' => 'technician']);
        $branch->users()->attach($technician->id, ['role' => 'technician']);

        $this->actingAs($owner)->post(route('appointments.store'), $this->payload($branch, $client, $site, ['assigned_to' => $technician->id]))
            ->assertRedirect(route('appointments.index'));

        $appointment = Appointment::query()->sole();
        $toClient = OutboundMessage::query()->where('template', 'appointment.scheduled')->sole();
        $this->assertSame('+919820110001', $toClient->to_phone);
        $this->assertSame('client', $toClient->recipient_type);
        $this->assertSame('logged', $toClient->status);
        $this->assertSame('log', $toClient->provider);
        $this->assertSame($appointment->id, $toClient->related_id);
        $this->assertStringContainsString('General pest control booked at SITE on Tue 1 Dec at 10:00 AM', $toClient->body);

        $toTechnician = OutboundMessage::query()->where('template', 'appointment.assigned')->sole();
        $this->assertSame('+919876543210', $toTechnician->to_phone);
        $this->assertSame('hi', $toTechnician->locale);
        $this->assertStringContainsString('My day', $toTechnician->body);
    }

    public function test_en_route_and_cancellation_message_the_client_once_each(): void
    {
        [$owner, $organization, $branch, $client, $site] = $this->context();
        $appointment = $this->appointment($organization, $branch, $client, $site, ['status' => 'dispatched', 'assigned_to' => $owner->id]);

        $this->actingAs($owner)->patch(route('appointments.status', $appointment), ['status' => 'en_route'])->assertRedirect();
        $this->actingAs($owner)->patch(route('appointments.cancel', $appointment), ['reason' => 'Client asked to postpone'])->assertRedirect();

        $this->assertSame(1, OutboundMessage::query()->where('template', 'appointment.en_route')->count());
        $this->assertSame(1, OutboundMessage::query()->where('template', 'appointment.cancelled')->count());
        $this->assertStringContainsString($owner->name.' is on the way to SITE', OutboundMessage::query()->where('template', 'appointment.en_route')->sole()->body);
    }

    public function test_switched_off_events_and_clients_without_phones_send_nothing(): void
    {
        [$owner, $organization, $branch, $client, $site] = $this->context();
        $organization->forceFill(['settings' => ['messaging' => ['events' => ['appointment.scheduled' => false]]]])->save();

        $this->actingAs($owner)->post(route('appointments.store'), $this->payload($branch, $client, $site))->assertRedirect();
        $this->assertSame(0, OutboundMessage::query()->count());

        $organization->forceFill(['settings' => null])->save();
        $client->forceFill(['phone' => null])->save();
        $this->actingAs($owner)->post(route('appointments.store'), $this->payload($branch, $client, $site))->assertRedirect();
        $this->assertSame(0, OutboundMessage::query()->count());
    }

    public function test_twilio_gateway_posts_the_message_and_records_the_provider_id(): void
    {
        config()->set('naturepest.messaging.driver', 'twilio');
        config()->set('services.twilio', ['sid' => 'AC123', 'token' => 'secret', 'sms_from' => '+15005550006', 'whatsapp_from' => 'whatsapp:+14155238886']);
        Http::fake(['api.twilio.com/*' => Http::response(['sid' => 'SM999', 'status' => 'queued'], 201)]);
        [$owner, $organization, $branch, $client, $site] = $this->context();
        $organization->forceFill(['settings' => ['messaging' => ['channel' => 'whatsapp']]])->save();

        $this->actingAs($owner)->post(route('appointments.store'), $this->payload($branch, $client, $site))->assertRedirect();

        $message = OutboundMessage::query()->sole();
        $this->assertSame('sent', $message->status);
        $this->assertSame('twilio', $message->provider);
        $this->assertSame('SM999', $message->provider_message_id);
        $this->assertSame('whatsapp', $message->channel);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/Accounts/AC123/Messages.json')
            && $request['To'] === 'whatsapp:+919820110001'
            && $request['From'] === 'whatsapp:+14155238886'
            && str_contains((string) $request['Body'], 'booked at SITE'));
    }

    public function test_failed_deliveries_are_recorded_with_the_provider_error(): void
    {
        config()->set('naturepest.messaging.driver', 'twilio');
        config()->set('services.twilio', ['sid' => 'AC123', 'token' => 'secret', 'sms_from' => '+15005550006', 'whatsapp_from' => null]);
        Http::fake(['api.twilio.com/*' => Http::response(['message' => 'The number is unverified.'], 400)]);
        [$owner, $organization, $branch, $client, $site] = $this->context();

        $this->actingAs($owner)->post(route('appointments.store'), $this->payload($branch, $client, $site))->assertRedirect();

        $message = OutboundMessage::query()->sole();
        $this->assertSame('failed', $message->status);
        $this->assertSame('The number is unverified.', $message->error);
    }

    public function test_messages_page_is_scoped_and_permissioned_and_settings_are_admin_only(): void
    {
        Queue::fake();
        [$owner, $organization, $branch, $client, $site] = $this->context();
        $this->actingAs($owner)->post(route('appointments.store'), $this->payload($branch, $client, $site))->assertRedirect();
        Queue::assertPushed(SendOutboundMessage::class, 1);

        $this->actingAs($owner)->get(route('messages.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('messages/index')
                ->has('messages.data', 1)
                ->where('messages.data.0.status', 'queued')
                ->where('messages.data.0.event', 'Client: visit booked')
                ->where('gateway.delivers', false)
                ->where('canConfigure', true));

        $technician = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($technician->id, ['role' => 'technician']);
        $branch->users()->attach($technician->id, ['role' => 'technician']);
        $this->actingAs($technician)->get(route('messages.index'))->assertForbidden();
        $this->actingAs($technician)->get(route('messaging.edit'))->assertForbidden();

        $this->actingAs($owner)->put(route('messaging.update'), [
            'enabled' => true,
            'channel' => 'whatsapp',
            'sender_name' => 'Nature Pest',
            'events' => array_values(array_diff(array_keys(MessagingSettings::EVENTS), ['appointment.en_route'])),
        ])->assertRedirect();
        $this->assertSame('whatsapp', $organization->refresh()->settings['messaging']['channel']);
        $this->assertFalse($organization->settings['messaging']['events']['appointment.en_route']);

        $this->actingAs($owner)->post(route('messaging.test'), ['phone' => '98765 43210'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, OutboundMessage::query()->where('template', 'test')->where('to_phone', '+919876543210')->count());
    }

    /** @return array{0: User, 1: Organization, 2: Branch, 3: Client, 4: ServiceSite} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Nature Pest '.uniqid(), 'slug' => 'nature-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'HO', 'code' => 'HO']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'CLIENT', 'code' => 'CLIENT', 'type' => 'commercial', 'status' => 'active', 'phone' => '+91 98201 10001', 'contact_name' => 'Priya']);
        $site = ServiceSite::create(['organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id, 'name' => 'SITE', 'code' => 'SITE', 'address_line_1' => '1 Main Road', 'city' => 'Pune', 'status' => 'active']);
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user->id, ['role' => 'owner', 'permissions' => json_encode(['*'])]);
        $branch->users()->attach($user->id, ['role' => 'owner', 'permissions' => json_encode(['*'])]);

        return [$user, $organization, $branch, $client, $site];
    }

    /** @param array<string, mixed> $overrides */
    private function payload(Branch $branch, Client $client, ServiceSite $site, array $overrides = []): array
    {
        return [...[
            'branch_id' => $branch->id,
            'client_id' => $client->id,
            'service_site_id' => $site->id,
            'scheduled_start_local' => '2026-12-01T10:00',
            'scheduled_end_local' => '2026-12-01T11:00',
            'timezone' => 'Asia/Kolkata',
            'service_type' => 'General pest control',
            'priority' => 'normal',
            'instructions' => null,
            'assigned_to' => null,
        ], ...$overrides];
    }

    /** @param array<string, mixed> $overrides */
    private function appointment(Organization $organization, Branch $branch, Client $client, ServiceSite $site, array $overrides = []): Appointment
    {
        return Appointment::create([...[
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id, 'service_site_id' => $site->id,
            'appointment_number' => 'APT-'.uniqid(), 'status' => 'scheduled', 'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHour(),
            'timezone' => 'Asia/Kolkata', 'service_type' => 'General pest control', 'priority' => 'normal',
        ], ...$overrides]);
    }
}
