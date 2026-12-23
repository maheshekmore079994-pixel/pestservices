import { Head, Link } from '@inertiajs/react';
import {
    CalendarDays,
    CheckCircle2,
    ChevronRight,
    ClipboardList,
    Clock3,
    Info,
    MapPin,
    Navigation,
    PackageSearch,
    Phone,
    Sun,
} from 'lucide-react';
import { DutyToggle } from '@/components/duty-toggle';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import { directionsUrl, routeUrl } from '@/lib/geolocation';
import { useTranslation } from '@/lib/i18n';
import {
    VisitCard,
    type VisitRow,
    type VisitWorkspaceProps,
} from '@/pages/visits/workspace';

type Props = {
    today: VisitRow[];
    carriedOver: VisitRow[];
    upcoming: { date: string; count: number }[];
    counts: { done: number; total: number; openMaterials: number };
    date: string;
    permissions: VisitWorkspaceProps['permissions'] & { materials: boolean };
};

type Translate = ReturnType<typeof useTranslation>['t'];

function greeting(t: Translate) {
    const hour = new Date().getHours();
    if (hour < 12) return t('goodMorning');
    if (hour < 17) return t('goodAfternoon');
    return t('goodEvening');
}

function intlLocale(locale: string) {
    return locale === 'hi' ? 'hi-IN' : locale === 'mr' ? 'mr-IN' : 'en-IN';
}

function relative(iso: string, t: Translate): { label: string; late: boolean } {
    const diff = Math.round((new Date(iso).getTime() - Date.now()) / 60_000);
    const abs = Math.abs(diff);
    const span =
        abs >= 60
            ? `${Math.floor(abs / 60)} ${t('hours')} ${abs % 60} ${t('minutes')}`
            : `${abs} ${t('minutes')}`;
    return diff >= 0
        ? { label: `${t('startsIn')} ${span}`, late: false }
        : { label: `${t('lateBy')} ${span}`, late: true };
}

/** A ring that fills as the day's visits are finished. Pure SVG, no library. */
function ProgressRing({ done, total }: { done: number; total: number }) {
    const radius = 34;
    const circumference = 2 * Math.PI * radius;
    const ratio = total === 0 ? 0 : Math.min(1, done / total);

    return (
        <svg
            viewBox="0 0 84 84"
            className="size-24 shrink-0"
            role="img"
            aria-label={`${done} of ${total}`}
        >
            <circle
                cx="42"
                cy="42"
                r={radius}
                fill="none"
                stroke="rgba(255,255,255,0.15)"
                strokeWidth="8"
            />
            <circle
                cx="42"
                cy="42"
                r={radius}
                fill="none"
                stroke="oklch(0.9 0.2 125)"
                strokeWidth="8"
                strokeLinecap="round"
                strokeDasharray={circumference}
                strokeDashoffset={circumference * (1 - ratio)}
                transform="rotate(-90 42 42)"
                className="transition-[stroke-dashoffset] duration-700 ease-out"
            />
            <text
                x="42"
                y="39"
                textAnchor="middle"
                className="fill-white font-semibold"
                fontSize="22"
            >
                {done}
            </text>
            <text
                x="42"
                y="56"
                textAnchor="middle"
                className="fill-white/70"
                fontSize="11"
            >
                / {total}
            </text>
        </svg>
    );
}

function UpNext({
    row,
    permissions,
}: {
    row: VisitRow;
    permissions: Props['permissions'];
}) {
    const { t, locale } = useTranslation();
    const when = relative(row.appointment.scheduledStart, t);
    const time = new Intl.DateTimeFormat(intlLocale(locale), {
        hour: 'numeric',
        minute: '2-digit',
    }).format(new Date(row.appointment.scheduledStart));
    const working = row.status === 'in_progress';

    return (
        <section className="panel-enter overflow-hidden rounded-3xl border-2 border-primary/40 bg-card shadow-lg shadow-primary/10">
            <div className="flex items-center justify-between gap-3 bg-primary/10 px-4 py-2">
                <p className="eyebrow text-primary">
                    {working ? t('inProgressStatus') : t('upNext')}
                </p>
                <span
                    className={`inline-flex items-center gap-1 text-xs font-semibold ${when.late && !working ? 'text-amber-700 dark:text-amber-300' : 'text-muted-foreground'}`}
                >
                    <Clock3 className="size-3.5" /> {time}
                    {!working && ` · ${when.label}`}
                </span>
            </div>
            <div className="space-y-4 p-4">
                <div>
                    <h2 className="font-display text-2xl leading-tight tracking-tight">
                        {row.client.name}
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        {row.appointment.serviceType}
                    </p>
                </div>
                <div className="flex items-start gap-2 text-sm">
                    <MapPin className="mt-0.5 size-4 shrink-0 text-primary" />
                    <p>
                        <span className="font-medium">{row.site.name}</span>
                        <br />
                        <span className="text-muted-foreground">
                            {row.site.address}
                        </span>
                    </p>
                </div>
                {(row.site.accessInstructions ||
                    row.appointment.instructions) && (
                    <div className="flex items-start gap-2 rounded-xl bg-amber-50 p-3 text-sm text-amber-900 dark:bg-amber-950/40 dark:text-amber-100">
                        <Info className="mt-0.5 size-4 shrink-0" />
                        <p>
                            <span className="font-semibold">
                                {t('accessNotes')}:
                            </span>{' '}
                            {row.site.accessInstructions ??
                                row.appointment.instructions}
                        </p>
                    </div>
                )}
                <div className="grid grid-cols-2 gap-2">
                    <Button variant="outline" className="min-h-12" asChild>
                        <a
                            href={directionsUrl(row.site)}
                            target="_blank"
                            rel="noreferrer"
                        >
                            <Navigation /> {t('navigate')}
                        </a>
                    </Button>
                    {row.site.phone ? (
                        <Button variant="outline" className="min-h-12" asChild>
                            <a href={`tel:${row.site.phone}`}>
                                <Phone /> {t('call')}
                                {row.site.contactName && (
                                    <span className="truncate text-xs text-muted-foreground">
                                        {row.site.contactName}
                                    </span>
                                )}
                            </a>
                        </Button>
                    ) : (
                        <Button variant="outline" className="min-h-12" disabled>
                            <Phone /> {t('call')}
                        </Button>
                    )}
                </div>
                <VisitCard
                    row={row}
                    mode="field"
                    permissions={permissions}
                    fieldMode
                />
            </div>
        </section>
    );
}

export default function FieldHome({
    today,
    carriedOver,
    upcoming,
    counts,
    date,
    permissions,
}: Props) {
    const { t, locale } = useTranslation();
    const dateLocale = intlLocale(locale);
    const longDate = new Intl.DateTimeFormat(dateLocale, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(new Date(`${date}T00:00:00`));
    const isOpen = (row: VisitRow) =>
        !['submitted', 'reviewed', 'completed'].includes(row.status);
    const open = today.filter(isOpen);
    const finished = today.filter((row) => !isOpen(row));
    const upNext = open.find((row) => row.status === 'in_progress') ?? open[0];
    const rest = open.filter((row) => row !== upNext);
    const dayComplete = today.length > 0 && open.length === 0;
    const dayRoute = routeUrl(open.map((row) => row.site));

    return (
        <div className="space-y-6 p-4 md:p-6">
            <Head title={t('myDay')} />
            <section className="grain relative overflow-hidden rounded-3xl hero-mesh p-5 text-white md:p-7">
                <div className="flex items-start justify-between gap-4">
                    <div>
                        <p className="eyebrow text-lime-200">{t('myDay')}</p>
                        <h1 className="mt-1 font-display text-3xl tracking-tight md:text-4xl">
                            {greeting(t)}
                        </h1>
                        <p className="mt-1 text-sm text-emerald-100/85 capitalize">
                            {longDate}
                        </p>
                        <p className="mt-3 text-sm text-emerald-100/85">
                            {dayComplete ? (
                                <span className="font-semibold text-lime-200">
                                    {t('dayComplete')}
                                </span>
                            ) : (
                                <>
                                    <span className="text-2xl font-semibold text-white tabular">
                                        {open.length}
                                    </span>{' '}
                                    {t('visits')} {t('visitsLeft')}
                                </>
                            )}
                        </p>
                    </div>
                    <ProgressRing done={counts.done} total={counts.total} />
                </div>
                <DutyToggle className="mt-5" />
                {dayRoute && (
                    <a
                        href={dayRoute}
                        target="_blank"
                        rel="noreferrer"
                        className="mt-3 flex items-center justify-between gap-3 rounded-2xl bg-white/10 p-3 text-sm ring-1 ring-white/15 backdrop-blur-sm transition hover:bg-white/15"
                    >
                        <span className="flex items-center gap-2">
                            <Navigation className="size-4 text-lime-200" />
                            {t('openRoute')}
                        </span>
                        <ChevronRight className="size-4" />
                    </a>
                )}
                {counts.openMaterials > 0 && (
                    <Link
                        href="/visit-materials"
                        className="mt-3 flex items-center justify-between gap-3 rounded-2xl bg-white/10 p-3 text-sm ring-1 ring-white/15 backdrop-blur-sm transition hover:bg-white/15"
                    >
                        <span className="flex items-center gap-2">
                            <PackageSearch className="size-4 text-lime-200" />
                            <span className="font-semibold tabular">
                                {counts.openMaterials}
                            </span>{' '}
                            {t('materialsOpen')}
                        </span>
                        <ChevronRight className="size-4" />
                    </Link>
                )}
            </section>

            {dayComplete && (
                <section className="panel-enter flex items-center gap-4 rounded-3xl border bg-card p-5">
                    <img
                        src="/brand/natu-mascot.png"
                        alt=""
                        className="premium-float size-24 shrink-0 object-contain drop-shadow-lg"
                    />
                    <div>
                        <h2 className="font-display text-2xl tracking-tight">
                            {t('dayComplete')}
                        </h2>
                        <p className="mt-1 text-sm text-muted-foreground">
                            {t('dayCompleteHint')}
                        </p>
                    </div>
                </section>
            )}

            {upNext && <UpNext row={upNext} permissions={permissions} />}

            {today.length === 0 && (
                <Card className="panel-enter">
                    <CardContent className="flex flex-col items-center gap-3 py-10 text-center">
                        <img
                            src="/brand/natu-mascot.png"
                            alt=""
                            className="size-28 object-contain opacity-90"
                        />
                        <p className="font-semibold">{t('nothingToday')}</p>
                        <p className="max-w-xs text-sm text-muted-foreground">
                            {t('nothingTodayHint')}
                        </p>
                    </CardContent>
                </Card>
            )}

            {(rest.length > 0 || finished.length > 0) && (
                <section className="space-y-3">
                    <div className="flex items-center justify-between">
                        <h2 className="flex items-center gap-2 text-lg font-semibold">
                            <Sun className="size-5 text-amber-500" />
                            {t('todaysVisits')}
                        </h2>
                        <Badge variant="outline" className="tabular">
                            {today.length}
                        </Badge>
                    </div>
                    <ol className="space-y-3">
                        {[...rest, ...finished].map((row, index) => (
                            <li
                                key={`${row.workOrderId}-${row.id ?? 'ready'}`}
                                className="relative pl-8"
                            >
                                <span
                                    className={`absolute top-4 left-0 flex size-6 items-center justify-center rounded-full text-xs font-semibold ${isOpen(row) ? 'bg-primary/10 text-primary' : 'bg-muted text-muted-foreground'}`}
                                    aria-hidden="true"
                                >
                                    {isOpen(row) ? (
                                        index + 2
                                    ) : (
                                        <CheckCircle2 className="size-4" />
                                    )}
                                </span>
                                <VisitCard
                                    row={row}
                                    mode="field"
                                    permissions={permissions}
                                    fieldMode
                                />
                            </li>
                        ))}
                    </ol>
                </section>
            )}

            {carriedOver.length > 0 && (
                <section className="space-y-3">
                    <h2 className="flex items-center gap-2 text-lg font-semibold">
                        <ClipboardList className="size-5 text-amber-600" />
                        {t('carriedOver')}
                        <Badge variant="outline" className="tabular">
                            {carriedOver.length}
                        </Badge>
                    </h2>
                    <div className="space-y-3">
                        {carriedOver.map((row) => (
                            <VisitCard
                                key={`${row.workOrderId}-${row.id ?? 'ready'}`}
                                row={row}
                                mode="field"
                                permissions={permissions}
                                fieldMode
                            />
                        ))}
                    </div>
                </section>
            )}

            <section className="grid gap-3 md:grid-cols-2">
                <Card>
                    <CardContent className="p-4">
                        <h2 className="flex items-center gap-2 font-semibold">
                            <CalendarDays className="size-5 text-emerald-600" />
                            {t('comingUp')}
                        </h2>
                        {upcoming.length === 0 ? (
                            <p className="mt-3 text-sm text-muted-foreground">
                                {t('noVisits')}
                            </p>
                        ) : (
                            <ul className="mt-3 divide-y">
                                {upcoming.map((day) => (
                                    <li
                                        key={day.date}
                                        className="flex items-center justify-between py-2 text-sm"
                                    >
                                        <span className="capitalize">
                                            {new Intl.DateTimeFormat(
                                                dateLocale,
                                                {
                                                    weekday: 'short',
                                                    day: 'numeric',
                                                    month: 'short',
                                                },
                                            ).format(
                                                new Date(
                                                    `${day.date}T00:00:00`,
                                                ),
                                            )}
                                        </span>
                                        <span className="font-semibold tabular">
                                            {day.count} {t('visits')}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </CardContent>
                </Card>
                <Card>
                    <CardContent className="grid gap-2 p-4">
                        <Button
                            variant="outline"
                            className="min-h-12 justify-between"
                            asChild
                        >
                            <Link href="/visits">
                                <span className="flex items-center gap-2">
                                    <ClipboardList className="size-4" />
                                    {t('seeAllVisits')}
                                </span>
                                <ChevronRight className="size-4" />
                            </Link>
                        </Button>
                        {permissions.materials && (
                            <Button
                                variant="outline"
                                className="min-h-12 justify-between"
                                asChild
                            >
                                <Link href="/visit-materials">
                                    <span className="flex items-center gap-2">
                                        <PackageSearch className="size-4" />
                                        {t('recordMaterials')}
                                    </span>
                                    <ChevronRight className="size-4" />
                                </Link>
                            </Button>
                        )}
                        {!upNext && today.length === 0 && (
                            <p className="px-1 pt-1 text-xs leading-relaxed text-muted-foreground">
                                {t('fieldQueueHint')}
                            </p>
                        )}
                    </CardContent>
                </Card>
            </section>
            <p className="text-center text-xs text-muted-foreground">
                {t('offlineHint')}
            </p>
        </div>
    );
}

FieldHome.layout = {
    breadcrumbs: [{ title: 'My day', href: '/dashboard' }],
};
