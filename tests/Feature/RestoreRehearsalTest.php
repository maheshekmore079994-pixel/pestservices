<?php

namespace Tests\Feature;

use App\Models\Organization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestoreRehearsalTest extends TestCase
{
    use RefreshDatabase;

    private string $restoredPath = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->restoredPath = tempnam(sys_get_temp_dir(), 'restored-') ?: '';
        config(['database.connections.restored' => [
            'driver' => 'sqlite',
            'database' => $this->restoredPath,
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]]);
        Artisan::call('migrate', ['--database' => 'restored', '--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('restored');

        if ($this->restoredPath !== '' && file_exists($this->restoredPath)) {
            @unlink($this->restoredPath);
        }

        parent::tearDown();
    }

    public function test_a_faithful_copy_is_certified(): void
    {
        Organization::create(['name' => 'Nature Pest Services', 'slug' => 'nature-pest']);

        $this->artisan('naturepest:restore-rehearsal', ['--restored' => (string) config('database.default')])
            ->expectsOutputToContain('passes every integrity control')
            ->assertSuccessful();
    }

    public function test_a_copy_missing_ledger_rows_is_refused(): void
    {
        Organization::create(['name' => 'Nature Pest Services', 'slug' => 'nature-pest']);

        $this->artisan('naturepest:restore-rehearsal', ['--restored' => 'restored'])
            ->expectsOutputToContain('NOT certified')
            ->assertFailed();

        $json = $this->withoutMockingConsoleOutput()->artisan('naturepest:restore-rehearsal', ['--restored' => 'restored', '--json' => true]);
        $report = json_decode(Artisan::output(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame(1, $json);
        $this->assertFalse($report['certified']);
        $this->assertContains('organizations', $report['mismatches']);
        $this->assertSame([], $report['missing_triggers']);
    }

    public function test_an_unknown_restored_connection_fails_cleanly(): void
    {
        $this->artisan('naturepest:restore-rehearsal', ['--restored' => 'does-not-exist'])->assertFailed();
    }
}
