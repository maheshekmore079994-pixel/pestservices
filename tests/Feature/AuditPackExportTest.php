<?php

namespace Tests\Feature;

use App\Domain\Inventory\Actions\RecordStockMovement;
use App\Domain\Reports\Actions\BuildAuditPack;
use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\ExportJob;
use App\Models\Organization;
use App\Models\Product;
use App\Models\StockLocation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AuditPackExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(BuildAuditPack::DISK);
    }

    public function test_audit_pack_contains_period_ledgers_with_verifiable_hashes(): void
    {
        [$organization, $branch, $auditor] = $this->context();
        $this->receiveStock($organization, $branch, $auditor, 'receipt-in-period');
        $this->travel(-400)->days();
        $this->receiveStock($organization, $branch, $auditor, 'receipt-out-of-period');
        $this->travelBack();

        $job = app(BuildAuditPack::class)->handle([
            'organization_id' => $organization->id,
            'requested_by' => $auditor->id,
            'period_start' => today()->subDays(30)->toDateString(),
            'period_end' => today()->toDateString(),
        ]);

        $disk = Storage::disk(BuildAuditPack::DISK);
        $disk->assertExists($job->storage_path);
        $this->assertSame(hash('sha256', (string) $disk->get($job->storage_path)), $job->sha256);
        $this->assertSame(1, AuditEvent::query()->where('action', 'reports.audit_pack.exported')->where('auditable_id', $job->id)->count());

        $zip = new ZipArchive;
        $this->assertTrue($zip->open($disk->path($job->storage_path)));
        $manifest = json_decode((string) $zip->getFromName('manifest.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame($job->id, $manifest['export_job_id']);
        $this->assertTrue($manifest['integrity']['healthy']);

        foreach ($manifest['files'] as $name => $entry) {
            $content = $zip->getFromName($name);
            $this->assertNotFalse($content, "Manifest lists {$name} but the archive lacks it.");
            $this->assertSame($entry['sha256'], hash('sha256', $content), "Hash mismatch for {$name}.");
        }

        $movements = (string) $zip->getFromName('ledgers/stock_movements.csv');
        $this->assertSame(1, $manifest['files']['ledgers/stock_movements.csv']['rows']);
        $this->assertStringContainsString('receipt-in-period', $movements);
        $this->assertStringNotContainsString('receipt-out-of-period', $movements);
        $this->assertSame(1, $manifest['files']['snapshots/stock_balances.csv']['rows']);
        $integrity = json_decode((string) $zip->getFromName('integrity.json'), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame([], $integrity['triggers']['missing']);
        $zip->close();
    }

    public function test_export_and_download_are_permissioned_scoped_and_audited(): void
    {
        [$organization, $branch, $auditor, $viewer] = $this->context();
        $this->receiveStock($organization, $branch, $auditor, 'receipt-1');

        $this->actingAs($viewer)->post('/reports/exports', ['period_start' => today()->subDays(7)->toDateString(), 'period_end' => today()->toDateString()])
            ->assertForbidden();
        $this->assertSame(0, ExportJob::count());

        $this->actingAs($auditor)->from('/reports')
            ->post('/reports/exports', ['period_start' => today()->subDays(7)->toDateString(), 'period_end' => today()->toDateString()])
            ->assertRedirect('/reports');
        $job = ExportJob::query()->sole();

        $this->actingAs($auditor)->get('/reports')
            ->assertOk()
            ->assertInertia(fn ($page) => $page->component('reports/index')
                ->where('exports.0.id', $job->id)
                ->where('exports.0.sha256', $job->sha256)
                ->where('integrity.healthy', true)
                ->where('can.export', true));

        $this->actingAs($viewer)->get('/reports')->assertOk()->assertInertia(fn ($page) => $page->where('can.export', false)->where('exports.0.downloadUrl', null));
        $this->actingAs($viewer)->get("/reports/exports/{$job->id}")->assertForbidden();

        $response = $this->actingAs($auditor)->get("/reports/exports/{$job->id}");
        $response->assertOk();
        $response->assertHeader('X-Content-SHA256', $job->sha256);
        $this->assertSame(1, AuditEvent::query()->where('action', 'reports.audit_pack.downloaded')->where('actor_id', $auditor->id)->count());

        $other = Organization::create(['name' => 'Other', 'slug' => 'other-'.uniqid()]);
        $otherBranch = Branch::create(['organization_id' => $other->id, 'name' => 'HO', 'code' => 'HO']);
        $outsider = $this->member($other, $otherBranch, 'auditor', ['reports.view', 'reports.export']);
        $this->actingAs($outsider)->get("/reports/exports/{$job->id}")->assertNotFound();

        $this->travel(BuildAuditPack::RETENTION_DAYS + 1)->days();
        $this->actingAs($auditor)->get("/reports/exports/{$job->id}")->assertStatus(410);
    }

    public function test_export_period_is_validated(): void
    {
        [, , $auditor] = $this->context();

        $this->actingAs($auditor)->from('/reports')
            ->post('/reports/exports', ['period_start' => today()->toDateString(), 'period_end' => today()->subDay()->toDateString()])
            ->assertSessionHasErrors('period_end');
        $this->actingAs($auditor)->from('/reports')
            ->post('/reports/exports', ['period_start' => today()->subYears(2)->toDateString(), 'period_end' => today()->toDateString()])
            ->assertSessionHasErrors('period_end');
        $this->assertSame(0, ExportJob::count());
    }

    /** @return array{0: Organization, 1: Branch, 2: User, 3: User} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Audit org '.uniqid(), 'slug' => 'audit-'.uniqid()]);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $auditor = $this->member($organization, $branch, 'auditor', ['reports.view', 'reports.export', 'inventory.manage']);
        $viewer = $this->member($organization, $branch, 'branch_manager', ['reports.view']);

        return [$organization, $branch, $auditor, $viewer];
    }

    /** @param list<string> $permissions */
    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'status' => 'active', 'joined_at' => now()]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        return $user;
    }

    private function receiveStock(Organization $organization, Branch $branch, User $actor, string $key): void
    {
        $product = Product::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'sku' => 'CHEM-1'],
            ['name' => 'Chemical', 'base_unit' => 'ml', 'requires_batch' => false, 'requires_expiry' => false, 'status' => 'active'],
        );
        $warehouse = StockLocation::query()->firstOrCreate(
            ['organization_id' => $organization->id, 'code' => 'WH'],
            ['branch_id' => $branch->id, 'type' => 'warehouse', 'name' => 'Warehouse'],
        );
        app(RecordStockMovement::class)->record([
            'organization_id' => $organization->id, 'product_id' => $product->id, 'to_location_id' => $warehouse->id,
            'movement_type' => 'receipt', 'quantity' => '10', 'unit_code' => 'ml', 'idempotency_key' => $key,
            'actor_id' => $actor->id, 'source_type' => 'test', 'source_id' => $key, 'reason' => 'Test receipt.',
        ]);
    }
}
