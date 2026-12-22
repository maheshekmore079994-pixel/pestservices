<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Database\Seeders\ExistingSystemSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExistingSystemSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_seeds_the_real_product_catalogue_without_inventing_stock_balances(): void
    {
        $organization = Organization::create([
            'name' => 'Nature Pest Services',
            'slug' => 'real-import-target',
        ]);
        config([
            'naturepest.legacy_organization_slug' => $organization->slug,
            'naturepest.legacy_source_directory' => storage_path('framework/testing/missing-legacy-source'),
        ]);

        $this->seed(ExistingSystemSeeder::class);

        $this->assertSame(29, Product::query()->where('organization_id', $organization->id)->count());
        $this->assertDatabaseHas('products', [
            'organization_id' => $organization->id,
            'sku' => 'LEGACY-RESPONSAR',
            'name' => 'Responsar',
            'base_unit' => 'ml',
        ]);
        $this->assertDatabaseHas('products', [
            'organization_id' => $organization->id,
            'sku' => 'LEGACY-TRAP-SMALL',
            'name' => 'Trap (Small Size)',
        ]);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('stock_balances', 0);

        $responsar = Product::query()->where('sku', 'LEGACY-RESPONSAR')->firstOrFail();
        $this->assertTrue((bool) data_get($responsar->metadata, 'import_review_required'));
        $this->assertSame('2026-11-18', data_get($responsar->metadata, 'legacy_checklist.checklist_date'));
    }

    public function test_it_rejects_unrepresentable_legacy_dates_instead_of_guessing_a_correction(): void
    {
        $seeder = new class extends ExistingSystemSeeder
        {
            public function parseLegacyDate(?string $value): ?CarbonImmutable
            {
                return $this->excelDate($value);
            }
        };

        $this->assertNull($seeder->parseLegacyDate('20582'));
        $this->assertSame(
            '2026-05-07T00:00:00+00:00',
            $seeder->parseLegacyDate('46149')?->toIso8601String(),
        );
    }
}
