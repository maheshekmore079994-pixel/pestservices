<?php

namespace App\Http\Controllers;

use App\Domain\Finance\Actions\LockFinancePeriod;
use App\Domain\Finance\Actions\ManageExpenses;
use App\Domain\Finance\Actions\ManageFinanceDocuments;
use App\Domain\Finance\Actions\RecordPaymentEntry;
use App\Domain\Finance\Actions\SettleCash;
use App\Domain\Finance\Support\FinancePeriods;
use App\Http\Requests\Finance\CreditNoteRequest;
use App\Http\Requests\Finance\DecideExpenseRequest;
use App\Http\Requests\Finance\DeclareCashRequest;
use App\Http\Requests\Finance\FinanceDocumentRequest;
use App\Http\Requests\Finance\FinanceDocumentTransitionRequest;
use App\Http\Requests\Finance\LockPeriodRequest;
use App\Http\Requests\Finance\ReceivePaymentRequest;
use App\Http\Requests\Finance\RefundPaymentRequest;
use App\Http\Requests\Finance\SettleCashRequest;
use App\Http\Requests\Finance\SubmitExpenseRequest;
use App\Models\CashDeclaration;
use App\Models\Client;
use App\Models\Expense;
use App\Models\FinanceDocument;
use App\Models\FinanceDocumentLine;
use App\Models\FinancePeriodLock;
use App\Models\PaymentEntry;
use App\Models\User;
use App\Models\WorkOrder;
use App\Support\OrganizationAccess;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class FinanceController extends Controller
{
    public function index(Request $request, OrganizationAccess $access): Response
    {
        /** @var User $user */
        $user = $request->user();
        abort_unless($access->allows($user, 'finance.view') || $access->allows($user, 'finance.payments.collect') || $access->allows($user, 'finance.expenses.submit'), 403);
        $organizationId = $access->currentOrganizationId($user);
        $branchIds = $access->allowedBranchIds($user);
        $filters = $request->validate([
            'kind' => ['nullable', Rule::in(['all', 'estimate', 'invoice', 'credit_note'])],
            'search' => ['nullable', 'string', 'max:120'],
        ]);
        $kind = (string) ($filters['kind'] ?? 'all');
        $search = trim((string) ($filters['search'] ?? ''));
        $canView = $access->allows($user, 'finance.view');
        $fieldOnly = ! $canView;
        $currency = (string) (DB::table('organizations')->where('id', $organizationId)->value('currency') ?? config('naturepest.default_currency'));
        $today = Carbon::today();
        $monthStart = $today->copy()->startOfMonth();

        $documentScope = FinanceDocument::query()
            ->where('organization_id', $organizationId)
            ->whereIn('branch_id', $branchIds)
            ->when($fieldOnly, fn ($query) => $query
                ->whereNotNull('work_order_id')
                ->whereHas('workOrder', fn ($workOrders) => $workOrders->where('primary_technician_id', $user->id)));
        $documents = (clone $documentScope)
            ->when($kind !== 'all', fn ($query) => $query->where('kind', $kind))
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('number', 'like', "%{$search}%")
                ->orWhereHas('client', fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('code', 'like', "%{$search}%"))
                ->orWhereHas('workOrder', fn ($query) => $query->where('work_order_number', 'like', "%{$search}%"))))
            ->when($fieldOnly, fn ($query) => $query->where('kind', 'invoice')->whereIn('status', FinanceDocument::OPEN_INVOICE_STATUSES))
            ->with(['client:id,code,name,credit_terms_days', 'branch:id,code,name', 'workOrder:id,work_order_number', 'reference:id,kind,number', 'creator:id,name', 'issuer:id,name', 'lines', 'payments.receiver:id,name', 'creditNotes:id,number,total_minor,reference_document_id,issued_on,reason'])
            ->orderByRaw("case status when 'draft' then 0 when 'issued' then 1 when 'partially_paid' then 1 else 2 end")
            ->orderByDesc('created_at')
            ->limit(80)
            ->get();

        $paymentScope = PaymentEntry::query()->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds)
            ->when($fieldOnly, fn ($query) => $query->where('received_by', $user->id));
        $payments = (clone $paymentScope)->with(['document:id,number,kind,client_id', 'document.client:id,name', 'receiver:id,name', 'reverses:id,receipt_number', 'refunds:id,reverses_payment_id,amount_minor', 'cashDeclaration:id,payment_entry_id,cash_declaration_id'])
            ->orderByDesc('received_at')->limit(80)->get();

        $declarations = CashDeclaration::query()->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds)
            ->when($fieldOnly, fn ($query) => $query->where('declared_by', $user->id))
            ->with(['declarer:id,name', 'branch:id,code,name', 'settlement.settler:id,name', 'payments.payment:id,receipt_number,amount_minor'])
            ->orderByDesc('declared_at')->limit(40)->get();

        $expenses = Expense::query()->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds)
            ->when($fieldOnly, fn ($query) => $query->where('submitted_by', $user->id))
            ->with(['submitter:id,name', 'branch:id,code,name', 'workOrder:id,work_order_number', 'decision.decider:id,name'])
            ->orderByRaw("case status when 'submitted' then 0 else 1 end")->orderByDesc('incurred_on')->limit(80)->get();

        $openInvoices = (clone $documentScope)->where('kind', 'invoice')->whereIn('status', FinanceDocument::OPEN_INVOICE_STATUSES);
        $summary = [
            'outstandingMinor' => (int) (clone $openInvoices)->sum('balance_minor'),
            'openInvoices' => (clone $openInvoices)->count(),
            'overdueMinor' => (int) (clone $openInvoices)->whereDate('due_on', '<', $today)->sum('balance_minor'),
            'overdueCount' => (clone $openInvoices)->whereDate('due_on', '<', $today)->count(),
            'collectedMonthMinor' => (int) (clone $paymentScope)->where('kind', 'payment')->where('received_at', '>=', $monthStart)->sum('amount_minor'),
            'refundedMonthMinor' => (int) (clone $paymentScope)->where('kind', 'refund')->where('received_at', '>=', $monthStart)->sum('amount_minor'),
            'drafts' => (clone $documentScope)->where('status', 'draft')->count(),
            'pendingExpenses' => (clone $expenses)->where('status', 'submitted')->count(),
            'pendingExpenseMinor' => (int) (clone $expenses)->where('status', 'submitted')->sum('amount_minor'),
            'unsettledDeclarations' => $declarations->filter(fn (CashDeclaration $declaration) => $declaration->settlement === null)->count(),
            'undeclaredCashMinor' => (int) (clone $paymentScope)->where('kind', 'payment')->where('method', 'cash')->whereDoesntHave('cashDeclaration')->sum('amount_minor'),
        ];

        $periods = [];
        for ($offset = 0; $offset < 12; $offset++) {
            $month = $monthStart->copy()->subMonths($offset);
            $latest = FinancePeriodLock::query()->where('organization_id', $organizationId)->where('period_key', $month->format('Y-m'))
                ->with('actor:id,name')->orderByDesc('occurred_at')->orderByDesc('id')->first();
            $periods[] = [
                'key' => $month->format('Y-m'), 'label' => $month->format('M Y'), 'locked' => $latest?->action === 'locked',
                'lastEvent' => $latest === null ? null : ['action' => $latest->action, 'actor' => $latest->actor->name, 'reason' => $latest->reason, 'occurredAt' => $latest->occurred_at->toIso8601String()],
                'activity' => [
                    'invoices' => (clone $documentScope)->where('kind', 'invoice')->where('status', '<>', 'draft')->whereBetween('issued_on', [$month, $month->copy()->endOfMonth()])->count(),
                    'payments' => (clone $paymentScope)->whereBetween('received_at', [$month, $month->copy()->endOfMonth()])->count(),
                ],
            ];
        }

        $canManageDocuments = $access->allows($user, 'finance.invoices.manage');
        $canCollect = $access->allows($user, 'finance.payments.manage') || $access->allows($user, 'finance.payments.collect');
        $canSubmitExpense = $access->allows($user, 'finance.expenses.submit') || $access->allows($user, 'finance.expenses.manage');
        $options = [
            'branches' => DB::table('branches')->where('organization_id', $organizationId)->whereIn('id', $branchIds)->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name']),
            'clients' => $canManageDocuments ? Client::query()->where('organization_id', $organizationId)->where('status', 'active')->orderBy('name')->limit(300)->get(['id', 'code', 'name', 'credit_terms_days'])->map(fn (Client $client) => ['id' => $client->id, 'code' => $client->code, 'name' => $client->name, 'creditTermsDays' => $client->credit_terms_days])->values() : [],
            'workOrders' => ($canManageDocuments || $canSubmitExpense) ? WorkOrder::query()->where('organization_id', $organizationId)->whereIn('branch_id', $branchIds)
                ->when($fieldOnly, fn ($query) => $query->where('primary_technician_id', $user->id))
                ->with('appointment:id,client_id')->orderByDesc('created_at')->limit(200)->get(['id', 'work_order_number', 'branch_id', 'appointment_id', 'status'])
                ->map(fn (WorkOrder $order) => ['id' => $order->id, 'number' => $order->work_order_number, 'branchId' => $order->branch_id, 'clientId' => $order->appointment->client_id, 'status' => $order->status])->values() : [],
            'categories' => Expense::CATEGORIES,
            'methods' => PaymentEntry::METHODS,
            'undeclaredCash' => $canCollect ? PaymentEntry::query()->where('organization_id', $organizationId)->where('kind', 'payment')->where('method', 'cash')
                ->where('received_by', $user->id)->whereDoesntHave('cashDeclaration')->with('document:id,number')->orderBy('received_at')->get()
                ->map(fn (PaymentEntry $entry) => ['id' => $entry->id, 'receiptNumber' => $entry->receipt_number, 'amountMinor' => $entry->amount_minor, 'branchId' => $entry->branch_id, 'invoiceNumber' => $entry->document->number, 'receivedAt' => $entry->received_at->toIso8601String()])->values() : [],
        ];

        return Inertia::render('finance/index', [
            'currency' => $currency,
            'summary' => $summary,
            'documents' => $documents->map(fn (FinanceDocument $document) => $this->documentRow($document))->values(),
            'payments' => $payments->map(fn (PaymentEntry $entry) => $this->paymentRow($entry))->values(),
            'cashDeclarations' => $declarations->map(fn (CashDeclaration $declaration) => $this->declarationRow($declaration))->values(),
            'expenses' => $expenses->map(fn (Expense $expense) => $this->expenseRow($expense))->values(),
            'periods' => $periods,
            'filters' => ['kind' => $kind, 'search' => $search],
            'options' => $options,
            'can' => [
                'view' => $canView,
                'manageDocuments' => $canManageDocuments,
                'collect' => $canCollect,
                'refund' => $access->allows($user, 'finance.payments.manage'),
                'settleCash' => $access->allows($user, 'finance.cash.settle'),
                'submitExpense' => $canSubmitExpense,
                'decideExpense' => $access->allows($user, 'finance.expenses.manage'),
                'lockPeriods' => $access->allows($user, 'finance.periods.lock'),
            ],
            'viewer' => ['id' => $user->id, 'name' => $user->name],
        ]);
    }

    public function storeDocument(FinanceDocumentRequest $request, ManageFinanceDocuments $action): RedirectResponse
    {
        $data = $request->validated();
        if (! isset($data['kind'], $data['client_id'], $data['branch_id'])) {
            throw ValidationException::withMessages(['document' => __('Choose the document kind, client, and branch.')]);
        }

        return $this->run(fn () => $action->draft([...$data, 'organization_id' => $request->organizationId(), 'actor_id' => (int) $request->user()->id]), 'document', __('Draft saved. Issue it to assign a sequential number.'));
    }

    public function updateDocument(FinanceDocumentRequest $request, string $document, ManageFinanceDocuments $action): RedirectResponse
    {
        return $this->run(fn () => $action->revise([...$request->validated(), 'organization_id' => $request->organizationId(), 'document_id' => $document, 'actor_id' => (int) $request->user()->id]), 'document', __('Draft revised.'));
    }

    public function transitionDocument(FinanceDocumentTransitionRequest $request, string $document, string $transition, ManageFinanceDocuments $action): RedirectResponse
    {
        $payload = [...$request->validated(), 'organization_id' => $request->organizationId(), 'document_id' => $document, 'actor_id' => (int) $request->user()->id];
        [$callback, $message] = match ($transition) {
            'issue' => [fn () => $action->issue($payload), __('Document issued with a sequential number.')],
            'discard' => [fn () => $action->discard($payload), __('Draft discarded.')],
            'decline' => [fn () => $action->decline($payload), __('Estimate marked as declined.')],
            'convert' => [fn () => $action->convert($payload), __('Invoice draft created from the estimate.')],
            default => abort(404),
        };

        return $this->run($callback, 'document', $message);
    }

    public function creditDocument(CreditNoteRequest $request, string $document, ManageFinanceDocuments $action): RedirectResponse
    {
        return $this->run(fn () => $action->credit([...$request->validated(), 'organization_id' => $request->organizationId(), 'document_id' => $document, 'actor_id' => (int) $request->user()->id]), 'credit', __('Credit note issued against the invoice.'));
    }

    public function storePayment(ReceivePaymentRequest $request, string $document, RecordPaymentEntry $action): RedirectResponse
    {
        return $this->run(fn () => $action->receive([...$request->validated(), 'organization_id' => $request->organizationId(), 'document_id' => $document, 'actor_id' => (int) $request->user()->id]), 'payment', __('Payment recorded with a sequential receipt.'));
    }

    public function refundPayment(RefundPaymentRequest $request, string $payment, RecordPaymentEntry $action): RedirectResponse
    {
        return $this->run(fn () => $action->refund([...$request->validated(), 'organization_id' => $request->organizationId(), 'payment_id' => $payment, 'actor_id' => (int) $request->user()->id]), 'refund', __('Refund recorded and linked to the original receipt.'));
    }

    public function declareCash(DeclareCashRequest $request, SettleCash $action): RedirectResponse
    {
        return $this->run(fn () => $action->declare([...$request->validated(), 'organization_id' => $request->organizationId(), 'actor_id' => (int) $request->user()->id]), 'cash', __('Cash declared. A cashier must count and settle it.'));
    }

    public function settleCash(SettleCashRequest $request, string $declaration, SettleCash $action): RedirectResponse
    {
        return $this->run(fn () => $action->settle([...$request->validated(), 'organization_id' => $request->organizationId(), 'declaration_id' => $declaration, 'actor_id' => (int) $request->user()->id]), 'settlement', __('Cash settlement recorded.'));
    }

    public function storeExpense(SubmitExpenseRequest $request, ManageExpenses $action): RedirectResponse
    {
        return $this->run(fn () => $action->submit([...$request->validated(), 'organization_id' => $request->organizationId(), 'actor_id' => (int) $request->user()->id]), 'expense', __('Expense submitted for approval.'));
    }

    public function decideExpense(DecideExpenseRequest $request, string $expense, ManageExpenses $action): RedirectResponse
    {
        return $this->run(fn () => $action->decide([...$request->validated(), 'organization_id' => $request->organizationId(), 'expense_id' => $expense, 'actor_id' => (int) $request->user()->id]), 'expense_decision', __('Expense decision recorded.'));
    }

    public function lockPeriod(LockPeriodRequest $request, LockFinancePeriod $action): RedirectResponse
    {
        return $this->run(fn () => $action->handle([...$request->validated(), 'organization_id' => $request->organizationId(), 'actor_id' => (int) $request->user()->id]), 'period', __('Accounting period updated.'));
    }

    private function run(callable $callback, string $field, string $message): RedirectResponse
    {
        try {
            $callback();
        } catch (DomainException $exception) {
            throw ValidationException::withMessages([$field => $exception->getMessage()]);
        }
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /** @return array<string, mixed> */
    private function documentRow(FinanceDocument $document): array
    {
        return [
            'id' => $document->id, 'kind' => $document->kind, 'number' => $document->number, 'status' => $document->status,
            'currency' => $document->currency, 'subtotalMinor' => $document->subtotal_minor, 'taxMinor' => $document->tax_minor,
            'totalMinor' => $document->total_minor, 'settledMinor' => $document->settled_minor, 'balanceMinor' => $document->balance_minor,
            'notes' => $document->notes, 'reason' => $document->reason,
            'issuedOn' => $document->issued_on?->toDateString(), 'dueOn' => $document->due_on?->toDateString(), 'validUntil' => $document->valid_until?->toDateString(),
            'overdue' => $document->kind === 'invoice' && in_array($document->status, FinanceDocument::OPEN_INVOICE_STATUSES, true) && $document->due_on !== null && $document->due_on->lessThan(Carbon::today()),
            'periodLocked' => $document->issued_on !== null && FinancePeriods::isLocked($document->organization_id, $document->issued_on),
            'createdAt' => $document->created_at->toIso8601String(), 'createdBy' => $document->creator->name, 'issuedBy' => $document->issuer?->name,
            'client' => ['id' => $document->client->id, 'code' => $document->client->code, 'name' => $document->client->name],
            'branch' => ['id' => $document->branch->id, 'code' => $document->branch->code, 'name' => $document->branch->name],
            'workOrder' => $document->workOrder === null ? null : ['id' => $document->workOrder->id, 'number' => $document->workOrder->work_order_number],
            'reference' => $document->reference === null ? null : ['id' => $document->reference->id, 'kind' => $document->reference->kind, 'number' => $document->reference->number],
            'lines' => $document->lines->map(fn (FinanceDocumentLine $line) => [
                'id' => $line->id, 'description' => $line->description, 'quantity' => (string) $line->quantity, 'unitCode' => $line->unit_code,
                'unitPriceMinor' => $line->unit_price_minor, 'taxRateBp' => $line->tax_rate_bp, 'lineTotalMinor' => $line->line_total_minor,
            ])->values(),
            'payments' => $document->payments->map(fn (PaymentEntry $entry) => [
                'id' => $entry->id, 'kind' => $entry->kind, 'receiptNumber' => $entry->receipt_number, 'amountMinor' => $entry->amount_minor,
                'method' => $entry->method, 'receivedAt' => $entry->received_at->toIso8601String(), 'receivedBy' => $entry->receiver->name,
            ])->values(),
            'creditNotes' => $document->creditNotes->map(fn (FinanceDocument $note) => ['id' => $note->id, 'number' => $note->number, 'totalMinor' => $note->total_minor, 'issuedOn' => $note->issued_on?->toDateString(), 'reason' => $note->reason])->values(),
        ];
    }

    /** @return array<string, mixed> */
    private function paymentRow(PaymentEntry $entry): array
    {
        return [
            'id' => $entry->id, 'kind' => $entry->kind, 'receiptNumber' => $entry->receipt_number, 'amountMinor' => $entry->amount_minor,
            'currency' => $entry->currency, 'method' => $entry->method, 'reference' => $entry->reference, 'reason' => $entry->reason,
            'receivedAt' => $entry->received_at->toIso8601String(), 'receivedBy' => ['id' => $entry->receiver->id, 'name' => $entry->receiver->name],
            'invoice' => ['id' => $entry->document->id, 'number' => $entry->document->number, 'client' => $entry->document->client->name],
            'reverses' => $entry->reverses === null ? null : ['id' => $entry->reverses->id, 'receiptNumber' => $entry->reverses->receipt_number],
            'refundedMinor' => (int) $entry->refunds->sum('amount_minor'),
            'declared' => $entry->cashDeclaration !== null,
        ];
    }

    /** @return array<string, mixed> */
    private function declarationRow(CashDeclaration $declaration): array
    {
        return [
            'id' => $declaration->id, 'expectedMinor' => $declaration->expected_minor, 'declaredMinor' => $declaration->declared_minor,
            'currency' => $declaration->currency, 'paymentCount' => $declaration->payment_count, 'note' => $declaration->note,
            'declaredAt' => $declaration->declared_at->toIso8601String(), 'declaredBy' => ['id' => $declaration->declarer->id, 'name' => $declaration->declarer->name],
            'branch' => ['code' => $declaration->branch->code, 'name' => $declaration->branch->name],
            'receipts' => $declaration->payments->map(fn ($link) => ['receiptNumber' => $link->payment->receipt_number, 'amountMinor' => $link->payment->amount_minor])->values(),
            'settlement' => $declaration->settlement === null ? null : [
                'countedMinor' => $declaration->settlement->counted_minor, 'varianceMinor' => $declaration->settlement->variance_minor,
                'note' => $declaration->settlement->note, 'settledAt' => $declaration->settlement->settled_at->toIso8601String(), 'settledBy' => $declaration->settlement->settler->name,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function expenseRow(Expense $expense): array
    {
        return [
            'id' => $expense->id, 'category' => $expense->category, 'description' => $expense->description, 'amountMinor' => $expense->amount_minor,
            'currency' => $expense->currency, 'incurredOn' => $expense->incurred_on->toDateString(), 'status' => $expense->status,
            'submittedBy' => ['id' => $expense->submitter->id, 'name' => $expense->submitter->name], 'branch' => ['code' => $expense->branch->code, 'name' => $expense->branch->name],
            'workOrder' => $expense->workOrder === null ? null : ['id' => $expense->workOrder->id, 'number' => $expense->workOrder->work_order_number],
            'decision' => $expense->decision === null ? null : ['decision' => $expense->decision->decision, 'reason' => $expense->decision->reason, 'decidedBy' => $expense->decision->decider->name, 'decidedAt' => $expense->decision->decided_at->toIso8601String()],
        ];
    }
}
