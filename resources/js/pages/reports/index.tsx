import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    CalendarRange,
    Download,
    FileArchive,
    Fingerprint,
    FlaskConical,
    Lock,
    ShieldAlert,
    ShieldCheck,
    Timer,
    UsersRound,
} from 'lucide-react';
import { useState } from 'react';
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
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';

type Integrity = {
    healthy: boolean;
    driver: string;
    verified_at: string;
    triggers: { expected: number; installed: number; missing: string[] };
    violations: Record<string, number>;
};
type Queue = {
    key: string;
    label: string;
    count: number;
    href: string;
    tone: 'critical' | 'warning' | 'review';
};
type ExpiryRow = {
    batchId: string;
    lotNumber: string;
    product: { sku: string; name: string; unit: string };
    expiresOn: string | null;
    daysLeft: number | null;
    onHand: string;
    status: string;
    tone: 'critical' | 'warning' | 'watch';
};
type TechnicianRow = {
    technicianId: number;
    name: string;
    allocations: number;
    open: number;
    issued: string;
    consumed: string;
    returned: string;
    writtenOff: string;
    unaccounted: string;
    pendingExceptions: number;
    variancePercent: number;
    units: string[];
};
type BatchRow = {
    batchId: string;
    lotNumber: string;
    expiresOn: string | null;
    product: { sku: string; name: string; unit: string };
    issued: string;
    consumed: string;
    workOrders: number;
    clients: number;
    lastUsedAt: string | null;
};
type ExportRow = {
    id: string;
    fileName: string;
    periodStart: string;
    periodEnd: string;
    sizeBytes: number;
    sha256: string;
    requestedBy: string;
    createdAt: string;
    expiresAt: string;
    expired: boolean;
    healthy: boolean;
    files: number;
    rows: number;
    downloadUrl: string | null;
};
type Props = {
    period: { start: string; end: string };
    integrity: Integrity;
    queues: Queue[];
    expiryWatch: ExpiryRow[];
    technicians: TechnicianRow[];
    batches: BatchRow[];
    totals: {
        allocations: number;
        issued: string;
        consumed: string;
        returned: string;
        writtenOff: string;
        openExceptions: number;
    };
    exports: ExportRow[];
    can: { export: boolean };
    retentionDays: number;
};

const toneClasses: Record<string, string> = {
    critical: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    warning: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    review: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    watch: 'bg-muted text-muted-foreground',
};

function formatBytes(bytes: number): string {
    if (bytes < 1024) return `${bytes} B`;
    if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
    return `${(bytes / (1024 * 1024)).toFixed(2)} MB`;
}

function formatDateTime(value: string | null): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

function formatDate(value: string | null): string {
    if (!value) return '—';
    return new Intl.DateTimeFormat(undefined, { dateStyle: 'medium' }).format(
        new Date(`${value}T00:00:00`),
    );
}

function readableCheck(name: string): string {
    const [group, subject] = name.split(':');
    const labels: Record<string, string> = {
        tenant: 'Tenant boundary',
        reversal: 'Reversal link',
        balance: 'Stock balance',
        equation: 'Reconciliation equation',
        visit: 'Visit version',
    };
    return `${labels[group] ?? group} · ${(subject ?? '').replaceAll('_', ' ')}`;
}

function PeriodForm({ period }: { period: Props['period'] }) {
    const [start, setStart] = useState(period.start);
    const [end, setEnd] = useState(period.end);

    return (
        <form
            className="flex flex-wrap items-end gap-3"
            onSubmit={(event) => {
                event.preventDefault();
                router.get(
                    '/reports',
                    { period_start: start, period_end: end },
                    {
                        preserveState: true,
                        preserveScroll: true,
                        replace: true,
                    },
                );
            }}
        >
            <div className="grid gap-1.5">
                <Label htmlFor="period-start" className="text-xs">
                    From
                </Label>
                <Input
                    id="period-start"
                    type="date"
                    value={start}
                    max={end}
                    onChange={(event) => setStart(event.target.value)}
                    className="h-10 w-40 bg-background"
                />
            </div>
            <div className="grid gap-1.5">
                <Label htmlFor="period-end" className="text-xs">
                    To
                </Label>
                <Input
                    id="period-end"
                    type="date"
                    value={end}
                    min={start}
                    onChange={(event) => setEnd(event.target.value)}
                    className="h-10 w-40 bg-background"
                />
            </div>
            <Button type="submit" variant="outline" className="h-10">
                <CalendarRange className="size-4" /> Apply period
            </Button>
        </form>
    );
}

function ExportDialog({
    period,
    retentionDays,
}: {
    period: Props['period'];
    retentionDays: number;
}) {
    const { errors } = usePage().props as { errors?: Record<string, string> };
    const [open, setOpen] = useState(false);
    const [start, setStart] = useState(period.start);
    const [end, setEnd] = useState(period.end);
    const [processing, setProcessing] = useState(false);

    return (
        <>
            <Button
                className="h-10 rounded-full bg-signal px-4 text-signal-foreground hover:bg-signal/90"
                onClick={() => setOpen(true)}
            >
                <FileArchive className="size-4" /> Generate audit pack
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Generate a sealed audit pack</DialogTitle>
                        <DialogDescription>
                            Every append-only ledger for the period is exported
                            as CSV with a current stock snapshot, the database
                            integrity verdict, and a manifest carrying a SHA-256
                            for each file. The pack is recorded in the export
                            ledger and expires after {retentionDays} days.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label htmlFor="export-start">Period start</Label>
                            <Input
                                id="export-start"
                                type="date"
                                value={start}
                                max={end}
                                onChange={(event) =>
                                    setStart(event.target.value)
                                }
                                className="min-h-11"
                            />
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="export-end">Period end</Label>
                            <Input
                                id="export-end"
                                type="date"
                                value={end}
                                min={start}
                                onChange={(event) => setEnd(event.target.value)}
                                className="min-h-11"
                            />
                        </div>
                    </div>
                    {errors?.period_end || errors?.period_start ? (
                        <p role="alert" className="text-sm text-destructive">
                            {errors.period_start ?? errors.period_end}
                        </p>
                    ) : null}
                    <div className="flex justify-end gap-2">
                        <Button variant="ghost" onClick={() => setOpen(false)}>
                            Cancel
                        </Button>
                        <Button
                            disabled={processing}
                            onClick={() => {
                                setProcessing(true);
                                router.post(
                                    '/reports/exports',
                                    { period_start: start, period_end: end },
                                    {
                                        preserveScroll: true,
                                        onSuccess: () => setOpen(false),
                                        onFinish: () => setProcessing(false),
                                    },
                                );
                            }}
                        >
                            <Lock className="size-4" />
                            {processing ? 'Sealing…' : 'Seal and record'}
                        </Button>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}

export default function ReportsIndex({
    period,
    integrity,
    queues,
    expiryWatch,
    technicians,
    batches,
    totals,
    exports,
    can,
    retentionDays,
}: Props) {
    const violations = Object.entries(integrity.violations);
    const failing = violations.filter(([, count]) => count > 0);
    const queueTotal = queues.reduce((sum, queue) => sum + queue.count, 0);
    const stats = [
        {
            label: 'Allocations in period',
            value: totals.allocations,
            hint: `${totals.issued} issued across all units`,
            icon: FlaskConical,
            bar: 'bg-primary',
        },
        {
            label: 'Consumed on site',
            value: totals.consumed,
            hint: `${totals.returned} returned to stock`,
            icon: ShieldCheck,
            bar: 'bg-signal',
        },
        {
            label: 'Written off',
            value: totals.writtenOff,
            hint: 'Approved waste, damage, and loss',
            icon: AlertTriangle,
            bar: 'bg-chart-5',
        },
        {
            label: 'Open queues',
            value: queueTotal,
            hint: `${totals.openExceptions} material exceptions pending`,
            icon: Timer,
            bar: 'bg-chart-3',
        },
    ];

    return (
        <>
            <Head title="Reports & audit" />
            <div className="page-shell">
                <section className="panel-enter grain relative overflow-hidden rounded-2xl hero-mesh p-5 shadow-lg shadow-black/10 md:p-7">
                    <div className="relative z-10 flex flex-col gap-6 lg:flex-row lg:items-end lg:justify-between">
                        <div className="max-w-2xl">
                            <p className="flex items-center gap-2 eyebrow text-signal">
                                <Fingerprint className="size-4" />
                                Reports & audit evidence
                            </p>
                            <h1 className="mt-3 font-display text-4xl leading-[1.05] tracking-tight md:text-5xl">
                                Answer the month-end audit{' '}
                                <span className="text-signal italic">
                                    from the ledgers
                                </span>
                                .
                            </h1>
                            <p className="mt-3 max-w-xl text-sm text-ink-foreground/75 md:text-base">
                                Traceability, variance, expiry, and exception
                                figures below are derived from append-only
                                records. The same records seal into a hashed
                                audit pack.
                            </p>
                        </div>
                        <div className="flex flex-col items-start gap-3 lg:items-end">
                            <div
                                className={`flex items-center gap-3 rounded-xl border px-4 py-3 ${
                                    integrity.healthy
                                        ? 'border-signal/40 bg-signal/10'
                                        : 'border-rose-400/40 bg-rose-500/15'
                                }`}
                            >
                                {integrity.healthy ? (
                                    <ShieldCheck className="size-6 text-signal" />
                                ) : (
                                    <ShieldAlert className="size-6 text-rose-300" />
                                )}
                                <div>
                                    <p className="text-sm font-semibold">
                                        {integrity.healthy
                                            ? 'Database controls verified'
                                            : 'Integrity attention required'}
                                    </p>
                                    <p className="text-xs text-ink-foreground/70">
                                        {integrity.triggers.installed}/
                                        {integrity.triggers.expected}{' '}
                                        immutability and tenant triggers on{' '}
                                        {integrity.driver}
                                        {' · '}
                                        {failing.length} failing check
                                        {failing.length === 1 ? '' : 's'}
                                    </p>
                                </div>
                            </div>
                            {can.export ? (
                                <ExportDialog
                                    period={period}
                                    retentionDays={retentionDays}
                                />
                            ) : null}
                        </div>
                    </div>
                </section>

                <section className="flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
                    <div>
                        <p className="eyebrow text-muted-foreground">Period</p>
                        <p className="font-display text-2xl">
                            {formatDate(period.start)} –{' '}
                            {formatDate(period.end)}
                        </p>
                    </div>
                    <PeriodForm period={period} />
                </section>

                <section className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    {stats.map((stat, index) => (
                        <div
                            key={stat.label}
                            className={`panel-enter stat-tile panel-enter-delay-${Math.min(index, 3)} p-4`}
                        >
                            <span
                                className={`absolute inset-y-0 left-0 w-1 ${stat.bar}`}
                            />
                            <div className="flex items-start justify-between gap-3 pl-2">
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        {stat.label}
                                    </p>
                                    <p className="mt-1 font-display text-3xl tabular">
                                        {stat.value}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {stat.hint}
                                    </p>
                                </div>
                                <stat.icon className="size-5 text-muted-foreground" />
                            </div>
                        </div>
                    ))}
                </section>

                <div className="grid gap-5 xl:grid-cols-[1.4fr_1fr]">
                    <Card className="panel-enter">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 font-display text-xl">
                                <UsersRound className="size-5 text-primary" />
                                Technician material variance
                            </CardTitle>
                            <CardDescription>
                                Issued against consumed, returned, and
                                written-off quantities for allocations issued in
                                the period. Superseded outcomes are excluded.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {technicians.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No material allocations were issued in this
                                    period.
                                </p>
                            ) : (
                                <div className="overflow-x-auto">
                                    <table className="w-full text-sm">
                                        <thead className="text-left text-xs text-muted-foreground">
                                            <tr className="border-b">
                                                <th className="py-2 pr-3 font-medium">
                                                    Technician
                                                </th>
                                                <th className="py-2 pr-3 text-right font-medium">
                                                    Issued
                                                </th>
                                                <th className="py-2 pr-3 text-right font-medium">
                                                    Consumed
                                                </th>
                                                <th className="py-2 pr-3 text-right font-medium">
                                                    Returned
                                                </th>
                                                <th className="py-2 pr-3 text-right font-medium">
                                                    Written off
                                                </th>
                                                <th className="py-2 pr-3 text-right font-medium">
                                                    Variance
                                                </th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            {technicians.map((row) => (
                                                <tr
                                                    key={row.technicianId}
                                                    className="border-b last:border-0"
                                                >
                                                    <td className="py-2.5 pr-3">
                                                        <p className="font-medium">
                                                            {row.name}
                                                        </p>
                                                        <p className="text-xs text-muted-foreground">
                                                            {row.allocations}{' '}
                                                            allocations ·{' '}
                                                            {row.open} open
                                                            {row.pendingExceptions >
                                                            0
                                                                ? ` · ${row.pendingExceptions} pending`
                                                                : ''}
                                                            {' · '}
                                                            {row.units.join(
                                                                ', ',
                                                            )}
                                                        </p>
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular">
                                                        {row.issued}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular">
                                                        {row.consumed}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular">
                                                        {row.returned}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right tabular">
                                                        {row.writtenOff}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right">
                                                        <Badge
                                                            variant="outline"
                                                            className={
                                                                row.variancePercent >=
                                                                10
                                                                    ? toneClasses.critical
                                                                    : row.variancePercent >
                                                                        0
                                                                      ? toneClasses.warning
                                                                      : toneClasses.watch
                                                            }
                                                        >
                                                            {
                                                                row.variancePercent
                                                            }
                                                            %
                                                        </Badge>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="panel-enter panel-enter-delay-1">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 font-display text-xl">
                                <Timer className="size-5 text-primary" />
                                Exception queues
                            </CardTitle>
                            <CardDescription>
                                Office decisions an auditor expects cleared
                                before month end.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="grid gap-2">
                            {queues.map((queue) => (
                                <Link
                                    key={queue.key}
                                    href={queue.href}
                                    className="flex items-center justify-between gap-3 rounded-lg border px-3 py-2.5 transition-colors hover:bg-muted/60"
                                >
                                    <span className="text-sm">
                                        {queue.label}
                                    </span>
                                    <span className="flex items-center gap-2">
                                        <Badge
                                            variant="outline"
                                            className={`tabular ${
                                                queue.count === 0
                                                    ? toneClasses.watch
                                                    : toneClasses[queue.tone]
                                            }`}
                                        >
                                            {queue.count}
                                        </Badge>
                                        <ArrowUpRight className="size-4 text-muted-foreground" />
                                    </span>
                                </Link>
                            ))}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-5 xl:grid-cols-2">
                    <Card className="panel-enter">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 font-display text-xl">
                                <FlaskConical className="size-5 text-primary" />
                                Batch traceability
                            </CardTitle>
                            <CardDescription>
                                Which lots reached which jobs in the period,
                                with effective consumed quantity.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {batches.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No batch-tracked material was issued in this
                                    period.
                                </p>
                            ) : (
                                <ul className="divide-y">
                                    {batches.map((batch) => (
                                        <li
                                            key={batch.batchId}
                                            className="flex flex-wrap items-center justify-between gap-3 py-3"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {batch.product.name}{' '}
                                                    <span className="text-muted-foreground">
                                                        · lot {batch.lotNumber}
                                                    </span>
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {batch.product.sku} ·{' '}
                                                    {batch.workOrders} work
                                                    order
                                                    {batch.workOrders === 1
                                                        ? ''
                                                        : 's'}{' '}
                                                    · {batch.clients} client
                                                    {batch.clients === 1
                                                        ? ''
                                                        : 's'}{' '}
                                                    · expires{' '}
                                                    {formatDate(
                                                        batch.expiresOn,
                                                    )}
                                                </p>
                                            </div>
                                            <div className="text-right">
                                                <p className="font-display text-xl tabular">
                                                    {batch.consumed}{' '}
                                                    <span className="text-sm text-muted-foreground">
                                                        {batch.product.unit}
                                                    </span>
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    of {batch.issued} issued ·
                                                    last{' '}
                                                    {formatDateTime(
                                                        batch.lastUsedAt,
                                                    )}
                                                </p>
                                            </div>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>

                    <Card className="panel-enter panel-enter-delay-1">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2 font-display text-xl">
                                <AlertTriangle className="size-5 text-primary" />
                                Expiry watch
                            </CardTitle>
                            <CardDescription>
                                Lots still on hand that expire within sixty days
                                or have already expired.
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {expiryWatch.length === 0 ? (
                                <p className="text-sm text-muted-foreground">
                                    No stocked lot is close to expiry.
                                </p>
                            ) : (
                                <ul className="divide-y">
                                    {expiryWatch.map((row) => (
                                        <li
                                            key={row.batchId}
                                            className="flex flex-wrap items-center justify-between gap-3 py-3"
                                        >
                                            <div>
                                                <p className="font-medium">
                                                    {row.product.name}{' '}
                                                    <span className="text-muted-foreground">
                                                        · lot {row.lotNumber}
                                                    </span>
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {row.product.sku} ·{' '}
                                                    {row.onHand}{' '}
                                                    {row.product.unit} on hand ·{' '}
                                                    {row.status}
                                                </p>
                                            </div>
                                            <Badge
                                                variant="outline"
                                                className={
                                                    toneClasses[row.tone]
                                                }
                                            >
                                                {row.daysLeft !== null &&
                                                row.daysLeft < 0
                                                    ? `Expired ${Math.abs(row.daysLeft)}d ago`
                                                    : `${row.daysLeft}d · ${formatDate(row.expiresOn)}`}
                                            </Badge>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <Card className="panel-enter" id="integrity">
                    <CardHeader>
                        <CardTitle className="flex items-center gap-2 font-display text-xl">
                            <Fingerprint className="size-5 text-primary" />
                            Database integrity verdict
                        </CardTitle>
                        <CardDescription>
                            Verified {formatDateTime(integrity.verified_at)}.
                            The same checks run from{' '}
                            <code className="rounded bg-muted px-1 py-0.5 text-xs">
                                naturepest:verify-integrity
                            </code>{' '}
                            and are sealed into every audit pack.
                        </CardDescription>
                    </CardHeader>
                    <CardContent className="grid gap-4 md:grid-cols-[220px_1fr]">
                        <div className="rounded-xl border p-4">
                            <p className="eyebrow text-muted-foreground">
                                Triggers
                            </p>
                            <p className="mt-1 font-display text-3xl tabular">
                                {integrity.triggers.installed}
                                <span className="text-base text-muted-foreground">
                                    {' '}
                                    / {integrity.triggers.expected}
                                </span>
                            </p>
                            <p className="mt-1 text-xs text-muted-foreground">
                                Update and delete are rejected at the database
                                for every ledger table; inserts must match the
                                parent tenant.
                            </p>
                            {integrity.triggers.missing.length > 0 ? (
                                <ul className="mt-2 text-xs text-rose-700 dark:text-rose-300">
                                    {integrity.triggers.missing.map((name) => (
                                        <li key={name}>missing {name}</li>
                                    ))}
                                </ul>
                            ) : null}
                        </div>
                        <ul className="grid gap-1.5 sm:grid-cols-2">
                            {violations.map(([name, count]) => (
                                <li
                                    key={name}
                                    className="flex items-center justify-between gap-3 rounded-lg border px-3 py-2 text-sm"
                                >
                                    <span>{readableCheck(name)}</span>
                                    <Badge
                                        variant="outline"
                                        className={`tabular ${
                                            count === 0
                                                ? 'bg-signal/20 text-primary dark:text-signal'
                                                : toneClasses.critical
                                        }`}
                                    >
                                        {count}
                                    </Badge>
                                </li>
                            ))}
                        </ul>
                    </CardContent>
                </Card>

                <Card className="panel-enter" id="exports">
                    <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                        <div>
                            <CardTitle className="flex items-center gap-2 font-display text-xl">
                                <FileArchive className="size-5 text-primary" />
                                Audit pack exports
                            </CardTitle>
                            <CardDescription>
                                Sealed ZIP archives recorded in the append-only
                                export ledger. Downloads are audited and links
                                expire after {retentionDays} days.
                            </CardDescription>
                        </div>
                        {can.export ? (
                            <ExportDialog
                                period={period}
                                retentionDays={retentionDays}
                            />
                        ) : null}
                    </CardHeader>
                    <CardContent>
                        {exports.length === 0 ? (
                            <p className="text-sm text-muted-foreground">
                                No audit pack has been generated yet.
                            </p>
                        ) : (
                            <ul className="divide-y">
                                {exports.map((job) => (
                                    <li
                                        key={job.id}
                                        className="flex flex-wrap items-center justify-between gap-3 py-3"
                                    >
                                        <div className="min-w-0">
                                            <p className="flex flex-wrap items-center gap-2 font-medium">
                                                {job.fileName}
                                                <Badge
                                                    variant="outline"
                                                    className={
                                                        job.healthy
                                                            ? 'bg-signal/20 text-primary dark:text-signal'
                                                            : toneClasses.critical
                                                    }
                                                >
                                                    {job.healthy
                                                        ? 'integrity verified'
                                                        : 'integrity flagged'}
                                                </Badge>
                                                {job.expired ? (
                                                    <Badge
                                                        variant="outline"
                                                        className={
                                                            toneClasses.watch
                                                        }
                                                    >
                                                        expired
                                                    </Badge>
                                                ) : null}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {formatDate(job.periodStart)} –{' '}
                                                {formatDate(job.periodEnd)} ·{' '}
                                                {job.files} files · {job.rows}{' '}
                                                ledger rows ·{' '}
                                                {formatBytes(job.sizeBytes)} ·
                                                by {job.requestedBy} ·{' '}
                                                {formatDateTime(job.createdAt)}
                                            </p>
                                            <p className="mt-1 truncate font-mono text-[11px] text-muted-foreground">
                                                sha256 {job.sha256}
                                            </p>
                                        </div>
                                        {job.downloadUrl ? (
                                            <Button
                                                asChild
                                                variant="outline"
                                                size="sm"
                                            >
                                                <a href={job.downloadUrl}>
                                                    <Download className="size-4" />
                                                    Download
                                                </a>
                                            </Button>
                                        ) : (
                                            <span className="text-xs text-muted-foreground">
                                                {job.expired
                                                    ? `Expired ${formatDateTime(job.expiresAt)}`
                                                    : 'Export permission required'}
                                            </span>
                                        )}
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
            </div>
        </>
    );
}

ReportsIndex.layout = {
    breadcrumbs: [{ title: 'Reports & audit', href: '/reports' }],
};
