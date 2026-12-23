import { Head } from '@inertiajs/react';
import {
    CalendarDays,
    CheckCircle2,
    ChevronRight,
    Clock3,
    FileText,
    MapPin,
    Search,
} from 'lucide-react';
import { cn } from '@/lib/utils';

type Props = {
    organization: { name: string; phone: string | null };
    client: { name: string; contactName: string | null };
    sites: { id: string; name: string; address: string }[];
    upcoming: {
        id: string;
        number: string;
        service: string;
        site: string;
        at: string;
        status: string;
        technician: string | null;
    }[];
    visits: {
        id: string;
        service: string;
        site: string;
        at: string;
        status: 'report_ready' | 'being_checked' | 'in_progress';
        url: string | null;
    }[];
    token: string;
};

const dateFormat = new Intl.DateTimeFormat('en-IN', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
});
const timeFormat = new Intl.DateTimeFormat('en-IN', {
    hour: 'numeric',
    minute: '2-digit',
});

const visitStatus = {
    report_ready: {
        label: 'Report ready',
        icon: CheckCircle2,
        className: 'bg-emerald-100 text-emerald-800',
    },
    being_checked: {
        label: 'Being checked by our office',
        icon: Search,
        className: 'bg-amber-100 text-amber-900',
    },
    in_progress: {
        label: 'In progress',
        icon: Clock3,
        className: 'bg-sky-100 text-sky-900',
    },
} as const;

const appointmentStatus: Record<string, string> = {
    scheduled: 'Booked',
    dispatched: 'Technician assigned',
    en_route: 'Technician on the way',
    arrived: 'Technician arrived',
    in_progress: 'In progress',
};

export default function PortalHome({ client, sites, upcoming, visits }: Props) {
    const firstName = (client.contactName ?? client.name).split(' ')[0];

    return (
        <>
            <Head title={`${client.name} · Service portal`} />
            <section className="panel-enter rounded-3xl border bg-white p-5 shadow-sm md:p-7 dark:bg-[#15241b]">
                <p className="eyebrow text-emerald-700 dark:text-emerald-300">
                    Welcome
                </p>
                <h1 className="mt-1 font-display text-3xl tracking-tight md:text-4xl">
                    Hello, {firstName}.
                </h1>
                <p className="mt-2 text-base text-muted-foreground">
                    Here are the pest-control visits for{' '}
                    <span className="font-semibold text-foreground">
                        {client.name}
                    </span>
                    . Finished reports open with one tap; nothing here can be
                    changed after it is sealed.
                </p>
                {sites.length > 0 && (
                    <ul className="mt-4 grid gap-2 sm:grid-cols-2">
                        {sites.map((site) => (
                            <li
                                key={site.id}
                                className="flex items-start gap-2 rounded-xl bg-muted/40 p-3 text-sm"
                            >
                                <MapPin className="mt-0.5 size-4 shrink-0 text-emerald-700" />
                                <span>
                                    <span className="font-semibold">
                                        {site.name}
                                    </span>
                                    {site.address ? (
                                        <span className="block text-xs text-muted-foreground">
                                            {site.address}
                                        </span>
                                    ) : null}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section className="mt-6">
                <h2 className="flex items-center gap-2 text-lg font-semibold">
                    <CalendarDays className="size-5 text-emerald-700" /> Coming
                    up
                </h2>
                {upcoming.length === 0 ? (
                    <p className="mt-2 rounded-2xl border border-dashed p-5 text-sm text-muted-foreground">
                        No visits are booked right now. Our office will message
                        you when the next one is scheduled.
                    </p>
                ) : (
                    <ul className="mt-3 space-y-2">
                        {upcoming.map((item) => (
                            <li
                                key={item.id}
                                className="flex items-center gap-4 rounded-2xl border bg-white p-4 dark:bg-[#15241b]"
                            >
                                <div className="flex size-14 shrink-0 flex-col items-center justify-center rounded-xl bg-emerald-700 text-white">
                                    <span className="text-[11px] uppercase">
                                        {dateFormat
                                            .format(new Date(item.at))
                                            .split(' ')[0]
                                            .replace(',', '')}
                                    </span>
                                    <span className="font-display text-xl leading-none">
                                        {new Date(item.at).getDate()}
                                    </span>
                                </div>
                                <div className="min-w-0 flex-1">
                                    <p className="font-semibold">
                                        {item.service}
                                    </p>
                                    <p className="text-sm text-muted-foreground">
                                        {item.site} ·{' '}
                                        {timeFormat.format(new Date(item.at))}
                                        {item.technician
                                            ? ` · ${item.technician}`
                                            : ''}
                                    </p>
                                </div>
                                <span className="hidden rounded-full bg-muted px-2.5 py-1 text-xs font-medium sm:inline">
                                    {appointmentStatus[item.status] ??
                                        item.status}
                                </span>
                            </li>
                        ))}
                    </ul>
                )}
            </section>

            <section className="mt-6">
                <h2 className="flex items-center gap-2 text-lg font-semibold">
                    <FileText className="size-5 text-emerald-700" /> Service
                    reports
                </h2>
                {visits.length === 0 ? (
                    <p className="mt-2 rounded-2xl border border-dashed p-5 text-sm text-muted-foreground">
                        Reports appear here after each visit is completed and
                        checked by our office.
                    </p>
                ) : (
                    <ul className="mt-3 space-y-2">
                        {visits.map((visit) => {
                            const status = visitStatus[visit.status];
                            const Icon = status.icon;
                            const inner = (
                                <>
                                    <div className="min-w-0 flex-1">
                                        <p className="font-semibold">
                                            {visit.service}
                                        </p>
                                        <p className="text-sm text-muted-foreground">
                                            {visit.site} ·{' '}
                                            {dateFormat.format(
                                                new Date(visit.at),
                                            )}
                                        </p>
                                        <span
                                            className={cn(
                                                'mt-2 inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-xs font-medium',
                                                status.className,
                                            )}
                                        >
                                            <Icon className="size-3.5" />{' '}
                                            {status.label}
                                        </span>
                                    </div>
                                    {visit.url && (
                                        <ChevronRight className="size-5 shrink-0 text-emerald-700" />
                                    )}
                                </>
                            );

                            return (
                                <li key={visit.id}>
                                    {visit.url ? (
                                        <a
                                            href={visit.url}
                                            className="flex items-center gap-4 rounded-2xl border bg-white p-4 transition hover:border-emerald-400 hover:shadow-sm dark:bg-[#15241b]"
                                        >
                                            {inner}
                                        </a>
                                    ) : (
                                        <div className="flex items-center gap-4 rounded-2xl border bg-white p-4 opacity-90 dark:bg-[#15241b]">
                                            {inner}
                                        </div>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )}
            </section>
        </>
    );
}
