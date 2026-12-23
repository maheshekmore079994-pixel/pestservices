import { Head, Link, router } from '@inertiajs/react';
import {
    Clock3,
    ExternalLink,
    LocateFixed,
    MapPinOff,
    Phone,
    RefreshCw,
    UsersRound,
    Wrench,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { mapsUrl } from '@/lib/geolocation';
import { useTranslation } from '@/lib/i18n';

type StaffRow = {
    id: number;
    name: string;
    phone: string | null;
    onDuty: boolean;
    since: string | null;
    lastSeenAt: string | null;
    stale: boolean;
    latitude: number | null;
    longitude: number | null;
    accuracyM: number | null;
    pingCount: number;
    todayMinutes: number;
    sessions: {
        id: string;
        startedAt: string;
        endedAt: string | null;
        pingCount: number;
    }[];
    currentVisit: {
        id: string;
        number: string;
        client: string;
        site: string;
        city: string;
        startedAt: string | null;
    } | null;
};

type Props = {
    staff: StaffRow[];
    summary: {
        onDuty: number;
        total: number;
        onVisit: number;
        staleAfterMinutes: number;
    };
    generatedAt: string;
};

function time(value: string | null, locale: string) {
    if (!value) return '—';
    return new Intl.DateTimeFormat(
        locale === 'hi' ? 'hi-IN' : locale === 'mr' ? 'mr-IN' : 'en-IN',
        { hour: 'numeric', minute: '2-digit' },
    ).format(new Date(value));
}

function ago(value: string | null): string {
    if (!value) return 'never';
    const minutes = Math.round(
        (Date.now() - new Date(value).getTime()) / 60_000,
    );
    if (minutes < 1) return 'just now';
    if (minutes < 60) return `${minutes} min ago`;
    const hours = Math.floor(minutes / 60);
    return `${hours} h ${minutes % 60} min ago`;
}

function hours(minutes: number): string {
    const h = Math.floor(minutes / 60);
    const m = minutes % 60;
    return h > 0 ? `${h} h ${m} min` : `${m} min`;
}

export default function TeamLive({ staff, summary, generatedAt }: Props) {
    const { locale } = useTranslation();
    const [auto, setAuto] = useState(true);

    useEffect(() => {
        if (!auto) return;
        const id = window.setInterval(
            () => router.reload({ only: ['staff', 'summary', 'generatedAt'] }),
            60_000,
        );
        return () => window.clearInterval(id);
    }, [auto]);

    const onDuty = staff.filter((row) => row.onDuty);
    const offDuty = staff.filter((row) => !row.onDuty);

    return (
        <div className="space-y-5 p-4 md:p-6">
            <Head title="Team on the ground" />
            <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p className="text-xs font-semibold tracking-[0.18em] text-emerald-600 uppercase">
                        Team & access
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">
                        Team on the ground
                    </h1>
                    <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                        Who is on duty right now, where they were last seen, and
                        which visit they are on. Staff share location only while
                        they are on duty, from the phone they clocked on with.
                    </p>
                </div>
                <div className="flex flex-wrap items-center gap-2">
                    <Button
                        variant="outline"
                        className="min-h-11"
                        onClick={() =>
                            router.reload({
                                only: ['staff', 'summary', 'generatedAt'],
                            })
                        }
                    >
                        <RefreshCw /> Refresh
                    </Button>
                    <Button
                        variant={auto ? 'default' : 'outline'}
                        className="min-h-11"
                        aria-pressed={auto}
                        onClick={() => setAuto((value) => !value)}
                    >
                        Auto-refresh {auto ? 'on' : 'off'}
                    </Button>
                </div>
            </div>

            <div className="grid gap-3 sm:grid-cols-3">
                {(
                    [
                        [
                            'On duty',
                            `${summary.onDuty} / ${summary.total}`,
                            LocateFixed,
                        ],
                        ['On a visit now', String(summary.onVisit), Wrench],
                        ['Updated', time(generatedAt, locale), Clock3],
                    ] as const
                ).map(([label, value, Icon]) => (
                    <Card key={label}>
                        <CardContent className="flex items-center gap-3 p-4">
                            <div className="rounded-lg bg-emerald-500/10 p-2 text-emerald-600">
                                <Icon className="size-5" />
                            </div>
                            <div>
                                <p className="text-2xl font-semibold tabular-nums">
                                    {value}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {label}
                                </p>
                            </div>
                        </CardContent>
                    </Card>
                ))}
            </div>

            <section className="space-y-3">
                <h2 className="flex items-center gap-2 font-semibold">
                    <LocateFixed className="size-4 text-emerald-600" /> On duty
                    <Badge variant="outline" className="tabular">
                        {onDuty.length}
                    </Badge>
                </h2>
                {onDuty.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-12 text-center">
                            <MapPinOff className="size-8 text-muted-foreground" />
                            <p className="font-semibold">Nobody is on duty</p>
                            <p className="max-w-sm text-sm text-muted-foreground">
                                Technicians tap “Start duty” on their home
                                screen when the day begins. They appear here
                                within a couple of minutes.
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="grid gap-3 lg:grid-cols-2">
                        {onDuty.map((row) => (
                            <StaffCard
                                key={row.id}
                                row={row}
                                locale={locale}
                                staleAfter={summary.staleAfterMinutes}
                            />
                        ))}
                    </div>
                )}
            </section>

            <section className="space-y-3">
                <h2 className="flex items-center gap-2 font-semibold">
                    <UsersRound className="size-4 text-muted-foreground" /> Off
                    duty
                    <Badge variant="outline" className="tabular">
                        {offDuty.length}
                    </Badge>
                </h2>
                <Card>
                    <CardContent className="divide-y p-0">
                        {offDuty.map((row) => (
                            <div
                                key={row.id}
                                className="flex min-h-14 flex-wrap items-center justify-between gap-2 px-4 py-2 text-sm"
                            >
                                <span className="font-medium">{row.name}</span>
                                <span className="text-xs text-muted-foreground">
                                    {row.todayMinutes > 0
                                        ? `${hours(row.todayMinutes)} on duty today · last ended ${time(row.sessions[0]?.endedAt ?? null, locale)}`
                                        : 'Not on duty today'}
                                </span>
                            </div>
                        ))}
                        {offDuty.length === 0 && (
                            <p className="p-4 text-sm text-muted-foreground">
                                Everyone is on duty.
                            </p>
                        )}
                    </CardContent>
                </Card>
            </section>
            <p className="text-xs text-muted-foreground">
                Positions older than {summary.staleAfterMinutes} minutes are
                marked stale. Location pings are kept for a limited period;
                visit start and finish positions stay with the visit record.
            </p>
        </div>
    );
}

function StaffCard({
    row,
    locale,
    staleAfter,
}: {
    row: StaffRow;
    locale: string;
    staleAfter: number;
}) {
    const hasPosition = row.latitude !== null && row.longitude !== null;

    return (
        <Card className="overflow-hidden">
            <CardContent className="space-y-3 p-4">
                <div className="flex items-start justify-between gap-3">
                    <div className="min-w-0">
                        <h3 className="truncate font-semibold">{row.name}</h3>
                        <p className="text-xs text-muted-foreground">
                            On duty since {time(row.since, locale)} ·{' '}
                            {hours(row.todayMinutes)} today
                        </p>
                    </div>
                    <Badge
                        variant="outline"
                        className={
                            row.stale
                                ? 'border-amber-300 bg-amber-50 text-amber-900 dark:bg-amber-950/40 dark:text-amber-200'
                                : 'border-emerald-300 bg-emerald-50 text-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-200'
                        }
                    >
                        {hasPosition
                            ? row.stale
                                ? `Stale · ${ago(row.lastSeenAt)}`
                                : `Seen ${ago(row.lastSeenAt)}`
                            : 'No position yet'}
                    </Badge>
                </div>
                {row.currentVisit ? (
                    <div className="rounded-lg border bg-muted/25 p-3 text-sm">
                        <p className="text-xs text-muted-foreground">
                            On a visit since{' '}
                            {time(row.currentVisit.startedAt, locale)}
                        </p>
                        <p className="font-semibold">
                            {row.currentVisit.client}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            {row.currentVisit.site}, {row.currentVisit.city} ·{' '}
                            <span className="font-mono">
                                {row.currentVisit.number}
                            </span>
                        </p>
                    </div>
                ) : (
                    <p className="rounded-lg border border-dashed p-3 text-sm text-muted-foreground">
                        Not on a visit right now.
                    </p>
                )}
                <div className="flex flex-wrap gap-2">
                    {hasPosition && (
                        <Button variant="outline" className="min-h-11" asChild>
                            <a
                                href={mapsUrl(row.latitude!, row.longitude!)}
                                target="_blank"
                                rel="noreferrer"
                            >
                                <ExternalLink /> Open in Maps
                                {row.accuracyM && (
                                    <span className="text-xs text-muted-foreground">
                                        ±{Math.round(row.accuracyM)} m
                                    </span>
                                )}
                            </a>
                        </Button>
                    )}
                    {row.phone && (
                        <Button variant="outline" className="min-h-11" asChild>
                            <a href={`tel:${row.phone}`}>
                                <Phone /> Call
                            </a>
                        </Button>
                    )}
                    {row.currentVisit && (
                        <Button variant="ghost" className="min-h-11" asChild>
                            <Link
                                href={`/visit-reviews?search=${row.currentVisit.number}`}
                            >
                                Visit record
                            </Link>
                        </Button>
                    )}
                </div>
                {row.stale && hasPosition && (
                    <p className="text-xs text-amber-700 dark:text-amber-300">
                        No position for more than {staleAfter} minutes. The
                        phone may be locked, offline, or location may be
                        switched off.
                    </p>
                )}
            </CardContent>
        </Card>
    );
}

TeamLive.layout = {
    breadcrumbs: [
        { title: 'Team & access', href: '/team' },
        { title: 'Team on the ground', href: '/team/live' },
    ],
};
