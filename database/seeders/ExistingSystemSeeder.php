<?php

namespace Database\Seeders;

use App\Models\BarcodeToken;
use App\Models\Organization;
use App\Models\Product;
use App\Support\LegacyXlsxReader;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

class ExistingSystemSeeder extends Seeder
{
    public function run(): void
    {
        abort_unless(app()->environment(['local', 'testing']), 403, 'Existing-system data is seeded only in local or test environments.');

        $organization = Organization::query()
            ->where('slug', config('naturepest.legacy_organization_slug', 'nature-pest-demo'))
            ->first() ?? Organization::query()->first();

        if ($organization === null) {
            throw new RuntimeException('Create the target organization before importing the existing system.');
        }

        $products = [];

        foreach ($this->catalogue() as $definition) {
            $product = Product::query()->updateOrCreate(
                ['organization_id' => $organization->id, 'sku' => $definition['sku']],
                [
                    'name' => $definition['name'],
                    'type' => $definition['type'],
                    'base_unit' => $definition['base_unit'],
                    'requires_batch' => false,
                    'requires_expiry' => false,
                    'status' => 'active',
                    'metadata' => [
                        'legacy_source' => 'Pesticide Record Sheet - 18 NOV 2026',
                        'legacy_checklist' => $definition['legacy_checklist'],
                        'import_review_required' => true,
                    ],
                ],
            );
            $products[$definition['key']] = $product;
        }

        $sourceDirectory = (string) config(
            'naturepest.legacy_source_directory',
            storage_path('existing system/Material Excel Sheets'),
        );

        if (! is_dir($sourceDirectory)) {
            $this->command?->warn('Existing-system workbooks were not found; product catalogue seeded without sticker tokens.');

            return;
        }

        $reader = app(LegacyXlsxReader::class);
        $created = 0;
        $duplicates = 0;

        foreach ($this->workbooks($sourceDirectory) as $source) {
            $table = $reader->readFirstTable($source['path'], [$source['code_header']]);
            $product = $products[$source['product_key']];

            foreach ($table['rows'] as $row) {
                $code = trim((string) ($row[$source['code_header']] ?? ''));

                if ($code === '') {
                    continue;
                }

                $existing = BarcodeToken::query()
                    ->where('organization_id', $organization->id)
                    ->where('code', $code)
                    ->exists();

                if ($existing) {
                    $duplicates++;

                    continue;
                }

                $rawServiceDate = $row['Service Date'] ?? $row['Used Date'] ?? null;
                $serviceDate = $this->excelDate($rawServiceDate);
                $serviceDateRejected = $rawServiceDate !== null
                    && trim($rawServiceDate) !== ''
                    && $serviceDate === null;
                $site = trim((string) ($row['Using Site Name'] ?? ''));
                $technician = trim((string) ($row['Technician'] ?? ''));
                $consumed = $serviceDate !== null || $site !== '';
                BarcodeToken::create([
                    'organization_id' => $organization->id,
                    'product_id' => $product->id,
                    'code' => $code,
                    'quantity' => $source['quantity'],
                    'unit_code' => $product->base_unit,
                    'status' => $consumed ? 'consumed' : 'available',
                    'source_type' => 'legacy_workbook',
                    'source_id' => 'legacy-'.sha1($source['file'].'|'.$table['sheet'].'|'.$row['_row']),
                    'consumed_at' => $consumed ? $serviceDate : null,
                    'metadata' => [
                        'source_file' => $source['file'],
                        'source_sheet' => $table['sheet'],
                        'source_row' => (int) $row['_row'],
                        'legacy_site_name' => $site !== '' ? $site : null,
                        'legacy_technician' => $technician !== '' ? $technician : null,
                        'legacy_service_date_raw' => $rawServiceDate,
                        'legacy_service_date_rejected' => $serviceDateRejected,
                        'legacy_return_packet' => $row['Return Packet'] ?? null,
                        'legacy_faulty_material' => $row['Faulty Cake'] ?? null,
                        'mapping_status' => $consumed ? 'visit_match_required' : 'available_unallocated',
                    ],
                ]);
                $created++;
            }
        }

        $this->command?->info('Existing system seeded: '.count($products)." products, {$created} sticker tokens, {$duplicates} duplicate rows skipped.");
    }

    /** @return list<array{key: string, sku: string, name: string, type: string, base_unit: string, legacy_checklist: array<string, mixed>}> */
    private function catalogue(): array
    {
        $rows = [
            ['responsar', 'RESPONSAR', 'Responsar', 'chemical', 'ml', '1 Ltr', '31', 'NFS-AUG-141 (PC) TO NFS-AUG-172 (PC)'],
            ['temprid', 'TEMPRID', 'Temprid', 'chemical', 'ml', '500 ml', 'NEW 08', 'NFS-AUG-177 (PC) TO NFS-AUG-184 (PC)'],
            ['ipl-505', 'IPL-505', 'IPL-505', 'chemical', 'ml', '1 Ltr', '02', 'NFS-MAR-2026-0001/0002 (PC)'],
            ['ratil', 'RATIL', 'Ratil', 'chemical', 'g', '500 gm', '500 gm', 'NFS-AUG-114 (PC)'],
            ['ipl-tara', 'IPL-TARA', 'IPL Tara', 'chemical', 'g', null, '00 gm', '-'],
            ['roban-cake', 'ROBAN-CAKE', 'Roban Cake', 'material', 'piece', null, '30 Kg + 20 Kg', 'NFS-AUG-2026-0221 (RC) TO NFS-AUG-2026-0320 (RC)'],
            ['hijack-herbicide', 'HIJACK', 'Hijack Herbicide', 'chemical', 'ml', '1 Ltr', '10', 'NFS-AUG-85 (PC) TO NFS-AUG-94 (PC)'],
            ['mantra', 'MANTRA', 'Mantra (Imida)', 'chemical', 'g', null, '00', '-'],
            ['baxstorm', 'BAXSTORM', 'Baxstorm', 'chemical', 'ml', '1 Ltr', '00', '-'],
            ['agenda', 'AGENDA', 'Agenda', 'chemical', 'ml', '100 ml', '02', 'NFS-AUG-100 (PC) TO NFS-AUG-101 (PC)'],
            ['delfog', 'DELFOG', 'Delfog', 'chemical', 'ml', '1 Ltr', '06', 'Multiple PC codes'],
            ['xfog', 'XFOG', 'Xfog', 'chemical', 'ml', '1 Ltr', '05', 'Multiple PC codes'],
            ['deltaflow', 'DELTAFLOW', 'Deltaflow', 'chemical', 'ml', '1 Ltr', '01', 'NFS-MAR-2026-0003 (PC)'],
            ['temper', 'TEMPER', 'Temper', 'chemical', 'ml', '1 Ltr', '03', 'NFS-AUG-33/34/35 (PC)'],
            ['disca-deltamethrin', 'DISCA-DELTAMETHRIN', 'Disca Deltamethrin', 'chemical', 'ml', '1 Ltr', '03', 'Multiple PC codes; one partial container'],
            ['terrashield', 'TERRASHIELD', 'Terrashield', 'chemical', 'ml', '5 Ltr', '09 Ltr', 'NFS-AUG-192/193 (PC); one partial container'],
            ['premise', 'PREMISE', 'Premise', 'chemical', 'ml', '250 ml and 1 Ltr', '09', 'NFS-AUG-220 TO NFS-AUG-228 (PC)'],
            ['dursban', 'DURSBAN', 'Dursban', 'chemical', 'ml', '5 Ltr', '8.5 Ltr', 'NFS-AUG-233 (PC)'],
            ['poseidon-gel', 'POSEIDON-GEL', 'Poseidon Gel', 'consumable', 'piece', null, '65', 'NFS-DEC-47 (PG) TO NFS-DEC-112 (PG)'],
            ['cockroach-gel', 'COCKROACH-GEL', 'Regular Cockroach Gel', 'consumable', 'piece', null, '12 Nos', 'Legacy FG code range'],
            ['maxforce-quantum', 'MAXFORCE-QUANTUM', 'Maxforce Quantum (Ants Gel Tube)', 'consumable', 'g', '10 gm', '08', 'NFS-AUG-0020 (AG) TO NFS-AUG-27 (AG)'],
            ['cng-gas', 'CNG-GAS', 'CNG Gas', 'consumable', 'unit', null, '84', 'NFS-AUG-213 (CG) TO NFS-AUG-297 (CG)'],
            ['chalk', 'CHALK', 'Chalk', 'consumable', 'box', null, '10 big + 02 small boxes', 'No sticker range recorded'],
            ['rodent-box', 'RODENT-BOX', 'Rodent Box', 'material', 'piece', null, '14', 'No sticker range recorded'],
            ['trap-small', 'TRAP-SMALL', 'Trap (Small Size)', 'material', 'piece', null, '387 Nos', 'Legacy GT code range'],
            ['trap-big', 'TRAP-BIG', 'Trap (Big Size)', 'material', 'piece', null, '98 Nos', 'Legacy GT code range'],
            ['torpid', 'TORPID', 'Torpid', 'chemical', 'g', '100 gm', '00', '00'],
            ['thiamethoxam', 'THIAMETHOXAM-25WG', 'Thiamethoxam Promt 25% WG', 'chemical', 'g', '1 Kg', '700 gm balance', 'NFS-MAR-2026-0005 (PC)'],
            ['neem-oil', 'NEEM-OIL', 'Neem Oil', 'chemical', 'ml', '100 ml', '01', 'NFS-AUG-242 (PC)'],
        ];

        return array_values(array_map(fn (array $row): array => [
            'key' => $row[0],
            'sku' => 'LEGACY-'.$row[1],
            'name' => $row[2],
            'type' => $row[3],
            'base_unit' => $row[4],
            'legacy_checklist' => [
                'package' => $row[5],
                'recorded_total' => $row[6],
                'code_summary' => $row[7],
                'checklist_date' => '2026-11-18',
            ],
        ], $rows));
    }

    /** @return list<array{file: string, path: string, product_key: string, code_header: string, quantity: string}> */
    private function workbooks(string $directory): array
    {
        return [
            ['file' => 'Chemical Stock Report Sheet 2026.xlsx', 'path' => $directory.'/Chemical Stock Report Sheet 2026.xlsx', 'product_key' => 'responsar', 'code_header' => 'Sticker No.', 'quantity' => '1000'],
            ['file' => 'Roban Cake Record Sheet.xlsx', 'path' => $directory.'/Roban Cake Record Sheet.xlsx', 'product_key' => 'roban-cake', 'code_header' => 'Cake Code', 'quantity' => '1'],
            ['file' => 'Glue Trap (Small Size) Record Sheet.xlsx', 'path' => $directory.'/Glue Trap (Small Size) Record Sheet.xlsx', 'product_key' => 'trap-small', 'code_header' => 'Cake Code', 'quantity' => '1'],
            ['file' => 'Glue Trap (Big Size) Record Sheet.xlsx', 'path' => $directory.'/Glue Trap (Big Size) Record Sheet.xlsx', 'product_key' => 'trap-big', 'code_header' => 'Cake Code', 'quantity' => '1'],
        ];
    }

    protected function excelDate(?string $value): ?CarbonImmutable
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        try {
            $date = is_numeric($value)
                ? CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')->addDays((int) floor((float) $value))
                : CarbonImmutable::parse($value, 'Asia/Kolkata')->utc();
        } catch (\Throwable) {
            return null;
        }

        // MySQL TIMESTAMP cannot represent legacy values outside this range. Preserve
        // the source value in metadata for review instead of guessing a corrected date.
        if ($date->lt('1970-01-01 00:00:01 UTC') || $date->gt('2038-01-19 03:14:07 UTC')) {
            return null;
        }

        return $date;
    }
}
