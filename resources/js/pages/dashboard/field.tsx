import { Head, Link } from '@inertiajs/react';
import {
    CalendarDays,
    CheckCircle2,
    ChevronRight,
    ClipboardList,
    PackageSearch,
    Sun,
} from 'lucide-react';
import { DutyToggle } from '@/components/duty-toggle';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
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

function greeting(t: ReturnType<typeof useTranslation>['t']) {
    const hour = new Date().getHours();
    if (hour < 12) return t('goodMorning');
    if (hour < 17) return t('goodAfternoon');
    return t('goodEvening');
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
    const dateLocale =
        locale === 'hi' ? 'hi-IN' : locale === 'mr' ? 'mr-IN' : 'en-IN';
    const longDate = new Intl.DateTimeFormat(dateLocale, {
        weekday: 'long',
        day: 'numeric',
        month: 'long',
    }).format(new Date(`${date}T00:00:00`));
    const open = today.filter(
        (row) => !['submitted', 'reviewed', 'completed'].includes(row.status),
    );
    const finished = today.filter((row) =>
        ['submitted', 'reviewed', 'completed'].includes(row.status),
    );

    return (
        <div className="space-y-6 p-4 md:p-6">
            <Head title={t('myDay')} />
            <section className="grain relative overflow-hidden rounded-3xl hero-mesh p-5 text-white md:p-7">
                <p className="eyebrow text-lime-200">{t('myDay')}</p>
                <h1 className="mt-1 font-display text-3xl tracking-tight md:text-4xl">
                    {greeting(t)}
                </h1>
                <p className="mt-1 text-sm text-emerald-100/85 capitalize">
                    {longDate}
                </p>
                <DutyToggle className="mt-5" />
                <div className="mt-3 grid grid-cols-2 gap-3">
                    <div className="rounded-2xl bg-white/10 p-4 ring-1 ring-white/15 backdrop-blur-sm">
                        <p className="text-3xl font-semibold tabular">
                            {counts.done}
                            <span className="text-base font-normal text-emerald-100/80">
                                {' '}
                                {t('visitsOf')} {counts.total}
                            </span>
                        </p>
                        <p className="mt-1 text-xs text-emerald-100/85">
                            {t('visits')} {t('visitsDone')}
                        </p>
                    </div>
                    <Link
                        href="/visit-materials"
                        className="rounded-2xl bg-white/10 p-4 ring-1 ring-white/15 backdrop-blur-sm transition hover:bg-white/15"
                    >
                        <p className="text-3xl font-semibold tabular">
                            {counts.openMaterials}
                        </p>
                        <p className="mt-1 text-xs text-emerald-100/85">
                            {t('materialsOpen')}
                        </p>
                    </Link>
                </div>
            </section>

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
                {today.length === 0 ? (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-12 text-center">
                            <CheckCircle2 className="size-9 text-emerald-600" />
                            <p className="font-semibold">{t('nothingToday')}</p>
                            <p className="max-w-xs text-sm text-muted-foreground">
                                {t('nothingTodayHint')}
                            </p>
                        </CardContent>
                    </Card>
                ) : (
                    <div className="space-y-3">
                        {[...open, ...finished].map((row) => (
                            <VisitCard
                                key={`${row.workOrderId}-${row.id ?? 'ready'}`}
                                row={row}
                                mode="field"
                                permissions={permissions}
                                fieldMode
                            />
                        ))}
                    </div>
                )}
            </section>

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
