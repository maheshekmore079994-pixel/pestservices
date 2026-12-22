<?php

namespace App\Domain\Finance\Support;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Gap-free sequential numbering per organization, kind, and fiscal year.
 * Must be called inside the transaction that posts the numbered record so a
 * rolled-back post never consumes a number.
 */
final class FinanceNumbers
{
    public const PREFIXES = [
        'estimate' => 'EST', 'invoice' => 'INV', 'credit_note' => 'CRN', 'payment' => 'RCT', 'refund' => 'RFD',
    ];

    public static function next(string $organizationId, string $kind, DateTimeInterface $date): string
    {
        $period = FinancePeriods::fiscalYearKey($date);
        $row = DB::table('finance_sequences')
            ->where('organization_id', $organizationId)
            ->where('kind', $kind)
            ->where('period_key', $period)
            ->lockForUpdate()
            ->first(['id', 'next_number']);

        if ($row === null) {
            DB::table('finance_sequences')->insert([
                'id' => (string) Str::ulid(), 'organization_id' => $organizationId, 'kind' => $kind,
                'period_key' => $period, 'next_number' => 2, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $number = 1;
        } else {
            $number = (int) $row->next_number;
            DB::table('finance_sequences')->where('id', $row->id)->update(['next_number' => $number + 1, 'updated_at' => now()]);
        }

        return sprintf('%s/%s/%06d', self::PREFIXES[$kind], $period, $number);
    }
}
