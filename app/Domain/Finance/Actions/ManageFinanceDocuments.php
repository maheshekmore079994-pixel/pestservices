<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Support\FinanceNumbers;
use App\Domain\Finance\Support\FinancePeriods;
use App\Domain\Finance\Support\Money;
use App\Models\Branch;
use App\Models\Client;
use App\Models\FinanceDocument;
use App\Models\FinanceDocumentLine;
use App\Models\WorkOrder;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ManageFinanceDocuments
{
    public function __construct(private readonly FinanceActionSupport $support) {}

    /**
     * Create a draft estimate or invoice.
     *
     * @param  array<string, mixed>  $data
     */
    public function draft(array $data): FinanceDocument
    {
        return DB::transaction(function () use ($data): FinanceDocument {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = $this->existing($data['organization_id'], $data['idempotency_key']);
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'finance document');
                $this->support->authorizeAny($existing->organization_id, $existing->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);

                return $existing;
            }
            $kind = (string) $data['kind'];
            if (! in_array($kind, ['estimate', 'invoice'], true)) {
                throw new DomainException('Only estimates and invoices can be drafted; credit notes are raised against an invoice.');
            }
            $client = Client::query()->where('organization_id', $data['organization_id'])->whereKey($data['client_id'])->firstOrFail();
            $branch = Branch::query()->where('organization_id', $data['organization_id'])->whereKey($data['branch_id'])->firstOrFail();
            $this->support->authorizeAny($branch->organization_id, $branch->id, (int) $data['actor_id'], ['finance.invoices.manage']);
            if ($client->status !== 'active') {
                throw new DomainException('Documents can be drafted only for active clients.');
            }
            $workOrder = $this->workOrder($client, $branch, $data['work_order_id'] ?? null);
            $totals = Money::totalLines($data['lines']);
            $currency = $this->currency($data['organization_id']);
            $document = FinanceDocument::create([
                'organization_id' => $client->organization_id, 'branch_id' => $branch->id, 'client_id' => $client->id,
                'work_order_id' => $workOrder?->id, 'kind' => $kind, 'status' => 'draft', 'currency' => $currency,
                'subtotal_minor' => $totals['subtotal'], 'tax_minor' => $totals['tax'], 'total_minor' => $totals['total'],
                'settled_minor' => 0, 'balance_minor' => $kind === 'invoice' ? $totals['total'] : 0,
                'notes' => $data['notes'] ?? null, 'created_by' => $data['actor_id'],
                'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
            ]);
            $this->writeLines($document, $totals['lines']);
            $this->support->audit($document, $document->organization_id, $document->branch_id, (int) $data['actor_id'], 'finance.document.drafted', $data['idempotency_key'], ['kind' => $kind, 'total_minor' => $totals['total']]);

            return $document;
        }, 3);
    }

    /**
     * Replace the lines and notes of a draft.
     *
     * @param  array<string, mixed>  $data
     */
    public function revise(array $data): FinanceDocument
    {
        return DB::transaction(function () use ($data): FinanceDocument {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $document = $this->locked($data['organization_id'], $data['document_id']);
            $this->support->authorizeAny($document->organization_id, $document->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);
            if ($this->support->wasAudited($document, $document->organization_id, 'finance.document.revised', $data['idempotency_key'], $fingerprint)) {
                return $document;
            }
            if (! $document->isDraft()) {
                throw new DomainException('Only drafts can be revised. Issue a credit note or a new document for posted records.');
            }
            $totals = Money::totalLines($data['lines']);
            $document->lines()->get()->each->delete();
            $document->forceFill([
                'subtotal_minor' => $totals['subtotal'], 'tax_minor' => $totals['tax'], 'total_minor' => $totals['total'],
                'balance_minor' => $document->kind === 'invoice' ? $totals['total'] : 0, 'notes' => $data['notes'] ?? null,
            ])->save();
            $this->writeLines($document, $totals['lines']);
            $this->support->audit($document, $document->organization_id, $document->branch_id, (int) $data['actor_id'], 'finance.document.revised', $data['idempotency_key'], ['total_minor' => $totals['total'], 'request_fingerprint' => $fingerprint]);

            return $document->refresh();
        }, 3);
    }

    /**
     * Post a draft: assign the next sequential number and freeze it.
     *
     * @param  array<string, mixed>  $data
     */
    public function issue(array $data): FinanceDocument
    {
        return DB::transaction(function () use ($data): FinanceDocument {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $document = $this->locked($data['organization_id'], $data['document_id']);
            $this->support->authorizeAny($document->organization_id, $document->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);
            if ($this->support->wasAudited($document, $document->organization_id, 'finance.document.issued', $data['idempotency_key'], $fingerprint)) {
                return $document;
            }
            if (! $document->isDraft()) {
                throw new DomainException('This finance document has already left draft status.');
            }
            if ($document->total_minor <= 0 || $document->lines()->count() === 0) {
                throw new DomainException('A document must have at least one line and a positive total before it is issued.');
            }
            $issuedOn = isset($data['issued_on']) ? Carbon::parse((string) $data['issued_on'])->startOfDay() : Carbon::today();
            if ($issuedOn->greaterThan(Carbon::today())) {
                throw new DomainException('Documents cannot be issued with a future date.');
            }
            FinancePeriods::assertOpen($document->organization_id, $issuedOn, 'The issue date');
            $client = $document->client;
            $attributes = [
                'number' => FinanceNumbers::next($document->organization_id, $document->kind, $issuedOn),
                'status' => 'issued', 'issued_on' => $issuedOn, 'issued_at' => now(), 'issued_by' => $data['actor_id'],
            ];
            if ($document->kind === 'invoice') {
                $attributes['due_on'] = $issuedOn->copy()->addDays((int) $client->credit_terms_days);
                $attributes['balance_minor'] = $document->total_minor;
            } else {
                $attributes['valid_until'] = $issuedOn->copy()->addDays((int) config('naturepest.finance.estimate_validity_days', 30));
            }
            $document->forceFill($attributes)->save();
            $this->support->audit($document, $document->organization_id, $document->branch_id, (int) $data['actor_id'], 'finance.document.issued', $data['idempotency_key'], ['number' => $attributes['number'], 'total_minor' => $document->total_minor, 'request_fingerprint' => $fingerprint]);

            return $document->refresh();
        }, 3);
    }

    /**
     * Void a draft with a reason. Posted documents are never voided.
     *
     * @param  array<string, mixed>  $data
     */
    public function discard(array $data): FinanceDocument
    {
        return DB::transaction(function () use ($data): FinanceDocument {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $document = $this->locked($data['organization_id'], $data['document_id']);
            $this->support->authorizeAny($document->organization_id, $document->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);
            if ($this->support->wasAudited($document, $document->organization_id, 'finance.document.discarded', $data['idempotency_key'], $fingerprint)) {
                return $document;
            }
            if (! $document->isDraft()) {
                throw new DomainException('Issued documents cannot be voided; raise a credit note or decline the estimate.');
            }
            $document->forceFill(['status' => 'void', 'reason' => $data['reason'], 'closed_at' => now()])->save();
            $this->support->audit($document, $document->organization_id, $document->branch_id, (int) $data['actor_id'], 'finance.document.discarded', $data['idempotency_key'], ['reason' => $data['reason'], 'request_fingerprint' => $fingerprint]);

            return $document;
        }, 3);
    }

    /**
     * Mark an issued estimate as declined by the client.
     *
     * @param  array<string, mixed>  $data
     */
    public function decline(array $data): FinanceDocument
    {
        return DB::transaction(function () use ($data): FinanceDocument {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $document = $this->locked($data['organization_id'], $data['document_id']);
            $this->support->authorizeAny($document->organization_id, $document->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);
            if ($this->support->wasAudited($document, $document->organization_id, 'finance.estimate.declined', $data['idempotency_key'], $fingerprint)) {
                return $document;
            }
            if ($document->kind !== 'estimate' || $document->status !== 'issued') {
                throw new DomainException('Only issued estimates can be declined.');
            }
            FinanceDocument::allowProjectionUpdate(fn () => $document->forceFill(['status' => 'declined', 'reason' => $data['reason'], 'closed_at' => now()])->save());
            $this->support->audit($document, $document->organization_id, $document->branch_id, (int) $data['actor_id'], 'finance.estimate.declined', $data['idempotency_key'], ['reason' => $data['reason'], 'request_fingerprint' => $fingerprint]);

            return $document;
        }, 3);
    }

    /**
     * Convert an issued estimate into a draft invoice that keeps its lines.
     *
     * @param  array<string, mixed>  $data
     */
    public function convert(array $data): FinanceDocument
    {
        return DB::transaction(function () use ($data): FinanceDocument {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = $this->existing($data['organization_id'], $data['idempotency_key']);
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'estimate conversion');
                $this->support->authorizeAny($existing->organization_id, $existing->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);

                return $existing;
            }
            $estimate = $this->locked($data['organization_id'], $data['document_id']);
            $this->support->authorizeAny($estimate->organization_id, $estimate->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);
            if ($estimate->kind !== 'estimate' || $estimate->status !== 'issued') {
                throw new DomainException('Only issued estimates can be converted into invoices.');
            }
            $lines = $estimate->lines->map(fn (FinanceDocumentLine $line): array => [
                'description' => $line->description, 'quantity' => (string) $line->quantity, 'unit_code' => $line->unit_code,
                'unit_price_minor' => $line->unit_price_minor, 'tax_rate_bp' => $line->tax_rate_bp,
                'source_type' => $line->source_type, 'source_id' => $line->source_id,
            ])->all();
            $totals = Money::totalLines($lines);
            $invoice = FinanceDocument::create([
                'organization_id' => $estimate->organization_id, 'branch_id' => $estimate->branch_id, 'client_id' => $estimate->client_id,
                'work_order_id' => $estimate->work_order_id, 'reference_document_id' => $estimate->id, 'kind' => 'invoice', 'status' => 'draft',
                'currency' => $estimate->currency, 'subtotal_minor' => $totals['subtotal'], 'tax_minor' => $totals['tax'], 'total_minor' => $totals['total'],
                'settled_minor' => 0, 'balance_minor' => $totals['total'], 'notes' => $estimate->notes, 'created_by' => $data['actor_id'],
                'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
            ]);
            $this->writeLines($invoice, $totals['lines']);
            FinanceDocument::allowProjectionUpdate(fn () => $estimate->forceFill(['status' => 'converted', 'closed_at' => now()])->save());
            $this->support->audit($invoice, $invoice->organization_id, $invoice->branch_id, (int) $data['actor_id'], 'finance.estimate.converted', $data['idempotency_key'], ['estimate_id' => $estimate->id, 'estimate_number' => $estimate->number]);

            return $invoice;
        }, 3);
    }

    /**
     * Issue a credit note against a posted invoice. The invoice itself never changes;
     * its settlement projection is recomputed from the ledgers.
     *
     * @param  array<string, mixed>  $data
     */
    public function credit(array $data): FinanceDocument
    {
        return DB::transaction(function () use ($data): FinanceDocument {
            $this->support->lockOrganization($data['organization_id']);
            $fingerprint = $this->support->fingerprint($data);
            $existing = $this->existing($data['organization_id'], $data['idempotency_key']);
            if ($existing !== null) {
                $this->support->assertSameFingerprint($existing, $fingerprint, 'credit note');
                $this->support->authorizeAny($existing->organization_id, $existing->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);

                return $existing;
            }
            $invoice = $this->locked($data['organization_id'], $data['document_id']);
            $this->support->authorizeAny($invoice->organization_id, $invoice->branch_id, (int) $data['actor_id'], ['finance.invoices.manage']);
            if ($invoice->kind !== 'invoice' || ! in_array($invoice->status, FinanceDocument::POSTED_INVOICE_STATUSES, true)) {
                throw new DomainException('Credit notes can be raised only against issued invoices.');
            }
            $totals = Money::totalLines($data['lines']);
            $alreadyCredited = (int) $invoice->creditNotes()->sum('total_minor');
            if ($totals['total'] <= 0 || $invoice->total_minor < $totals['total'] + $alreadyCredited) {
                throw new DomainException('A credit note must be positive and credits may not exceed the invoice total.');
            }
            $issuedOn = Carbon::today();
            FinancePeriods::assertOpen($invoice->organization_id, $issuedOn, 'The credit note date');
            $creditNote = FinanceDocument::create([
                'organization_id' => $invoice->organization_id, 'branch_id' => $invoice->branch_id, 'client_id' => $invoice->client_id,
                'work_order_id' => $invoice->work_order_id, 'reference_document_id' => $invoice->id, 'kind' => 'credit_note', 'status' => 'draft',
                'currency' => $invoice->currency, 'subtotal_minor' => $totals['subtotal'], 'tax_minor' => $totals['tax'], 'total_minor' => $totals['total'],
                'settled_minor' => 0, 'balance_minor' => 0, 'reason' => $data['reason'], 'notes' => $data['notes'] ?? null,
                'number' => FinanceNumbers::next($invoice->organization_id, 'credit_note', $issuedOn), 'issued_on' => $issuedOn, 'issued_at' => now(),
                'issued_by' => $data['actor_id'], 'created_by' => $data['actor_id'],
                'idempotency_key' => $data['idempotency_key'], 'request_fingerprint' => $fingerprint,
            ]);
            $this->writeLines($creditNote, $totals['lines']);
            $creditNote->forceFill(['status' => 'issued'])->save();
            FinanceSettlement::recompute($invoice);
            $this->support->audit($creditNote, $creditNote->organization_id, $creditNote->branch_id, (int) $data['actor_id'], 'finance.credit_note.issued', $data['idempotency_key'], ['invoice_id' => $invoice->id, 'invoice_number' => $invoice->number, 'total_minor' => $totals['total'], 'reason' => $data['reason']]);

            return $creditNote;
        }, 3);
    }

    private function existing(string $organizationId, string $key): ?FinanceDocument
    {
        return FinanceDocument::query()->where('organization_id', $organizationId)->where('idempotency_key', $key)->first();
    }

    private function locked(string $organizationId, string $documentId): FinanceDocument
    {
        return FinanceDocument::query()->where('organization_id', $organizationId)->whereKey($documentId)->lockForUpdate()->firstOrFail();
    }

    private function workOrder(Client $client, Branch $branch, ?string $workOrderId): ?WorkOrder
    {
        if ($workOrderId === null || $workOrderId === '') {
            return null;
        }
        $order = WorkOrder::query()->where('organization_id', $client->organization_id)->whereKey($workOrderId)->with('appointment:id,client_id')->firstOrFail();
        if ($order->branch_id !== $branch->id || $order->appointment->client_id !== $client->id) {
            throw new DomainException('The work order must belong to the same client and branch as the document.');
        }

        return $order;
    }

    private function currency(string $organizationId): string
    {
        $currency = DB::table('organizations')->where('id', $organizationId)->value('currency');

        return is_string($currency) && $currency !== '' ? $currency : (string) config('naturepest.default_currency', 'INR');
    }

    /** @param list<array<string, mixed>> $lines */
    private function writeLines(FinanceDocument $document, array $lines): void
    {
        foreach ($lines as $line) {
            FinanceDocumentLine::create([...$line, 'organization_id' => $document->organization_id, 'finance_document_id' => $document->id]);
        }
    }
}
