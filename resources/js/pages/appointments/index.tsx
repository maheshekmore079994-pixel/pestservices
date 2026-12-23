import { Form, Head, Link, router } from '@inertiajs/react';
import {
    CalendarClock,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Clock3,
    MapPin,
    MoreHorizontal,
    Plus,
    Search,
    ShieldCheck,
    UserRound,
    XCircle,
} from 'lucide-react';
import { useMemo, useState } from 'react';
import InputError from '@/components/input-error';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Spinner } from '@/components/ui/spinner';

type Appointment = {
    id: string;
    number: string;
    status: string;
    scheduledStart: string;
    routeSequence: number | null;
    scheduledEnd: string;
    timezone: string;
    serviceType: string;
    priority: string;
    instructions: string | null;
    branch: { id: string; name: string; code: string };
    client: { id: string; name: string; code: string };
    site: { id: string; name: string; city: string };
    assignee: { id: number; name: string } | null;
};
type Options = {
    branches: { id: string; name: string; code: string }[];
    clients: {
        id: string;
        name: string;
        code: string;
        sites: {
            id: string;
            name: string;
            code: string;
            branchId: string | null;
            city: string;
        }[];
    }[];
    technicians: { id: number; name: string; branchIds: string[] }[];
};
type Props = {
    appointments: {
        data: Appointment[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    filters: {
        search?: string;
        status?: string;
        dateFrom?: string;
        dateTo?: string;
        branchId?: string;
    };
    options: Options;
    permissions: {
        create: boolean;
        update: boolean;
        cancel: boolean;
        dispatch: boolean;
    };
};

const statusTone: Record<string, string> = {
    scheduled: 'border-sky-200 bg-sky-50 text-sky-700',
    dispatched: 'border-violet-200 bg-violet-50 text-violet-700',
    en_route: 'border-amber-200 bg-amber-50 text-amber-700',
    arrived: 'border-lime-200 bg-lime-50 text-lime-700',
    in_progress: 'border-emerald-200 bg-emerald-50 text-emerald-700',
    completed: 'border-slate-200 bg-slate-50 text-slate-700',
    cancelled: 'border-rose-200 bg-rose-50 text-rose-700',
};
const nextStatus: Record<string, string> = {
    scheduled: 'dispatched',
    dispatched: 'en_route',
    en_route: 'arrived',
    arrived: 'in_progress',
};

function localInputValue(value?: string) {
    if (!value) return '';
    const date = new Date(value);
    const local = new Date(date.getTime() - date.getTimezoneOffset() * 60_000);
    return local.toISOString().slice(0, 16);
}

function AppointmentDialog({
    appointment,
    options,
    children,
}: {
    appointment?: Appointment;
    options: Options;
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [clientId, setClientId] = useState(
        appointment?.client.id ?? options.clients[0]?.id ?? '',
    );
    const client = options.clients.find((item) => item.id === clientId);
    const [siteId, setSiteId] = useState(
        appointment?.site.id ?? client?.sites[0]?.id ?? '',
    );
    const site = client?.sites.find((item) => item.id === siteId);
    const [branchId, setBranchId] = useState(
        appointment?.branch.id ??
            site?.branchId ??
            options.branches[0]?.id ??
            '',
    );
    const [assigneeId, setAssigneeId] = useState(
        appointment?.assignee?.id
            ? String(appointment.assignee.id)
            : 'unassigned',
    );
    const technicians = options.technicians.filter(
        (tech) =>
            tech.branchIds.length === 0 || tech.branchIds.includes(branchId),
    );
    const editing = appointment !== undefined;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing ? 'Edit appointment' : 'Schedule appointment'}
                    </DialogTitle>
                    <DialogDescription>
                        Connect the client, site, branch, technician, and local
                        service time.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={
                        editing ? `/schedule/${appointment.id}` : '/schedule'
                    }
                    method={editing ? 'put' : 'post'}
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Client</Label>
                                    <Select
                                        name="client_id"
                                        value={clientId}
                                        onValueChange={(value) => {
                                            setClientId(value);
                                            const first = options.clients.find(
                                                (item) => item.id === value,
                                            )?.sites[0];
                                            setSiteId(first?.id ?? '');
                                            if (first?.branchId)
                                                setBranchId(first.branchId);
                                        }}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Choose client" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.clients.map((item) => (
                                                <SelectItem
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.code} · {item.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.client_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Service site</Label>
                                    <Select
                                        name="service_site_id"
                                        value={siteId}
                                        onValueChange={(value) => {
                                            setSiteId(value);
                                            const selected = client?.sites.find(
                                                (item) => item.id === value,
                                            );
                                            if (selected?.branchId)
                                                setBranchId(selected.branchId);
                                        }}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Choose site" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {client?.sites.map((item) => (
                                                <SelectItem
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.name} · {item.city}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.service_site_id}
                                    />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Branch</Label>
                                    <Select
                                        name="branch_id"
                                        value={branchId}
                                        onValueChange={setBranchId}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.branches.map((item) => (
                                                <SelectItem
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.code} · {item.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.branch_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Technician</Label>
                                    <Select
                                        name={
                                            assigneeId === 'unassigned'
                                                ? undefined
                                                : 'assigned_to'
                                        }
                                        value={assigneeId}
                                        onValueChange={setAssigneeId}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="unassigned">
                                                Unassigned
                                            </SelectItem>
                                            {technicians.map((item) => (
                                                <SelectItem
                                                    key={item.id}
                                                    value={String(item.id)}
                                                >
                                                    {item.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {assigneeId === 'unassigned' && (
                                        <input
                                            type="hidden"
                                            name="assigned_to"
                                            value=""
                                        />
                                    )}
                                    <InputError message={errors.assigned_to} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Starts</Label>
                                    <Input
                                        name="scheduled_start_local"
                                        type="datetime-local"
                                        required
                                        defaultValue={localInputValue(
                                            appointment?.scheduledStart,
                                        )}
                                    />
                                    <InputError
                                        message={errors.scheduled_start_local}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Ends</Label>
                                    <Input
                                        name="scheduled_end_local"
                                        type="datetime-local"
                                        required
                                        defaultValue={localInputValue(
                                            appointment?.scheduledEnd,
                                        )}
                                    />
                                    <InputError
                                        message={errors.scheduled_end_local}
                                    />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-[1fr_160px]">
                                <div className="grid gap-2">
                                    <Label>Service type</Label>
                                    <Input
                                        name="service_type"
                                        required
                                        defaultValue={appointment?.serviceType}
                                        placeholder="General pest control"
                                    />
                                    <InputError message={errors.service_type} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Priority</Label>
                                    <Select
                                        name="priority"
                                        defaultValue={
                                            appointment?.priority ?? 'normal'
                                        }
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="low">
                                                Low
                                            </SelectItem>
                                            <SelectItem value="normal">
                                                Normal
                                            </SelectItem>
                                            <SelectItem value="high">
                                                High
                                            </SelectItem>
                                            <SelectItem value="urgent">
                                                Urgent
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.priority} />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label>Technician instructions</Label>
                                <Input
                                    name="instructions"
                                    defaultValue={
                                        appointment?.instructions ?? ''
                                    }
                                    placeholder="Access, pest activity, safety, or client instructions"
                                />
                                <InputError message={errors.instructions} />
                            </div>
                            <input
                                type="hidden"
                                name="timezone"
                                value={appointment?.timezone ?? 'Asia/Kolkata'}
                            />
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpen(false)}
                                >
                                    Cancel
                                </Button>
                                <Button
                                    type="submit"
                                    className="bg-emerald-700 hover:bg-emerald-800"
                                    disabled={processing}
                                >
                                    {processing ? (
                                        <Spinner />
                                    ) : (
                                        <CalendarClock />
                                    )}{' '}
                                    {editing
                                        ? 'Save changes'
                                        : 'Schedule visit'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function CancelDialog({
    appointment,
    children,
}: {
    appointment: Appointment;
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Cancel {appointment.number}?</DialogTitle>
                    <DialogDescription>
                        The original appointment remains in history. A reason is
                        required for the audit trail.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={`/schedule/${appointment.id}/cancel`}
                    method="patch"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-2">
                                <Label>Cancellation reason</Label>
                                <Input
                                    name="reason"
                                    required
                                    minLength={3}
                                    autoFocus
                                />
                                <InputError message={errors.reason} />
                            </div>
                            <DialogFooter>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => setOpen(false)}
                                >
                                    Keep appointment
                                </Button>
                                <Button
                                    type="submit"
                                    variant="destructive"
                                    disabled={processing}
                                >
                                    {processing ? <Spinner /> : <XCircle />}{' '}
                                    Cancel appointment
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function AppointmentsIndex({
    appointments,
    filters,
    options,
    permissions,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const [dateFrom, setDateFrom] = useState(filters.dateFrom ?? '');
    const [dateTo, setDateTo] = useState(filters.dateTo ?? '');
    const [branchId, setBranchId] = useState(filters.branchId ?? 'all');
    const todayCount = useMemo(
        () =>
            appointments.data.filter(
                (item) =>
                    new Date(item.scheduledStart).toDateString() ===
                    new Date().toDateString(),
            ).length,
        [appointments.data],
    );
    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/schedule',
            {
                search,
                status,
                date_from: dateFrom,
                date_to: dateTo,
                branch_id: branchId === 'all' ? undefined : branchId,
            },
            { preserveState: true, replace: true },
        );
    };
    const pageHref = (page: number) =>
        `/schedule?page=${page}&search=${encodeURIComponent(search)}&status=${status}&date_from=${dateFrom}&date_to=${dateTo}&branch_id=${branchId === 'all' ? '' : branchId}`;

    return (
        <>
            <Head title="Appointments" />
            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="flex flex-col gap-4 rounded-2xl border bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between md:p-6">
                    <div>
                        <div className="mb-2 flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-emerald-700 uppercase">
                            <ShieldCheck className="size-4" /> Dispatch control
                        </div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Appointments & dispatch
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Schedule each service visit with a client, site,
                            branch, and accountable technician.
                        </p>
                    </div>
                    {permissions.create && (
                        <AppointmentDialog options={options}>
                            <Button className="bg-emerald-700 hover:bg-emerald-800">
                                <Plus /> Schedule visit
                            </Button>
                        </AppointmentDialog>
                    )}
                </section>
                <div className="grid grid-cols-3 gap-3">
                    <Card className="py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold">
                                {appointments.meta.total}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Matching visits
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold">
                                {todayCount}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Today on this page
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold">
                                {
                                    appointments.data.filter((item) =>
                                        [
                                            'dispatched',
                                            'en_route',
                                            'arrived',
                                            'in_progress',
                                        ].includes(item.status),
                                    ).length
                                }
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Active now
                            </p>
                        </CardContent>
                    </Card>
                </div>
                <Card className="gap-0 overflow-hidden py-0 shadow-none">
                    <CardHeader className="border-b py-4">
                        <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle>Visit schedule</CardTitle>
                                <CardDescription>
                                    {appointments.meta.from ?? 0}–
                                    {appointments.meta.to ?? 0} of{' '}
                                    {appointments.meta.total}
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={applyFilters}
                                className="flex flex-wrap gap-2"
                            >
                                <div className="relative min-w-52 flex-1">
                                    <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                    <Input
                                        value={search}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                        className="pl-9"
                                        placeholder="Number, client, site…"
                                    />
                                </div>
                                <Select
                                    value={status}
                                    onValueChange={setStatus}
                                >
                                    <SelectTrigger
                                        className="w-40"
                                        aria-label="Visit status"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {[
                                            'all',
                                            'scheduled',
                                            'dispatched',
                                            'en_route',
                                            'arrived',
                                            'in_progress',
                                            'completed',
                                            'cancelled',
                                        ].map((item) => (
                                            <SelectItem
                                                key={item}
                                                value={item}
                                                className="capitalize"
                                            >
                                                {item === 'all'
                                                    ? 'All statuses'
                                                    : item.replaceAll('_', ' ')}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={branchId}
                                    onValueChange={setBranchId}
                                >
                                    <SelectTrigger className="w-36">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All branches
                                        </SelectItem>
                                        {options.branches.map((branch) => (
                                            <SelectItem
                                                key={branch.id}
                                                value={branch.id}
                                            >
                                                {branch.code}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Input
                                    type="date"
                                    value={dateFrom}
                                    onChange={(event) =>
                                        setDateFrom(event.target.value)
                                    }
                                    className="w-36"
                                    aria-label="From date"
                                />
                                <Input
                                    type="date"
                                    value={dateTo}
                                    onChange={(event) =>
                                        setDateTo(event.target.value)
                                    }
                                    className="w-36"
                                    aria-label="To date"
                                />
                                <Button type="submit" variant="outline">
                                    Filter
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {appointments.data.length === 0 ? (
                            <div className="flex min-h-72 flex-col items-center justify-center px-6 text-center">
                                <CalendarClock className="mb-3 size-10 text-emerald-700" />
                                <p className="font-medium">
                                    No appointments found
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Schedule a service visit or adjust the
                                    filters.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y">
                                {appointments.data.map((appointment) => (
                                    <div
                                        key={appointment.id}
                                        className="grid gap-3 p-4 hover:bg-muted/30 lg:grid-cols-[150px_minmax(240px,1.2fr)_minmax(210px,1fr)_150px_105px_44px] lg:items-center"
                                    >
                                        <div>
                                            <p className="text-sm font-semibold">
                                                {new Intl.DateTimeFormat(
                                                    'en-IN',
                                                    {
                                                        day: '2-digit',
                                                        month: 'short',
                                                        hour: '2-digit',
                                                        minute: '2-digit',
                                                    },
                                                ).format(
                                                    new Date(
                                                        appointment.scheduledStart,
                                                    ),
                                                )}
                                            </p>
                                            <p className="mt-1 font-mono text-xs text-muted-foreground">
                                                {appointment.number}
                                                {appointment.routeSequence !==
                                                    null && (
                                                    <span className="ml-2 rounded-full bg-emerald-100 px-1.5 py-0.5 font-sans text-[10px] font-semibold text-emerald-800">
                                                        Stop{' '}
                                                        {
                                                            appointment.routeSequence
                                                        }
                                                    </span>
                                                )}
                                            </p>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {appointment.client.name}
                                            </p>
                                            <p className="mt-1 flex items-center gap-1 truncate text-xs text-muted-foreground">
                                                <MapPin className="size-3" />{' '}
                                                {appointment.site.name} ·{' '}
                                                {appointment.site.city}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="truncate text-sm">
                                                {appointment.serviceType}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {appointment.branch.code} ·{' '}
                                                {appointment.priority} priority
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2 text-xs">
                                            <UserRound className="size-4 text-muted-foreground" />{' '}
                                            {appointment.assignee?.name ??
                                                'Unassigned'}
                                        </div>
                                        <Badge
                                            variant="outline"
                                            className={`capitalize ${statusTone[appointment.status] ?? ''}`}
                                        >
                                            {appointment.status.replaceAll(
                                                '_',
                                                ' ',
                                            )}
                                        </Badge>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="More actions"
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {permissions.update &&
                                                    ![
                                                        'completed',
                                                        'cancelled',
                                                    ].includes(
                                                        appointment.status,
                                                    ) && (
                                                        <AppointmentDialog
                                                            appointment={
                                                                appointment
                                                            }
                                                            options={options}
                                                        >
                                                            <DropdownMenuItem
                                                                onSelect={(
                                                                    event,
                                                                ) =>
                                                                    event.preventDefault()
                                                                }
                                                            >
                                                                <Clock3 /> Edit
                                                                schedule
                                                            </DropdownMenuItem>
                                                        </AppointmentDialog>
                                                    )}
                                                {permissions.dispatch &&
                                                    nextStatus[
                                                        appointment.status
                                                    ] && (
                                                        <DropdownMenuItem
                                                            onClick={() =>
                                                                router.patch(
                                                                    `/schedule/${appointment.id}/status`,
                                                                    {
                                                                        status: nextStatus[
                                                                            appointment
                                                                                .status
                                                                        ],
                                                                    },
                                                                    {
                                                                        preserveScroll: true,
                                                                    },
                                                                )
                                                            }
                                                        >
                                                            <CheckCircle2 />{' '}
                                                            Mark{' '}
                                                            {nextStatus[
                                                                appointment
                                                                    .status
                                                            ].replaceAll(
                                                                '_',
                                                                ' ',
                                                            )}
                                                        </DropdownMenuItem>
                                                    )}
                                                {permissions.cancel &&
                                                    ![
                                                        'completed',
                                                        'cancelled',
                                                    ].includes(
                                                        appointment.status,
                                                    ) && (
                                                        <>
                                                            <DropdownMenuSeparator />
                                                            <CancelDialog
                                                                appointment={
                                                                    appointment
                                                                }
                                                            >
                                                                <DropdownMenuItem
                                                                    className="text-destructive"
                                                                    onSelect={(
                                                                        event,
                                                                    ) =>
                                                                        event.preventDefault()
                                                                    }
                                                                >
                                                                    <XCircle />{' '}
                                                                    Cancel
                                                                    appointment
                                                                </DropdownMenuItem>
                                                            </CancelDialog>
                                                        </>
                                                    )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
                {appointments.meta.lastPage > 1 && (
                    <div className="flex items-center justify-between">
                        <p className="text-xs text-muted-foreground">
                            Page {appointments.meta.currentPage} of{' '}
                            {appointments.meta.lastPage}
                        </p>
                        <div className="flex gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={pageHref(
                                        Math.max(
                                            1,
                                            appointments.meta.currentPage - 1,
                                        ),
                                    )}
                                >
                                    <ChevronLeft /> Previous
                                </Link>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={pageHref(
                                        Math.min(
                                            appointments.meta.lastPage,
                                            appointments.meta.currentPage + 1,
                                        ),
                                    )}
                                >
                                    Next <ChevronRight />
                                </Link>
                            </Button>
                        </div>
                    </div>
                )}
            </div>
        </>
    );
}

AppointmentsIndex.layout = {
    breadcrumbs: [{ title: 'Appointments', href: '/schedule' }],
};
