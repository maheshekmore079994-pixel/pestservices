<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Support\FinanceNumbers;
use App\Domain\Finance\Support\FinancePeriods;
use App\Models\FinanceDocument;
use App\Models\PaymentEntry;
use App\Models\WorkOrder;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class RecordPaymentEntry
{
    public function __construct(private readonly FinanceActionSupport $support) {}

    /**
     * Record a payment against an open invoice and issue a sequential receipt.
     *
     * @param  array<string, mixed>  $data
     */
    public function receive(array $data): PaymentEntry
    {
        return DB::transaction(function () use ($data): PaymentEntry {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = $this->existing($data['organization_id'], $data['idempotency_key']);
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'payment');
                if ($existing->kind !== 'payment') {
                    throw new DomainException('This idempotency key belongs to a different finance command.');
                }
                $existingInvoice = FinanceDocument::query()->where('organization_id', $data['organization_id'])->whereKey($existing->finance_document_id)->firstOrFail();
                $granted = $this->support->authorizeAny($existing->organization_id, $existing->branch_id, (int) $data['actor_id'], ['finance.payments.manage', 'finance.payments.collect']);
                $this->assertCollectorAssignment($existingInvoice, (int) $data['actor_id'], $granted);

                return $existing;
            }
            $invoice = FinanceDocument::query()->where('organization_id', $data['organization_id'])->whereKey($data['document_id'])->lockForUpdate()->firstOrFail();
            $granted = $this->support->authorizeAny($invoice->organization_id, $invoice->branch_id, (int) $data['actor_id'], ['finance.payments.manage', 'finance.payments.collect']);
            $this->assertCollectorAssignment($invoice, (int) $data['actor_id'], $granted);
            if ($invoice->kind !== 'invoice' || ! in_array($invoice->status, FinanceDocument::OPEN_INVOICE_STATUSES, true)) {
                throw new DomainException('Payments can be recorded only against an issued invoice with an outstanding balance.');
            }
            $amount = (int) $data['amount_minor'];
            if ($amount <= 0 || $amount > $invoice->balance_minor) {
                throw new DomainException('The payment must be positive and may not exceed the outstanding balance.');
            }
            if (($data['currency'] ?? $invoice->currency) !== $invoice->currency) {
                throw new DomainException('Payments must be in the invoice currency.');
            }
            if (! in_array($data['method'], PaymentEntry::METHODS, true)) {
                throw new DomainException('Unsupported payment method.');
            }
            $receivedAt = isset($data['received_at']) ? Carbon::parse((string) $data['received_at']) : Carbon::now();
            if ($receivedAt->greaterThan(Carbon::now()->addMinutes(5))) {
                throw new DomainException('A payment cannot be received in the future.');
            }
            FinancePeriods::assertOpen($invoice->organization_id, $receivedAt, 'The payment date');
            $entry = PaymentEntry::create([
                'organization_id' => $invoice->organization_id, 'branch_id' => $invoice->branch_id, 'client_id' => $invoice->client_id,
                'finance_document_id' => $invoice->id, 'kind' => 'payment',
                'receipt_number' => FinanceNumbers::next($invoice->organization_id, 'payment', $receivedAt),
                'amount_minor' => $amount, 'currency' => $invoice->currency, 'method' => $data['method'], 'reference' => $data['reference'] ?? null,
                'received_at' => $receivedAt, 'received_by' => $data['actor_id'], 'idempotency_key' => $data['idempotency_key'],
                'request_fingerprint' => $fingerprint, 'metadata' => array_filter(['device_captured_at' => $data['device_captured_at'] ?? null]),
            ]);
            FinanceSettlement::recompute($invoice);
            $this->support->audit($entry, $entry->organization_id, $entry->branch_id, (int) $data['actor_id'], 'finance.payment.received', $data['idempotency_key'], ['invoice_id' => $invoice->id, 'invoice_number' => $invoice->number, 'receipt_number' => $entry->receipt_number, 'amount_minor' => $amount, 'method' => $data['method']]);

            return $entry;
        }, 3);
    }

    /**
     * Refund part or all of a payment. Requires a different actor than the receiver.
     *
     * @param  array<string, mixed>  $data
     */
    public function refund(array $data): PaymentEntry
    {
        return DB::transaction(function () use ($data): PaymentEntry {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = $this->existing($data['organization_id'], $data['idempotency_key']);
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'refund');
                if ($existing->kind !== 'refund') {
                    throw new DomainException('This idempotency key belongs to a different finance command.');
                }
                $this->support->authorizeAny($existing->organization_id, $existing->branch_id, (int) $data['actor_id'], ['finance.payments.manage']);

                return $existing;
            }
            $payment = PaymentEntry::query()->where('organization_id', $data['organization_id'])->whereKey($data['payment_id'])->lockForUpdate()->firstOrFail();
            $this->support->authorizeAny($payment->organization_id, $payment->branch_id, (int) $data['actor_id'], ['finance.payments.manage']);
            if ($payment->kind !== 'payment') {
                throw new DomainException('Only payments can be refunded.');
            }
            if ($payment->received_by === (int) $data['actor_id']) {
                throw new DomainException('The person who received a payment cannot approve its refund.');
            }
            $amount = (int) $data['amount_minor'];
            $refunded = (int) $payment->refunds()->sum('amount_minor');
            if ($amount <= 0 || $amount + $refunded > $payment->amount_minor) {
                throw new DomainException('A refund must be positive and may not exceed the unrefunded amount of the payment.');
            }
            $invoice = FinanceDocument::query()->whereKey($payment->finance_document_id)->lockForUpdate()->firstOrFail();
            $refundedAt = Carbon::now();
            FinancePeriods::assertOpen($payment->organization_id, $refundedAt, 'The refund date');
            $entry = PaymentEntry::create([
                'organization_id' => $payment->organization_id, 'branch_id' => $payment->branch_id, 'client_id' => $payment->client_id,
                'finance_document_id' => $payment->finance_document_id, 'reverses_payment_id' => $payment->id, 'kind' => 'refund',
                'receipt_number' => FinanceNumbers::next($payment->organization_id, 'refund', $refundedAt),
                'amount_minor' => $amount, 'currency' => $payment->currency, 'method' => $data['method'] ?? $payment->method,
                'reference' => $data['reference'] ?? null, 'reason' => $data['reason'], 'received_at' => $refundedAt, 'received_by' => $data['actor_id'],
                'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
            ]);
            FinanceSettlement::recompute($invoice);
            $this->support->audit($entry, $entry->organization_id, $entry->branch_id, (int) $data['actor_id'], 'finance.payment.refunded', $data['idempotency_key'], ['payment_id' => $payment->id, 'receipt_number' => $entry->receipt_number, 'amount_minor' => $amount, 'reason' => $data['reason']]);

            return $entry;
        }, 3);
    }

    private function existing(string $organizationId, string $key): ?PaymentEntry
    {
        return PaymentEntry::query()->where('organization_id', $organizationId)->where('idempotency_key', $key)->first();
    }

    private function assertCollectorAssignment(FinanceDocument $invoice, int $actorId, string $grantedPermission): void
    {
        if ($grantedPermission !== 'finance.payments.collect') {
            return;
        }

        $assigned = $invoice->work_order_id !== null && WorkOrder::query()
            ->where('organization_id', $invoice->organization_id)
            ->whereKey($invoice->work_order_id)
            ->where('primary_technician_id', $actorId)
            ->exists();

        if (! $assigned) {
            throw new DomainException('Field collection is allowed only for an invoice linked to the collector’s assigned work order.');
        }
    }
}
