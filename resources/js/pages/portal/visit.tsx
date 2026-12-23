import { Head } from '@inertiajs/react';
import {
    ArrowLeft,
    Bug,
    CheckCircle2,
    ClipboardCheck,
    FlaskConical,
    Lightbulb,
    MapPin,
    Search,
    ShieldCheck,
    SprayCan,
    UserRound,
    XCircle,
} from 'lucide-react';
import type { ReactNode } from 'react';
import { cn } from '@/lib/utils';

type Props = {
    organization: { name: string; phone: string | null };
    client: { name: string };
    homeUrl: string;
    visit: {
        id: string;
        number: string;
        service: string;
        site: { name: string; address: string };
        status: 'report_ready' | 'being_checked' | 'in_progress';
        technician: string;
        startedAt: string;
        endedAt: string | null;
        completedAt: string | null;
        evidenceHash: string | null;
    };
    report: {
        areas: string[];
        pests: string[];
        methods: string[];
        findings: string[];
        actions: string[];
        recommendations: string[];
        checklist: { label: string; result: string }[];
        acknowledgedBy: string | null;
        materials: { product: string; quantity: string; unit: string }[];
        photos: {
            id: string;
            kind: string;
            caption: string | null;
            url: string;
            width: number | null;
            height: number | null;
        }[];
    } | null;
};

const longDate = new Intl.DateTimeFormat('en-IN', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
});
const timeFormat = new Intl.DateTimeFormat('en-IN', {
    hour: 'numeric',
    minute: '2-digit',
});

const photoLabel: Record<string, string> = {
    photo_before: 'Before',
    photo_after: 'After',
    photo_issue: 'Issue found',
};

function Section({
    icon: Icon,
    title,
    children,
}: {
    icon: typeof Bug;
    title: string;
    children: ReactNode;
}) {
    return (
        <section className="rounded-2xl border bg-white p-5 dark:bg-[#15241b]">
            <h2 className="flex items-center gap-2 text-base font-semibold">
                <Icon className="size-5 text-emerald-700" /> {title}
            </h2>
            <div className="mt-3 text-[15px] leading-relaxed">{children}</div>
        </section>
    );
}

function List({ items }: { items: string[] }) {
    if (items.length === 0) {
        return <p className="text-sm text-muted-foreground">None noted.</p>;
    }

    return (
        <ul className="space-y-1.5">
            {items.map((item, index) => (
                <li key={index} className="flex gap-2">
                    <span className="mt-2 size-1.5 shrink-0 rounded-full bg-emerald-600" />
                    <span>{item}</span>
                </li>
            ))}
        </ul>
    );
}

export default function PortalVisit({ homeUrl, visit, report }: Props) {
    const started = new Date(visit.startedAt);
    const ended = visit.endedAt ? new Date(visit.endedAt) : null;

    return (
        <>
            <Head title={`${visit.service} · ${visit.site.name}`} />
            <a
                href={homeUrl}
                className="inline-flex min-h-10 items-center gap-1 py-2 text-sm font-medium text-emerald-800 hover:underline dark:text-emerald-300"
            >
                <ArrowLeft className="size-4" /> All visits
            </a>

            <section className="panel-enter mt-3 rounded-3xl border bg-white p-5 shadow-sm md:p-7 dark:bg-[#15241b]">
                <p className="eyebrow text-emerald-700 dark:text-emerald-300">
                    Service report
                </p>
                <h1 className="mt-1 font-display text-3xl tracking-tight">
                    {visit.service}
                </h1>
                <p className="mt-2 flex items-start gap-1.5 text-muted-foreground">
                    <MapPin className="mt-0.5 size-4 shrink-0 text-emerald-700" />
                    <span>
                        <span className="font-semibold text-foreground">
                            {visit.site.name}
                        </span>
                        {visit.site.address ? ` · ${visit.site.address}` : ''}
                    </span>
                </p>
                <dl className="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                    <div className="rounded-xl bg-muted/40 p-3">
                        <dt className="text-xs text-muted-foreground">Date</dt>
                        <dd className="mt-0.5 font-semibold">
                            {longDate.format(started)}
                        </dd>
                    </div>
                    <div className="rounded-xl bg-muted/40 p-3">
                        <dt className="text-xs text-muted-foreground">Time</dt>
                        <dd className="mt-0.5 font-semibold tabular">
                            {timeFormat.format(started)}
                            {ended ? ` – ${timeFormat.format(ended)}` : ''}
                        </dd>
                    </div>
                    <div className="rounded-xl bg-muted/40 p-3">
                        <dt className="text-xs text-muted-foreground">
                            Technician
                        </dt>
                        <dd className="mt-0.5 flex items-center gap-1 font-semibold">
                            <UserRound className="size-4 text-emerald-700" />{' '}
                            {visit.technician}
                        </dd>
                    </div>
                </dl>
            </section>

            {report === null ? (
                <section className="mt-4 flex items-start gap-3 rounded-2xl border border-amber-300 bg-amber-50 p-5 text-amber-950">
                    <Search className="mt-0.5 size-5 shrink-0" />
                    <div>
                        <p className="font-semibold">
                            {visit.status === 'in_progress'
                                ? 'This visit is still in progress.'
                                : 'Our office is checking this report.'}
                        </p>
                        <p className="mt-1 text-sm">
                            The full report, photos and products used appear
                            here as soon as it is checked and sealed. You will
                            receive a message with the link.
                        </p>
                    </div>
                </section>
            ) : (
                <div className="mt-4 space-y-4">
                    <Section icon={Bug} title="What we found">
                        <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            Pests
                        </p>
                        <List items={report.pests} />
                        <p className="mt-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            Areas treated
                        </p>
                        <List items={report.areas} />
                        <p className="mt-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                            Observations
                        </p>
                        <List items={report.findings} />
                    </Section>

                    <Section icon={SprayCan} title="What we did">
                        <List items={report.actions} />
                        {report.methods.length > 0 && (
                            <>
                                <p className="mt-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Methods
                                </p>
                                <List items={report.methods} />
                            </>
                        )}
                    </Section>

                    {report.materials.length > 0 && (
                        <Section icon={FlaskConical} title="Products used">
                            <ul className="divide-y">
                                {report.materials.map((item) => (
                                    <li
                                        key={`${item.product}-${item.unit}`}
                                        className="flex items-center justify-between py-2"
                                    >
                                        <span>{item.product}</span>
                                        <span className="font-semibold tabular">
                                            {item.quantity} {item.unit}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}

                    {report.recommendations.length > 0 && (
                        <Section icon={Lightbulb} title="Our recommendations">
                            <List items={report.recommendations} />
                        </Section>
                    )}

                    {report.photos.length > 0 && (
                        <Section icon={ClipboardCheck} title="Photos">
                            <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                                {report.photos.map((photo) => (
                                    <li key={photo.id}>
                                        <a
                                            href={photo.url}
                                            target="_blank"
                                            rel="noreferrer"
                                            className="block overflow-hidden rounded-xl border bg-muted/30"
                                        >
                                            <img
                                                src={photo.url}
                                                alt={
                                                    photo.caption ??
                                                    photoLabel[photo.kind] ??
                                                    'Visit photo'
                                                }
                                                loading="lazy"
                                                className="aspect-square w-full object-cover"
                                            />
                                        </a>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {photoLabel[photo.kind] ?? 'Photo'}
                                            {photo.caption
                                                ? ` · ${photo.caption}`
                                                : ''}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}

                    {report.checklist.length > 0 && (
                        <Section icon={ClipboardCheck} title="Checklist">
                            <ul className="divide-y">
                                {report.checklist.map((item, index) => (
                                    <li
                                        key={index}
                                        className="flex items-center justify-between gap-3 py-2"
                                    >
                                        <span>{item.label}</span>
                                        <span
                                            className={cn(
                                                'inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium',
                                                item.result === 'pass' &&
                                                    'bg-emerald-100 text-emerald-800',
                                                item.result === 'fail' &&
                                                    'bg-rose-100 text-rose-800',
                                                item.result ===
                                                    'not_applicable' &&
                                                    'bg-muted text-muted-foreground',
                                            )}
                                        >
                                            {item.result === 'pass' ? (
                                                <CheckCircle2 className="size-3.5" />
                                            ) : item.result === 'fail' ? (
                                                <XCircle className="size-3.5" />
                                            ) : null}
                                            {item.result === 'pass'
                                                ? 'Done'
                                                : item.result === 'fail'
                                                  ? 'Needs attention'
                                                  : 'Not applicable'}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Section>
                    )}

                    <section className="rounded-2xl border border-emerald-200 bg-emerald-50/70 p-5 text-sm dark:border-emerald-900 dark:bg-emerald-950/30">
                        <p className="flex items-center gap-2 font-semibold">
                            <ShieldCheck className="size-5 text-emerald-700" />{' '}
                            Sealed report
                        </p>
                        <p className="mt-1 text-muted-foreground">
                            {report.acknowledgedBy
                                ? `Acknowledged on site by ${report.acknowledgedBy}. `
                                : ''}
                            Checked and sealed by our office
                            {visit.completedAt
                                ? ` on ${longDate.format(new Date(visit.completedAt))}`
                                : ''}
                            . Report number {visit.number}.
                        </p>
                        {visit.evidenceHash && (
                            <p className="mt-2 font-mono text-[11px] text-muted-foreground">
                                Integrity code {visit.evidenceHash.slice(0, 16)}
                                …
                            </p>
                        )}
                    </section>
                </div>
            )}
        </>
    );
}
