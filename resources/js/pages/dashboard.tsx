import { Head, Link, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    CalendarClock,
    ChartNoAxesCombined,
    CheckCircle2,
    ChevronRight,
    CircleDotDashed,
    LocateFixed,
    QrCode,
    ShieldCheck,
    UserRoundCheck,
    UserPlus,
    UsersRound,
} from 'lucide-react';
import type { ComponentType, SVGProps } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { useTranslation } from '@/lib/i18n';
import { dashboard } from '@/routes';

type DashboardMetrics = {
    activeClients: number;
    visitsToday: number;
    inProgress: number;
    exceptions: number;
    completedThisMonth: number;
    unassignedNextSevenDays: number;
};

type VisitTrendPoint = {
    date: string;
    scheduled: number;
    completed: number;
};

type StatusPoint = { status: string; count: number };
type AttentionItem = {
    key: string;
    label: string;
    count: number;
    href: string;
    tone: 'critical' | 'warning' | 'review';
};

type UpcomingVisit = {
    id: string;
    number: string;
    client: string;
    site: string;
    city: string;
    serviceType: string;
    status: string;
    scheduledStart: string;
    technician: string | null;
};

type DashboardProps = {
    metrics: DashboardMetrics;
    visitTrend: VisitTrendPoint[];
    statusBreakdown: StatusPoint[];
    attention: AttentionItem[];
    setupTasks: { key: string; label: string; count: number; href: string }[];
    team: { onDuty: number; onVisit: number } | null;
    upcomingVisits: UpcomingVisit[];
    hasOrganization: boolean;
};

type Icon = ComponentType<SVGProps<SVGSVGElement>>;

const statusTone: Record<string, string> = {
    scheduled:
        'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950/60 dark:text-sky-200 dark:ring-sky-900',
    dispatched:
        'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950/60 dark:text-violet-200 dark:ring-violet-900',
    en_route:
        'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-900',
    arrived:
        'bg-lime-50 text-lime-700 ring-lime-200 dark:bg-lime-950/60 dark:text-lime-200 dark:ring-lime-900',
    in_progress:
        'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:ring-emerald-900',
    completed: 'bg-accent text-accent-foreground ring-border dark:ring-border',
    cancelled:
        'bg-muted text-muted-foreground ring-border line-through dark:ring-border',
};

const statusBar: Record<string, string> = {
    scheduled: 'bg-chart-4',
    dispatched: 'bg-violet-500',
    en_route: 'bg-chart-3',
    arrived: 'bg-chart-2',
    in_progress: 'bg-chart-1',
    completed: 'bg-primary',
    cancelled: 'bg-muted-foreground/40',
};

function MetricTile({
    href,
    className,
    children,
}: {
    href?: string;
    className: string;
    children: React.ReactNode;
}) {
    return href ? (
        <Link href={href} className={className}>
            {children}
        </Link>
    ) : (
        <div className={className}>{children}</div>
    );
}

const attentionTone: Record<AttentionItem['tone'], string> = {
    critical:
        'bg-destructive/10 text-destructive ring-1 ring-destructive/20 dark:bg-destructive/15',
    warning:
        'bg-amber-100 text-amber-800 ring-1 ring-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:ring-amber-900',
    review: 'bg-accent text-accent-foreground ring-1 ring-border',
};

const evidenceChain = [
    'Client',
    'Visit',
    'Stock',
    'Evidence',
    'Review',
    'Export',
];

function greetingKey(hour: number) {
    if (hour < 12) return 'goodMorning' as const;
    if (hour < 17) return 'goodAfternoon' as const;
    return 'goodEvening' as const;
}

export default function Dashboard({
    metrics,
    visitTrend,
    statusBreakdown,
    attention,
    setupTasks,
    team,
    upcomingVisits,
    hasOrganization,
}: DashboardProps) {
    const { locale, t } = useTranslation();
    const { auth } = usePage().props;
    const dateLocale =
        locale === 'hi' ? 'hi-IN' : locale === 'mr' ? 'mr-IN' : 'en-IN';
    const now = new Date();
    const firstName = auth.user?.name?.trim().split(/\s+/u)[0] ?? '';
    const longDate = new Intl.DateTimeFormat(dateLocale, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
        year: 'numeric',
    }).format(now);

    const metricCards: {
        label: string;
        value: number;
        icon: Icon;
        tone: string;
        bar: string;
        href?: string;
    }[] = [
        {
            label: t('activeClients'),
            value: metrics.activeClients,
            icon: UsersRound,
            tone: 'bg-primary/10 text-primary',
            bar: 'bg-primary',
        },
        {
            label: t('visitsToday'),
            value: metrics.visitsToday,
            icon: CalendarClock,
            tone: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
            bar: 'bg-chart-4',
        },
        {
            label: t('inProgress'),
            value: metrics.inProgress,
            icon: CircleDotDashed,
            tone: 'bg-violet-500/10 text-violet-700 dark:text-violet-300',
            bar: 'bg-violet-500',
        },
        {
            label: t('exceptions'),
            value: metrics.exceptions,
            icon: AlertTriangle,
            tone: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
            bar: 'bg-chart-3',
        },
        {
            label: t('completed'),
            value: metrics.completedThisMonth,
            icon: CheckCircle2,
            tone: 'bg-signal/25 text-primary dark:text-signal',
            bar: 'bg-signal',
        },
        {
            label: 'Unassigned next 7 days',
            value: metrics.unassignedNextSevenDays,
            icon: UserRoundCheck,
            tone: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
            bar: 'bg-chart-5',
        },
        ...(team
            ? [
                  {
                      label: 'Technicians on duty',
                      value: team.onDuty,
                      icon: LocateFixed,
                      tone: 'bg-lime-500/15 text-lime-800 dark:text-lime-300',
                      bar: 'bg-lime-500',
                      href: '/team/live',
                  },
              ]
            : []),
    ];
    const trendMaximum = Math.max(
        1,
        ...visitTrend.map((point) => point.scheduled),
    );
    const trendScheduled = visitTrend.reduce((n, p) => n + p.scheduled, 0);
    const trendCompleted = visitTrend.reduce((n, p) => n + p.completed, 0);
    const statusTotal = statusBreakdown.reduce(
        (total, point) => total + point.count,
        0,
    );
    const todayKey = now.toISOString().slice(0, 10);

    return (
        <>
            <Head title={t('dashboard')} />
            <div className="page-shell">
                <section className="panel-enter grain relative overflow-hidden rounded-2xl hero-mesh p-5 shadow-lg shadow-black/10 md:p-7">
                    <div className="relative z-10 flex items-center justify-between gap-6">
                        <div className="max-w-2xl">
                            <p className="flex items-center gap-2 eyebrow text-signal">
                                <ShieldCheck className="size-4" />
                                {longDate}
                            </p>
                            <h1 className="mt-3 font-display text-4xl leading-[1.05] tracking-tight md:text-5xl">
                                {t(greetingKey(now.getHours()))}
                                {firstName ? (
                                    <>
                                        ,{' '}
                                        <span className="text-signal italic">
                                            {firstName}
                                        </span>
                                    </>
                                ) : null}
                                .
                            </h1>
                            <p className="mt-3 max-w-xl text-sm text-ink-foreground/75 md:text-base">
                                {t('dashboardSubtitle')}
                            </p>
                            <div className="mt-5 flex flex-wrap gap-2">
                                {hasOrganization ? (
                                    <>
                                        <Button
                                            asChild
                                            className="h-10 rounded-full bg-signal px-4 text-signal-foreground hover:bg-signal/90"
                                        >
                                            <Link href="/schedule">
                                                <CalendarClock className="size-4" />
                                                {t('viewSchedule')}
                                            </Link>
                                        </Button>
                                        <Button
                                            asChild
                                            variant="outline"
                                            className="h-10 rounded-full border-white/20 bg-white/5 px-4 text-ink-foreground hover:bg-white/10 hover:text-ink-foreground"
                                        >
                                            <Link href="/inventory/barcodes">
                                                <QrCode className="size-4" />
                                                {t('scanStock')}
                                            </Link>
                                        </Button>
                                    </>
                                ) : (
                                    <Button
                                        asChild
                                        className="h-10 rounded-full bg-signal px-4 text-signal-foreground hover:bg-signal/90"
                                    >
                                        <Link href="/organization/setup">
                                            <CheckCircle2 className="size-4" />
                                            {t('setupRequired')}
                                        </Link>
                                    </Button>
                                )}
                            </div>
                        </div>
                        <div className="relative hidden shrink-0 sm:block">
                            <div className="absolute inset-x-6 bottom-2 h-6 rounded-[50%] bg-black/30 blur-lg" />
                            <img
                                src="/brand/natu-mascot.png"
                                alt="Natu, the Nature Pest Services mascot"
                                className="premium-float relative h-40 w-40 object-contain drop-shadow-2xl md:h-48 md:w-48"
                            />
                        </div>
                    </div>
                </section>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-3 xl:auto-cols-fr xl:grid-flow-col">
                    {metricCards.map(
                        (
                            { label, value, icon: Icon, tone, bar, href },
                            index,
                        ) => (
                            <MetricTile
                                key={label}
                                href={href}
                                className={`panel-enter stat-tile panel-enter-delay-${Math.min(index, 3)} block p-4`}
                            >
                                <div className="flex items-start justify-between gap-3">
                                    <div
                                        className={`flex size-10 shrink-0 items-center justify-center rounded-xl ${tone}`}
                                    >
                                        <Icon className="size-5" />
                                    </div>
                                </div>
                                <p className="mt-3 text-3xl font-semibold tracking-tight tabular">
                                    {value}
                                </p>
                                <p className="mt-0.5 text-xs leading-tight text-muted-foreground">
                                    {label}
                                </p>
                                <span
                                    className={`absolute inset-x-0 bottom-0 h-1 ${bar} opacity-80`}
                                />
                            </MetricTile>
                        ),
                    )}
                </div>

                <div className="grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(300px,.7fr)]">
                    <Card className="panel-enter panel-enter-delay-1 gap-4 shadow-none">
                        <CardHeader className="flex flex-row flex-wrap items-start justify-between gap-3">
                            <div>
                                <CardTitle className="flex items-center gap-2">
                                    <ChartNoAxesCombined className="size-5 text-primary" />
                                    {t('servicePulse')}
                                </CardTitle>
                                <CardDescription>
                                    {t('servicePulseHint')}
                                </CardDescription>
                            </div>
                            <div className="flex items-center gap-4 text-[11px] text-muted-foreground">
                                <span className="flex items-center gap-1.5">
                                    <span className="size-2.5 rounded-sm bg-primary/20" />
                                    {t('scheduledLegend')}
                                    <strong className="text-foreground tabular">
                                        {trendScheduled}
                                    </strong>
                                </span>
                                <span className="flex items-center gap-1.5">
                                    <span className="size-2.5 rounded-sm bg-primary" />
                                    {t('completed')}
                                    <strong className="text-foreground tabular">
                                        {trendCompleted}
                                    </strong>
                                </span>
                            </div>
                        </CardHeader>
                        <CardContent>
                            <div className="grid h-56 grid-cols-7 items-end gap-2 border-b ruled pb-2 sm:gap-4">
                                {visitTrend.map((point) => {
                                    const isToday = point.date === todayKey;
                                    return (
                                        <div
                                            key={point.date}
                                            className="flex h-full min-w-0 flex-col justify-end gap-2"
                                        >
                                            <div className="relative mx-auto flex h-40 w-full max-w-12 items-end">
                                                <div
                                                    className="chart-rise absolute inset-x-0 bottom-0 rounded-t-lg bg-primary/15 dark:bg-primary/20"
                                                    style={{
                                                        height: `${(point.scheduled / trendMaximum) * 100}%`,
                                                    }}
                                                />
                                                <div
                                                    className="chart-rise absolute inset-x-1.5 bottom-0 rounded-t-md bg-primary shadow-[inset_0_1px_0_rgba(255,255,255,.25)]"
                                                    style={{
                                                        height: `${(point.completed / trendMaximum) * 100}%`,
                                                    }}
                                                />
                                            </div>
                                            <div className="text-center">
                                                <p className="text-xs font-semibold tabular">
                                                    {point.completed}/
                                                    {point.scheduled}
                                                </p>
                                                <p
                                                    className={`truncate text-[10px] uppercase ${
                                                        isToday
                                                            ? 'font-semibold text-primary'
                                                            : 'text-muted-foreground'
                                                    }`}
                                                >
                                                    {new Intl.DateTimeFormat(
                                                        dateLocale,
                                                        { weekday: 'short' },
                                                    ).format(
                                                        new Date(
                                                            `${point.date}T00:00:00`,
                                                        ),
                                                    )}
                                                </p>
                                            </div>
                                        </div>
                                    );
                                })}
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="panel-enter panel-enter-delay-2 gap-4 shadow-none">
                        <CardHeader>
                            <CardTitle>{t('monthlyStatus')}</CardTitle>
                            <CardDescription>
                                <span className="font-medium text-foreground tabular">
                                    {statusTotal}
                                </span>{' '}
                                {t('appointmentsThisMonth')}
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-4">
                            {statusBreakdown.length === 0 ? (
                                <p className="py-8 text-center text-sm text-muted-foreground">
                                    {t('noAppointmentsThisMonth')}
                                </p>
                            ) : (
                                <>
                                    <div className="flex h-3 w-full overflow-hidden rounded-full bg-muted">
                                        {statusBreakdown.map((point) => (
                                            <span
                                                key={point.status}
                                                title={`${point.status}: ${point.count}`}
                                                className={`h-full ${statusBar[point.status] ?? 'bg-primary/60'} first:rounded-l-full last:rounded-r-full`}
                                                style={{
                                                    width: `${(point.count / statusTotal) * 100}%`,
                                                }}
                                            />
                                        ))}
                                    </div>
                                    <ul className="divide-y">
                                        {statusBreakdown.map((point) => (
                                            <li
                                                key={point.status}
                                                className="flex items-center justify-between gap-3 py-2 text-sm"
                                            >
                                                <span className="flex items-center gap-2 capitalize">
                                                    <span
                                                        className={`size-2.5 rounded-sm ${statusBar[point.status] ?? 'bg-primary/60'}`}
                                                    />
                                                    {point.status.replaceAll(
                                                        '_',
                                                        ' ',
                                                    )}
                                                </span>
                                                <span className="flex items-baseline gap-2 tabular">
                                                    <span className="font-semibold">
                                                        {point.count}
                                                    </span>
                                                    <span className="w-10 text-right text-xs text-muted-foreground">
                                                        {Math.round(
                                                            (point.count /
                                                                statusTotal) *
                                                                100,
                                                        )}
                                                        %
                                                    </span>
                                                </span>
                                            </li>
                                        ))}
                                    </ul>
                                </>
                            )}
                        </CardContent>
                    </Card>
                </div>

                <div className="grid gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(320px,0.75fr)]">
                    <Card className="panel-enter panel-enter-delay-2 gap-0 overflow-hidden py-0 shadow-none">
                        <CardHeader className="flex flex-row items-center justify-between border-b py-4">
                            <div>
                                <CardTitle>{t('upcomingVisits')}</CardTitle>
                                <CardDescription>
                                    {t('nextSevenDays')}
                                </CardDescription>
                            </div>
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                className="rounded-full"
                            >
                                <Link href="/schedule">
                                    {t('viewSchedule')}
                                    <ArrowUpRight className="size-4" />
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="p-0">
                            {upcomingVisits.length === 0 ? (
                                <div className="flex min-h-64 flex-col items-center justify-center px-6 text-center">
                                    <div className="mb-3 flex size-12 items-center justify-center rounded-2xl bg-accent text-accent-foreground">
                                        <CalendarClock className="size-6" />
                                    </div>
                                    <p className="text-sm font-medium">
                                        {t('noVisits')}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        {t('realAppointmentsHint')}
                                    </p>
                                </div>
                            ) : (
                                <ol className="divide-y">
                                    {upcomingVisits.map((visit) => {
                                        const start = new Date(
                                            visit.scheduledStart,
                                        );
                                        return (
                                            <li
                                                key={visit.id}
                                                className="group grid gap-3 px-4 py-3 transition-colors hover:bg-muted/50 sm:grid-cols-[88px_minmax(0,1fr)_auto] sm:items-center"
                                            >
                                                <div className="flex items-center gap-3 sm:block">
                                                    <div className="rounded-lg border bg-card px-2 py-1 text-center">
                                                        <p className="eyebrow text-[10px] text-muted-foreground">
                                                            {new Intl.DateTimeFormat(
                                                                dateLocale,
                                                                {
                                                                    month: 'short',
                                                                },
                                                            ).format(start)}
                                                        </p>
                                                        <p className="text-lg leading-none font-semibold tabular">
                                                            {new Intl.DateTimeFormat(
                                                                dateLocale,
                                                                {
                                                                    day: '2-digit',
                                                                },
                                                            ).format(start)}
                                                        </p>
                                                        <p className="mt-1 text-[11px] text-muted-foreground tabular">
                                                            {new Intl.DateTimeFormat(
                                                                dateLocale,
                                                                {
                                                                    hour: '2-digit',
                                                                    minute: '2-digit',
                                                                },
                                                            ).format(start)}
                                                        </p>
                                                    </div>
                                                </div>
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-semibold">
                                                        {visit.client}
                                                    </p>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {visit.site} ·{' '}
                                                        {visit.city} ·{' '}
                                                        {visit.serviceType}
                                                    </p>
                                                    <p className="mt-1 flex items-center gap-2 text-[11px] text-muted-foreground">
                                                        <span className="rounded bg-muted px-1.5 py-0.5 font-medium tabular">
                                                            {visit.number}
                                                        </span>
                                                        {visit.technician ? (
                                                            <span className="truncate">
                                                                {
                                                                    visit.technician
                                                                }
                                                            </span>
                                                        ) : (
                                                            <span className="text-destructive">
                                                                Unassigned
                                                            </span>
                                                        )}
                                                    </p>
                                                </div>
                                                <Badge
                                                    variant="outline"
                                                    className={`capitalize ring-1 ${statusTone[visit.status] ?? ''}`}
                                                >
                                                    {visit.status.replaceAll(
                                                        '_',
                                                        ' ',
                                                    )}
                                                </Badge>
                                            </li>
                                        );
                                    })}
                                </ol>
                            )}
                        </CardContent>
                    </Card>

                    <div className="grid gap-5">
                        <Card className="panel-enter panel-enter-delay-2 gap-4 shadow-none">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2">
                                    <AlertTriangle className="size-5 text-amber-600 dark:text-amber-400" />
                                    {t('managementAttention')}
                                </CardTitle>
                                <CardDescription>
                                    {t('managementAttentionHint')}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="space-y-2">
                                {attention.length === 0 ? (
                                    <div className="flex items-center gap-2 rounded-xl bg-accent p-3 text-sm text-accent-foreground">
                                        <CheckCircle2 className="size-4" />
                                        {t('noExceptions')}
                                    </div>
                                ) : (
                                    attention.map((item) => (
                                        <Link
                                            key={item.key}
                                            href={item.href}
                                            className="group flex min-h-11 items-center justify-between gap-3 rounded-xl border px-3 py-2 text-sm transition-colors hover:border-primary/40 hover:bg-muted/60"
                                        >
                                            <span className="flex items-center gap-2">
                                                <span
                                                    className={`inline-flex min-w-8 items-center justify-center rounded-md px-2 py-0.5 text-xs font-semibold tabular ${attentionTone[item.tone]}`}
                                                >
                                                    {item.count}
                                                </span>
                                                {item.label}
                                            </span>
                                            <ChevronRight className="size-4 text-muted-foreground transition-transform group-hover:translate-x-0.5" />
                                        </Link>
                                    ))
                                )}
                                {setupTasks.length > 0 && (
                                    <div className="mt-3 border-t pt-3">
                                        <p className="text-xs font-semibold text-muted-foreground uppercase">
                                            Setup tasks
                                        </p>
                                        {setupTasks.map((item) => (
                                            <Link
                                                key={item.key}
                                                href={item.href}
                                                className="mt-2 flex min-h-10 items-center justify-between gap-3 rounded-lg px-2 text-sm text-muted-foreground hover:bg-muted/60 hover:text-foreground"
                                            >
                                                <span>{item.label}</span>
                                                <span className="tabular">
                                                    {item.count}
                                                </span>
                                            </Link>
                                        ))}
                                    </div>
                                )}
                            </CardContent>
                        </Card>

                        <Card className="panel-enter panel-enter-delay-3 gap-4 shadow-none">
                            <CardHeader>
                                <CardTitle>{t('quickActions')}</CardTitle>
                                <CardDescription>
                                    {t('commonOfficeTasks')}
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-2">
                                {[
                                    [t('addClient'), '/clients', UserPlus],
                                    [
                                        t('scheduleVisit'),
                                        '/schedule',
                                        CalendarClock,
                                    ],
                                    [
                                        t('scanStock'),
                                        '/inventory/barcodes',
                                        QrCode,
                                    ],
                                ].map(([label, href, ActionIcon]) => {
                                    const Glyph = ActionIcon as Icon;
                                    return (
                                        <Button
                                            key={href as string}
                                            asChild
                                            variant="outline"
                                            className="h-11 justify-start rounded-xl"
                                        >
                                            <Link href={href as string}>
                                                <Glyph className="size-4 text-primary" />
                                                {label as string}
                                                <ChevronRight className="ml-auto size-4 text-muted-foreground" />
                                            </Link>
                                        </Button>
                                    );
                                })}
                            </CardContent>
                        </Card>

                        <Card className="panel-enter panel-enter-delay-3 gap-3 border-primary/20 bg-accent/50 shadow-none">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-accent-foreground">
                                    <ShieldCheck className="size-5" />
                                    {t('auditReadiness')}
                                </CardTitle>
                                <CardDescription className="text-accent-foreground/80">
                                    {t('auditMessage')}
                                </CardDescription>
                            </CardHeader>
                            <CardContent>
                                <p className="mb-2 eyebrow text-[10px] text-accent-foreground/70">
                                    {t('evidenceChain')}
                                </p>
                                <ol className="flex flex-wrap items-center gap-1 text-[11px] font-medium text-accent-foreground">
                                    {evidenceChain.map((step, index) => (
                                        <li
                                            key={step}
                                            className="flex items-center gap-1"
                                        >
                                            <span className="rounded-md bg-card px-2 py-1 ring-1 ring-border">
                                                {step}
                                            </span>
                                            {index <
                                                evidenceChain.length - 1 && (
                                                <ChevronRight className="size-3 text-accent-foreground/50" />
                                            )}
                                        </li>
                                    ))}
                                </ol>
                            </CardContent>
                        </Card>
                    </div>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
