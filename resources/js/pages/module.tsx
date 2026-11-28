import { Head } from '@inertiajs/react';
import {
    ArrowRight,
    CheckCircle2,
    CircleDashed,
    ShieldCheck,
} from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';

type Module = {
    key: string;
    title: string;
    description: string;
};

const modulePlans: Record<string, string[]> = {
    clients: [
        'Client and billing accounts',
        'Multiple service sites and contacts',
        'Agreements and service history',
    ],
    schedule: [
        'Recurring appointment plans',
        'Dispatch and technician assignment',
        'Timestamped visit status history',
    ],
    inventory: [
        'Batch, lot, expiry, and FEFO',
        'One-time barcode allocation tokens',
        'Issue, use, return, waste, and variance',
    ],
    equipment: [
        'Permanent serialized asset tags',
        'Technician and vehicle custody',
        'Condition, repair, and calibration',
    ],
    team: [
        'Employees and branch scopes',
        'Roles, permissions, and approvals',
        'Licence, training, and expiry',
    ],
    finance: [
        'Invoices, receipts, and allocations',
        'Expenses and approval evidence',
        'Cash and gateway reconciliation',
    ],
    reports: [
        'Product and visit traceability',
        'Technician and stock variance',
        'Audit evidence package exports',
    ],
};

export default function ModulePage({ module }: { module: Module }) {
    const plans = modulePlans[module.key] ?? [];

    return (
        <>
            <Head title={module.title} />
            <div className="mx-auto flex w-full max-w-5xl flex-1 flex-col gap-5 p-4 md:p-6">
                <div className="rounded-2xl border bg-card p-6 shadow-sm md:p-8">
                    <div className="flex items-start justify-between gap-6">
                        <div>
                            <Badge
                                variant="outline"
                                className="mb-3 border-emerald-200 bg-emerald-50 text-emerald-700 dark:border-emerald-800 dark:bg-emerald-950 dark:text-emerald-200"
                            >
                                Foundation in progress
                            </Badge>
                            <h1 className="text-3xl font-semibold tracking-tight">
                                {module.title}
                            </h1>
                            <p className="mt-2 max-w-2xl text-muted-foreground">
                                {module.description}
                            </p>
                        </div>
                        <div className="hidden size-12 items-center justify-center rounded-2xl bg-emerald-100 text-emerald-700 sm:flex dark:bg-emerald-950 dark:text-emerald-200">
                            <ShieldCheck className="size-6" />
                        </div>
                    </div>
                </div>

                <div className="grid gap-3 md:grid-cols-3">
                    {plans.map((plan, index) => (
                        <Card key={plan} className="shadow-none">
                            <CardHeader className="pb-2">
                                <div className="mb-2 flex size-8 items-center justify-center rounded-lg bg-muted text-xs font-semibold tabular-nums">
                                    0{index + 1}
                                </div>
                                <CardTitle className="text-base">
                                    {plan}
                                </CardTitle>
                            </CardHeader>
                            <CardContent className="flex items-center gap-2 text-xs text-muted-foreground">
                                {index === 0 ? (
                                    <CheckCircle2 className="size-4 text-emerald-600" />
                                ) : (
                                    <CircleDashed className="size-4" />
                                )}
                                {index === 0
                                    ? 'Schema foundation started'
                                    : 'Planned delivery slice'}
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <div className="flex items-center gap-2 rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                    <ArrowRight className="size-4 text-emerald-600" /> This
                    module will be delivered as a tested vertical workflow,
                    including permissions, audit events, and exports.
                </div>
            </div>
        </>
    );
}

ModulePage.layout = {
    breadcrumbs: [{ title: 'Module', href: '#' }],
};
