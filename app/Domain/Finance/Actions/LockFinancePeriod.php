<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Support\FinancePeriods;
use App\Models\FinancePeriodLock;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class LockFinancePeriod
{
    public function __construct(private readonly FinanceActionSupport $support) {}

    /**
     * Lock or unlock an accounting month with a reason.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data): FinancePeriodLock
    {
        return DB::transaction(function () use ($data): FinancePeriodLock {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = FinancePeriodLock::query()->where('organization_id', $data['organization_id'])->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'period-lock');
                $this->support->authorizeOrganization($existing->organization_id, (int) $data['actor_id'], 'finance.periods.lock');

                return $existing;
            }
            $this->support->authorizeOrganization($data['organization_id'], (int) $data['actor_id'], 'finance.periods.lock');
            $period = (string) $data['period_key'];
            if (preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $period) !== 1) {
                throw new DomainException('Periods are identified as YYYY-MM.');
            }
            $start = Carbon::parse($period.'-01')->startOfMonth();
            if ($start->greaterThan(Carbon::today()->startOfMonth())) {
                throw new DomainException('Future periods cannot be locked.');
            }
            $action = (string) $data['action'];
            if (! in_array($action, ['locked', 'unlocked'], true)) {
                throw new DomainException('Unsupported period action.');
            }
            $locked = FinancePeriods::isLocked($data['organization_id'], $start);
            if (($action === 'locked') === $locked) {
                throw new DomainException($locked ? 'This period is already locked.' : 'This period is not locked.');
            }
            $lock = FinancePeriodLock::create([
                'organization_id' => $data['organization_id'], 'period_key' => $period, 'action' => $action,
                'actor_id' => $data['actor_id'], 'reason' => $data['reason'], 'occurred_at' => now(), 'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
            ]);
            $this->support->audit($lock, $lock->organization_id, null, (int) $data['actor_id'], "finance.period.{$action}", $data['idempotency_key'], ['period_key' => $period, 'reason' => $data['reason']]);

            return $lock;
        }, 3);
    }
}
