<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Support\FinancePeriods;
use App\Models\CashDeclaration;
use App\Models\CashDeclarationPayment;
use App\Models\CashSettlement;
use App\Models\PaymentEntry;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class SettleCash
{
    public function __construct(private readonly FinanceActionSupport $support) {}

    /**
     * A collector declares the cash they are handing in for specific receipts.
     *
     * @param  array<string, mixed>  $data
     */
    public function declare(array $data): CashDeclaration
    {
        return DB::transaction(function () use ($data): CashDeclaration {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = CashDeclaration::query()->where('organization_id', $data['organization_id'])->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'cash declaration');
                $this->support->authorizeAny($existing->organization_id, $existing->branch_id, (int) $data['actor_id'], ['finance.payments.collect', 'finance.payments.manage']);

                return $existing;
            }
            $ids = array_values(array_unique(array_map('strval', (array) $data['payment_ids'])));
            if ($ids === []) {
                throw new DomainException('Select at least one cash receipt to declare.');
            }
            $payments = PaymentEntry::query()->where('organization_id', $data['organization_id'])->whereIn('id', $ids)->lockForUpdate()->get();
            if ($payments->count() !== count($ids)) {
                throw new DomainException('One or more receipts could not be found in this organization.');
            }
            $branchIds = $payments->pluck('branch_id')->unique();
            if ($branchIds->count() !== 1) {
                throw new DomainException('A cash declaration covers receipts from a single branch.');
            }
            $branchId = (string) $branchIds->first();
            $this->support->authorizeAny($data['organization_id'], $branchId, (int) $data['actor_id'], ['finance.payments.collect', 'finance.payments.manage']);
            foreach ($payments as $payment) {
                if ($payment->kind !== 'payment' || $payment->method !== 'cash') {
                    throw new DomainException("Receipt {$payment->receipt_number} is not a cash payment.");
                }
                if ($payment->received_by !== (int) $data['actor_id']) {
                    throw new DomainException("Receipt {$payment->receipt_number} was collected by someone else; only the collector can declare it.");
                }
            }
            if (CashDeclarationPayment::query()->whereIn('payment_entry_id', $ids)->exists()) {
                throw new DomainException('One or more receipts have already been declared.');
            }
            $expected = (int) $payments->sum('amount_minor');
            $declared = (int) $data['declared_minor'];
            if ($declared < 0) {
                throw new DomainException('The declared amount cannot be negative.');
            }
            $declaredAt = Carbon::now();
            FinancePeriods::assertOpen($data['organization_id'], $declaredAt, 'The declaration date');
            $declaration = CashDeclaration::create([
                'organization_id' => $data['organization_id'], 'branch_id' => $branchId, 'declared_by' => $data['actor_id'],
                'expected_minor' => $expected, 'declared_minor' => $declared, 'currency' => (string) $payments->first()?->currency,
                'payment_count' => $payments->count(), 'note' => $data['note'] ?? null, 'declared_at' => $declaredAt,
                'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
            ]);
            foreach ($payments as $payment) {
                CashDeclarationPayment::create(['organization_id' => $declaration->organization_id, 'cash_declaration_id' => $declaration->id, 'payment_entry_id' => $payment->id]);
            }
            $this->support->audit($declaration, $declaration->organization_id, $branchId, (int) $data['actor_id'], 'finance.cash.declared', $data['idempotency_key'], ['expected_minor' => $expected, 'declared_minor' => $declared, 'payment_ids' => $ids]);

            return $declaration;
        }, 3);
    }

    /**
     * A cashier counts the cash and records the variance. Must be a different person.
     *
     * @param  array<string, mixed>  $data
     */
    public function settle(array $data): CashSettlement
    {
        return DB::transaction(function () use ($data): CashSettlement {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = CashSettlement::query()->where('organization_id', $data['organization_id'])->where('idempotency_key', $data['idempotency_key'])->first();
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'cash settlement');
                $existingDeclaration = CashDeclaration::query()->where('organization_id', $data['organization_id'])->whereKey($existing->cash_declaration_id)->firstOrFail();
                $this->support->authorizeAny($existingDeclaration->organization_id, $existingDeclaration->branch_id, (int) $data['actor_id'], ['finance.cash.settle']);

                return $existing;
            }
            $declaration = CashDeclaration::query()->where('organization_id', $data['organization_id'])->whereKey($data['declaration_id'])->lockForUpdate()->firstOrFail();
            $this->support->authorizeAny($declaration->organization_id, $declaration->branch_id, (int) $data['actor_id'], ['finance.cash.settle']);
            if ($declaration->declared_by === (int) $data['actor_id']) {
                throw new DomainException('The person who declared the cash cannot settle it.');
            }
            if ($declaration->settlement()->exists()) {
                throw new DomainException('This declaration has already been settled.');
            }
            $counted = (int) $data['counted_minor'];
            if ($counted < 0) {
                throw new DomainException('The counted amount cannot be negative.');
            }
            $variance = $counted - $declaration->expected_minor;
            $note = trim((string) ($data['note'] ?? ''));
            if ($variance !== 0 && $note === '') {
                throw new DomainException('A settlement with a variance needs an explanatory note.');
            }
            $settledAt = Carbon::now();
            FinancePeriods::assertOpen($declaration->organization_id, $settledAt, 'The settlement date');
            $settlement = CashSettlement::create([
                'organization_id' => $declaration->organization_id, 'cash_declaration_id' => $declaration->id, 'settled_by' => $data['actor_id'],
                'counted_minor' => $counted, 'variance_minor' => $variance, 'currency' => $declaration->currency,
                'note' => $note === '' ? null : $note, 'settled_at' => $settledAt, 'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint,
            ]);
            $this->support->audit($settlement, $settlement->organization_id, $declaration->branch_id, (int) $data['actor_id'], 'finance.cash.settled', $data['idempotency_key'], ['declaration_id' => $declaration->id, 'counted_minor' => $counted, 'variance_minor' => $variance]);

            return $settlement;
        }, 3);
    }
}
