import { Form, Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ArchiveRestore,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    ClipboardList,
    FileCheck2,
    FilePlus2,
    History,
    PackageCheck,
    Play,
    Plus,
    Search,
    Send,
    ShieldCheck,
    UserRound,
} from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';

type DocumentRow = {
    id: string;
    type: string;
    code: string;
    status: string;
    branchId: string;
    workOrderId: string | null;
    custodian: { id: number; name: string } | null;
    events?: TimelineEvent[];
};
type TimelineEvent = {
    id: string;
    type: string;
    fromStatus: string | null;
    toStatus: string;
    actor: string;
    reason: string;
    occurredAt: string | null;
    deviceCapturedAt: string | null;
};
type WorkOrder = {
    id: string;
    number: string;
    status: string;
    documentMode: string;
    requiredDocumentTypes: string[];
    branch: { id: string; code: string; name: string };
    technician: { id: number; name: string };
    appointment: {
        id: string;
        number: string;
        scheduledStart: string;
        serviceType: string;
    };
    client: { code: string; name: string };
    site: { code: string; name: string; city: string };
    documents: DocumentRow[];
    issuedAt: string | null;
    startedAt: string | null;
    submittedAt: string | null;
    reconciledAt: string | null;
};
type SelectedWorkOrder = WorkOrder & {
    snapshot: Record<string, unknown>;
    snapshotHash: string;
    events: TimelineEvent[];
};
type Props = {
    workOrders: {
        data: WorkOrder[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    selectedWorkOrder: SelectedWorkOrder | null;
    summary: {
        total: number;
        draft: number;
        active: number;
        openCustody: number;
        lost: number;
    };
    filters: {
        search: string;
        status: string;
        branchId: string;
        attention: string;
    };
    options: {
        branches: { id: string; code: string; name: string }[];
        appointments: {
            id: string;
            number: string;
            scheduledStart: string;
            serviceType: string;
            branch: { id: string; code: string; name: string };
            client: { code: string; name: string };
            site: { code: string; name: string; city: string };
            technician: { id: number; name: string };
        }[];
        availableDocuments: DocumentRow[];
    };
    permissions: {
        create: boolean;
        issue: boolean;
        execute: boolean;
        reconcile: boolean;
        cancel: boolean;
        registerDocument: boolean;
        returnDocument: boolean;
        reportLoss: boolean;
    };
};

type CommandAttempt = { idempotencyKey: string; capturedAt: string };

function newAttempt(): CommandAttempt {
    return {
        idempotencyKey: crypto.randomUUID(),
        capturedAt: new Date().toISOString(),
    };
}

function readable(value: string): string {
    return value.replaceAll('_', ' ');
}

function dateTime(value: string | null): string {
    if (!value) return 'Not recorded';
    return new Intl.DateTimeFormat('en-IN', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function tone(status: string): string {
    if (
        ['custody_reconciled', 'returned', 'recovered_returned'].includes(
            status,
        )
    )
        return 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300';
    if (['issued', 'in_progress'].includes(status))
        return 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300';
    if (['submitted', 'draft', 'available'].includes(status))
        return 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300';
    if (['lost', 'cancelled'].includes(status))
        return 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300';
    return '';
}

function PrepareDialog({
    options,
    children,
}: Pick<Props, 'options'> & { children: React.ReactNode }) {
    const [open, setOpen] = useState(false);
    const [appointmentId, setAppointmentId] = useState(
        options.appointments[0]?.id ?? '',
    );
    const [mode, setMode] = useState('digital');
    const attempt = useRef(newAttempt());
    const appointment = options.appointments.find(
        (item) => item.id === appointmentId,
    );
    const handleOpen = (next: boolean) => {
        if (next && !open) {
            attempt.current = newAttempt();
            setAppointmentId(options.appointments[0]?.id ?? '');
            setMode('digital');
        }
        setOpen(next);
    };

    return (
        <Dialog open={open} onOpenChange={handleOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Prepare work order</DialogTitle>
                    <DialogDescription>
                        Freeze the appointment, site, service, and technician
                        revision before field issue.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action="/work-orders"
                    method="post"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={attempt.current.idempotencyKey}
                            />
                            <input
                                type="hidden"
                                name="device_captured_at"
                                value={attempt.current.capturedAt}
                            />
                            <div className="grid gap-2">
                                <Label>Assigned appointment</Label>
                                <Select
                                    name="appointment_id"
                                    value={appointmentId}
                                    onValueChange={setAppointmentId}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue placeholder="Choose an assigned appointment" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.appointments.map((item) => (
                                            <SelectItem
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.number} ·{' '}
                                                {item.client.name} ·{' '}
                                                {item.technician.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.appointment_id} />
                            </div>
                            {appointment && (
                                <div className="grid gap-2 rounded-xl border bg-muted/20 p-4 text-sm sm:grid-cols-2">
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            Service site
                                        </p>
                                        <p className="font-medium">
                                            {appointment.site.name} ·{' '}
                                            {appointment.site.city}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            Scheduled
                                        </p>
                                        <p className="font-medium">
                                            {dateTime(
                                                appointment.scheduledStart,
                                            )}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            Service
                                        </p>
                                        <p className="font-medium">
                                            {appointment.serviceType}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="text-xs text-muted-foreground">
                                            Branch
                                        </p>
                                        <p className="font-medium">
                                            {appointment.branch.code}
                                        </p>
                                    </div>
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label>Document mode</Label>
                                <Select
                                    name="document_mode"
                                    value={mode}
                                    onValueChange={setMode}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="digital">
                                            Digital only
                                        </SelectItem>
                                        <SelectItem value="physical">
                                            Physical slips
                                        </SelectItem>
                                        <SelectItem value="hybrid">
                                            Hybrid
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </div>
                            {mode !== 'digital' && (
                                <div className="grid gap-2 rounded-xl border p-4">
                                    <Label>Required physical identities</Label>
                                    <label className="flex min-h-11 items-center gap-3">
                                        <input
                                            type="checkbox"
                                            name="required_document_types[]"
                                            value="job_slip"
                                            defaultChecked
                                        />{' '}
                                        Numbered job slip
                                    </label>
                                    <label className="flex min-h-11 items-center gap-3">
                                        <input
                                            type="checkbox"
                                            name="required_document_types[]"
                                            value="signed_slip"
                                        />{' '}
                                        Signed slip
                                    </label>
                                    <InputError
                                        message={errors.required_document_types}
                                    />
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label>Preparation reason</Label>
                                <Input
                                    name="reason"
                                    required
                                    defaultValue="Prepared for the assigned service appointment."
                                />
                                <InputError message={errors.reason} />
                                <InputError message={errors.work_order} />
                            </div>
                            <DialogFooter>
                                <Button
                                    variant="outline"
                                    type="button"
                                    onClick={() => setOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button disabled={processing || !appointmentId}>
                                    {processing && <Spinner />} Prepare work
                                    order
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function RegisterDocumentDialog({
    options,
    children,
}: Pick<Props, 'options'> & { children: React.ReactNode }) {
    const [open, setOpen] = useState(false);
    const attempt = useRef(newAttempt());
    const handleOpen = (next: boolean) => {
        if (next && !open) attempt.current = newAttempt();
        setOpen(next);
    };
    return (
        <Dialog open={open} onOpenChange={handleOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Register physical slip</DialogTitle>
                    <DialogDescription>
                        Each printed code is permanent and can be issued only
                        once.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action="/job-documents"
                    method="post"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={attempt.current.idempotencyKey}
                            />
                            <input
                                type="hidden"
                                name="device_captured_at"
                                value={attempt.current.capturedAt}
                            />
                            <div className="grid gap-2">
                                <Label>Branch</Label>
                                <Select
                                    name="branch_id"
                                    defaultValue={options.branches[0]?.id}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.branches.map((item) => (
                                            <SelectItem
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.code} · {item.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.branch_id} />
                            </div>
                            <div className="grid gap-2 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Type</Label>
                                    <Select
                                        name="document_type"
                                        defaultValue="job_slip"
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="job_slip">
                                                Job slip
                                            </SelectItem>
                                            <SelectItem value="signed_slip">
                                                Signed slip
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </div>
                                <div className="grid gap-2">
                                    <Label>Printed code</Label>
                                    <Input
                                        name="code"
                                        required
                                        className="font-mono uppercase"
                                        placeholder="NPFS-0201"
                                    />
                                    <InputError message={errors.code} />
                                </div>
                            </div>
                            <input
                                type="hidden"
                                name="reason"
                                value="Registered in verified office custody."
                            />
                            <InputError message={errors.document} />
                            <DialogFooter>
                                <Button
                                    variant="outline"
                                    type="button"
                                    onClick={() => setOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button disabled={processing}>
                                    {processing && <Spinner />} Register slip
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function WorkOrderActionDialog({
    order,
    options,
    permissions,
}: {
    order: WorkOrder;
    options: Props['options'];
    permissions: Props['permissions'];
}) {
    const actions = [
        ...(order.status === 'draft' && permissions.issue
            ? [{ value: 'issued', label: 'Issue to technician' }]
            : []),
        ...(order.status === 'draft' && permissions.cancel
            ? [{ value: 'cancelled', label: 'Cancel draft' }]
            : []),
        ...(order.status === 'issued' && permissions.execute
            ? [{ value: 'started', label: 'Start field work' }]
            : []),
        ...(order.status === 'in_progress' && permissions.execute
            ? [{ value: 'submitted', label: 'Submit field work' }]
            : []),
        ...(order.status === 'submitted' && permissions.reconcile
            ? [{ value: 'custody_reconciled', label: 'Reconcile custody' }]
            : []),
    ];
    const [open, setOpen] = useState(false);
    const [action, setAction] = useState(actions[0]?.value ?? '');
    const attempt = useRef(newAttempt());
    const handleOpen = (next: boolean) => {
        if (next && !open) {
            attempt.current = newAttempt();
            setAction(actions[0]?.value ?? '');
        }
        setOpen(next);
    };
    const available = options.availableDocuments.filter(
        (item) =>
            item.branchId === order.branch.id &&
            order.requiredDocumentTypes.includes(item.type),
    );

    if (actions.length === 0) return null;
    return (
        <Dialog open={open} onOpenChange={handleOpen}>
            <DialogTrigger asChild>
                <Button size="sm">
                    <Send /> Record action
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Update {order.number}</DialogTitle>
                    <DialogDescription>
                        The command is retry-safe and appends permanent
                        lifecycle evidence.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={`/work-orders/${order.id}/transitions`}
                    method="post"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={attempt.current.idempotencyKey}
                            />
                            <input
                                type="hidden"
                                name="device_captured_at"
                                value={attempt.current.capturedAt}
                            />
                            <div className="grid gap-2">
                                <Label>Action</Label>
                                <Select
                                    name="event_type"
                                    value={action}
                                    onValueChange={setAction}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {actions.map((item) => (
                                            <SelectItem
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            {action === 'issued' &&
                                order.documentMode !== 'digital' &&
                                order.requiredDocumentTypes.map((type) => (
                                    <div key={type} className="grid gap-2">
                                        <Label>{readable(type)}</Label>
                                        <Select name="job_document_ids[]">
                                            <SelectTrigger className="w-full">
                                                <SelectValue
                                                    placeholder={`Choose available ${readable(type)}`}
                                                />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {available
                                                    .filter(
                                                        (item) =>
                                                            item.type === type,
                                                    )
                                                    .map((item) => (
                                                        <SelectItem
                                                            key={item.id}
                                                            value={item.id}
                                                        >
                                                            {item.code}
                                                        </SelectItem>
                                                    ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.job_document_ids}
                                        />
                                    </div>
                                ))}
                            <div className="grid gap-2">
                                <Label>Reason / handover evidence</Label>
                                <Input
                                    name="reason"
                                    required
                                    defaultValue={
                                        action === 'issued'
                                            ? 'Issued to the assigned technician for the scheduled visit.'
                                            : ''
                                    }
                                />
                                <InputError message={errors.reason} />
                                <InputError message={errors.transition} />
                            </div>
                            <DialogFooter>
                                <Button
                                    variant="outline"
                                    type="button"
                                    onClick={() => setOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button disabled={processing}>
                                    {processing && <Spinner />} Append evidence
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function DocumentActionDialog({
    document,
    permissions,
}: {
    document: DocumentRow;
    permissions: Props['permissions'];
}) {
    const actions = [
        ...(document.status === 'issued' && permissions.returnDocument
            ? [{ value: 'returned', label: 'Record return' }]
            : []),
        ...(document.status === 'issued' && permissions.reportLoss
            ? [{ value: 'lost_reported', label: 'Report lost' }]
            : []),
        ...(document.status === 'lost' && permissions.returnDocument
            ? [{ value: 'recovered', label: 'Record recovery' }]
            : []),
    ];
    const [open, setOpen] = useState(false);
    const [action, setAction] = useState(actions[0]?.value ?? '');
    const attempt = useRef(newAttempt());
    if (actions.length === 0) return null;
    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                if (next && !open) {
                    attempt.current = newAttempt();
                    setAction(actions[0]?.value ?? '');
                }
                setOpen(next);
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <PackageCheck /> Update slip
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>{document.code}</DialogTitle>
                    <DialogDescription>
                        Return, loss, and recovery remain visible in the custody
                        ledger.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={`/job-documents/${document.id}/transitions`}
                    method="post"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={attempt.current.idempotencyKey}
                            />
                            <input
                                type="hidden"
                                name="device_captured_at"
                                value={attempt.current.capturedAt}
                            />
                            <div className="grid gap-2">
                                <Label>Action</Label>
                                <Select
                                    name="event_type"
                                    value={action}
                                    onValueChange={setAction}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {actions.map((item) => (
                                            <SelectItem
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                            <div className="grid gap-2">
                                <Label>Evidence note</Label>
                                <Input
                                    name="reason"
                                    required
                                    placeholder="Who returned or reported it, and where it was verified"
                                />
                                <InputError message={errors.reason} />
                                <InputError
                                    message={errors.document_transition}
                                />
                            </div>
                            <DialogFooter>
                                <Button disabled={processing}>
                                    {processing && <Spinner />} Append custody
                                    event
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function WorkOrdersIndex({
    workOrders,
    selectedWorkOrder,
    summary,
    filters,
    options,
    permissions,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const query = useMemo(
        () => ({
            search,
            status: filters.status,
            branch_id: filters.branchId,
            attention: filters.attention,
        }),
        [search, filters],
    );
    const apply = (changes: Record<string, string>) =>
        router.get(
            '/work-orders',
            { ...query, ...changes },
            { preserveState: true, replace: true },
        );
    const openOrder = (order: WorkOrder) =>
        router.get(
            '/work-orders',
            { ...query, selected: order.id },
            { preserveState: true, preserveScroll: true },
        );
    const closeOrder = () =>
        router.get('/work-orders', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        });
    const pageHref = (page: number) =>
        `/work-orders?${new URLSearchParams({ ...query, page: String(page) }).toString()}`;
    const metrics: [string, number, LucideIcon][] = [
        ['Total orders', summary.total, ClipboardList],
        ['Ready to issue', summary.draft, FileCheck2],
        ['Active field work', summary.active, Play],
        ['Open custody', summary.openCustody, ArchiveRestore],
        ['Lost slips', summary.lost, AlertTriangle],
    ];

    return (
        <div className="space-y-5 p-4 sm:p-6">
            <Head title="Work orders & slips" />
            <div className="flex flex-col justify-between gap-3 lg:flex-row lg:items-end">
                <div>
                    <p className="text-xs font-semibold tracking-[0.18em] text-emerald-700 uppercase">
                        Field evidence control
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                        Work orders & physical slips
                    </h1>
                    <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                        Freeze the visit instruction, issue numbered paper to
                        the assigned technician, and reconcile every return
                        without treating submission as final visit completion.
                    </p>
                </div>
                <div className="flex flex-wrap gap-2">
                    {permissions.registerDocument && (
                        <RegisterDocumentDialog options={options}>
                            <Button variant="outline" className="min-h-11">
                                <FilePlus2 /> Register slip
                            </Button>
                        </RegisterDocumentDialog>
                    )}
                    {permissions.create && (
                        <PrepareDialog options={options}>
                            <Button
                                className="min-h-11"
                                disabled={options.appointments.length === 0}
                            >
                                <Plus /> Prepare work order
                            </Button>
                        </PrepareDialog>
                    )}
                </div>
            </div>
            <div className="grid grid-cols-2 gap-3 xl:grid-cols-5">
                {metrics.map(([label, value, Icon]) => (
                    <Card
                        key={label}
                        className="shadow-none last:col-span-2 xl:last:col-span-1"
                    >
                        <CardContent className="flex items-center gap-3 p-3 sm:p-4">
                            <div className="rounded-xl bg-emerald-500/10 p-2 text-emerald-700">
                                <Icon className="size-5" />
                            </div>
                            <div>
                                <p className="text-xl font-semibold">{value}</p>
                                <p className="text-xs text-muted-foreground">
                                    {label}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>
            <Card className="shadow-none">
                <CardContent className="grid gap-3 p-4 lg:grid-cols-[minmax(260px,1fr)_180px_180px_180px]">
                    <form
                        onSubmit={(event) => {
                            event.preventDefault();
                            apply({ search });
                        }}
                        className="relative"
                    >
                        <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                        <Input
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            className="h-11 pl-9"
                            placeholder="Work order, appointment, client or site"
                        />
                    </form>
                    <Select
                        value={filters.status}
                        onValueChange={(value) => apply({ status: value })}
                    >
                        <SelectTrigger className="min-h-11 w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            {[
                                'all',
                                'draft',
                                'issued',
                                'in_progress',
                                'submitted',
                                'custody_reconciled',
                                'cancelled',
                            ].map((value) => (
                                <SelectItem key={value} value={value}>
                                    {value === 'all'
                                        ? 'All statuses'
                                        : readable(value)}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                    <Select
                        value={filters.attention}
                        onValueChange={(value) => apply({ attention: value })}
                    >
                        <SelectTrigger className="min-h-11 w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All attention</SelectItem>
                            <SelectItem value="ready">
                                Ready to issue
                            </SelectItem>
                            <SelectItem value="open_custody">
                                Open custody
                            </SelectItem>
                            <SelectItem value="lost">Lost slips</SelectItem>
                        </SelectContent>
                    </Select>
                    <Select
                        value={filters.branchId}
                        onValueChange={(value) => apply({ branch_id: value })}
                    >
                        <SelectTrigger className="min-h-11 w-full">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All branches</SelectItem>
                            {options.branches.map((item) => (
                                <SelectItem key={item.id} value={item.id}>
                                    {item.code} · {item.name}
                                </SelectItem>
                            ))}
                        </SelectContent>
                    </Select>
                </CardContent>
            </Card>
            <Card className="overflow-hidden shadow-none">
                <CardHeader className="border-b">
                    <CardTitle className="text-base">
                        Operational queue
                    </CardTitle>
                    <CardDescription>
                        {workOrders.meta.total} controlled work orders
                    </CardDescription>
                </CardHeader>
                <CardContent className="p-0">
                    {workOrders.data.length === 0 ? (
                        <div className="p-10 text-center text-sm text-muted-foreground">
                            <ClipboardCheck className="mx-auto mb-3 size-8" />
                            No work orders match these filters.
                        </div>
                    ) : (
                        <div className="divide-y">
                            {workOrders.data.map((order) => (
                                <button
                                    key={order.id}
                                    type="button"
                                    onClick={() => openOrder(order)}
                                    className="grid w-full gap-3 p-4 text-left transition-colors hover:bg-muted/40 sm:grid-cols-[170px_minmax(220px,1.2fr)_minmax(180px,1fr)_160px]"
                                >
                                    <div>
                                        <p className="font-mono text-sm font-semibold">
                                            {order.number}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {order.appointment.number}
                                        </p>
                                    </div>
                                    <div className="min-w-0">
                                        <p className="truncate text-sm font-medium">
                                            {order.client.name}
                                        </p>
                                        <p className="mt-1 truncate text-xs text-muted-foreground">
                                            {order.site.name} ·{' '}
                                            {order.appointment.serviceType}
                                        </p>
                                    </div>
                                    <div>
                                        <p className="flex items-center gap-1.5 text-sm">
                                            <UserRound className="size-4" />
                                            {order.technician.name}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {dateTime(
                                                order.appointment
                                                    .scheduledStart,
                                            )}
                                        </p>
                                    </div>
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Badge
                                            variant="outline"
                                            className={tone(order.status)}
                                        >
                                            {readable(order.status)}
                                        </Badge>
                                        {order.documents.some(
                                            (item) => item.status === 'lost',
                                        ) && (
                                            <Badge variant="destructive">
                                                Lost slip
                                            </Badge>
                                        )}
                                        {order.documents.some(
                                            (item) => item.status === 'issued',
                                        ) && (
                                            <Badge variant="outline">
                                                Open custody
                                            </Badge>
                                        )}
                                    </div>
                                </button>
                            ))}
                        </div>
                    )}
                </CardContent>
            </Card>
            {workOrders.meta.lastPage > 1 && (
                <div className="flex items-center justify-between text-sm">
                    <span>
                        Page {workOrders.meta.currentPage} of{' '}
                        {workOrders.meta.lastPage}
                    </span>
                    <div className="flex gap-2">
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={pageHref(
                                    Math.max(
                                        1,
                                        workOrders.meta.currentPage - 1,
                                    ),
                                )}
                            >
                                <ChevronLeft /> Previous
                            </Link>
                        </Button>
                        <Button asChild variant="outline" size="sm">
                            <Link
                                href={pageHref(
                                    Math.min(
                                        workOrders.meta.lastPage,
                                        workOrders.meta.currentPage + 1,
                                    ),
                                )}
                            >
                                Next <ChevronRight />
                            </Link>
                        </Button>
                    </div>
                </div>
            )}
            <Sheet
                open={selectedWorkOrder !== null}
                onOpenChange={(next) => !next && closeOrder()}
            >
                <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
                    {selectedWorkOrder && (
                        <>
                            <SheetHeader className="border-b p-5 pr-12">
                                <div className="flex flex-wrap items-center gap-2">
                                    <SheetTitle>
                                        {selectedWorkOrder.number}
                                    </SheetTitle>
                                    <Badge
                                        variant="outline"
                                        className={tone(
                                            selectedWorkOrder.status,
                                        )}
                                    >
                                        {readable(selectedWorkOrder.status)}
                                    </Badge>
                                    <Badge variant="outline">
                                        {readable(
                                            selectedWorkOrder.documentMode,
                                        )}
                                    </Badge>
                                </div>
                                <SheetDescription>
                                    {selectedWorkOrder.client.name} ·{' '}
                                    {selectedWorkOrder.site.name}
                                </SheetDescription>
                            </SheetHeader>
                            <div className="grid gap-6 p-5">
                                <div className="flex flex-wrap gap-2">
                                    <WorkOrderActionDialog
                                        order={selectedWorkOrder}
                                        options={options}
                                        permissions={permissions}
                                    />
                                </div>
                                <section>
                                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Frozen appointment revision
                                    </h3>
                                    <div className="grid gap-3 rounded-xl border p-4 text-sm sm:grid-cols-2">
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                Appointment
                                            </p>
                                            <p className="font-medium">
                                                {
                                                    selectedWorkOrder
                                                        .appointment.number
                                                }
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                Technician
                                            </p>
                                            <p className="font-medium">
                                                {
                                                    selectedWorkOrder.technician
                                                        .name
                                                }
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                Service
                                            </p>
                                            <p className="font-medium">
                                                {
                                                    selectedWorkOrder
                                                        .appointment.serviceType
                                                }
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs text-muted-foreground">
                                                Snapshot hash
                                            </p>
                                            <p
                                                className="truncate font-mono text-xs"
                                                title={
                                                    selectedWorkOrder.snapshotHash
                                                }
                                            >
                                                {selectedWorkOrder.snapshotHash}
                                            </p>
                                        </div>
                                    </div>
                                </section>
                                <section>
                                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Physical document custody
                                    </h3>
                                    {selectedWorkOrder.documents.length ===
                                    0 ? (
                                        <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                            Digital work order—no physical slip
                                            is required.
                                        </p>
                                    ) : (
                                        <div className="grid gap-3">
                                            {selectedWorkOrder.documents.map(
                                                (document) => (
                                                    <div
                                                        key={document.id}
                                                        className="rounded-xl border p-4"
                                                    >
                                                        <div className="flex flex-wrap items-start justify-between gap-3">
                                                            <div>
                                                                <p className="font-mono text-sm font-semibold">
                                                                    {
                                                                        document.code
                                                                    }
                                                                </p>
                                                                <p className="mt-1 text-xs text-muted-foreground">
                                                                    {readable(
                                                                        document.type,
                                                                    )}{' '}
                                                                    ·{' '}
                                                                    {document
                                                                        .custodian
                                                                        ?.name ??
                                                                        'Office custody'}
                                                                </p>
                                                            </div>
                                                            <div className="flex gap-2">
                                                                <Badge
                                                                    variant="outline"
                                                                    className={tone(
                                                                        document.status,
                                                                    )}
                                                                >
                                                                    {readable(
                                                                        document.status,
                                                                    )}
                                                                </Badge>
                                                                <DocumentActionDialog
                                                                    document={
                                                                        document
                                                                    }
                                                                    permissions={
                                                                        permissions
                                                                    }
                                                                />
                                                            </div>
                                                        </div>
                                                        {document.events &&
                                                            document.events
                                                                .length > 0 && (
                                                                <div className="mt-4 space-y-3 border-t pt-3">
                                                                    {document.events.map(
                                                                        (
                                                                            event,
                                                                        ) => (
                                                                            <div
                                                                                key={
                                                                                    event.id
                                                                                }
                                                                                className="grid grid-cols-[16px_1fr] gap-2 text-xs"
                                                                            >
                                                                                <History className="mt-0.5 size-3.5 text-muted-foreground" />
                                                                                <div>
                                                                                    <p className="font-medium">
                                                                                        {readable(
                                                                                            event.type,
                                                                                        )}{' '}
                                                                                        ·{' '}
                                                                                        {
                                                                                            event.actor
                                                                                        }
                                                                                    </p>
                                                                                    <p className="text-muted-foreground">
                                                                                        {
                                                                                            event.reason
                                                                                        }{' '}
                                                                                        ·{' '}
                                                                                        {dateTime(
                                                                                            event.occurredAt,
                                                                                        )}
                                                                                    </p>
                                                                                </div>
                                                                            </div>
                                                                        ),
                                                                    )}
                                                                </div>
                                                            )}
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    )}
                                </section>
                                <section>
                                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Work-order lifecycle
                                    </h3>
                                    <div className="space-y-3">
                                        {selectedWorkOrder.events.map(
                                            (event) => (
                                                <div
                                                    key={event.id}
                                                    className="grid grid-cols-[24px_1fr] gap-3 rounded-xl border p-3"
                                                >
                                                    <ShieldCheck className="mt-0.5 size-4 text-emerald-700" />
                                                    <div>
                                                        <div className="flex flex-wrap justify-between gap-2">
                                                            <p className="text-sm font-medium">
                                                                {readable(
                                                                    event.type,
                                                                )}{' '}
                                                                · {event.actor}
                                                            </p>
                                                            <span className="text-xs text-muted-foreground">
                                                                {dateTime(
                                                                    event.occurredAt,
                                                                )}
                                                            </span>
                                                        </div>
                                                        <p className="mt-1 text-xs text-muted-foreground">
                                                            {event.reason}
                                                        </p>
                                                    </div>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                </section>
                            </div>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </div>
    );
}
