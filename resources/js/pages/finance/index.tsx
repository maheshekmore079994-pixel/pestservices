import { Head, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowRightLeft,
    Banknote,
    CalendarCheck2,
    CheckCircle2,
    CircleDashed,
    FilePlus2,
    FileText,
    Landmark,
    Lock,
    LockOpen,
    MoreHorizontal,
    Plus,
    Receipt,
    ReceiptText,
    Search,
    ShieldCheck,
    Trash2,
    Undo2,
    Wallet,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';

type Line = {
    id?: string;
    description: string;
    quantity: string;
    unitCode: string;
    unitPriceMinor: number;
    taxRateBp: number;
    lineTotalMinor?: number;
};
type DocumentRow = {
    id: string;
    kind: 'estimate' | 'invoice' | 'credit_note';
    number: string | null;
    status: string;
    currency: string;
    subtotalMinor: number;
    taxMinor: number;
    totalMinor: number;
    settledMinor: number;
    balanceMinor: number;
    notes: string | null;
    reason: string | null;
    issuedOn: string | null;
    dueOn: string | null;
    validUntil: string | null;
    overdue: boolean;
    periodLocked: boolean;
    createdAt: string;
    createdBy: string;
    issuedBy: string | null;
    client: { id: string; code: string; name: string };
    branch: { id: string; code: string; name: string };
    workOrder: { id: string; number: string } | null;
    reference: { id: string; kind: string; number: string | null } | null;
    lines: Line[];
    payments: {
        id: string;
        kind: string;
        receiptNumber: string;
        amountMinor: number;
        method: string;
        receivedAt: string;
        receivedBy: string;
    }[];
    creditNotes: {
        id: string;
        number: string | null;
        totalMinor: number;
        issuedOn: string | null;
        reason: string | null;
    }[];
};
type PaymentRow = {
    id: string;
    kind: 'payment' | 'refund';
    receiptNumber: string;
    amountMinor: number;
    currency: string;
    method: string;
    reference: string | null;
    reason: string | null;
    receivedAt: string;
    receivedBy: { id: number; name: string };
    invoice: { id: string; number: string | null; client: string };
    reverses: { id: string; receiptNumber: string } | null;
    refundedMinor: number;
    declared: boolean;
};
type DeclarationRow = {
    id: string;
    expectedMinor: number;
    declaredMinor: number;
    currency: string;
    paymentCount: number;
    note: string | null;
    declaredAt: string;
    declaredBy: { id: number; name: string };
    branch: { code: string; name: string };
    receipts: { receiptNumber: string; amountMinor: number }[];
    settlement: {
        countedMinor: number;
        varianceMinor: number;
        note: string | null;
        settledAt: string;
        settledBy: string;
    } | null;
};
type ExpenseRow = {
    id: string;
    category: string;
    description: string;
    amountMinor: number;
    currency: string;
    incurredOn: string;
    status: string;
    submittedBy: { id: number; name: string };
    branch: { code: string; name: string };
    workOrder: { id: string; number: string } | null;
    decision: {
        decision: string;
        reason: string;
        decidedBy: string;
        decidedAt: string;
    } | null;
};
type PeriodRow = {
    key: string;
    label: string;
    locked: boolean;
    lastEvent: {
        action: string;
        actor: string;
        reason: string;
        occurredAt: string;
    } | null;
    activity: { invoices: number; payments: number };
};
type Props = {
    currency: string;
    summary: {
        outstandingMinor: number;
        openInvoices: number;
        overdueMinor: number;
        overdueCount: number;
        collectedMonthMinor: number;
        refundedMonthMinor: number;
        drafts: number;
        pendingExpenses: number;
        pendingExpenseMinor: number;
        unsettledDeclarations: number;
        undeclaredCashMinor: number;
    };
    documents: DocumentRow[];
    payments: PaymentRow[];
    cashDeclarations: DeclarationRow[];
    expenses: ExpenseRow[];
    periods: PeriodRow[];
    filters: { kind: string; search: string };
    options: {
        branches: { id: string; code: string; name: string }[];
        clients: {
            id: string;
            code: string;
            name: string;
            creditTermsDays: number;
        }[];
        workOrders: {
            id: string;
            number: string;
            branchId: string;
            clientId: string;
            status: string;
        }[];
        categories: string[];
        methods: string[];
        undeclaredCash: {
            id: string;
            receiptNumber: string;
            amountMinor: number;
            branchId: string;
            invoiceNumber: string | null;
            receivedAt: string;
        }[];
    };
    can: {
        view: boolean;
        manageDocuments: boolean;
        collect: boolean;
        refund: boolean;
        settleCash: boolean;
        submitExpense: boolean;
        decideExpense: boolean;
        lockPeriods: boolean;
    };
    viewer: { id: number; name: string };
};

const kindLabels: Record<string, string> = {
    estimate: 'Estimate',
    invoice: 'Invoice',
    credit_note: 'Credit note',
};
const statusTone: Record<string, string> = {
    draft: 'bg-muted text-muted-foreground',
    issued: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    partially_paid: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    paid: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    credited: 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
    converted: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    declined: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    void: 'bg-muted text-muted-foreground line-through',
    submitted: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    approved: 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300',
    rejected: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
};

function readable(value: string): string {
    return value.replaceAll('_', ' ');
}

function money(minor: number, currency: string): string {
    return new Intl.NumberFormat(undefined, {
        style: 'currency',
        currency,
        maximumFractionDigits: 2,
    }).format(minor / 100);
}

function toMinor(major: string): number {
    const parsed = Number.parseFloat(major.replace(/[^0-9.-]/g, ''));
    return Number.isFinite(parsed) ? Math.round(parsed * 100) : 0;
}

function fromMinor(minor: number): string {
    return (minor / 100).toFixed(2);
}

function formatDate(value: string | null): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(
        new Date(value.length === 10 ? `${value}T00:00:00` : value),
    );
}

function formatDateTime(value: string | null): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function useCommand() {
    const key = useRef(crypto.randomUUID());
    const busy = useRef(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const reset = () => {
        if (!busy.current) key.current = crypto.randomUUID();
        setError(null);
    };
    const send = (
        method: 'post' | 'put',
        url: string,
        data: Record<string, unknown>,
        done?: () => void,
    ) => {
        if (busy.current) return;
        busy.current = true;
        setProcessing(true);
        setError(null);
        router[method](
            url,
            { ...data, idempotency_key: key.current },
            {
                preserveScroll: true,
                onSuccess: () => {
                    key.current = crypto.randomUUID();
                    done?.();
                },
                onError: (errors) => {
                    setError(
                        Object.values(errors).find(
                            (message): message is string =>
                                typeof message === 'string' && message !== '',
                        ) ?? 'The action could not be saved.',
                    );
                },
                onFinish: () => {
                    busy.current = false;
                    setProcessing(false);
                },
            },
        );
    };
    return { send, processing, error, reset };
}

function CommandError({ message }: { message: string | null }) {
    if (!message) return null;
    return (
        <p className="flex items-start gap-2 rounded-lg border border-rose-500/30 bg-rose-500/10 px-3 py-2 text-sm text-rose-700 dark:text-rose-300">
            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
            {message}
        </p>
    );
}

function StatusBadge({ status }: { status: string }) {
    return (
        <Badge
            variant="outline"
            className={`rounded-full border-0 capitalize ${statusTone[status] ?? 'bg-muted'}`}
        >
            {readable(status)}
        </Badge>
    );
}

function blankLine(): Line {
    return {
        description: '',
        quantity: '1',
        unitCode: 'visit',
        unitPriceMinor: 0,
        taxRateBp: 1800,
    };
}

function lineTotals(lines: Line[]) {
    let subtotal = 0;
    let tax = 0;
    for (const line of lines) {
        const quantity = Number.parseFloat(line.quantity) || 0;
        const lineSubtotal = Math.round(quantity * line.unitPriceMinor);
        subtotal += lineSubtotal;
        tax += Math.round((lineSubtotal * line.taxRateBp) / 10000);
    }
    return { subtotal, tax, total: subtotal + tax };
}

function LineEditor({
    lines,
    onChange,
    currency,
}: {
    lines: Line[];
    onChange: (lines: Line[]) => void;
    currency: string;
}) {
    const update = (index: number, patch: Partial<Line>) =>
        onChange(
            lines.map((line, i) =>
                i === index ? { ...line, ...patch } : line,
            ),
        );
    const totals = lineTotals(lines);
    return (
        <div className="grid gap-3">
            <div className="hidden grid-cols-[1fr_80px_80px_120px_80px_32px] gap-2 px-1 text-[11px] font-semibold tracking-wide text-muted-foreground uppercase sm:grid">
                <span>Description</span>
                <span>Qty</span>
                <span>Unit</span>
                <span>Unit price</span>
                <span>Tax %</span>
                <span />
            </div>
            {lines.map((line, index) => (
                <div
                    key={index}
                    className="grid gap-2 rounded-lg border p-2 sm:grid-cols-[1fr_80px_80px_120px_80px_32px] sm:border-0 sm:p-0"
                >
                    <Input
                        aria-label="Description"
                        value={line.description}
                        onChange={(event) =>
                            update(index, { description: event.target.value })
                        }
                        placeholder="General pest control visit"
                        required
                    />
                    <Input
                        aria-label="Quantity"
                        inputMode="decimal"
                        value={line.quantity}
                        onChange={(event) =>
                            update(index, { quantity: event.target.value })
                        }
                        className="tabular"
                    />
                    <Input
                        aria-label="Unit"
                        value={line.unitCode}
                        onChange={(event) =>
                            update(index, { unitCode: event.target.value })
                        }
                    />
                    <Input
                        aria-label="Unit price"
                        inputMode="decimal"
                        defaultValue={fromMinor(line.unitPriceMinor)}
                        onBlur={(event) =>
                            update(index, {
                                unitPriceMinor: toMinor(event.target.value),
                            })
                        }
                        className="tabular"
                    />
                    <Input
                        aria-label="Tax percent"
                        inputMode="decimal"
                        defaultValue={(line.taxRateBp / 100).toString()}
                        onBlur={(event) =>
                            update(index, {
                                taxRateBp: Math.max(
                                    0,
                                    Math.min(
                                        10000,
                                        Math.round(
                                            (Number.parseFloat(
                                                event.target.value,
                                            ) || 0) * 100,
                                        ),
                                    ),
                                ),
                            })
                        }
                        className="tabular"
                    />
                    <Button
                        type="button"
                        variant="ghost"
                        size="icon"
                        aria-label="Remove line"
                        disabled={lines.length === 1}
                        onClick={() =>
                            onChange(lines.filter((_, i) => i !== index))
                        }
                    >
                        <Trash2 className="size-4" />
                    </Button>
                </div>
            ))}
            <div className="flex flex-wrap items-center justify-between gap-3">
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    className="rounded-full"
                    onClick={() => onChange([...lines, blankLine()])}
                >
                    <Plus className="size-4" />
                    Add line
                </Button>
                <dl className="grid grid-cols-[auto_auto] gap-x-4 gap-y-0.5 text-right text-sm tabular">
                    <dt className="text-muted-foreground">Subtotal</dt>
                    <dd>{money(totals.subtotal, currency)}</dd>
                    <dt className="text-muted-foreground">Tax</dt>
                    <dd>{money(totals.tax, currency)}</dd>
                    <dt className="font-semibold">Total</dt>
                    <dd className="font-semibold">
                        {money(totals.total, currency)}
                    </dd>
                </dl>
            </div>
        </div>
    );
}

function linesPayload(lines: Line[]) {
    return lines.map((line) => ({
        description: line.description,
        quantity: line.quantity,
        unit_code: line.unitCode,
        unit_price_minor: line.unitPriceMinor,
        tax_rate_bp: line.taxRateBp,
    }));
}

function DocumentDialog({
    open,
    onOpenChange,
    document,
    options,
    currency,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    document: DocumentRow | null;
    options: Props['options'];
    currency: string;
}) {
    const command = useCommand();
    const [kind, setKind] = useState<'estimate' | 'invoice'>('invoice');
    const [clientId, setClientId] = useState('');
    const [branchId, setBranchId] = useState(options.branches[0]?.id ?? '');
    const [workOrderId, setWorkOrderId] = useState('');
    const [notes, setNotes] = useState('');
    const [lines, setLines] = useState<Line[]>([blankLine()]);
    const [seeded, setSeeded] = useState<string | null>(null);
    const editing = document !== null;
    if (open && document && seeded !== document.id) {
        setSeeded(document.id);
        setNotes(document.notes ?? '');
        setLines(document.lines.map((line) => ({ ...line })));
    }
    if (open && !document && seeded !== 'new') {
        setSeeded('new');
        setNotes('');
        setLines([blankLine()]);
        setClientId('');
        setWorkOrderId('');
    }
    const workOrders = options.workOrders.filter(
        (order) =>
            (!clientId || order.clientId === clientId) &&
            (!branchId || order.branchId === branchId),
    );
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setSeeded(null);
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing
                            ? `Revise draft ${kindLabels[document.kind].toLowerCase()}`
                            : 'New estimate or invoice'}
                    </DialogTitle>
                    <DialogDescription>
                        Drafts stay editable. Issuing assigns the next
                        sequential number and freezes every line; later changes
                        become credit notes.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        const payload = {
                            notes,
                            lines: linesPayload(lines),
                        };
                        if (editing) {
                            command.send(
                                'put',
                                `/finance/documents/${document.id}`,
                                payload,
                                () => onOpenChange(false),
                            );
                        } else {
                            command.send(
                                'post',
                                '/finance/documents',
                                {
                                    ...payload,
                                    kind,
                                    client_id: clientId,
                                    branch_id: branchId,
                                    work_order_id: workOrderId || null,
                                },
                                () => onOpenChange(false),
                            );
                        }
                    }}
                >
                    {!editing && (
                        <div className="grid gap-4 sm:grid-cols-4">
                            <div className="grid gap-2">
                                <Label>Kind</Label>
                                <Select
                                    value={kind}
                                    onValueChange={(value) =>
                                        setKind(value as 'estimate' | 'invoice')
                                    }
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="estimate">
                                            Estimate
                                        </SelectItem>
                                        <SelectItem value="invoice">
                                            Invoice
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-2 sm:col-span-2">
                                <Label>Client</Label>
                                <Select
                                    value={clientId}
                                    onValueChange={setClientId}
                                    required
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Choose a client" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.clients.map((client) => (
                                            <SelectItem
                                                key={client.id}
                                                value={client.id}
                                            >
                                                {client.name}
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {client.code} ·{' '}
                                                    {client.creditTermsDays}d
                                                </span>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-2">
                                <Label>Branch</Label>
                                <Select
                                    value={branchId}
                                    onValueChange={setBranchId}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.branches.map((branch) => (
                                            <SelectItem
                                                key={branch.id}
                                                value={branch.id}
                                            >
                                                {branch.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-2 sm:col-span-4">
                                <Label>Work order (optional)</Label>
                                <Select
                                    value={workOrderId || 'none'}
                                    onValueChange={(value) =>
                                        setWorkOrderId(
                                            value === 'none' ? '' : value,
                                        )
                                    }
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="none">
                                            Not linked to a work order
                                        </SelectItem>
                                        {workOrders.map((order) => (
                                            <SelectItem
                                                key={order.id}
                                                value={order.id}
                                            >
                                                {order.number}
                                                <span className="text-muted-foreground">
                                                    {' '}
                                                    · {readable(order.status)}
                                                </span>
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        </div>
                    )}
                    <LineEditor
                        lines={lines}
                        onChange={setLines}
                        currency={currency}
                    />
                    <div className="grid gap-2">
                        <Label htmlFor="document-notes">Notes</Label>
                        <Input
                            id="document-notes"
                            value={notes}
                            onChange={(event) => setNotes(event.target.value)}
                            placeholder="Contract reference, scope, or payment instructions"
                        />
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={command.processing}
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            {editing ? 'Save draft' : 'Create draft'}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ReasonDialog({
    open,
    onOpenChange,
    title,
    description,
    url,
    submitLabel,
    extra,
    destructive,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: string;
    description: string;
    url: string;
    submitLabel: string;
    extra?: Record<string, unknown>;
    destructive?: boolean;
}) {
    const command = useCommand();
    const [reason, setReason] = useState('');
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setReason('');
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>{title}</DialogTitle>
                    <DialogDescription>{description}</DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        command.send('post', url, { ...extra, reason }, () =>
                            onOpenChange(false),
                        );
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="reason">Reason</Label>
                        <Input
                            id="reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            minLength={5}
                            required
                            placeholder="Recorded in the audit trail"
                        />
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            variant={destructive ? 'destructive' : 'default'}
                            disabled={command.processing}
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            {submitLabel}
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function CreditNoteDialog({
    invoice,
    onOpenChange,
    currency,
}: {
    invoice: DocumentRow | null;
    onOpenChange: (open: boolean) => void;
    currency: string;
}) {
    const command = useCommand();
    const [reason, setReason] = useState('');
    const [lines, setLines] = useState<Line[]>([
        { ...blankLine(), unitCode: 'each', taxRateBp: 0 },
    ]);
    return (
        <Dialog
            open={invoice !== null}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setReason('');
                    setLines([
                        { ...blankLine(), unitCode: 'each', taxRateBp: 0 },
                    ]);
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        Credit note against {invoice?.number}
                    </DialogTitle>
                    <DialogDescription>
                        The invoice stays exactly as issued. The credit note is
                        numbered, linked, and reduces the balance. Credits may
                        not exceed{' '}
                        {invoice
                            ? money(
                                  invoice.totalMinor -
                                      invoice.creditNotes.reduce(
                                          (sum, note) => sum + note.totalMinor,
                                          0,
                                      ),
                                  currency,
                              )
                            : ''}
                        .
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!invoice) return;
                        command.send(
                            'post',
                            `/finance/documents/${invoice.id}/credit-notes`,
                            { reason, lines: linesPayload(lines) },
                            () => onOpenChange(false),
                        );
                    }}
                >
                    <LineEditor
                        lines={lines}
                        onChange={setLines}
                        currency={currency}
                    />
                    <div className="grid gap-2">
                        <Label htmlFor="credit-reason">Reason</Label>
                        <Input
                            id="credit-reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            minLength={5}
                            required
                            placeholder="Why the client is being credited"
                        />
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={command.processing}
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            Issue credit note
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function PaymentDialog({
    invoice,
    onOpenChange,
    methods,
    currency,
}: {
    invoice: DocumentRow | null;
    onOpenChange: (open: boolean) => void;
    methods: string[];
    currency: string;
}) {
    const command = useCommand();
    const [amount, setAmount] = useState('');
    const [method, setMethod] = useState('cash');
    const [reference, setReference] = useState('');
    return (
        <Dialog
            open={invoice !== null}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setAmount('');
                    setReference('');
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>
                        Record payment for {invoice?.number}
                    </DialogTitle>
                    <DialogDescription>
                        Outstanding{' '}
                        {invoice ? money(invoice.balanceMinor, currency) : ''}.
                        A sequential receipt number is issued by the server.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!invoice) return;
                        command.send(
                            'post',
                            `/finance/documents/${invoice.id}/payments`,
                            {
                                amount_minor: toMinor(amount),
                                method,
                                reference: reference || null,
                                device_captured_at: new Date().toISOString(),
                            },
                            () => onOpenChange(false),
                        );
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="payment-amount">Amount</Label>
                            <div className="flex gap-2">
                                <Input
                                    id="payment-amount"
                                    inputMode="decimal"
                                    value={amount}
                                    onChange={(event) =>
                                        setAmount(event.target.value)
                                    }
                                    required
                                    className="tabular"
                                />
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() =>
                                        invoice &&
                                        setAmount(
                                            fromMinor(invoice.balanceMinor),
                                        )
                                    }
                                >
                                    Full
                                </Button>
                            </div>
                        </div>
                        <div className="grid gap-2">
                            <Label>Method</Label>
                            <Select value={method} onValueChange={setMethod}>
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {methods.map((option) => (
                                        <SelectItem key={option} value={option}>
                                            {readable(option).toUpperCase() ===
                                            'UPI'
                                                ? 'UPI'
                                                : readable(option)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="payment-reference">
                            Reference (UTR, cheque, transaction id)
                        </Label>
                        <Input
                            id="payment-reference"
                            value={reference}
                            onChange={(event) =>
                                setReference(event.target.value)
                            }
                        />
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={command.processing}
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            Record payment
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function RefundDialog({
    payment,
    onOpenChange,
    currency,
}: {
    payment: PaymentRow | null;
    onOpenChange: (open: boolean) => void;
    currency: string;
}) {
    const command = useCommand();
    const [amount, setAmount] = useState('');
    const [reason, setReason] = useState('');
    const remaining = payment ? payment.amountMinor - payment.refundedMinor : 0;
    return (
        <Dialog
            open={payment !== null}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setAmount('');
                    setReason('');
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Refund {payment?.receiptNumber}</DialogTitle>
                    <DialogDescription>
                        Up to {money(remaining, currency)} can still be
                        refunded. The refund is a new numbered entry linked to
                        this receipt and must be approved by someone other than
                        the collector.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!payment) return;
                        command.send(
                            'post',
                            `/finance/payments/${payment.id}/refunds`,
                            { amount_minor: toMinor(amount), reason },
                            () => onOpenChange(false),
                        );
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="refund-amount">Amount</Label>
                        <Input
                            id="refund-amount"
                            inputMode="decimal"
                            value={amount}
                            onChange={(event) => setAmount(event.target.value)}
                            required
                            className="tabular"
                        />
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="refund-reason">Reason</Label>
                        <Input
                            id="refund-reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            minLength={5}
                            required
                        />
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            variant="destructive"
                            disabled={command.processing}
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            Record refund
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DeclareCashDialog({
    open,
    onOpenChange,
    receipts,
    currency,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    receipts: Props['options']['undeclaredCash'];
    currency: string;
}) {
    const command = useCommand();
    const [selected, setSelected] = useState<string[]>([]);
    const [declared, setDeclared] = useState('');
    const [note, setNote] = useState('');
    const expected = receipts
        .filter((receipt) => selected.includes(receipt.id))
        .reduce((sum, receipt) => sum + receipt.amountMinor, 0);
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setSelected([]);
                    setDeclared('');
                    setNote('');
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Declare cash for hand-in</DialogTitle>
                    <DialogDescription>
                        Tick the cash receipts you are handing over and declare
                        the amount in the pouch. A cashier counts it separately
                        and records any variance.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        command.send(
                            'post',
                            '/finance/cash-declarations',
                            {
                                payment_ids: selected,
                                declared_minor: toMinor(declared),
                                note: note || null,
                            },
                            () => onOpenChange(false),
                        );
                    }}
                >
                    <ul className="max-h-60 divide-y overflow-y-auto rounded-lg border">
                        {receipts.length === 0 && (
                            <li className="p-4 text-sm text-muted-foreground">
                                No undeclared cash receipts collected by you.
                            </li>
                        )}
                        {receipts.map((receipt) => (
                            <li key={receipt.id}>
                                <label className="flex cursor-pointer items-center gap-3 px-3 py-2 text-sm">
                                    <Checkbox
                                        checked={selected.includes(receipt.id)}
                                        onCheckedChange={(checked) =>
                                            setSelected((current) =>
                                                checked
                                                    ? [...current, receipt.id]
                                                    : current.filter(
                                                          (id) =>
                                                              id !== receipt.id,
                                                      ),
                                            )
                                        }
                                    />
                                    <span className="flex-1">
                                        <span className="font-medium tabular">
                                            {receipt.receiptNumber}
                                        </span>
                                        <span className="block text-xs text-muted-foreground">
                                            {receipt.invoiceNumber} ·{' '}
                                            {formatDateTime(receipt.receivedAt)}
                                        </span>
                                    </span>
                                    <span className="tabular">
                                        {money(receipt.amountMinor, currency)}
                                    </span>
                                </label>
                            </li>
                        ))}
                    </ul>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-1 text-sm">
                            <span className="text-muted-foreground">
                                Expected from receipts
                            </span>
                            <span className="text-lg font-semibold tabular">
                                {money(expected, currency)}
                            </span>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="declared-amount">
                                Amount being handed in
                            </Label>
                            <Input
                                id="declared-amount"
                                inputMode="decimal"
                                value={declared}
                                onChange={(event) =>
                                    setDeclared(event.target.value)
                                }
                                required
                                className="tabular"
                            />
                        </div>
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="declare-note">Note</Label>
                        <Input
                            id="declare-note"
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                            placeholder="Explain any difference"
                        />
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={
                                command.processing || selected.length === 0
                            }
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            Declare cash
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function SettleCashDialog({
    declaration,
    onOpenChange,
    currency,
}: {
    declaration: DeclarationRow | null;
    onOpenChange: (open: boolean) => void;
    currency: string;
}) {
    const command = useCommand();
    const [counted, setCounted] = useState('');
    const [note, setNote] = useState('');
    const variance = declaration
        ? toMinor(counted) - declaration.expectedMinor
        : 0;
    return (
        <Dialog
            open={declaration !== null}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setCounted('');
                    setNote('');
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Count and settle</DialogTitle>
                    <DialogDescription>
                        {declaration?.declaredBy.name} declared{' '}
                        {declaration
                            ? money(declaration.declaredMinor, currency)
                            : ''}{' '}
                        against receipts worth{' '}
                        {declaration
                            ? money(declaration.expectedMinor, currency)
                            : ''}
                        . Enter what you actually counted.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!declaration) return;
                        command.send(
                            'post',
                            `/finance/cash-declarations/${declaration.id}/settle`,
                            {
                                counted_minor: toMinor(counted),
                                note: note || null,
                            },
                            () => onOpenChange(false),
                        );
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="counted-amount">Counted amount</Label>
                        <Input
                            id="counted-amount"
                            inputMode="decimal"
                            value={counted}
                            onChange={(event) => setCounted(event.target.value)}
                            required
                            className="tabular"
                        />
                        {counted !== '' && (
                            <p
                                className={`text-xs tabular ${variance === 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'}`}
                            >
                                Variance {variance > 0 ? '+' : ''}
                                {money(variance, currency)}
                                {variance !== 0 && ' · a note is required'}
                            </p>
                        )}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="settle-note">Note</Label>
                        <Input
                            id="settle-note"
                            value={note}
                            onChange={(event) => setNote(event.target.value)}
                            required={variance !== 0}
                        />
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={command.processing}
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            Record settlement
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function ExpenseDialog({
    open,
    onOpenChange,
    options,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    options: Props['options'];
}) {
    const command = useCommand();
    const [branchId, setBranchId] = useState(options.branches[0]?.id ?? '');
    const [workOrderId, setWorkOrderId] = useState('');
    const [category, setCategory] = useState('fuel');
    const [description, setDescription] = useState('');
    const [amount, setAmount] = useState('');
    const [incurredOn, setIncurredOn] = useState(
        new Date().toISOString().slice(0, 10),
    );
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setDescription('');
                    setAmount('');
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Submit expense</DialogTitle>
                    <DialogDescription>
                        Expenses are approved or rejected by someone else with a
                        recorded reason, and cannot be posted into a locked
                        period.
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        command.send(
                            'post',
                            '/finance/expenses',
                            {
                                branch_id: branchId,
                                work_order_id: workOrderId || null,
                                category,
                                description,
                                amount_minor: toMinor(amount),
                                incurred_on: incurredOn,
                                device_captured_at: new Date().toISOString(),
                            },
                            () => onOpenChange(false),
                        );
                    }}
                >
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Category</Label>
                            <Select
                                value={category}
                                onValueChange={setCategory}
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.categories.map((option) => (
                                        <SelectItem
                                            key={option}
                                            value={option}
                                            className="capitalize"
                                        >
                                            {readable(option)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>Branch</Label>
                            <Select
                                value={branchId}
                                onValueChange={setBranchId}
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.branches.map((branch) => (
                                        <SelectItem
                                            key={branch.id}
                                            value={branch.id}
                                        >
                                            {branch.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="expense-amount">Amount</Label>
                            <Input
                                id="expense-amount"
                                inputMode="decimal"
                                value={amount}
                                onChange={(event) =>
                                    setAmount(event.target.value)
                                }
                                required
                                className="tabular"
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="expense-date">Incurred on</Label>
                            <Input
                                id="expense-date"
                                type="date"
                                value={incurredOn}
                                max={new Date().toISOString().slice(0, 10)}
                                onChange={(event) =>
                                    setIncurredOn(event.target.value)
                                }
                                required
                            />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="expense-description">
                                Description
                            </Label>
                            <Input
                                id="expense-description"
                                value={description}
                                onChange={(event) =>
                                    setDescription(event.target.value)
                                }
                                minLength={3}
                                required
                                placeholder="Diesel for the Bhiwandi run"
                            />
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label>Work order (optional)</Label>
                            <Select
                                value={workOrderId || 'none'}
                                onValueChange={(value) =>
                                    setWorkOrderId(
                                        value === 'none' ? '' : value,
                                    )
                                }
                            >
                                <SelectTrigger className="w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        General branch expense
                                    </SelectItem>
                                    {options.workOrders
                                        .filter(
                                            (order) =>
                                                order.branchId === branchId,
                                        )
                                        .map((order) => (
                                            <SelectItem
                                                key={order.id}
                                                value={order.id}
                                            >
                                                {order.number}
                                            </SelectItem>
                                        ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={command.processing}
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            Submit expense
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function DecideExpenseDialog({
    expense,
    onOpenChange,
    currency,
}: {
    expense: ExpenseRow | null;
    onOpenChange: (open: boolean) => void;
    currency: string;
}) {
    const command = useCommand();
    const [decision, setDecision] = useState<'approved' | 'rejected'>(
        'approved',
    );
    const [reason, setReason] = useState('');
    return (
        <Dialog
            open={expense !== null}
            onOpenChange={(next) => {
                if (!next) {
                    command.reset();
                    setReason('');
                }
                onOpenChange(next);
            }}
        >
            <DialogContent className="sm:max-w-md">
                <DialogHeader>
                    <DialogTitle>Decide expense</DialogTitle>
                    <DialogDescription>
                        {expense?.submittedBy.name} claimed{' '}
                        {expense ? money(expense.amountMinor, currency) : ''}{' '}
                        for {expense ? readable(expense.category) : ''}:{' '}
                        {expense?.description}
                    </DialogDescription>
                </DialogHeader>
                <form
                    className="grid gap-4"
                    onSubmit={(event) => {
                        event.preventDefault();
                        if (!expense) return;
                        command.send(
                            'post',
                            `/finance/expenses/${expense.id}/decision`,
                            { decision, reason },
                            () => onOpenChange(false),
                        );
                    }}
                >
                    <div className="grid grid-cols-2 gap-2">
                        {(['approved', 'rejected'] as const).map((option) => (
                            <Button
                                key={option}
                                type="button"
                                variant={
                                    decision === option ? 'default' : 'outline'
                                }
                                className="rounded-full capitalize"
                                onClick={() => setDecision(option)}
                            >
                                {option === 'approved' ? (
                                    <CheckCircle2 className="size-4" />
                                ) : (
                                    <Undo2 className="size-4" />
                                )}
                                {option === 'approved' ? 'Approve' : 'Reject'}
                            </Button>
                        ))}
                    </div>
                    <div className="grid gap-2">
                        <Label htmlFor="decision-reason">Reason</Label>
                        <Input
                            id="decision-reason"
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            minLength={5}
                            required
                        />
                    </div>
                    <CommandError message={command.error} />
                    <DialogFooter>
                        <Button
                            type="submit"
                            disabled={command.processing}
                            className="rounded-full"
                        >
                            {command.processing && <Spinner />}
                            Record decision
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}

function Tile({
    label,
    value,
    hint,
    icon: Icon,
    tone,
    delay,
}: {
    label: string;
    value: string;
    hint: string;
    icon: typeof Wallet;
    tone?: 'warning' | 'critical';
    delay: number;
}) {
    return (
        <div className={`panel-enter stat-tile panel-enter-delay-${delay} p-4`}>
            <div className="flex items-start justify-between gap-3">
                <p className="eyebrow text-muted-foreground">{label}</p>
                <Icon
                    className={`size-4 ${tone === 'critical' ? 'text-rose-600' : tone === 'warning' ? 'text-amber-600' : 'text-primary'}`}
                />
            </div>
            <p className="mt-2 font-display text-2xl tracking-tight tabular">
                {value}
            </p>
            <p className="mt-1 text-xs text-muted-foreground">{hint}</p>
        </div>
    );
}

export default function FinanceWorkspace({
    currency,
    summary,
    documents,
    payments,
    cashDeclarations,
    expenses,
    periods,
    filters,
    options,
    can,
}: Props) {
    const [showAllPeriods, setShowAllPeriods] = useState(false);
    const [documentDialog, setDocumentDialog] = useState<{
        open: boolean;
        document: DocumentRow | null;
    }>({ open: false, document: null });
    const [transition, setTransition] = useState<{
        document: DocumentRow;
        kind: 'issue' | 'discard' | 'decline' | 'convert';
    } | null>(null);
    const [creditFor, setCreditFor] = useState<DocumentRow | null>(null);
    const [payFor, setPayFor] = useState<DocumentRow | null>(null);
    const [refundFor, setRefundFor] = useState<PaymentRow | null>(null);
    const [declareOpen, setDeclareOpen] = useState(false);
    const [settleFor, setSettleFor] = useState<DeclarationRow | null>(null);
    const [expenseOpen, setExpenseOpen] = useState(false);
    const [decideFor, setDecideFor] = useState<ExpenseRow | null>(null);
    const [periodAction, setPeriodAction] = useState<{
        period: PeriodRow;
        action: 'locked' | 'unlocked';
    } | null>(null);
    const [expanded, setExpanded] = useState<string | null>(null);
    const [search, setSearch] = useState(filters.search);
    const issueCommand = useCommand();

    const totals = useMemo(
        () => ({
            collected: money(summary.collectedMonthMinor, currency),
            outstanding: money(summary.outstandingMinor, currency),
            overdue: money(summary.overdueMinor, currency),
            expenses: money(summary.pendingExpenseMinor, currency),
            cash: money(summary.undeclaredCashMinor, currency),
        }),
        [summary, currency],
    );

    const filter = (kind: string) =>
        router.get(
            '/finance',
            { kind, search: search || undefined },
            { preserveState: true, preserveScroll: true, replace: true },
        );

    const transitionCopy: Record<
        string,
        {
            title: string;
            description: string;
            label: string;
            destructive?: boolean;
        }
    > = {
        discard: {
            title: 'Discard draft',
            description:
                'The draft is marked void with your reason and kept for the record. It never receives a number.',
            label: 'Discard draft',
            destructive: true,
        },
        decline: {
            title: 'Mark estimate declined',
            description:
                'Records that the client declined this estimate. The estimate stays as issued.',
            label: 'Mark declined',
        },
    };

    return (
        <>
            <Head title="Finance" />
            <div className="page-shell">
                <section className="panel-enter grain relative overflow-hidden rounded-2xl hero-mesh p-6 shadow-lg shadow-black/10 md:p-8">
                    <div className="relative z-10 flex flex-wrap items-start justify-between gap-6">
                        <div className="max-w-2xl">
                            <p className="eyebrow text-signal">Finance</p>
                            <h1 className="mt-3 font-display text-4xl leading-[1.05] tracking-tight md:text-5xl">
                                Money in, money out, nothing lost
                            </h1>
                            <p className="mt-3 max-w-xl text-sm text-ink-foreground/75 md:text-base">
                                Estimates, invoices, credit notes, and receipts
                                are numbered in sequence by the server. Posted
                                records are frozen; every correction is a linked
                                entry with a reason and an audit event.
                            </p>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {can.manageDocuments && (
                                <Button
                                    className="rounded-full bg-signal text-signal-foreground hover:bg-signal/90"
                                    onClick={() =>
                                        setDocumentDialog({
                                            open: true,
                                            document: null,
                                        })
                                    }
                                >
                                    <FilePlus2 className="size-4" />
                                    New document
                                </Button>
                            )}
                            {can.collect && (
                                <Button
                                    variant="secondary"
                                    className="rounded-full"
                                    onClick={() => setDeclareOpen(true)}
                                >
                                    <Banknote className="size-4" />
                                    Declare cash
                                </Button>
                            )}
                            {can.submitExpense && (
                                <Button
                                    variant="secondary"
                                    className="rounded-full"
                                    onClick={() => setExpenseOpen(true)}
                                >
                                    <Wallet className="size-4" />
                                    Submit expense
                                </Button>
                            )}
                        </div>
                    </div>
                </section>

                {can.view && (
                    <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                        <Tile
                            label="Outstanding"
                            value={totals.outstanding}
                            hint={`${summary.openInvoices} open invoice${summary.openInvoices === 1 ? '' : 's'}`}
                            icon={ReceiptText}
                            delay={1}
                        />
                        <Tile
                            label="Overdue"
                            value={totals.overdue}
                            hint={`${summary.overdueCount} past due date`}
                            icon={AlertTriangle}
                            tone={
                                summary.overdueCount > 0
                                    ? 'critical'
                                    : undefined
                            }
                            delay={2}
                        />
                        <Tile
                            label="Collected this month"
                            value={totals.collected}
                            hint={`${money(summary.refundedMonthMinor, currency)} refunded`}
                            icon={Landmark}
                            delay={3}
                        />
                        <Tile
                            label="Cash not yet declared"
                            value={totals.cash}
                            hint={`${summary.unsettledDeclarations} declaration${summary.unsettledDeclarations === 1 ? '' : 's'} awaiting count`}
                            icon={Banknote}
                            tone={
                                summary.undeclaredCashMinor > 0
                                    ? 'warning'
                                    : undefined
                            }
                            delay={4}
                        />
                        <Tile
                            label="Expenses awaiting decision"
                            value={totals.expenses}
                            hint={`${summary.pendingExpenses} pending · ${summary.drafts} draft document${summary.drafts === 1 ? '' : 's'}`}
                            icon={Wallet}
                            tone={
                                summary.pendingExpenses > 0
                                    ? 'warning'
                                    : undefined
                            }
                            delay={5}
                        />
                    </div>
                )}

                <nav className="flex flex-wrap gap-2 text-sm">
                    {(
                        [
                            ['documents', 'Documents', FileText],
                            ['payments', 'Receipts & refunds', Receipt],
                            ['cash', 'Cash settlement', Banknote],
                            ['expenses', 'Expenses', Wallet],
                            ['periods', 'Period locks', Lock],
                        ] as const
                    ).map(([id, label, Icon]) => {
                        const IconComponent = Icon;
                        return (
                            <a
                                key={id}
                                href={`#${id}`}
                                className="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-muted-foreground transition-colors hover:bg-accent hover:text-foreground"
                            >
                                <IconComponent className="size-3.5" />
                                {label}
                            </a>
                        );
                    })}
                </nav>

                <Card
                    id="documents"
                    className="panel-enter panel-enter-delay-1 scroll-mt-20 gap-0 overflow-hidden py-0 shadow-none"
                >
                    <CardHeader className="gap-3 border-b py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <CardTitle className="text-base">
                                Estimates, invoices, and credit notes
                            </CardTitle>
                            <CardDescription>
                                Latest documents in your branches. Expand a row
                                for lines, receipts, and linked credit notes.
                            </CardDescription>
                        </div>
                        <form
                            className="flex flex-wrap items-center gap-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                filter(filters.kind);
                            }}
                        >
                            <div className="flex rounded-full border p-0.5">
                                {[
                                    'all',
                                    'estimate',
                                    'invoice',
                                    'credit_note',
                                ].map((kind) => (
                                    <button
                                        key={kind}
                                        type="button"
                                        onClick={() => filter(kind)}
                                        className={`rounded-full px-3 py-1 text-xs font-medium capitalize transition-colors ${filters.kind === kind ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground'}`}
                                    >
                                        {kind === 'all'
                                            ? 'All'
                                            : `${kindLabels[kind]}s`}
                                    </button>
                                ))}
                            </div>
                            <div className="relative">
                                <Search className="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground" />
                                <Input
                                    value={search}
                                    onChange={(event) =>
                                        setSearch(event.target.value)
                                    }
                                    placeholder="Number, client, work order"
                                    className="h-9 w-56 pl-8"
                                />
                            </div>
                        </form>
                    </CardHeader>
                    <CardContent className="p-0">
                        {documents.length === 0 ? (
                            <p className="flex items-center gap-2 p-6 text-sm text-muted-foreground">
                                <CircleDashed className="size-4" />
                                No documents yet. Drafts appear here until they
                                are issued.
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {documents.map((document) => {
                                    const open = expanded === document.id;
                                    const isOpenInvoice =
                                        document.kind === 'invoice' &&
                                        ['issued', 'partially_paid'].includes(
                                            document.status,
                                        );
                                    return (
                                        <li key={document.id}>
                                            <div className="grid gap-3 px-5 py-3 text-sm sm:grid-cols-[minmax(0,1.4fr)_minmax(0,1.6fr)_120px_140px_140px_40px] sm:items-center">
                                                <button
                                                    type="button"
                                                    className="text-left"
                                                    onClick={() =>
                                                        setExpanded(
                                                            open
                                                                ? null
                                                                : document.id,
                                                        )
                                                    }
                                                >
                                                    <span className="flex items-center gap-2">
                                                        <span className="font-medium tabular">
                                                            {document.number ??
                                                                'Draft'}
                                                        </span>
                                                        <Badge
                                                            variant="outline"
                                                            className="rounded-full text-[10px]"
                                                        >
                                                            {
                                                                kindLabels[
                                                                    document
                                                                        .kind
                                                                ]
                                                            }
                                                        </Badge>
                                                        {document.overdue && (
                                                            <Badge className="rounded-full border-0 bg-rose-500/10 text-[10px] text-rose-700 dark:text-rose-300">
                                                                Overdue
                                                            </Badge>
                                                        )}
                                                        {document.periodLocked && (
                                                            <Lock className="size-3 text-muted-foreground" />
                                                        )}
                                                    </span>
                                                    <span className="block text-xs text-muted-foreground">
                                                        {document.reference
                                                            ? `${kindLabels[document.reference.kind]} ${document.reference.number ?? ''} · `
                                                            : ''}
                                                        {document.branch.code}
                                                        {document.workOrder
                                                            ? ` · ${document.workOrder.number}`
                                                            : ''}
                                                    </span>
                                                </button>
                                                <div className="min-w-0">
                                                    <p className="truncate font-medium">
                                                        {document.client.name}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {document.issuedOn
                                                            ? `Issued ${formatDate(document.issuedOn)}`
                                                            : `Drafted ${formatDateTime(document.createdAt)}`}
                                                        {document.dueOn
                                                            ? ` · due ${formatDate(document.dueOn)}`
                                                            : ''}
                                                        {document.validUntil
                                                            ? ` · valid until ${formatDate(document.validUntil)}`
                                                            : ''}
                                                    </p>
                                                </div>
                                                <StatusBadge
                                                    status={document.status}
                                                />
                                                <div className="text-right tabular">
                                                    <p className="font-medium">
                                                        {money(
                                                            document.totalMinor,
                                                            currency,
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        incl.{' '}
                                                        {money(
                                                            document.taxMinor,
                                                            currency,
                                                        )}{' '}
                                                        tax
                                                    </p>
                                                </div>
                                                <div className="text-right tabular">
                                                    {document.kind ===
                                                    'invoice' ? (
                                                        <>
                                                            <p
                                                                className={`font-medium ${document.balanceMinor > 0 ? '' : 'text-emerald-700 dark:text-emerald-300'}`}
                                                            >
                                                                {money(
                                                                    document.balanceMinor,
                                                                    currency,
                                                                )}
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                balance
                                                            </p>
                                                        </>
                                                    ) : (
                                                        <p className="text-xs text-muted-foreground">
                                                            —
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="flex justify-end">
                                                    {(can.manageDocuments ||
                                                        (can.collect &&
                                                            isOpenInvoice)) && (
                                                        <DropdownMenu>
                                                            <DropdownMenuTrigger
                                                                asChild
                                                            >
                                                                <Button
                                                                    variant="ghost"
                                                                    size="icon"
                                                                    aria-label="Document actions"
                                                                >
                                                                    <MoreHorizontal className="size-4" />
                                                                </Button>
                                                            </DropdownMenuTrigger>
                                                            <DropdownMenuContent align="end">
                                                                {isOpenInvoice &&
                                                                    can.collect && (
                                                                        <DropdownMenuItem
                                                                            onSelect={() =>
                                                                                setPayFor(
                                                                                    document,
                                                                                )
                                                                            }
                                                                        >
                                                                            <Receipt className="size-4" />
                                                                            Record
                                                                            payment
                                                                        </DropdownMenuItem>
                                                                    )}
                                                                {can.manageDocuments &&
                                                                    document.status ===
                                                                        'draft' && (
                                                                        <>
                                                                            <DropdownMenuItem
                                                                                onSelect={() =>
                                                                                    setDocumentDialog(
                                                                                        {
                                                                                            open: true,
                                                                                            document,
                                                                                        },
                                                                                    )
                                                                                }
                                                                            >
                                                                                <FileText className="size-4" />
                                                                                Revise
                                                                                draft
                                                                            </DropdownMenuItem>
                                                                            <DropdownMenuItem
                                                                                onSelect={() =>
                                                                                    issueCommand.send(
                                                                                        'post',
                                                                                        `/finance/documents/${document.id}/issue`,
                                                                                        {},
                                                                                    )
                                                                                }
                                                                            >
                                                                                <CheckCircle2 className="size-4" />
                                                                                Issue
                                                                                with
                                                                                number
                                                                            </DropdownMenuItem>
                                                                            <DropdownMenuSeparator />
                                                                            <DropdownMenuItem
                                                                                variant="destructive"
                                                                                onSelect={() =>
                                                                                    setTransition(
                                                                                        {
                                                                                            document,
                                                                                            kind: 'discard',
                                                                                        },
                                                                                    )
                                                                                }
                                                                            >
                                                                                <Trash2 className="size-4" />
                                                                                Discard
                                                                                draft
                                                                            </DropdownMenuItem>
                                                                        </>
                                                                    )}
                                                                {can.manageDocuments &&
                                                                    document.kind ===
                                                                        'estimate' &&
                                                                    document.status ===
                                                                        'issued' && (
                                                                        <>
                                                                            <DropdownMenuItem
                                                                                onSelect={() =>
                                                                                    issueCommand.send(
                                                                                        'post',
                                                                                        `/finance/documents/${document.id}/convert`,
                                                                                        {},
                                                                                    )
                                                                                }
                                                                            >
                                                                                <ArrowRightLeft className="size-4" />
                                                                                Convert
                                                                                to
                                                                                invoice
                                                                            </DropdownMenuItem>
                                                                            <DropdownMenuItem
                                                                                onSelect={() =>
                                                                                    setTransition(
                                                                                        {
                                                                                            document,
                                                                                            kind: 'decline',
                                                                                        },
                                                                                    )
                                                                                }
                                                                            >
                                                                                <Undo2 className="size-4" />
                                                                                Mark
                                                                                declined
                                                                            </DropdownMenuItem>
                                                                        </>
                                                                    )}
                                                                {can.manageDocuments &&
                                                                    document.kind ===
                                                                        'invoice' &&
                                                                    [
                                                                        'issued',
                                                                        'partially_paid',
                                                                        'paid',
                                                                    ].includes(
                                                                        document.status,
                                                                    ) && (
                                                                        <DropdownMenuItem
                                                                            onSelect={() =>
                                                                                setCreditFor(
                                                                                    document,
                                                                                )
                                                                            }
                                                                        >
                                                                            <ReceiptText className="size-4" />
                                                                            Issue
                                                                            credit
                                                                            note
                                                                        </DropdownMenuItem>
                                                                    )}
                                                            </DropdownMenuContent>
                                                        </DropdownMenu>
                                                    )}
                                                </div>
                                            </div>
                                            {open && (
                                                <div className="grid gap-4 border-t bg-muted/30 px-5 py-4 text-sm lg:grid-cols-[1.4fr_1fr]">
                                                    <div>
                                                        <p className="mb-2 eyebrow text-muted-foreground">
                                                            Lines
                                                        </p>
                                                        <table className="w-full text-xs">
                                                            <tbody className="divide-y">
                                                                {document.lines.map(
                                                                    (line) => (
                                                                        <tr
                                                                            key={
                                                                                line.id
                                                                            }
                                                                        >
                                                                            <td className="py-1.5 pr-3">
                                                                                {
                                                                                    line.description
                                                                                }
                                                                            </td>
                                                                            <td className="py-1.5 pr-3 text-right text-muted-foreground tabular">
                                                                                {Number.parseFloat(
                                                                                    line.quantity,
                                                                                )}{' '}
                                                                                {
                                                                                    line.unitCode
                                                                                }{' '}
                                                                                ×{' '}
                                                                                {money(
                                                                                    line.unitPriceMinor,
                                                                                    currency,
                                                                                )}
                                                                            </td>
                                                                            <td className="py-1.5 text-right tabular">
                                                                                {money(
                                                                                    line.lineTotalMinor ??
                                                                                        0,
                                                                                    currency,
                                                                                )}
                                                                            </td>
                                                                        </tr>
                                                                    ),
                                                                )}
                                                            </tbody>
                                                        </table>
                                                        {document.notes && (
                                                            <p className="mt-3 text-xs text-muted-foreground">
                                                                {document.notes}
                                                            </p>
                                                        )}
                                                        {document.reason && (
                                                            <p className="mt-2 text-xs text-muted-foreground">
                                                                Reason:{' '}
                                                                {
                                                                    document.reason
                                                                }
                                                            </p>
                                                        )}
                                                        <p className="mt-2 text-xs text-muted-foreground">
                                                            Drafted by{' '}
                                                            {document.createdBy}
                                                            {document.issuedBy
                                                                ? ` · issued by ${document.issuedBy}`
                                                                : ''}
                                                        </p>
                                                    </div>
                                                    {document.kind ===
                                                        'invoice' && (
                                                        <div className="grid gap-3">
                                                            <div>
                                                                <p className="mb-2 eyebrow text-muted-foreground">
                                                                    Receipts
                                                                </p>
                                                                {document
                                                                    .payments
                                                                    .length ===
                                                                0 ? (
                                                                    <p className="text-xs text-muted-foreground">
                                                                        No
                                                                        payments
                                                                        yet.
                                                                    </p>
                                                                ) : (
                                                                    <ul className="divide-y text-xs">
                                                                        {document.payments.map(
                                                                            (
                                                                                entry,
                                                                            ) => (
                                                                                <li
                                                                                    key={
                                                                                        entry.id
                                                                                    }
                                                                                    className="flex items-center justify-between gap-2 py-1.5"
                                                                                >
                                                                                    <span className="tabular">
                                                                                        {
                                                                                            entry.receiptNumber
                                                                                        }
                                                                                        <span className="text-muted-foreground">
                                                                                            {' '}
                                                                                            ·{' '}
                                                                                            {readable(
                                                                                                entry.method,
                                                                                            )}{' '}
                                                                                            ·{' '}
                                                                                            {
                                                                                                entry.receivedBy
                                                                                            }
                                                                                        </span>
                                                                                    </span>
                                                                                    <span
                                                                                        className={`tabular ${entry.kind === 'refund' ? 'text-rose-700 dark:text-rose-300' : ''}`}
                                                                                    >
                                                                                        {entry.kind ===
                                                                                        'refund'
                                                                                            ? '−'
                                                                                            : ''}
                                                                                        {money(
                                                                                            entry.amountMinor,
                                                                                            currency,
                                                                                        )}
                                                                                    </span>
                                                                                </li>
                                                                            ),
                                                                        )}
                                                                    </ul>
                                                                )}
                                                            </div>
                                                            {document
                                                                .creditNotes
                                                                .length > 0 && (
                                                                <div>
                                                                    <p className="mb-2 eyebrow text-muted-foreground">
                                                                        Credit
                                                                        notes
                                                                    </p>
                                                                    <ul className="divide-y text-xs">
                                                                        {document.creditNotes.map(
                                                                            (
                                                                                note,
                                                                            ) => (
                                                                                <li
                                                                                    key={
                                                                                        note.id
                                                                                    }
                                                                                    className="flex items-center justify-between gap-2 py-1.5"
                                                                                >
                                                                                    <span className="tabular">
                                                                                        {
                                                                                            note.number
                                                                                        }
                                                                                        <span className="text-muted-foreground">
                                                                                            {' '}
                                                                                            ·{' '}
                                                                                            {
                                                                                                note.reason
                                                                                            }
                                                                                        </span>
                                                                                    </span>
                                                                                    <span className="tabular">
                                                                                        −
                                                                                        {money(
                                                                                            note.totalMinor,
                                                                                            currency,
                                                                                        )}
                                                                                    </span>
                                                                                </li>
                                                                            ),
                                                                        )}
                                                                    </ul>
                                                                </div>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                        {issueCommand.error && (
                            <div className="border-t p-4">
                                <CommandError message={issueCommand.error} />
                            </div>
                        )}
                    </CardContent>
                </Card>

                <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                    <Card
                        id="payments"
                        className="panel-enter panel-enter-delay-2 scroll-mt-20 gap-0 overflow-hidden py-0 shadow-none"
                    >
                        <CardHeader className="border-b py-4">
                            <CardTitle className="text-base">
                                Receipts and refunds
                            </CardTitle>
                            <CardDescription>
                                Every receipt is numbered in sequence. A refund
                                is a linked entry, never an edit.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            {payments.length === 0 ? (
                                <p className="p-6 text-sm text-muted-foreground">
                                    No receipts recorded yet.
                                </p>
                            ) : (
                                <ul className="divide-y text-sm">
                                    {payments.map((entry) => (
                                        <li
                                            key={entry.id}
                                            className="flex flex-wrap items-center gap-3 px-5 py-3"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium tabular">
                                                        {entry.receiptNumber}
                                                    </span>
                                                    {entry.kind === 'refund' ? (
                                                        <Badge className="rounded-full border-0 bg-rose-500/10 text-[10px] text-rose-700 dark:text-rose-300">
                                                            Refund of{' '}
                                                            {
                                                                entry.reverses
                                                                    ?.receiptNumber
                                                            }
                                                        </Badge>
                                                    ) : (
                                                        <Badge
                                                            variant="outline"
                                                            className="rounded-full text-[10px] uppercase"
                                                        >
                                                            {readable(
                                                                entry.method,
                                                            )}
                                                        </Badge>
                                                    )}
                                                    {entry.method === 'cash' &&
                                                        entry.kind ===
                                                            'payment' && (
                                                            <Badge
                                                                variant="outline"
                                                                className={`rounded-full border-0 text-[10px] ${entry.declared ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/10 text-amber-700 dark:text-amber-300'}`}
                                                            >
                                                                {entry.declared
                                                                    ? 'Declared'
                                                                    : 'Not declared'}
                                                            </Badge>
                                                        )}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {entry.invoice.number} ·{' '}
                                                    {entry.invoice.client} ·{' '}
                                                    {entry.receivedBy.name} ·{' '}
                                                    {formatDateTime(
                                                        entry.receivedAt,
                                                    )}
                                                    {entry.reference
                                                        ? ` · ${entry.reference}`
                                                        : ''}
                                                    {entry.reason
                                                        ? ` · ${entry.reason}`
                                                        : ''}
                                                </p>
                                            </div>
                                            <p
                                                className={`font-medium tabular ${entry.kind === 'refund' ? 'text-rose-700 dark:text-rose-300' : ''}`}
                                            >
                                                {entry.kind === 'refund'
                                                    ? '−'
                                                    : ''}
                                                {money(
                                                    entry.amountMinor,
                                                    currency,
                                                )}
                                            </p>
                                            {can.refund &&
                                                entry.kind === 'payment' &&
                                                entry.refundedMinor <
                                                    entry.amountMinor && (
                                                    <Button
                                                        variant="ghost"
                                                        size="sm"
                                                        className="rounded-full"
                                                        onClick={() =>
                                                            setRefundFor(entry)
                                                        }
                                                    >
                                                        <Undo2 className="size-4" />
                                                        Refund
                                                    </Button>
                                                )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card
                        id="cash"
                        className="panel-enter panel-enter-delay-3 scroll-mt-20 gap-0 overflow-hidden py-0 shadow-none"
                    >
                        <CardHeader className="border-b py-4">
                            <CardTitle className="text-base">
                                Cash declarations
                            </CardTitle>
                            <CardDescription>
                                The collector declares; a different person
                                counts. Variances are recorded with a note.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            {cashDeclarations.length === 0 ? (
                                <p className="p-6 text-sm text-muted-foreground">
                                    No cash declared yet.
                                </p>
                            ) : (
                                <ul className="divide-y text-sm">
                                    {cashDeclarations.map((declaration) => (
                                        <li
                                            key={declaration.id}
                                            className="grid gap-2 px-5 py-3"
                                        >
                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                <div>
                                                    <p className="font-medium">
                                                        {
                                                            declaration
                                                                .declaredBy.name
                                                        }
                                                        <span className="text-xs font-normal text-muted-foreground">
                                                            {' '}
                                                            ·{' '}
                                                            {
                                                                declaration.paymentCount
                                                            }{' '}
                                                            receipt
                                                            {declaration.paymentCount ===
                                                            1
                                                                ? ''
                                                                : 's'}{' '}
                                                            ·{' '}
                                                            {
                                                                declaration
                                                                    .branch.code
                                                            }
                                                        </span>
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        {formatDateTime(
                                                            declaration.declaredAt,
                                                        )}
                                                        {declaration.note
                                                            ? ` · ${declaration.note}`
                                                            : ''}
                                                    </p>
                                                </div>
                                                <div className="text-right tabular">
                                                    <p className="font-medium">
                                                        {money(
                                                            declaration.declaredMinor,
                                                            currency,
                                                        )}
                                                    </p>
                                                    <p className="text-xs text-muted-foreground">
                                                        expected{' '}
                                                        {money(
                                                            declaration.expectedMinor,
                                                            currency,
                                                        )}
                                                    </p>
                                                </div>
                                            </div>
                                            {declaration.settlement ? (
                                                <p
                                                    className={`flex items-center gap-2 text-xs ${declaration.settlement.varianceMinor === 0 ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300'}`}
                                                >
                                                    <CalendarCheck2 className="size-3.5" />
                                                    Settled by{' '}
                                                    {
                                                        declaration.settlement
                                                            .settledBy
                                                    }
                                                    : counted{' '}
                                                    {money(
                                                        declaration.settlement
                                                            .countedMinor,
                                                        currency,
                                                    )}
                                                    , variance{' '}
                                                    {declaration.settlement
                                                        .varianceMinor > 0
                                                        ? '+'
                                                        : ''}
                                                    {money(
                                                        declaration.settlement
                                                            .varianceMinor,
                                                        currency,
                                                    )}
                                                    {declaration.settlement.note
                                                        ? ` · ${declaration.settlement.note}`
                                                        : ''}
                                                </p>
                                            ) : (
                                                <div className="flex items-center justify-between gap-2">
                                                    <p className="flex items-center gap-2 text-xs text-amber-700 dark:text-amber-300">
                                                        <CircleDashed className="size-3.5" />
                                                        Awaiting cashier count
                                                    </p>
                                                    {can.settleCash && (
                                                        <Button
                                                            size="sm"
                                                            variant="outline"
                                                            className="rounded-full"
                                                            onClick={() =>
                                                                setSettleFor(
                                                                    declaration,
                                                                )
                                                            }
                                                        >
                                                            Count & settle
                                                        </Button>
                                                    )}
                                                </div>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                    <Card
                        id="expenses"
                        className="panel-enter panel-enter-delay-3 scroll-mt-20 gap-0 overflow-hidden py-0 shadow-none"
                    >
                        <CardHeader className="border-b py-4">
                            <CardTitle className="text-base">
                                Expenses
                            </CardTitle>
                            <CardDescription>
                                Submitted claims wait for an independent
                                decision with a reason.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            {expenses.length === 0 ? (
                                <p className="p-6 text-sm text-muted-foreground">
                                    No expenses submitted yet.
                                </p>
                            ) : (
                                <ul className="divide-y text-sm">
                                    {expenses.map((expense) => (
                                        <li
                                            key={expense.id}
                                            className="flex flex-wrap items-center gap-3 px-5 py-3"
                                        >
                                            <div className="min-w-0 flex-1">
                                                <p className="flex flex-wrap items-center gap-2">
                                                    <span className="font-medium capitalize">
                                                        {readable(
                                                            expense.category,
                                                        )}
                                                    </span>
                                                    <StatusBadge
                                                        status={expense.status}
                                                    />
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {expense.description} ·{' '}
                                                    {expense.submittedBy.name} ·{' '}
                                                    {formatDate(
                                                        expense.incurredOn,
                                                    )}
                                                    {expense.workOrder
                                                        ? ` · ${expense.workOrder.number}`
                                                        : ''}
                                                </p>
                                                {expense.decision && (
                                                    <p className="text-xs text-muted-foreground">
                                                        {readable(
                                                            expense.decision
                                                                .decision,
                                                        )}{' '}
                                                        by{' '}
                                                        {
                                                            expense.decision
                                                                .decidedBy
                                                        }
                                                        :{' '}
                                                        {
                                                            expense.decision
                                                                .reason
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                            <p className="font-medium tabular">
                                                {money(
                                                    expense.amountMinor,
                                                    currency,
                                                )}
                                            </p>
                                            {can.decideExpense &&
                                                expense.status ===
                                                    'submitted' && (
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        className="rounded-full"
                                                        onClick={() =>
                                                            setDecideFor(
                                                                expense,
                                                            )
                                                        }
                                                    >
                                                        Decide
                                                    </Button>
                                                )}
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card
                        id="periods"
                        className="panel-enter panel-enter-delay-4 scroll-mt-20 gap-0 overflow-hidden py-0 shadow-none"
                    >
                        <CardHeader className="border-b py-4">
                            <CardTitle className="text-base">
                                Accounting periods
                            </CardTitle>
                            <CardDescription>
                                Locked months refuse new invoices, payments, and
                                expenses. Unlocking is a recorded event.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            <ul className="divide-y text-sm">
                                {periods
                                    .filter(
                                        (period, index) =>
                                            showAllPeriods ||
                                            index < 3 ||
                                            period.locked,
                                    )
                                    .map((period) => (
                                        <li
                                            key={period.key}
                                            className="flex items-center gap-3 px-5 py-2.5"
                                        >
                                            {period.locked ? (
                                                <Lock className="size-4 text-primary" />
                                            ) : (
                                                <LockOpen className="size-4 text-muted-foreground" />
                                            )}
                                            <div className="min-w-0 flex-1">
                                                <p className="font-medium">
                                                    {period.label}
                                                    <span className="text-xs font-normal text-muted-foreground">
                                                        {' '}
                                                        ·{' '}
                                                        {
                                                            period.activity
                                                                .invoices
                                                        }{' '}
                                                        inv ·{' '}
                                                        {
                                                            period.activity
                                                                .payments
                                                        }{' '}
                                                        rcpt
                                                    </span>
                                                </p>
                                                {period.lastEvent && (
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {readable(
                                                            period.lastEvent
                                                                .action,
                                                        )}{' '}
                                                        by{' '}
                                                        {period.lastEvent.actor}
                                                        :{' '}
                                                        {
                                                            period.lastEvent
                                                                .reason
                                                        }
                                                    </p>
                                                )}
                                            </div>
                                            {can.lockPeriods && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    className="rounded-full"
                                                    onClick={() =>
                                                        setPeriodAction({
                                                            period,
                                                            action: period.locked
                                                                ? 'unlocked'
                                                                : 'locked',
                                                        })
                                                    }
                                                >
                                                    {period.locked
                                                        ? 'Unlock'
                                                        : 'Lock'}
                                                </Button>
                                            )}
                                        </li>
                                    ))}
                            </ul>
                            {periods.length > 3 && (
                                <div className="border-t p-3">
                                    <Button
                                        variant="ghost"
                                        className="min-h-10 w-full"
                                        onClick={() =>
                                            setShowAllPeriods((value) => !value)
                                        }
                                    >
                                        {showAllPeriods
                                            ? 'Show recent months only'
                                            : `Show all ${periods.length} months`}
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <p className="flex items-center gap-2 rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                    <ShieldCheck className="size-4 shrink-0 text-primary" />
                    Payments, refunds, cash declarations, settlements, expense
                    decisions, and period locks are append-only ledgers
                    protected by database triggers. Invoice balances are
                    projections that the integrity check reconciles against
                    them.
                </p>
            </div>

            {can.manageDocuments && (
                <DocumentDialog
                    open={documentDialog.open}
                    onOpenChange={(open) =>
                        setDocumentDialog((current) => ({
                            open,
                            document: open ? current.document : null,
                        }))
                    }
                    document={documentDialog.document}
                    options={options}
                    currency={currency}
                />
            )}
            {transition && transitionCopy[transition.kind] && (
                <ReasonDialog
                    open
                    onOpenChange={(open) => !open && setTransition(null)}
                    title={transitionCopy[transition.kind].title}
                    description={transitionCopy[transition.kind].description}
                    url={`/finance/documents/${transition.document.id}/${transition.kind}`}
                    submitLabel={transitionCopy[transition.kind].label}
                    destructive={transitionCopy[transition.kind].destructive}
                />
            )}
            <CreditNoteDialog
                invoice={creditFor}
                onOpenChange={(open) => !open && setCreditFor(null)}
                currency={currency}
            />
            <PaymentDialog
                invoice={payFor}
                onOpenChange={(open) => !open && setPayFor(null)}
                methods={options.methods}
                currency={currency}
            />
            <RefundDialog
                payment={refundFor}
                onOpenChange={(open) => !open && setRefundFor(null)}
                currency={currency}
            />
            <DeclareCashDialog
                open={declareOpen}
                onOpenChange={setDeclareOpen}
                receipts={options.undeclaredCash}
                currency={currency}
            />
            <SettleCashDialog
                declaration={settleFor}
                onOpenChange={(open) => !open && setSettleFor(null)}
                currency={currency}
            />
            <ExpenseDialog
                open={expenseOpen}
                onOpenChange={setExpenseOpen}
                options={options}
            />
            <DecideExpenseDialog
                expense={decideFor}
                onOpenChange={(open) => !open && setDecideFor(null)}
                currency={currency}
            />
            {periodAction && (
                <ReasonDialog
                    open
                    onOpenChange={(open) => !open && setPeriodAction(null)}
                    title={`${periodAction.action === 'locked' ? 'Lock' : 'Unlock'} ${periodAction.period.label}`}
                    description={
                        periodAction.action === 'locked'
                            ? 'No invoice, payment, credit note, or expense dated in this month can be posted while it is locked.'
                            : 'Unlocking reopens the month for postings. The reason is kept in the period history and audit trail.'
                    }
                    url="/finance/period-locks"
                    submitLabel={
                        periodAction.action === 'locked'
                            ? 'Lock period'
                            : 'Unlock period'
                    }
                    extra={{
                        period_key: periodAction.period.key,
                        action: periodAction.action,
                    }}
                />
            )}
        </>
    );
}

FinanceWorkspace.layout = {
    breadcrumbs: [{ title: 'Finance', href: '/finance' }],
};
