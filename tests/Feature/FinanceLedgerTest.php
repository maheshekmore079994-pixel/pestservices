<?php

namespace Tests\Feature;

use App\Domain\Audit\Support\LedgerIntegrity;
use App\Domain\Finance\Actions\LockFinancePeriod;
use App\Domain\Finance\Actions\ManageExpenses;
use App\Domain\Finance\Actions\ManageFinanceDocuments;
use App\Domain\Finance\Actions\RecordPaymentEntry;
use App\Domain\Finance\Actions\SettleCash;
use App\Models\Appointment;
use App\Models\AuditEvent;
use App\Models\Branch;
use App\Models\Client;
use App\Models\FinanceDocument;
use App\Models\Organization;
use App\Models\PaymentEntry;
use App\Models\ServiceSite;
use App\Models\User;
use App\Models\WorkOrder;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\TestCase;

class FinanceLedgerTest extends TestCase
{
    use RefreshDatabase;

    public function test_estimate_converts_to_invoice_and_is_settled_by_sequential_receipts(): void
    {
        [$organization, $branch, $accountant, $technician, $client, , $manager] = $this->context();
        $documents = app(ManageFinanceDocuments::class);
        $payments = app(RecordPaymentEntry::class);

        $estimate = $documents->draft($this->draftData($organization, $branch, $client, $accountant, 'estimate', 'est-1'));
        $this->assertSame('draft', $estimate->status);
        $this->assertNull($estimate->number);
        $this->assertSame(118_000, $estimate->total_minor, '1000.00 x 1 at 18% tax = 1180.00 in paise.');

        $estimate = $documents->issue(['organization_id' => $organization->id, 'document_id' => $estimate->id, 'actor_id' => $accountant->id, 'idempotency_key' => 'issue-est-1']);
        $this->assertSame('issued', $estimate->status);
        $this->assertMatchesRegularExpression('/^EST\/\d{4}-\d{2}\/000001$/', (string) $estimate->number);

        $invoice = $documents->convert(['organization_id' => $organization->id, 'document_id' => $estimate->id, 'actor_id' => $accountant->id, 'idempotency_key' => 'convert-est-1']);
        $this->assertSame('converted', $estimate->fresh()->status);
        $this->assertSame('draft', $invoice->status);
        $this->assertSame($estimate->id, $invoice->reference_document_id);
        $this->assertSame(118_000, $invoice->total_minor);
        $this->assertSame($invoice->id, $documents->convert(['organization_id' => $organization->id, 'document_id' => $estimate->id, 'actor_id' => $accountant->id, 'idempotency_key' => 'convert-est-1'])->id, 'Replaying the conversion returns the same invoice.');

        $invoice = $documents->issue(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'idempotency_key' => 'issue-inv-1']);
        $this->assertMatchesRegularExpression('/^INV\/\d{4}-\d{2}\/000001$/', (string) $invoice->number);
        $this->assertSame(today()->addDays(30)->toDateString(), $invoice->due_on?->toDateString());
        $this->assertSame(118_000, $invoice->balance_minor);

        $second = $documents->issue(['organization_id' => $organization->id, 'document_id' => $documents->draft($this->draftData($organization, $branch, $client, $accountant, 'invoice', 'inv-2'))->id, 'actor_id' => $accountant->id, 'idempotency_key' => 'issue-inv-2']);
        $this->assertStringEndsWith('/000002', (string) $second->number, 'Invoice numbers are sequential and gap-free.');

        try {
            $invoice->lines->first()?->update(['description' => 'tampered']);
            $this->fail('Issued document lines must be frozen.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('frozen', $exception->getMessage());
        }
        try {
            $invoice->update(['total_minor' => 1]);
            $this->fail('Issued documents must be frozen.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('frozen', $exception->getMessage());
        }
        try {
            DB::table('finance_document_lines')->where('finance_document_id', $invoice->id)->update(['line_total_minor' => 1]);
            $this->fail('Posted document lines must be protected below the model layer.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('posted_finance_lines_immutable', $exception->getMessage());
        }

        $first = $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'amount_minor' => 50_000, 'method' => 'cash', 'idempotency_key' => 'pay-1']);
        $this->assertMatchesRegularExpression('/^RCT\/\d{4}-\d{2}\/000001$/', $first->receipt_number);
        $this->assertSame('partially_paid', $invoice->fresh()->status);
        $this->assertSame(68_000, $invoice->fresh()->balance_minor);
        $this->assertSame($first->id, $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'amount_minor' => 50_000, 'method' => 'cash', 'idempotency_key' => 'pay-1'])->id);
        $this->assertSame(1, PaymentEntry::count(), 'Idempotent replay does not duplicate the receipt.');

        try {
            $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'amount_minor' => 60_000, 'method' => 'cash', 'idempotency_key' => 'pay-1']);
            $this->fail('A reused idempotency key with a different payload must be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('different payment command', $exception->getMessage());
        }
        try {
            $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $technician->id, 'amount_minor' => 68_001, 'method' => 'upi', 'idempotency_key' => 'pay-over']);
            $this->fail('Overpayment must be refused.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('outstanding balance', $exception->getMessage());
        }

        $credit = $documents->credit(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'reason' => 'Agreed discount for repeat visit.', 'lines' => [['description' => 'Goodwill credit', 'quantity' => '1', 'unit_code' => 'each', 'unit_price_minor' => 18_000, 'tax_rate_bp' => 0]], 'idempotency_key' => 'cn-1']);
        $this->assertMatchesRegularExpression('/^CRN\/\d{4}-\d{2}\/000001$/', (string) $credit->number);
        $this->assertSame(50_000, $invoice->fresh()->balance_minor);
        try {
            $documents->credit(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'reason' => 'Too much credit.', 'lines' => [['description' => 'x', 'quantity' => '1', 'unit_code' => 'each', 'unit_price_minor' => 100_001, 'tax_rate_bp' => 0]], 'idempotency_key' => 'cn-over']);
            $this->fail('Credits beyond the invoice total must be refused.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('may not exceed the invoice total', $exception->getMessage());
        }

        $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'amount_minor' => 50_000, 'method' => 'bank_transfer', 'reference' => 'NEFT-1', 'idempotency_key' => 'pay-2']);
        $invoice->refresh();
        $this->assertSame('paid', $invoice->status);
        $this->assertSame(0, $invoice->balance_minor);
        $this->assertSame(118_000, $invoice->settled_minor);
        $this->assertNotNull($invoice->closed_at);

        try {
            $payments->refund(['organization_id' => $organization->id, 'payment_id' => $first->id, 'actor_id' => $accountant->id, 'amount_minor' => 10_000, 'reason' => 'Collected twice by mistake.', 'idempotency_key' => 'refund-self']);
            $this->fail('The collector must not approve their own refund.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('cannot approve its refund', $exception->getMessage());
        }
        $refund = $payments->refund(['organization_id' => $organization->id, 'payment_id' => $first->id, 'actor_id' => $manager->id, 'amount_minor' => 10_000, 'reason' => 'Collected twice by mistake.', 'idempotency_key' => 'refund-1']);
        $this->assertSame('refund', $refund->kind);
        $this->assertSame($first->id, $refund->reverses_payment_id);
        $this->assertMatchesRegularExpression('/^RFD\/\d{4}-\d{2}\/000001$/', $refund->receipt_number);
        $this->assertSame('partially_paid', $invoice->fresh()->status);
        $this->assertSame(10_000, $invoice->fresh()->balance_minor);
        try {
            $payments->refund(['organization_id' => $organization->id, 'payment_id' => $first->id, 'actor_id' => $manager->id, 'amount_minor' => 40_001, 'reason' => 'Over refund attempt.', 'idempotency_key' => 'refund-over']);
            $this->fail('Refunds beyond the payment must be refused.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('unrefunded amount', $exception->getMessage());
        }

        $this->assertSame(0, array_sum(LedgerIntegrity::violations()), 'Projections reconcile to the payment and credit ledgers.');
        $this->assertSame(1, AuditEvent::query()->where('action', 'finance.payment.refunded')->count());
        $this->assertSame(1, AuditEvent::query()->where('action', 'finance.credit_note.issued')->count());

        try {
            DB::table('payment_entries')->where('id', $first->id)->update(['amount_minor' => 1]);
            $this->fail('Payment entries must be protected by database triggers.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('ledger_immutable:payment_entries', $exception->getMessage());
        }
        $this->assertSame(50_000, PaymentEntry::query()->whereKey($first->id)->value('amount_minor'));
    }

    public function test_cash_declaration_and_settlement_are_separate_and_reasoned(): void
    {
        [$organization, $branch, $accountant, $technician, $client] = $this->context();
        $documents = app(ManageFinanceDocuments::class);
        $payments = app(RecordPaymentEntry::class);
        $cash = app(SettleCash::class);
        $invoice = $documents->issue(['organization_id' => $organization->id, 'document_id' => $documents->draft($this->draftData($organization, $branch, $client, $accountant, 'invoice', 'inv-cash'))->id, 'actor_id' => $accountant->id, 'idempotency_key' => 'issue-cash']);
        $cashReceipt = $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $technician->id, 'amount_minor' => 40_000, 'method' => 'cash', 'idempotency_key' => 'cash-1']);
        $upiReceipt = $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $technician->id, 'amount_minor' => 20_000, 'method' => 'upi', 'idempotency_key' => 'upi-1']);
        $officeCash = $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'amount_minor' => 10_000, 'method' => 'cash', 'idempotency_key' => 'cash-office']);

        try {
            $cash->declare(['organization_id' => $organization->id, 'actor_id' => $technician->id, 'payment_ids' => [$cashReceipt->id, $upiReceipt->id], 'declared_minor' => 60_000, 'idempotency_key' => 'declare-mixed']);
            $this->fail('Non-cash receipts cannot be declared as cash.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('not a cash payment', $exception->getMessage());
        }
        try {
            $cash->declare(['organization_id' => $organization->id, 'actor_id' => $technician->id, 'payment_ids' => [$officeCash->id], 'declared_minor' => 10_000, 'idempotency_key' => 'declare-foreign']);
            $this->fail('Only the collector can declare a receipt.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('collected by someone else', $exception->getMessage());
        }

        $declaration = $cash->declare(['organization_id' => $organization->id, 'actor_id' => $technician->id, 'payment_ids' => [$cashReceipt->id], 'declared_minor' => 39_500, 'note' => 'One 500 note missing from the pouch.', 'idempotency_key' => 'declare-1']);
        $this->assertSame(40_000, $declaration->expected_minor);
        $this->assertSame(39_500, $declaration->declared_minor);
        try {
            $cash->declare(['organization_id' => $organization->id, 'actor_id' => $technician->id, 'payment_ids' => [$cashReceipt->id], 'declared_minor' => 40_000, 'note' => 'Changed replay.', 'idempotency_key' => 'declare-1']);
            $this->fail('A changed cash-declaration replay must be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('different cash declaration', $exception->getMessage());
        }
        try {
            $cash->declare(['organization_id' => $organization->id, 'actor_id' => $technician->id, 'payment_ids' => [$cashReceipt->id], 'declared_minor' => 40_000, 'idempotency_key' => 'declare-again']);
            $this->fail('A receipt can be declared only once.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('already been declared', $exception->getMessage());
        }
        $ownDeclaration = $cash->declare(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'payment_ids' => [$officeCash->id], 'declared_minor' => 10_000, 'idempotency_key' => 'declare-office']);
        try {
            $cash->settle(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'declaration_id' => $ownDeclaration->id, 'counted_minor' => 10_000, 'idempotency_key' => 'settle-self']);
            $this->fail('The declarer cannot settle their own cash.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('cannot settle it', $exception->getMessage());
        }
        try {
            $cash->settle(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'declaration_id' => $declaration->id, 'counted_minor' => 39_500, 'idempotency_key' => 'settle-no-note']);
            $this->fail('A variance needs a note.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('explanatory note', $exception->getMessage());
        }
        $settlement = $cash->settle(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'declaration_id' => $declaration->id, 'counted_minor' => 39_500, 'note' => 'Short by 500; technician to make good.', 'idempotency_key' => 'settle-1']);
        $this->assertSame(-500, $settlement->variance_minor);
        try {
            $cash->settle(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'declaration_id' => $declaration->id, 'counted_minor' => 40_000, 'idempotency_key' => 'settle-2']);
            $this->fail('A declaration settles once.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('already been settled', $exception->getMessage());
        }
        $this->assertSame(0, array_sum(LedgerIntegrity::violations()));
        $this->assertSame(1, AuditEvent::query()->where('action', 'finance.cash.settled')->count());
    }

    public function test_expenses_need_independent_approval_and_period_locks_block_posting(): void
    {
        [$organization, $branch, $accountant, $technician, $client, , $manager] = $this->context();
        $expenses = app(ManageExpenses::class);
        $locks = app(LockFinancePeriod::class);
        $documents = app(ManageFinanceDocuments::class);
        $payments = app(RecordPaymentEntry::class);
        $lastMonth = today()->subMonthNoOverflow()->startOfMonth();

        $expense = $expenses->submit(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'actor_id' => $accountant->id, 'category' => 'fuel', 'description' => 'Diesel for site run', 'amount_minor' => 1_250_00, 'incurred_on' => $lastMonth->toDateString(), 'idempotency_key' => 'exp-1']);
        $this->assertSame('submitted', $expense->status);
        try {
            $expense->update(['amount_minor' => 1]);
            $this->fail('Submitted expenses cannot be edited.');
        } catch (LogicException) {
        }
        try {
            $expenses->decide(['organization_id' => $organization->id, 'expense_id' => $expense->id, 'actor_id' => $accountant->id, 'decision' => 'approved', 'reason' => 'Looks fine to me.', 'idempotency_key' => 'self-approve']);
            $this->fail('Submitter cannot approve their own expense.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('person who submitted it', $exception->getMessage());
        }

        $lock = $locks->handle(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'period_key' => $lastMonth->format('Y-m'), 'action' => 'locked', 'reason' => 'Month-end close completed.', 'idempotency_key' => 'lock-1']);
        $this->assertSame('locked', $lock->action);
        try {
            $locks->handle(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'period_key' => $lastMonth->format('Y-m'), 'action' => 'locked', 'reason' => 'Changed replay reason.', 'idempotency_key' => 'lock-1']);
            $this->fail('A changed period-lock replay must be rejected.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('different period-lock', $exception->getMessage());
        }
        try {
            $locks->handle(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'period_key' => today()->addMonth()->format('Y-m'), 'action' => 'locked', 'reason' => 'Trying the future.', 'idempotency_key' => 'lock-future']);
            $this->fail('Future periods cannot be locked.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('Future periods', $exception->getMessage());
        }
        try {
            $expenses->decide(['organization_id' => $organization->id, 'expense_id' => $expense->id, 'actor_id' => $manager->id, 'decision' => 'approved', 'reason' => 'Receipt verified.', 'idempotency_key' => 'approve-locked']);
            $this->fail('Decisions dated in a locked period must be blocked.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('locked accounting period', $exception->getMessage());
        }
        try {
            $expenses->submit(['organization_id' => $organization->id, 'branch_id' => $branch->id, 'actor_id' => $technician->id, 'category' => 'meals', 'description' => 'Late lunch', 'amount_minor' => 300_00, 'incurred_on' => $lastMonth->toDateString(), 'idempotency_key' => 'exp-locked']);
            $this->fail('Expenses in a locked period must be blocked.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('locked accounting period', $exception->getMessage());
        }
        $draft = $documents->draft($this->draftData($organization, $branch, $client, $accountant, 'invoice', 'inv-locked'));
        try {
            $documents->issue(['organization_id' => $organization->id, 'document_id' => $draft->id, 'actor_id' => $accountant->id, 'issued_on' => $lastMonth->toDateString(), 'idempotency_key' => 'issue-locked']);
            $this->fail('Issuing into a locked period must be blocked.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('locked accounting period', $exception->getMessage());
        }
        $invoice = $documents->issue(['organization_id' => $organization->id, 'document_id' => $draft->id, 'actor_id' => $accountant->id, 'idempotency_key' => 'issue-open']);
        try {
            $payments->receive(['organization_id' => $organization->id, 'document_id' => $invoice->id, 'actor_id' => $accountant->id, 'amount_minor' => 1_000, 'method' => 'cash', 'received_at' => $lastMonth->copy()->addDays(3)->toIso8601String(), 'idempotency_key' => 'pay-locked']);
            $this->fail('Payments dated in a locked period must be blocked.');
        } catch (DomainException $exception) {
            $this->assertStringContainsString('locked accounting period', $exception->getMessage());
        }

        $unlock = $locks->handle(['organization_id' => $organization->id, 'actor_id' => $accountant->id, 'period_key' => $lastMonth->format('Y-m'), 'action' => 'unlocked', 'reason' => 'Late fuel claim approved by the director.', 'idempotency_key' => 'unlock-1']);
        $this->assertSame('unlocked', $unlock->action);
        $decision = $expenses->decide(['organization_id' => $organization->id, 'expense_id' => $expense->id, 'actor_id' => $manager->id, 'decision' => 'approved', 'reason' => 'Receipt verified after reopening.', 'idempotency_key' => 'approve-1']);
        $this->assertSame('approved', $decision->decision);
        $this->assertSame('approved', $expense->fresh()->status);
        try {
            DB::table('expenses')->where('id', $expense->id)->update(['amount_minor' => 1]);
            $this->fail('Submitted expense evidence must be protected below the model layer.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('submitted_expense_immutable', $exception->getMessage());
        }
        $this->assertSame(2, AuditEvent::query()->whereIn('action', ['finance.period.locked', 'finance.period.unlocked'])->count());

        try {
            DB::table('finance_period_locks')->where('id', $lock->id)->delete();
            $this->fail('Period lock history must be protected.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('ledger_immutable:finance_period_locks', $exception->getMessage());
        }
        try {
            DB::table('expense_decisions')->where('id', $decision->id)->update(['decision' => 'rejected']);
            $this->fail('Expense decisions must be protected.');
        } catch (\Throwable $exception) {
            $this->assertStringContainsString('ledger_immutable:expense_decisions', $exception->getMessage());
        }
    }

    public function test_http_layer_enforces_permissions_and_renders_the_workspace(): void
    {
        [$organization, $branch, $accountant, $technician, $client, $viewer] = $this->context();
        $lines = [['description' => 'Quarterly service', 'quantity' => '1', 'unit_code' => 'visit', 'unit_price_minor' => 250_000, 'tax_rate_bp' => 1800]];
        $workOrderId = WorkOrder::query()->where('organization_id', $organization->id)->value('id');

        $this->actingAs($viewer)->post('/finance/documents', ['kind' => 'invoice', 'client_id' => $client->id, 'branch_id' => $branch->id, 'lines' => $lines, 'idempotency_key' => 'http-viewer'])->assertForbidden();
        $this->actingAs($technician)->post('/finance/documents', ['kind' => 'invoice', 'client_id' => $client->id, 'branch_id' => $branch->id, 'lines' => $lines, 'idempotency_key' => 'http-tech'])->assertForbidden();

        $this->actingAs($accountant)->from('/finance')->post('/finance/documents', ['kind' => 'invoice', 'client_id' => $client->id, 'branch_id' => $branch->id, 'work_order_id' => $workOrderId, 'lines' => $lines, 'idempotency_key' => 'http-inv'])->assertRedirect('/finance');
        $invoice = FinanceDocument::query()->where('idempotency_key', 'http-inv')->firstOrFail();
        $this->assertSame(295_000, $invoice->total_minor);
        $this->actingAs($accountant)->from('/finance')->post("/finance/documents/{$invoice->id}/issue", ['idempotency_key' => 'http-issue'])->assertRedirect('/finance');
        $this->assertSame('issued', $invoice->fresh()->status);
        $this->actingAs($accountant)->post("/finance/documents/{$invoice->id}/void", ['idempotency_key' => 'http-void'])->assertNotFound();

        $this->actingAs($technician)->from('/finance')->post("/finance/documents/{$invoice->id}/payments", ['amount_minor' => 100_000, 'method' => 'cash', 'idempotency_key' => 'http-pay'])->assertRedirect('/finance');
        $payment = PaymentEntry::query()->where('idempotency_key', 'http-pay')->firstOrFail();
        $this->actingAs($technician)->post("/finance/payments/{$payment->id}/refunds", ['amount_minor' => 1_000, 'reason' => 'Technician cannot refund.', 'idempotency_key' => 'http-refund-tech'])->assertForbidden();
        $this->actingAs($accountant)->from('/finance')->post("/finance/payments/{$payment->id}/refunds", ['amount_minor' => 100_001, 'reason' => 'Refund too large.', 'idempotency_key' => 'http-refund-big'])
            ->assertRedirect('/finance')->assertSessionHasErrors('refund');
        $this->actingAs($technician)->post('/finance/period-locks', ['period_key' => today()->format('Y-m'), 'action' => 'locked', 'reason' => 'Not allowed.', 'idempotency_key' => 'http-lock-tech'])->assertForbidden();

        $this->actingAs($technician)->from('/finance')->post('/finance/expenses', ['branch_id' => $branch->id, 'category' => 'travel', 'description' => 'Auto fare to site', 'amount_minor' => 18_000, 'incurred_on' => today()->toDateString(), 'idempotency_key' => 'http-exp'])->assertRedirect('/finance');
        $this->actingAs($viewer)->post('/finance/expenses', ['branch_id' => $branch->id, 'category' => 'travel', 'description' => 'Not allowed', 'amount_minor' => 1, 'incurred_on' => today()->toDateString(), 'idempotency_key' => 'http-exp-viewer'])->assertForbidden();

        $this->actingAs($accountant)->get('/finance')->assertOk()->assertInertia(fn ($page) => $page
            ->component('finance/index')
            ->where('currency', 'INR')
            ->where('summary.openInvoices', 1)
            ->where('summary.outstandingMinor', 195_000)
            ->where('summary.pendingExpenses', 1)
            ->where('can.manageDocuments', true)
            ->where('can.lockPeriods', true)
            ->has('documents', 1)
            ->has('payments', 1)
            ->has('expenses', 1)
            ->has('periods', 12));
        $this->actingAs($technician)->get('/finance')->assertOk()->assertInertia(fn ($page) => $page
            ->component('finance/index')
            ->where('can.manageDocuments', false)
            ->where('can.collect', true)
            ->has('options.undeclaredCash', 1));
        $this->actingAs($viewer)->get('/finance')->assertForbidden();
        $unassigned = app(ManageFinanceDocuments::class)->draft([
            ...$this->draftData($organization, $branch, $client, $accountant, 'invoice', 'unassigned-invoice'),
            'work_order_id' => null,
        ]);
        $unassigned = app(ManageFinanceDocuments::class)->issue([
            'organization_id' => $organization->id, 'document_id' => $unassigned->id, 'actor_id' => $accountant->id,
            'idempotency_key' => 'issue-unassigned-invoice',
        ]);
        $this->actingAs($technician)->from('/finance')->post("/finance/documents/{$unassigned->id}/payments", ['amount_minor' => 1_000, 'method' => 'cash', 'idempotency_key' => 'http-pay-unassigned'])
            ->assertRedirect('/finance')->assertSessionHasErrors('payment');
        $this->assertSame(0, array_sum(LedgerIntegrity::violations()));
    }

    /** @return array<string, mixed> */
    private function draftData(Organization $organization, Branch $branch, Client $client, User $actor, string $kind, string $key): array
    {
        return [
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id, 'actor_id' => $actor->id,
            'kind' => $kind, 'notes' => 'Quarterly contract', 'idempotency_key' => $key,
            'work_order_id' => WorkOrder::query()->where('organization_id', $organization->id)->where('branch_id', $branch->id)->value('id'),
            'lines' => [['description' => 'General pest control visit', 'quantity' => '1', 'unit_code' => 'visit', 'unit_price_minor' => 100_000, 'tax_rate_bp' => 1800]],
        ];
    }

    /** @return array{0: Organization, 1: Branch, 2: User, 3: User, 4: Client, 5: User, 6: User} */
    private function context(): array
    {
        $organization = Organization::create(['name' => 'Finance org '.uniqid(), 'slug' => 'fin-'.uniqid(), 'timezone' => 'Asia/Kolkata', 'currency' => 'INR']);
        $branch = Branch::create(['organization_id' => $organization->id, 'name' => 'Head office', 'code' => 'HO']);
        $accountant = $this->member($organization, $branch, 'accountant', ['finance.view', 'finance.invoices.manage', 'finance.payments.manage', 'finance.payments.collect', 'finance.expenses.manage', 'finance.expenses.submit', 'finance.cash.settle', 'finance.periods.lock']);
        $technician = $this->member($organization, $branch, 'technician', ['finance.payments.collect', 'finance.expenses.submit']);
        $viewer = $this->member($organization, $branch, 'sales', ['clients.view']);
        $manager = $this->member($organization, $branch, 'branch_manager', ['finance.view', 'finance.invoices.manage', 'finance.payments.manage', 'finance.expenses.manage', 'finance.cash.settle']);
        $client = Client::create(['organization_id' => $organization->id, 'name' => 'GreenLeaf Foods', 'code' => 'GLF', 'type' => 'commercial', 'status' => 'active', 'credit_terms_days' => 30]);
        $site = ServiceSite::create([
            'organization_id' => $organization->id, 'client_id' => $client->id, 'branch_id' => $branch->id,
            'name' => 'Finance test site', 'code' => 'FIN-SITE', 'address_line_1' => '1 Test Road', 'city' => 'Mumbai', 'status' => 'active',
        ]);
        $appointment = Appointment::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'client_id' => $client->id,
            'service_site_id' => $site->id, 'appointment_number' => 'APT-FIN-'.uniqid(), 'status' => 'scheduled',
            'scheduled_start' => now()->addDay(), 'scheduled_end' => now()->addDay()->addHour(), 'timezone' => 'Asia/Kolkata',
            'service_type' => 'General pest control', 'priority' => 'normal', 'assigned_to' => $technician->id,
        ]);
        WorkOrder::create([
            'organization_id' => $organization->id, 'branch_id' => $branch->id, 'appointment_id' => $appointment->id,
            'work_order_number' => 'WO-FIN-'.uniqid(), 'status' => 'issued', 'primary_technician_id' => $technician->id,
            'document_mode' => 'digital', 'required_document_types' => [], 'appointment_snapshot' => ['client_id' => $client->id],
            'snapshot_hash' => hash('sha256', $appointment->id), 'created_by' => $accountant->id, 'issued_at' => now(),
        ]);

        return [$organization, $branch, $accountant, $technician, $client, $viewer, $manager];
    }

    /** @param list<string> $permissions */
    private function member(Organization $organization, Branch $branch, string $role, array $permissions): User
    {
        $user = User::factory()->create(['current_organization_id' => $organization->id]);
        $organization->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR), 'status' => 'active', 'joined_at' => now()]);
        $branch->users()->attach($user, ['role' => $role, 'permissions' => json_encode($permissions, JSON_THROW_ON_ERROR)]);

        return $user;
    }
}
