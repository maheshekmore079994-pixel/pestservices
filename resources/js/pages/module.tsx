import { Head, Link } from '@inertiajs/react';
import {
    ArrowUpRight,
    CheckCircle2,
    CircleDashed,
    Lock,
    ShieldCheck,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Module = {
    key: string;
    title: string;
    description: string;
};

type Plan = {
    phase: string;
    gate: string;
    slices: string[];
    prerequisites: { label: string; href: string; done: boolean }[];
};

const modulePlans: Record<string, Plan> = {
    finance: {
        phase: 'Phase 4 — finance and audit',
        gate: 'Management can justify operational spend and revenue from ledger evidence.',
        slices: [
            'Estimates, invoices, credit notes, and sequential receipts',
            'Payments, refunds, and cash settlement with evidence',
            'Expense capture, job costing, approvals, and period locks',
        ],
        prerequisites: [
            { label: 'Guarded visit completion', href: '/visits', done: true },
            {
                label: 'Material reconciliation and linked corrections',
                href: '/visit-materials',
                done: true,
            },
            {
                label: 'Attachment storage with hashes',
                href: '/visits',
                done: false,
            },
            {
                label: 'Sealed audit-pack exports',
                href: '/reports#exports',
                done: true,
            },
        ],
    },
    reports: {
        phase: 'Phase 4 — finance and audit',
        gate: 'A representative month-end audit can be answered entirely from the application.',
        slices: [
            'Product, batch, and visit traceability reports',
            'Technician variance, expiry, custody, and exception reports',
            'Time-limited, audited PDF / CSV / XLSX export jobs',
        ],
        prerequisites: [
            {
                label: 'Append-only stock movement ledger',
                href: '/inventory/movements',
                done: true,
            },
            {
                label: 'Organization activity log',
                href: '/activity',
                done: true,
            },
            {
                label: 'Database-level immutability verification',
                href: '/reports#integrity',
                done: true,
            },
        ],
    },
};

export default function ModulePage({ module }: { module: Module }) {
    const plan = modulePlans[module.key];

    return (
        <>
            <Head title={module.title} />
            <div className="page-shell max-w-5xl">
                <section className="panel-enter grain relative overflow-hidden rounded-2xl hero-mesh p-6 shadow-lg shadow-black/10 md:p-8">
                    <div className="relative z-10 flex items-start justify-between gap-6">
                        <div className="max-w-2xl">
                            <Badge className="mb-4 rounded-full border-0 bg-signal/15 px-3 py-1 text-signal">
                                <Lock className="size-3" />
                                Scheduled delivery
                            </Badge>
                            <h1 className="font-display text-4xl leading-[1.05] tracking-tight md:text-5xl">
                                {module.title}
                            </h1>
                            <p className="mt-3 max-w-xl text-sm text-ink-foreground/75 md:text-base">
                                {module.description}
                            </p>
                            {plan && (
                                <p className="mt-5 eyebrow text-signal">
                                    {plan.phase}
                                </p>
                            )}
                        </div>
                        <div className="hidden size-14 shrink-0 items-center justify-center rounded-2xl bg-white/10 ring-1 ring-white/15 sm:flex">
                            <ShieldCheck className="size-7 text-signal" />
                        </div>
                    </div>
                </section>

                {plan && (
                    <>
                        <div className="grid gap-3 md:grid-cols-3">
                            {plan.slices.map((slice, index) => (
                                <Card
                                    key={slice}
                                    className={`panel-enter panel-enter-delay-${index + 1} gap-3 shadow-none`}
                                >
                                    <CardHeader className="pb-0">
                                        <div className="mb-2 flex size-8 items-center justify-center rounded-lg bg-accent text-xs font-semibold text-accent-foreground tabular">
                                            0{index + 1}
                                        </div>
                                        <CardTitle className="text-base leading-snug">
                                            {slice}
                                        </CardTitle>
                                    </CardHeader>
                                    <CardContent className="flex items-center gap-2 text-xs text-muted-foreground">
                                        <CircleDashed className="size-4" />
                                        Delivered as a tested vertical slice
                                    </CardContent>
                                </Card>
                            ))}
                        </div>

                        <Card className="panel-enter panel-enter-delay-3 gap-0 overflow-hidden py-0 shadow-none">
                            <CardHeader className="border-b py-4">
                                <CardTitle className="text-base">
                                    Evidence this module will stand on
                                </CardTitle>
                                <p className="text-sm text-muted-foreground">
                                    Exit gate: {plan.gate}
                                </p>
                            </CardHeader>
                            <CardContent className="p-0">
                                <ul className="divide-y">
                                    {plan.prerequisites.map((item) => (
                                        <li
                                            key={item.label}
                                            className="flex items-center justify-between gap-3 px-5 py-3 text-sm"
                                        >
                                            <span className="flex items-center gap-2">
                                                {item.done ? (
                                                    <CheckCircle2 className="size-4 text-primary" />
                                                ) : (
                                                    <CircleDashed className="size-4 text-muted-foreground" />
                                                )}
                                                <span
                                                    className={
                                                        item.done
                                                            ? ''
                                                            : 'text-muted-foreground'
                                                    }
                                                >
                                                    {item.label}
                                                </span>
                                            </span>
                                            {item.done ? (
                                                <Button
                                                    asChild
                                                    variant="ghost"
                                                    size="sm"
                                                    className="rounded-full"
                                                >
                                                    <Link href={item.href}>
                                                        Open
                                                        <ArrowUpRight className="size-4" />
                                                    </Link>
                                                </Button>
                                            ) : (
                                                <Badge variant="outline">
                                                    Release gate
                                                </Badge>
                                            )}
                                        </li>
                                    ))}
                                </ul>
                            </CardContent>
                        </Card>
                    </>
                )}

                <p className="flex items-center gap-2 rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                    <ShieldCheck className="size-4 shrink-0 text-primary" />
                    Financial records will be versioned or reversed, never
                    silently edited. This workspace stays read-only until its
                    ledger, permissions, audit events, and exports are tested
                    together.
                </p>
            </div>
        </>
    );
}

ModulePage.layout = {
    breadcrumbs: [{ title: 'Module', href: '#' }],
};
