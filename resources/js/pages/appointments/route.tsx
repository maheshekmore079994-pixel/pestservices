import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowDown,
    ArrowUp,
    CalendarDays,
    MapPin,
    MapPinOff,
    Navigation,
    Phone,
    Route,
    Sparkles,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { routeUrl } from '@/lib/geolocation';
import { cn } from '@/lib/utils';

type Stop = {
    id: string;
    number: string;
    status: string;
    sequence: number | null;
    position: number;
    scheduledStart: string;
    scheduledEnd: string;
    serviceType: string;
    priority: string;
    client: { name: string; phone: string | null };
    site: {
        name: string;
        address: string;
        latitude: number | null;
        longitude: number | null;
    };
    legKm: number | null;
};

type Props = {
    date: string;
    technicianId: number | null;
    technicians: { id: number; name: string; stops: number }[];
    stops: Stop[];
    summary: {
        stops: number;
        planned: boolean;
        approxKm: number;
        unknownLegs: number;
        withoutPin: number;
    };
    permissions: { plan: boolean };
};

const statusLabel: Record<string, string> = {
    scheduled: 'Scheduled',
    dispatched: 'Dispatched',
    en_route: 'On the way',
    arrived: 'Arrived',
    in_progress: 'Working',
};

const timeFormat = new Intl.DateTimeFormat('en-IN', {
    hour: '2-digit',
    minute: '2-digit',
});

export default function RoutePlan({
    date,
    technicianId,
    technicians,
    stops,
    summary,
    permissions,
}: Props) {
    const [day, setDay] = useState(date);
    const [technician, setTechnician] = useState(
        technicianId === null ? '' : String(technicianId),
    );
    const [saving, setSaving] = useState(false);
    const selected = technicians.find((item) => String(item.id) === technician);
    const mapsHref = useMemo(() => routeUrl(stops.map((s) => s.site)), [stops]);

    const open = (nextTechnician: string, nextDay: string) => {
        router.get(
            '/schedule/route',
            { technician_id: nextTechnician || undefined, date: nextDay },
            { preserveState: true, replace: true },
        );
    };

    const save = (order: string[]) => {
        if (!technician) return;
        setSaving(true);
        router.put(
            '/schedule/route',
            { technician_id: Number(technician), date: day, order },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    const move = (index: number, direction: -1 | 1) => {
        const order = stops.map((stop) => stop.id);
        const target = index + direction;
        if (target < 0 || target >= order.length) return;
        [order[index], order[target]] = [order[target], order[index]];
        save(order);
    };

    const suggest = () => {
        if (!technician) return;
        setSaving(true);
        router.post(
            '/schedule/route/suggest',
            { technician_id: Number(technician), date: day },
            { preserveScroll: true, onFinish: () => setSaving(false) },
        );
    };

    return (
        <>
            <Head title="Day plan" />
            <div className="mx-auto flex w-full max-w-[1200px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="grain relative overflow-hidden rounded-3xl hero-mesh p-5 text-white md:p-7">
                    <div className="flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
                        <div>
                            <p className="eyebrow text-lime-200">
                                <Route className="mr-1 inline size-4" /> Route
                                order
                            </p>
                            <h1 className="mt-1 font-display text-3xl tracking-tight md:text-4xl">
                                Day plan
                            </h1>
                            <p className="mt-2 max-w-xl text-sm text-emerald-100/85">
                                Put one technician&apos;s stops in the best
                                order. The phone shows the same order under My
                                day. Scheduled times never change.
                            </p>
                        </div>
                        <form
                            className="flex flex-wrap items-end gap-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                open(technician, day);
                            }}
                        >
                            <label className="grid gap-1 text-xs text-emerald-100/85">
                                Technician
                                <Select
                                    value={technician}
                                    onValueChange={(value) => {
                                        setTechnician(value);
                                        open(value, day);
                                    }}
                                >
                                    <SelectTrigger
                                        className="w-56 bg-white/10 text-white ring-1 ring-white/20"
                                        aria-label="Technician"
                                    >
                                        <SelectValue placeholder="Choose a technician" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {technicians.map((item) => (
                                            <SelectItem
                                                key={item.id}
                                                value={String(item.id)}
                                            >
                                                {item.name}
                                                {item.stops > 0
                                                    ? ` · ${item.stops} stop${item.stops === 1 ? '' : 's'}`
                                                    : ''}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </label>
                            <label className="grid gap-1 text-xs text-emerald-100/85">
                                Day
                                <Input
                                    type="date"
                                    value={day}
                                    onChange={(event) =>
                                        setDay(event.target.value)
                                    }
                                    className="w-44 bg-white/10 text-white ring-1 ring-white/20"
                                    aria-label="Day"
                                />
                            </label>
                            <Button
                                type="submit"
                                className="bg-lime-300 text-emerald-950 hover:bg-lime-200"
                            >
                                <CalendarDays /> Show
                            </Button>
                        </form>
                    </div>
                </section>

                <div className="grid gap-3 sm:grid-cols-3">
                    <Card className="stat-tile py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold tabular">
                                {summary.stops}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Stops still ahead
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="stat-tile py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold tabular">
                                {summary.approxKm > 0
                                    ? `~${summary.approxKm} km`
                                    : '—'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Between stops, as the crow flies
                                {summary.unknownLegs > 0
                                    ? ` (${summary.unknownLegs} leg${summary.unknownLegs === 1 ? '' : 's'} unknown)`
                                    : ''}
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="stat-tile py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold tabular">
                                {summary.planned ? 'Planned' : 'By time'}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                {summary.withoutPin > 0
                                    ? `${summary.withoutPin} site${summary.withoutPin === 1 ? '' : 's'} without a map pin`
                                    : 'Every site has a map pin'}
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card className="gap-0 overflow-hidden py-0 shadow-none">
                    <CardHeader className="border-b py-4">
                        <div className="flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                            <div>
                                <CardTitle>
                                    {selected
                                        ? `${selected.name}'s stops`
                                        : 'Stops'}
                                </CardTitle>
                                <CardDescription>
                                    {new Intl.DateTimeFormat('en-IN', {
                                        weekday: 'long',
                                        day: 'numeric',
                                        month: 'long',
                                    }).format(new Date(`${date}T00:00:00`))}
                                    {summary.planned
                                        ? ' · order set by the office'
                                        : ' · in scheduled-time order'}
                                </CardDescription>
                            </div>
                            <div className="flex flex-wrap gap-2">
                                {permissions.plan && stops.length > 1 && (
                                    <Button
                                        type="button"
                                        onClick={suggest}
                                        disabled={saving}
                                        className="bg-emerald-700 hover:bg-emerald-800"
                                    >
                                        <Sparkles /> Suggest best order
                                    </Button>
                                )}
                                {mapsHref && (
                                    <Button variant="outline" asChild>
                                        <a
                                            href={mapsHref}
                                            target="_blank"
                                            rel="noreferrer"
                                        >
                                            <Navigation /> Open in Google Maps
                                        </a>
                                    </Button>
                                )}
                            </div>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {stops.length === 0 ? (
                            <div className="flex flex-col items-center gap-3 px-6 py-14 text-center">
                                <img
                                    src="/brand/natu-mascot.png"
                                    alt=""
                                    className="size-24 object-contain opacity-90"
                                />
                                <p className="font-semibold">
                                    {selected
                                        ? `No open stops for ${selected.name} on this day.`
                                        : 'Choose a technician to see their day.'}
                                </p>
                                <p className="max-w-sm text-sm text-muted-foreground">
                                    Assign visits to a technician on the
                                    schedule and they appear here in order.
                                </p>
                                <Button variant="outline" asChild>
                                    <Link href="/schedule">Open schedule</Link>
                                </Button>
                            </div>
                        ) : (
                            <ol className="divide-y">
                                {stops.map((stop, index) => (
                                    <li
                                        key={stop.id}
                                        className="panel-enter relative grid gap-3 px-4 py-4 md:grid-cols-[56px_1fr_auto] md:items-center md:px-6"
                                    >
                                        <div className="flex items-center gap-3 md:block">
                                            <span className="flex size-10 items-center justify-center rounded-full bg-emerald-700 font-display text-lg text-white tabular">
                                                {stop.position}
                                            </span>
                                            <span className="text-sm font-semibold text-muted-foreground tabular md:hidden">
                                                {timeFormat.format(
                                                    new Date(
                                                        stop.scheduledStart,
                                                    ),
                                                )}
                                            </span>
                                        </div>
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-2">
                                                <p className="truncate font-semibold">
                                                    {stop.client.name}
                                                </p>
                                                <Badge
                                                    variant="outline"
                                                    className={cn(
                                                        'text-[11px]',
                                                        stop.status ===
                                                            'in_progress' &&
                                                            'border-sky-300 bg-sky-50 text-sky-800',
                                                    )}
                                                >
                                                    {statusLabel[stop.status] ??
                                                        stop.status}
                                                </Badge>
                                                {stop.priority !== 'normal' && (
                                                    <Badge className="bg-amber-100 text-[11px] text-amber-900 hover:bg-amber-100">
                                                        {stop.priority}
                                                    </Badge>
                                                )}
                                                <span className="hidden text-xs text-muted-foreground tabular md:inline">
                                                    {timeFormat.format(
                                                        new Date(
                                                            stop.scheduledStart,
                                                        ),
                                                    )}
                                                    {' – '}
                                                    {timeFormat.format(
                                                        new Date(
                                                            stop.scheduledEnd,
                                                        ),
                                                    )}
                                                </span>
                                            </div>
                                            <p className="mt-0.5 text-sm text-muted-foreground">
                                                {stop.serviceType} ·{' '}
                                                <span className="font-mono text-xs">
                                                    {stop.number}
                                                </span>
                                            </p>
                                            <p className="mt-1 flex items-start gap-1.5 text-sm">
                                                {stop.site.latitude !== null ? (
                                                    <MapPin className="mt-0.5 size-4 shrink-0 text-emerald-700" />
                                                ) : (
                                                    <MapPinOff
                                                        className="mt-0.5 size-4 shrink-0 text-amber-600"
                                                        aria-label="No map pin"
                                                    />
                                                )}
                                                <span>
                                                    <span className="font-medium">
                                                        {stop.site.name}
                                                    </span>
                                                    {stop.site.address
                                                        ? ` · ${stop.site.address}`
                                                        : ''}
                                                </span>
                                            </p>
                                            {stop.legKm !== null && (
                                                <p className="mt-1 text-xs text-muted-foreground">
                                                    ↓ about {stop.legKm} km to
                                                    the next stop
                                                </p>
                                            )}
                                        </div>
                                        <div className="flex items-center gap-1 md:justify-end">
                                            {stop.client.phone && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    asChild
                                                >
                                                    <a
                                                        href={`tel:${stop.client.phone}`}
                                                        aria-label={`Call ${stop.client.name}`}
                                                    >
                                                        <Phone />
                                                    </a>
                                                </Button>
                                            )}
                                            {permissions.plan && (
                                                <>
                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        aria-label="Move up"
                                                        disabled={
                                                            saving ||
                                                            index === 0
                                                        }
                                                        onClick={() =>
                                                            move(index, -1)
                                                        }
                                                    >
                                                        <ArrowUp />
                                                    </Button>
                                                    <Button
                                                        variant="outline"
                                                        size="icon"
                                                        aria-label="Move down"
                                                        disabled={
                                                            saving ||
                                                            index ===
                                                                stops.length - 1
                                                        }
                                                        onClick={() =>
                                                            move(index, 1)
                                                        }
                                                    >
                                                        <ArrowDown />
                                                    </Button>
                                                </>
                                            )}
                                        </div>
                                    </li>
                                ))}
                            </ol>
                        )}
                    </CardContent>
                </Card>
                <p className="text-center text-xs text-muted-foreground">
                    Distances are straight lines between map pins, so the real
                    road is longer. Add pins to sites under Clients &amp; sites
                    to improve suggestions.
                </p>
            </div>
        </>
    );
}

RoutePlan.layout = {
    breadcrumbs: [
        { title: 'Appointments', href: '/schedule' },
        { title: 'Day plan', href: '/schedule/route' },
    ],
};
