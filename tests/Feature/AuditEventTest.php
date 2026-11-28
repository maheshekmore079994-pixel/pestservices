<?php

namespace Tests\Feature;

use App\Models\AuditEvent;
use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\TestCase;

class AuditEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_audit_events_cannot_be_updated(): void
    {
        $organization = Organization::create(['name' => 'Nature Pest Services', 'slug' => 'nature-pest']);
        $event = AuditEvent::create([
            'organization_id' => $organization->id,
            'action' => 'client.created',
            'metadata' => ['client_code' => 'NPS-0001'],
        ]);

        $this->expectException(LogicException::class);

        $event->update(['reason' => 'silent rewrite']);
    }

    public function test_audit_events_cannot_be_deleted(): void
    {
        $event = AuditEvent::create(['action' => 'security.login']);

        $this->expectException(LogicException::class);

        $event->delete();
    }
}
