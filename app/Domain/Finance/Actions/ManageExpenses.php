<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Support\FinancePeriods;
use App\Models\Branch;
use App\Models\Expense;
use App\Models\ExpenseDecision;
use App\Models\WorkOrder;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ManageExpenses
{
    public function __construct(private readonly FinanceActionSupport $support) {}

    /** @param array<string, mixed> $data */
    public function submit(array $data): Expense
    {
        return DB::transaction(function () use ($data): Expense {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = Expense::query()->where('organization_id', $data['organization_id'])->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'expense');
                $this->support->authorizeAny($existing->organization_id, $existing->branch_id, (int) $data['actor_id'], ['finance.expenses.submit', 'finance.expenses.manage']);

                return $existing;
            }
            $branch = Branch::query()->where('organization_id', $data['organization_id'])->whereKey($data['branch_id'])->firstOrFail();
            $this->support->authorizeAny($branch->organization_id, $branch->id, (int) $data['actor_id'], ['finance.expenses.submit', 'finance.expenses.manage']);
            if (! in_array($data['category'], Expense::CATEGORIES, true)) {
                throw new DomainException('Unsupported expense category.');
            }
            $amount = (int) $data['amount_minor'];
            if ($amount <= 0) {
                throw new DomainException('An expense must have a positive amount.');
            }
            $incurredOn = Carbon::parse((string) $data['incurred_on'])->startOfDay();
            if ($incurredOn->greaterThan(Carbon::today())) {
                throw new DomainException('An expense cannot be dated in the future.');
            }
            FinancePeriods::assertOpen($branch->organization_id, $incurredOn, 'The expense date');
            $workOrderId = $data['work_order_id'] ?? null;
            if (is_string($workOrderId) && $workOrderId !== '') {
                $order = WorkOrder::query()->where('organization_id', $branch->organization_id)->whereKey($workOrderId)->firstOrFail();
                if ($order->branch_id !== $branch->id) {
                    throw new DomainException('The work order must belong to the expense branch.');
                }
            } else {
                $workOrderId = null;
            }
            $currency = DB::table('organizations')->where('id', $branch->organization_id)->value('currency');
            $expense = Expense::create([
                'organization_id' => $branch->organization_id, 'branch_id' => $branch->id, 'work_order_id' => $workOrderId,
                'submitted_by' => $data['actor_id'], 'category' => $data['category'], 'description' => trim((string) $data['description']),
                'amount_minor' => $amount, 'currency' => is_string($currency) ? $currency : (string) config('naturepest.default_currency', 'INR'),
                'incurred_on' => $incurredOn, 'status' => 'submitted', 'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
            ]);
            $this->support->audit($expense, $expense->organization_id, $expense->branch_id, (int) $data['actor_id'], 'finance.expense.submitted', $data['idempotency_key'], ['amount_minor' => $amount, 'category' => $data['category']]);

            return $expense;
        }, 3);
    }

    /** @param array<string, mixed> $data */
    public function decide(array $data): ExpenseDecision
    {
        return DB::transaction(function () use ($data): ExpenseDecision {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = ExpenseDecision::query()->where('organization_id', $data['organization_id'])->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'expense decision');
                $existingExpense = Expense::query()->where('organization_id', $data['organization_id'])->whereKey($existing->expense_id)->firstOrFail();
                $this->support->authorizeAny($existingExpense->organization_id, $existingExpense->branch_id, (int) $data['actor_id'], ['finance.expenses.manage']);

                return $existing;
            }
            $expense = Expense::query()->where('organization_id', $data['organization_id'])->whereKey($data['expense_id'])->lockForUpdate()->firstOrFail();
            $this->support->authorizeAny($expense->organization_id, $expense->branch_id, (int) $data['actor_id'], ['finance.expenses.manage']);
            if ($expense->submitted_by === (int) $data['actor_id']) {
                throw new DomainException('An expense cannot be approved or rejected by the person who submitted it.');
            }
            if ($expense->status !== 'submitted') {
                throw new DomainException('This expense already has a decision.');
            }
            $decision = (string) $data['decision'];
            if (! in_array($decision, ['approved', 'rejected'], true)) {
                throw new DomainException('Unsupported expense decision.');
            }
            FinancePeriods::assertOpen($expense->organization_id, $expense->incurred_on, 'The expense date');
            $record = ExpenseDecision::create([
                'organization_id' => $expense->organization_id, 'expense_id' => $expense->id, 'decision' => $decision,
                'decided_by' => $data['actor_id'], 'reason' => $data['reason'], 'decided_at' => now(), 'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
            ]);
            Expense::allowProjectionUpdate(fn () => $expense->forceFill(['status' => $decision])->save());
            $this->support->audit($expense, $expense->organization_id, $expense->branch_id, (int) $data['actor_id'], "finance.expense.{$decision}", $data['idempotency_key'], ['decision_id' => $record->id, 'reason' => $data['reason']]);

            return $record;
        }, 3);
    }
}
