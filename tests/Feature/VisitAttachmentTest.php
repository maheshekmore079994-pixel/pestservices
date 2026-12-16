<?php

namespace Tests\Feature;

use App\Domain\Visits\Actions\ManageServiceVisitLifecycle;
use App\Domain\Visits\Actions\StoreVisitAttachment;
use App\Domain\WorkOrders\Actions\ManageWorkOrderLifecycle;
use App\Models\Appointment;
use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Organization;
use App\Models\ServiceSite;
use App\Models\ServiceVisit;
use App\Models\User;
use App\Models\VisitAttachment;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VisitAttachmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_photo_is_stored_content_addressed_scanned_and_sealed_into_the_evidence_hash(): void
    {
        [$owner, $technician, $organization, , $visit] = $this->context();
        $photo = UploadedFile::fake()->image('before.jpg', 640, 480);
        $expectedHash = hash_file('sha256', $photo->getRealPath());

        $response = $this->actingAs($technician)->from('/visits')->post("/service-visits/{$visit->id}/attachments", [
            'file' => $photo, 'kind' => 'photo_before', 'caption' => 'Kitchen entry point',
            'idempotency_key' => 'photo-1', 'device_captured_at' => now()->subMinutes(3)->toIso8601String(),
        ]);
        $response->assertRedirect('/visits');
        $response->assertSessionHasNoErrors();

        $attachment = VisitAttachment::query()->sole();
        $this->assertSame($expectedHash, $attachment->sha256);
        $this->assertSame('image/jpeg', $attachment->mime_type);
        $this->assertSame('clean', $attachment->scan_status);
        $this->assertSame(640, $attachment->width);
        $this->assertNotNull($attachment->device_captured_at);
        Storage::disk('local')->assertExists($attachment->storage_path);
        $this->assertSame(1, AuditEvent::query()->where('action', 'visits.attachment.uploaded')->count());

        // Replaying the same command is idempotent; a different payload under the same key is refused.
        $this->actingAs($technician)->post("/service-visits/{$visit->id}/attachments", [
            'file' => UploadedFile::fake()->image('before.jpg', 640, 480), 'kind' => 'photo_before', 'caption' => 'Kitchen entry point', 'idempotency_key' => 'photo-1',
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, VisitAttachment::count());
        $this->actingAs($technician)->post("/service-visits/{$visit->id}/attachments", [
            'file' => UploadedFile::fake()->image('other.jpg', 320, 240), 'kind' => 'photo_after', 'idempotency_key' => 'photo-1',
        ])->assertSessionHasErrors('file');

        // The submitted evidence version carries the attachment manifest, so the hash covers the photo.
        $version = app(ManageServiceVisitLifecycle::class)->submit($this->submitCommand($technician, $organization, $visit));
        $manifest = $version->evidence['attachments'];
        $this->assertCount(1, $manifest);
        $this->assertSame($expectedHash, $manifest[0]['sha256']);
        $this->assertSame('photo_before', $manifest[0]['kind']);

        // No uploads once the visit has left the field.
        $this->actingAs($technician)->post("/service-visits/{$visit->id}/attachments", [
            'file' => UploadedFile::fake()->image('late.jpg'), 'kind' => 'photo_after', 'idempotency_key' => 'photo-late',
        ])->assertSessionHasErrors('file');

        // Viewing is scoped, permissioned, audited, and fingerprinted.
        $this->actingAs($owner)->get("/visit-attachments/{$attachment->id}")
            ->assertOk()
            ->assertHeader('X-Content-SHA256', $expectedHash)
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertSame(1, AuditEvent::query()->where('action', 'visits.attachment.viewed')->count());
        $this->assertSame(1, VisitAttachment::count());
    }

    public function test_disguised_or_active_content_is_refused_before_it_touches_evidence_storage(): void
    {
        [, $technician, , , $visit] = $this->context();

        $cases = [
            'renamed script' => UploadedFile::fake()->createWithContent('photo.jpg', "<script>alert(1)</script>\n"),
            'html as png' => UploadedFile::fake()->createWithContent('site.png', '<!DOCTYPE html><html><body>x</body></html>'),
            'php polyglot' => UploadedFile::fake()->createWithContent('shell.jpg', "\xFF\xD8\xFF\xE0<?php system(\$_GET['c']); ?>"),
            'pdf with javascript' => UploadedFile::fake()->createWithContent('form.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog /OpenAction << /S /JavaScript /JS (app.alert(1)) >> >> endobj\n%%EOF"),
            'svg' => UploadedFile::fake()->createWithContent('vector.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>'),
            'zip archive' => UploadedFile::fake()->createWithContent('bundle.jpg', "PK\x03\x04payload"),
        ];

        foreach ($cases as $label => $file) {
            $this->actingAs($technician)->post("/service-visits/{$visit->id}/attachments", [
                'file' => $file, 'kind' => 'document', 'idempotency_key' => 'bad-'.md5($label),
            ])->assertSessionHasErrors('file');
        }

        $this->assertSame(0, VisitAttachment::count());
        $this->assertSame([], Storage::disk('local')->allFiles('visit-attachments'));
        $this->assertSame(count($cases), AuditEvent::query()->where('action', 'visits.attachment.refused')->where('result', 'denied')->count());
    }

    public function test_attachments_are_append_only_scoped_and_require_the_assigned_technician(): void
    {
        [$owner, $technician, $organization, $branch, $visit] = $this->context();
        $stranger = $this->member($organization, $branch, 'technician', ['work_orders.execute.assigned', 'visits.execute.assigned']);
        $reviewer = $this->member($organization, $branch, 'branch_manager', ['visits.view', 'visits.review']);

        $this->actingAs($stranger)->post("/service-visits/{$visit->id}/attachments", [
            'file' => UploadedFile::fake()->image('a.jpg'), 'kind' => 'photo_before', 'idempotency_key' => 'stranger-1',
        ])->assertSessionHasErrors('file');
        $this->actingAs($reviewer)->post("/service-visits/{$visit->id}/attachments", [
            'file' => UploadedFile::fake()->image('a.jpg'), 'kind' => 'photo_before', 'idempotency_key' => 'reviewer-1',
        ])->assertForbidden();

        $first = app(StoreVisitAttachment::class)->handle([
            'organization_id' => $organization->id, 'service_visit_id' => $visit->id, 'actor_id' => $technician->id,
            'kind' => 'photo_before', 'file' => UploadedFile::fake()->image('a.jpg', 200, 200), 'idempotency_key' => 'tech-1',
        ]);
        $retake = app(StoreVisitAttachment::class)->handle([
            'organization_id' => $organization->id, 'service_visit_id' => $visit->id, 'actor_id' => $technician->id,
            'kind' => 'photo_before', 'file' => UploadedFile::fake()->image('b.jpg', 220, 200), 'supersedes_id' => $first->id, 'idempotency_key' => 'tech-2',
        ]);
        $this->assertSame($first->id, $retake->supersedes_id);

        try {
            app(StoreVisitAttachment::class)->handle([
                'organization_id' => $organization->id, 'service_visit_id' => $visit->id, 'actor_id' => $technician->id,
                'kind' => 'photo_before', 'file' => UploadedFile::fake()->image('c.jpg', 200, 200), 'supersedes_id' => $first->id, 'idempotency_key' => 'tech-3',
            ]);
            $this->fail('A second replacement of the same attachment was accepted.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('already been replaced', $exception->getMessage());
        }

        $version = app(ManageServiceVisitLifecycle::class)->submit($this->submitCommand($technician, $organization, $visit));
        $this->assertSame([$retake->id], array_column($version->evidence['attachments'], 'id'));

        $this->expectException(\LogicException::class);
        $first->forceFill(['caption' => 'edited'])->save();

        $other = Organization::create(['name' => 'Other', 'slug' => 'other-'.uniqid()]);
        $otherBranch = Branch::create(['organization_id' => $other->id, 'name' => 'HO', 'code' => 'HO']);
        $outsider = $this->member($other, $otherBranch, 'owner', ['*']);
        $this->actingAs($outsider)->get("/visit-attachments/{$first->id}")->assertNotFound();
        $this->actingAs($owner)->get("/visit-attachments/{$first->id}")->assertOk();
    }

    /** @return array{0: User, 1: User, 2: Organization, 3: Branch, 4: ServiceVisit} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Visit org '.uniqid(), 'slug' => 'visit-'.uniqid(), 'timezone' => 'Asia/Kolkata']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $owner = $this->member($organization, $branch, 'owner', ['*']);
        $technician = $this->member($organization, $branch, 'technician', ['work_orders.execute.assigned', 'visits.execute.assigned']);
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
            'actor_id' => $owner->id, 'reason' => 'Prepared for attachment tests.', 'idempotency_key' => 'prepare-'.$appointment->id,
        ]);
        $orders->transition([
            'organization_id' => $organization->id, 'work_order_id' => $order->id, 'event_type' => 'issued',
            'actor_id' => $owner->id, 'reason' => 'Issued for attachment tests.', 'idempotency_key' => 'issue-'.$order->id,
        ]);
        $visit = app(ManageServiceVisitLifecycle::class)->start([
            'organization_id' => $organization->id, 'work_order_id' => $order->id, 'actor_id' => $technician->id,
            'reason' => 'Technician arrived and began the assigned service.', 'idempotency_key' => 'start-'.$order->id,
        ]);

        return [$owner, $technician, $organization, $branch, $visit];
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
    private function submitCommand(User $actor, Organization $organization, ServiceVisit $visit): array
    {
        return [
            'organization_id' => $organization->id, 'service_visit_id' => $visit->id, 'actor_id' => $actor->id,
            'reason' => 'Submitted complete field evidence for independent review.', 'idempotency_key' => 'submit-'.$visit->id.'-'.uniqid(),
            'evidence' => [
                'actual_ended_at' => now()->addMinute()->toIso8601String(),
                'areas' => ['Production floor'], 'pests' => ['Cockroach activity'], 'methods' => ['Gel bait application'],
                'findings' => ['Low activity near the wash area'], 'actions' => ['Applied labelled dose'],
                'checklist' => [['label' => 'Site contact briefed', 'result' => 'pass']],
                'acknowledgement' => ['type' => 'typed_name', 'name' => 'Client Contact', 'role' => 'Facility manager'],
            ],
        ];
    }
}
