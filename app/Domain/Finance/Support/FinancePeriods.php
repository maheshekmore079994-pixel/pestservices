<?php

namespace App\Domain\Finance\Support;

use App\Models\FinancePeriodLock;
use DateTimeInterface;
use DomainException;
use Illuminate\Support\Carbon;

final class FinancePeriods
{
    /** Accounting month key, e.g. 2026-12. */
    public static function monthKey(DateTimeInterface $date): string
    {
        return Carbon::instance($date)->format('Y-m');
    }

    /** Fiscal-year label used in document numbers, e.g. 2026-27 for an April start. */
    public static function fiscalYearKey(DateTimeInterface $date): string
    {
        $startMonth = (int) config('naturepest.finance.fiscal_year_start_month', 4);
        $date = Carbon::instance($date);

        if ($startMonth <= 1) {
            return $date->format('Y');
        }

        $startYear = $date->month >= $startMonth ? $date->year : $date->year - 1;

        return sprintf('%d-%02d', $startYear, ($startYear + 1) % 100);
    }

    public static function isLocked(string $organizationId, DateTimeInterface $date): bool
    {
        $latest = FinancePeriodLock::query()
            ->where('organization_id', $organizationId)
            ->where('period_key', self::monthKey($date))
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->value('action');

        return $latest === 'locked';
    }

    public static function assertOpen(string $organizationId, DateTimeInterface $date, string $what): void
    {
        if (self::isLocked($organizationId, $date)) {
            throw new DomainException(sprintf('%s falls in the locked accounting period %s. Unlock the period with a reason first.', $what, self::monthKey($date)));
        }
    }
}
