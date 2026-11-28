import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    ArrowUpRight,
    CalendarClock,
    CheckCircle2,
    CircleDotDashed,
    QrCode,
    ShieldCheck,
    UserPlus,
    UsersRound,
} from 'lucide-react';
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
    upcomingVisits: UpcomingVisit[];
    hasOrganization: boolean;
};

const statusTone: Record<string, string> = {
    scheduled:
        'bg-sky-50 text-sky-700 ring-sky-200 dark:bg-sky-950 dark:text-sky-200',
    dispatched:
        'bg-violet-50 text-violet-700 ring-violet-200 dark:bg-violet-950 dark:text-violet-200',
    en_route:
        'bg-amber-50 text-amber-700 ring-amber-200 dark:bg-amber-950 dark:text-amber-200',
    arrived:
        'bg-lime-50 text-lime-700 ring-lime-200 dark:bg-lime-950 dark:text-lime-200',
    in_progress:
        'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950 dark:text-emerald-200',
};

export default function Dashboard({
    metrics,
    upcomingVisits,
    hasOrganization,
}: DashboardProps) {
    const { locale, t } = useTranslation();
    const { supportedLocales } = usePage().props;
    const dateLocale =
        locale === 'hi' ? 'hi-IN' : locale === 'mr' ? 'mr-IN' : 'en-IN';

    const metricCards = [
        {
            label: t('activeClients'),
            value: metrics.activeClients,
            icon: UsersRound,
            tone: 'text-emerald-700 bg-emerald-50 dark:bg-emerald-950 dark:text-emerald-300',
        },
        {
            label: t('visitsToday'),
            value: metrics.visitsToday,
            icon: CalendarClock,
            tone: 'text-sky-700 bg-sky-50 dark:bg-sky-950 dark:text-sky-300',
        },
        {
            label: t('inProgress'),
            value: metrics.inProgress,
            icon: CircleDotDashed,
            tone: 'text-violet-700 bg-violet-50 dark:bg-violet-950 dark:text-violet-300',
        },
        {
            label: t('exceptions'),
            value: metrics.exceptions,
            icon: AlertTriangle,
            tone: 'text-amber-700 bg-amber-50 dark:bg-amber-950 dark:text-amber-300',
        },
    ];

    return (
        <>
            <Head title={t('dashboard')} />
            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="relative overflow-hidden rounded-2xl border bg-gradient-to-br from-emerald-950 via-emerald-900 to-teal-800 p-5 text-white shadow-sm md:p-7">
                    <div className="absolute -right-12 -bottom-28 size-80 rounded-full bg-lime-300/10 blur-2xl" />
                    <div className="relative flex items-center justify-between gap-6">
                        <div className="max-w-2xl">
                            <div className="mb-2 flex items-center gap-2 text-xs font-semibold tracking-[0.16em] text-lime-300 uppercase">
                                <ShieldCheck className="size-4" /> Nature Pest
                                Services
                            </div>
                            <h1 className="text-2xl font-semibold tracking-tight md:text-3xl">
                                {t('dashboard')}
                            </h1>
                            <p className="mt-2 max-w-xl text-sm text-emerald-100 md:text-base">
                                {t('dashboardSubtitle')}
                            </p>
                            {!hasOrganization && (
                                <Button
                                    asChild
                                    className="mt-4 bg-lime-300 text-emerald-950 hover:bg-lime-200"
                                >
                                    <Link href="/organization/setup">
                                        <CheckCircle2 className="size-4" />{' '}
                                        {t('setupRequired')}
                                    </Link>
                                </Button>
                            )}
                        </div>
                        <img
                            src="/brand/natu-mascot.png"
                            alt="Natu, the Nature Pest Services mascot"
                            className="hidden h-40 w-40 object-contain drop-shadow-2xl sm:block md:h-48 md:w-48"
                        />
                    </div>
                </section>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {metricCards.map(({ label, value, icon: Icon, tone }) => (
                        <Card key={label} className="gap-2 py-4 shadow-none">
                            <CardContent className="flex items-center gap-3 px-4">
                                <div
                                    className={`flex size-10 shrink-0 items-center justify-center rounded-xl ${tone}`}
                                >
                                    <Icon className="size-5" />
                                </div>
                                <div className="min-w-0">
                                    <p className="text-2xl font-semibold tabular-nums">
                                        {value}
                                    </p>
                                    <p className="truncate text-xs text-muted-foreground">
                                        {label}
                                    </p>
                                </div>
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <div className="grid gap-5 xl:grid-cols-[minmax(0,1.65fr)_minmax(320px,0.75fr)]">
                    <Card className="gap-0 overflow-hidden py-0 shadow-none">
                        <CardHeader className="flex flex-row items-center justify-between border-b py-4">
                            <div>
                                <CardTitle>{t('upcomingVisits')}</CardTitle>
                                <CardDescription>
                                    Next seven days
                                </CardDescription>
                            </div>
                            <Button asChild variant="outline" size="sm">
                                <Link href="/schedule">
                                    {t('viewSchedule')}{' '}
                                    <ArrowUpRight className="size-4" />
                                </Link>
                            </Button>
                        </CardHeader>
                        <CardContent className="p-0">
                            {upcomingVisits.length === 0 ? (
                                <div className="flex min-h-64 flex-col items-center justify-center px-6 text-center">
                                    <CalendarClock className="mb-3 size-9 text-emerald-600" />
                                    <p className="text-sm font-medium">
                                        {t('noVisits')}
                                    </p>
                                    <p className="mt-1 text-xs text-muted-foreground">
                                        Real appointments will appear here after
                                        scheduling.
                                    </p>
                                </div>
                            ) : (
                                <div className="divide-y">
                                    {upcomingVisits.map((visit) => (
                                        <div
                                            key={visit.id}
                                            className="grid gap-3 px-4 py-3 transition-colors hover:bg-muted/40 sm:grid-cols-[132px_minmax(0,1fr)_auto] sm:items-center"
                                        >
                                            <div className="text-xs">
                                                <p className="font-semibold text-foreground">
                                                    {new Intl.DateTimeFormat(
                                                        dateLocale,
                                                        {
                                                            day: '2-digit',
                                                            month: 'short',
                                                            hour: '2-digit',
                                                            minute: '2-digit',
                                                        },
                                                    ).format(
                                                        new Date(
                                                            visit.scheduledStart,
                                                        ),
                                                    )}
                                                </p>
                                                <p className="mt-1 text-muted-foreground">
                                                    {visit.number}
                                                </p>
                                            </div>
                                            <div className="min-w-0">
                                                <p className="truncate text-sm font-medium">
                                                    {visit.client}
                                                </p>
                                                <p className="truncate text-xs text-muted-foreground">
                                                    {visit.site} · {visit.city}{' '}
                                                    · {visit.serviceType}
                                                </p>
                                            </div>
                                            <Badge
                                                variant="outline"
                                                className={
                                                    statusTone[visit.status] ??
                                                    ''
                                                }
                                            >
                                                {visit.status.replaceAll(
                                                    '_',
                                                    ' ',
                                                )}
                                            </Badge>
                                        </div>
                                    ))}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    <div className="grid gap-5">
                        <Card className="shadow-none">
                            <CardHeader>
                                <CardTitle>{t('quickActions')}</CardTitle>
                                <CardDescription>
                                    Common office tasks
                                </CardDescription>
                            </CardHeader>
                            <CardContent className="grid gap-2">
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 justify-start"
                                >
                                    <Link href="/clients">
                                        <UserPlus /> {t('addClient')}
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 justify-start"
                                >
                                    <Link href="/schedule">
                                        <CalendarClock /> {t('scheduleVisit')}
                                    </Link>
                                </Button>
                                <Button
                                    asChild
                                    variant="outline"
                                    className="h-11 justify-start"
                                >
                                    <Link href="/inventory">
                                        <QrCode /> {t('scanStock')}
                                    </Link>
                                </Button>
                            </CardContent>
                        </Card>

                        <Card className="border-emerald-200 bg-emerald-50/60 shadow-none dark:border-emerald-900 dark:bg-emerald-950/40">
                            <CardHeader>
                                <CardTitle className="flex items-center gap-2 text-emerald-950 dark:text-emerald-100">
                                    <ShieldCheck className="size-5" />{' '}
                                    {t('auditReadiness')}
                                </CardTitle>
                                <CardDescription className="text-emerald-800/80 dark:text-emerald-200/70">
                                    {t('auditMessage')}
                                </CardDescription>
                            </CardHeader>
                        </Card>

                        <div
                            className="flex flex-wrap gap-1 rounded-xl border bg-card p-1.5"
                            aria-label="Language"
                        >
                            {Object.entries(supportedLocales).map(
                                ([code, label]) => (
                                    <button
                                        key={code}
                                        type="button"
                                        onClick={() =>
                                            router.patch(
                                                '/preferences/locale',
                                                { locale: code },
                                                { preserveScroll: true },
                                            )
                                        }
                                        className={`min-h-9 flex-1 rounded-lg px-3 text-xs font-medium transition-colors ${locale === code ? 'bg-emerald-700 text-white' : 'text-muted-foreground hover:bg-muted'}`}
                                    >
                                        {label}
                                    </button>
                                ),
                            )}
                        </div>
                    </div>
                </div>
            </div>
        </>
    );
}

Dashboard.layout = {
    breadcrumbs: [{ title: 'Dashboard', href: dashboard() }],
};
