import { Form, Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    Archive,
    Building2,
    CalendarClock,
    ChevronLeft,
    ChevronRight,
    Copy,
    Eye,
    Link2,
    Mail,
    MapPin,
    MoreHorizontal,
    Pencil,
    Phone,
    Plus,
    ReceiptIndianRupee,
    RefreshCw,
    Search,
    ShieldCheck,
    UserRoundPlus,
    UsersRound,
} from 'lucide-react';
import { useState } from 'react';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';

type Site = {
    id: string;
    branchId: string | null;
    code: string;
    name: string;
    contactName: string | null;
    phone: string | null;
    addressLine1: string;
    addressLine2: string | null;
    city: string;
    state: string | null;
    postalCode: string | null;
    countryCode: string;
    timezone: string;
    accessInstructions: string | null;
    status: string;
};
type Client = {
    id: string;
    code: string;
    type: string;
    name: string;
    contactName: string | null;
    email: string | null;
    phone: string | null;
    taxId: string | null;
    billingAddress: {
        line_1?: string | null;
        line_2?: string | null;
        city?: string | null;
        state?: string | null;
        postal_code?: string | null;
        country_code?: string | null;
    } | null;
    creditTermsDays: number;
    notes: string | null;
    status: string;
    sitesCount: number;
    portalUrl: string | null;
    portalIssuedAt: string | null;
    updatedAt: string;
    sites: Site[];
};
type SelectedClient = Omit<Client, 'sitesCount' | 'sites'> & {
    sites: {
        id: string;
        code: string;
        name: string;
        city: string;
        status: string;
        addressLine1: string;
        branch: { name: string; code: string } | null;
    }[];
    appointments: {
        id: string;
        number: string;
        status: string;
        serviceType: string;
        scheduledStart: string;
        site: string;
        technician: string | null;
    }[];
    activity: {
        id: string;
        action: string;
        actor: string;
        occurredAt: string | null;
    }[];
};
type Props = {
    clients:
        | {
              data: Client[];
              meta: {
                  currentPage: number;
                  lastPage: number;
                  total: number;
                  from: number | null;
                  to: number | null;
              };
          }
        | Client[];
    meta?: {
        currentPage: number;
        lastPage: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    filters: { search?: string; status?: string; type?: string };
    summary: {
        totalClients: number;
        activeClients: number;
        serviceSites: number;
    };
    selectedClient: SelectedClient | null;
    permissions: {
        create: boolean;
        update: boolean;
        archive: boolean;
        createSite: boolean;
        updateSite: boolean;
        archiveSite: boolean;
    };
};

function ClientDialog({
    client,
    children,
}: {
    client?: Client;
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const editing = Boolean(client);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing ? 'Edit client' : 'Add client'}
                    </DialogTitle>
                    <DialogDescription>
                        Keep billing and primary contact information together.
                        Service locations are added separately.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={editing ? `/clients/${client?.id}` : '/clients'}
                    method={editing ? 'put' : 'post'}
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-[150px_minmax(0,1fr)]">
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor={`client-code-${client?.id ?? 'new'}`}
                                    >
                                        Client code
                                    </Label>
                                    <Input
                                        id={`client-code-${client?.id ?? 'new'}`}
                                        name="code"
                                        required
                                        defaultValue={client?.code}
                                        placeholder="NPS-0001"
                                        className="uppercase"
                                    />
                                    <InputError message={errors.code} />
                                </div>
                                <div className="grid gap-2">
                                    <Label
                                        htmlFor={`client-name-${client?.id ?? 'new'}`}
                                    >
                                        Client name
                                    </Label>
                                    <Input
                                        id={`client-name-${client?.id ?? 'new'}`}
                                        name="name"
                                        required
                                        defaultValue={client?.name}
                                        placeholder="Client or business name"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Client type</Label>
                                    <Select
                                        name="type"
                                        defaultValue={
                                            client?.type ?? 'commercial'
                                        }
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="commercial">
                                                Commercial
                                            </SelectItem>
                                            <SelectItem value="residential">
                                                Residential
                                            </SelectItem>
                                            <SelectItem value="industrial">
                                                Industrial
                                            </SelectItem>
                                            <SelectItem value="government">
                                                Government
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.type} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Status</Label>
                                    <Select
                                        name="status"
                                        defaultValue={
                                            client?.status ?? 'active'
                                        }
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="active">
                                                Active
                                            </SelectItem>
                                            <SelectItem value="inactive">
                                                Inactive
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.status} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Contact person</Label>
                                    <Input
                                        name="contact_name"
                                        defaultValue={client?.contactName ?? ''}
                                        placeholder="Primary contact"
                                    />
                                    <InputError message={errors.contact_name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Phone</Label>
                                    <Input
                                        name="phone"
                                        defaultValue={client?.phone ?? ''}
                                        placeholder="+91 98765 43210"
                                    />
                                    <InputError message={errors.phone} />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label>Email</Label>
                                <Input
                                    name="email"
                                    type="email"
                                    defaultValue={client?.email ?? ''}
                                    placeholder="accounts@example.com"
                                />
                                <InputError message={errors.email} />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Tax / GST identifier</Label>
                                    <Input
                                        name="tax_id"
                                        defaultValue={client?.taxId ?? ''}
                                        placeholder="Optional GSTIN or tax ID"
                                    />
                                    <InputError message={errors.tax_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Credit terms (days)</Label>
                                    <Input
                                        name="credit_terms_days"
                                        type="number"
                                        min="0"
                                        max="365"
                                        required
                                        defaultValue={
                                            client?.creditTermsDays ?? 0
                                        }
                                    />
                                    <InputError
                                        message={errors.credit_terms_days}
                                    />
                                </div>
                            </div>
                            <fieldset className="grid gap-3 rounded-xl border p-4">
                                <legend className="px-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Billing address
                                </legend>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Input
                                        name="billing_address[line_1]"
                                        defaultValue={
                                            client?.billingAddress?.line_1 ?? ''
                                        }
                                        placeholder="Address line 1"
                                        className="sm:col-span-2"
                                    />
                                    <Input
                                        name="billing_address[line_2]"
                                        defaultValue={
                                            client?.billingAddress?.line_2 ?? ''
                                        }
                                        placeholder="Address line 2"
                                        className="sm:col-span-2"
                                    />
                                    <Input
                                        name="billing_address[city]"
                                        defaultValue={
                                            client?.billingAddress?.city ?? ''
                                        }
                                        placeholder="City"
                                    />
                                    <Input
                                        name="billing_address[state]"
                                        defaultValue={
                                            client?.billingAddress?.state ?? ''
                                        }
                                        placeholder="State"
                                    />
                                    <Input
                                        name="billing_address[postal_code]"
                                        defaultValue={
                                            client?.billingAddress
                                                ?.postal_code ?? ''
                                        }
                                        placeholder="Postal code"
                                    />
                                    <Input
                                        name="billing_address[country_code]"
                                        defaultValue={
                                            client?.billingAddress
                                                ?.country_code ?? 'IN'
                                        }
                                        maxLength={2}
                                        placeholder="Country"
                                        className="uppercase"
                                    />
                                </div>
                                <InputError message={errors.billing_address} />
                            </fieldset>
                            <div className="grid gap-2">
                                <Label>Office notes</Label>
                                <textarea
                                    name="notes"
                                    defaultValue={client?.notes ?? ''}
                                    rows={3}
                                    placeholder="Commercial terms, communication preferences, or account context"
                                    className="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                />
                                <InputError message={errors.notes} />
                            </div>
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
                                        <UserRoundPlus />
                                    )}{' '}
                                    {editing ? 'Save changes' : 'Add client'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function PortalLinkDialog({
    client,
    children,
}: {
    client: Client;
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [copied, setCopied] = useState(false);
    const [working, setWorking] = useState(false);
    const issue = (rotate: boolean) => {
        if (
            rotate &&
            !window.confirm(
                'Reset the link? The old link stops working immediately and you will need to send the new one.',
            )
        ) {
            return;
        }
        setWorking(true);
        router.post(
            `/clients/${client.id}/portal-link`,
            { rotate },
            { preserveScroll: true, onFinish: () => setWorking(false) },
        );
    };
    const copy = async () => {
        if (!client.portalUrl) return;
        try {
            await navigator.clipboard.writeText(client.portalUrl);
            setCopied(true);
            window.setTimeout(() => setCopied(false), 2000);
        } catch {
            window.prompt('Copy this link', client.portalUrl);
        }
    };
    const whatsapp = client.portalUrl
        ? `https://wa.me/${(client.phone ?? '')
              .replace(/\D/g, '')
              .replace(/^0/, '')
              .replace(
                  /^(\d{10})$/,
                  '91$1',
              )}?text=${encodeURIComponent(`Hello ${client.contactName ?? client.name}, here is your Nature Pest Services portal. Open it any time to see your visit reports and upcoming visits: ${client.portalUrl}`)}`
        : null;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="sm:max-w-lg">
                <DialogHeader>
                    <DialogTitle>Client portal link</DialogTitle>
                    <DialogDescription>
                        {client.name} can open this link on any phone to see
                        upcoming visits and finished service reports. No login
                        is needed, so share it only with the client.
                    </DialogDescription>
                </DialogHeader>
                {client.portalUrl ? (
                    <div className="space-y-3">
                        <div className="flex items-center gap-2 rounded-xl border bg-muted/30 p-3">
                            <Link2 className="size-4 shrink-0 text-emerald-700" />
                            <code className="min-w-0 flex-1 truncate text-xs">
                                {client.portalUrl}
                            </code>
                            <Button
                                type="button"
                                size="sm"
                                variant="outline"
                                onClick={copy}
                            >
                                <Copy /> {copied ? 'Copied' : 'Copy'}
                            </Button>
                        </div>
                        <div className="flex flex-wrap gap-2">
                            {whatsapp && client.phone && (
                                <Button
                                    asChild
                                    className="bg-emerald-700 hover:bg-emerald-800"
                                >
                                    <a
                                        href={whatsapp}
                                        target="_blank"
                                        rel="noreferrer"
                                    >
                                        <Phone /> Send on WhatsApp
                                    </a>
                                </Button>
                            )}
                            <Button variant="outline" asChild>
                                <a
                                    href={client.portalUrl}
                                    target="_blank"
                                    rel="noreferrer"
                                >
                                    <Eye /> Preview
                                </a>
                            </Button>
                            <Button
                                variant="ghost"
                                type="button"
                                disabled={working}
                                onClick={() => issue(true)}
                            >
                                <RefreshCw /> Reset link
                            </Button>
                        </div>
                        {client.portalIssuedAt && (
                            <p className="text-xs text-muted-foreground">
                                Issued{' '}
                                {new Intl.DateTimeFormat('en-IN', {
                                    dateStyle: 'medium',
                                }).format(new Date(client.portalIssuedAt))}
                                . Clients also receive this link automatically
                                when a visit report is completed, if messaging
                                is on.
                            </p>
                        )}
                    </div>
                ) : (
                    <div className="space-y-3">
                        <p className="text-sm text-muted-foreground">
                            No link has been created yet.
                        </p>
                        <Button
                            type="button"
                            disabled={working}
                            onClick={() => issue(false)}
                            className="bg-emerald-700 hover:bg-emerald-800"
                        >
                            <Link2 /> Create portal link
                        </Button>
                    </div>
                )}
            </DialogContent>
        </Dialog>
    );
}

export default function ClientsIndex(props: Props) {
    const data = Array.isArray(props.clients)
        ? props.clients
        : props.clients.data;
    const meta =
        props.meta ??
        (!Array.isArray(props.clients)
            ? props.clients.meta
            : {
                  currentPage: 1,
                  lastPage: 1,
                  total: data.length,
                  from: data.length ? 1 : null,
                  to: data.length || null,
              });
    const [search, setSearch] = useState(props.filters.search ?? '');
    const [status, setStatus] = useState(props.filters.status ?? 'all');
    const [type, setType] = useState(props.filters.type ?? 'all');
    const selectedListClient = props.selectedClient
        ? data.find((client) => client.id === props.selectedClient?.id)
        : undefined;
    const openClient = (clientId: string) =>
        router.get(
            '/clients',
            {
                search,
                status,
                type,
                page: meta.currentPage,
                selected: clientId,
            },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['selectedClient'],
            },
        );
    const closeClient = () =>
        router.get(
            '/clients',
            { search, status, type, page: meta.currentPage },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['selectedClient'],
            },
        );

    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/clients',
            { search, status, type },
            { preserveState: true, replace: true },
        );
    };

    return (
        <>
            <Head title="Clients & sites" />
            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="flex flex-col gap-4 rounded-2xl border bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between md:p-6">
                    <div>
                        <div className="mb-2 flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-emerald-700 uppercase">
                            <ShieldCheck className="size-4" /> Customer records
                        </div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Clients & service sites
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            One verified record for contacts, locations,
                            appointments, billing, and service history.
                        </p>
                    </div>
                    {props.permissions.create && (
                        <ClientDialog>
                            <Button className="h-10 bg-emerald-700 hover:bg-emerald-800">
                                <Plus /> Add client
                            </Button>
                        </ClientDialog>
                    )}
                </section>

                <div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <Card className="gap-1 py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold tabular-nums">
                                {props.summary.totalClients}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Total client records
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="gap-1 py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold tabular-nums">
                                {props.summary.activeClients}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Active clients
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="col-span-2 gap-1 py-4 shadow-none sm:col-span-1">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold tabular-nums">
                                {props.summary.serviceSites}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Service sites
                            </p>
                        </CardContent>
                    </Card>
                </div>

                <Card className="gap-0 overflow-hidden py-0 shadow-none">
                    <CardHeader className="border-b py-4">
                        <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                            <div>
                                <CardTitle>Client directory</CardTitle>
                                <CardDescription>
                                    {meta.from ?? 0}–{meta.to ?? 0} of{' '}
                                    {meta.total} records
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={applyFilters}
                                className="flex w-full flex-wrap gap-2 xl:max-w-3xl"
                            >
                                <div className="relative min-w-52 flex-1">
                                    <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                    <Input
                                        value={search}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                        className="pl-9"
                                        placeholder="Search code, client, phone…"
                                    />
                                </div>
                                <Select
                                    value={status}
                                    onValueChange={setStatus}
                                >
                                    <SelectTrigger className="w-[130px]">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All statuses
                                        </SelectItem>
                                        <SelectItem value="active">
                                            Active
                                        </SelectItem>
                                        <SelectItem value="inactive">
                                            Inactive
                                        </SelectItem>
                                        <SelectItem value="archived">
                                            Archived
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <Select value={type} onValueChange={setType}>
                                    <SelectTrigger className="w-[140px]">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All types
                                        </SelectItem>
                                        <SelectItem value="commercial">
                                            Commercial
                                        </SelectItem>
                                        <SelectItem value="residential">
                                            Residential
                                        </SelectItem>
                                        <SelectItem value="industrial">
                                            Industrial
                                        </SelectItem>
                                        <SelectItem value="government">
                                            Government
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Search
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {data.length === 0 ? (
                            <div className="flex min-h-72 flex-col items-center justify-center px-6 text-center">
                                <div className="mb-4 flex size-12 items-center justify-center rounded-2xl bg-emerald-50 text-emerald-700">
                                    <UsersRound className="size-6" />
                                </div>
                                <p className="font-medium">No clients found</p>
                                <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                                    Add the first customer, then create each
                                    address where technicians will perform
                                    service.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y">
                                {data.map((client) => (
                                    <div
                                        key={client.id}
                                        role="button"
                                        tabIndex={0}
                                        onClick={() => openClient(client.id)}
                                        onKeyDown={(event) => {
                                            if (
                                                event.key === 'Enter' ||
                                                event.key === ' '
                                            ) {
                                                event.preventDefault();
                                                openClient(client.id);
                                            }
                                        }}
                                        className="grid cursor-pointer gap-3 p-4 transition-colors hover:bg-muted/40 focus-visible:bg-muted focus-visible:outline-none lg:grid-cols-[120px_minmax(220px,1.1fr)_minmax(220px,1fr)_100px_44px] lg:items-center"
                                    >
                                        <div>
                                            <p className="font-mono text-xs font-semibold text-emerald-700">
                                                {client.code}
                                            </p>
                                            <Badge
                                                variant="outline"
                                                className="mt-1 capitalize"
                                            >
                                                {client.type}
                                            </Badge>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {client.name}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {client.contactName ||
                                                    'No primary contact'}
                                                {client.phone
                                                    ? ` · ${client.phone}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div className="min-w-0">
                                            {client.sites.length ? (
                                                <div className="space-y-1">
                                                    {client.sites
                                                        .slice(0, 2)
                                                        .map((site) => (
                                                            <div
                                                                key={site.id}
                                                                className="flex min-w-0 items-center gap-1"
                                                            >
                                                                <MapPin className="size-3 text-emerald-600" />{' '}
                                                                {site.name} ·{' '}
                                                                {site.city}
                                                            </div>
                                                        ))}
                                                </div>
                                            ) : (
                                                <p className="text-xs text-amber-700">
                                                    No service site yet
                                                </p>
                                            )}
                                        </div>
                                        <Badge
                                            className={
                                                client.status === 'active'
                                                    ? 'bg-emerald-50 text-emerald-700 ring-emerald-200 dark:bg-emerald-950 dark:text-emerald-200'
                                                    : ''
                                            }
                                            variant="outline"
                                        >
                                            {client.status.replaceAll('_', ' ')}
                                        </Badge>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label={`Actions for ${client.name}`}
                                                    title={`Actions for ${client.name}`}
                                                    onClick={(event) =>
                                                        event.stopPropagation()
                                                    }
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {props.permissions
                                                    .createSite && (
                                                    <DropdownMenuItem asChild>
                                                        <Link href="/service-sites">
                                                            <Building2 /> Add
                                                            service site
                                                        </Link>
                                                    </DropdownMenuItem>
                                                )}
                                                {props.permissions.update && (
                                                    <ClientDialog
                                                        client={client}
                                                    >
                                                        <DropdownMenuItem
                                                            onSelect={(event) =>
                                                                event.preventDefault()
                                                            }
                                                        >
                                                            Edit client
                                                        </DropdownMenuItem>
                                                    </ClientDialog>
                                                )}
                                                {props.permissions.update && (
                                                    <PortalLinkDialog
                                                        client={client}
                                                    >
                                                        <DropdownMenuItem
                                                            onSelect={(event) =>
                                                                event.preventDefault()
                                                            }
                                                        >
                                                            <Link2 /> Client
                                                            portal link
                                                        </DropdownMenuItem>
                                                    </PortalLinkDialog>
                                                )}
                                                {props.permissions.archive &&
                                                    client.status !==
                                                        'archived' && (
                                                        <>
                                                            <DropdownMenuSeparator />
                                                            <DropdownMenuItem
                                                                className="text-destructive"
                                                                onClick={() =>
                                                                    window.confirm(
                                                                        `Archive ${client.name}? All active service sites will also be archived.`,
                                                                    ) &&
                                                                    router.patch(
                                                                        `/clients/${client.id}/archive`,
                                                                        {},
                                                                        {
                                                                            preserveScroll: true,
                                                                        },
                                                                    )
                                                                }
                                                            >
                                                                <Archive />{' '}
                                                                Archive
                                                            </DropdownMenuItem>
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

                {meta.lastPage > 1 && (
                    <div className="flex items-center justify-between">
                        <p className="text-xs text-muted-foreground">
                            Page {meta.currentPage} of {meta.lastPage}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={meta.currentPage === 1}
                            >
                                <Link
                                    href={`/clients?page=${Math.max(1, meta.currentPage - 1)}&search=${encodeURIComponent(search)}&status=${status}&type=${type}`}
                                >
                                    <ChevronLeft /> Previous
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={meta.currentPage === meta.lastPage}
                            >
                                <Link
                                    href={`/clients?page=${Math.min(meta.lastPage, meta.currentPage + 1)}&search=${encodeURIComponent(search)}&status=${status}&type=${type}`}
                                >
                                    Next <ChevronRight />
                                </Link>
                            </Button>
                        </div>
                    </div>
                )}
            </div>

            <Sheet
                open={props.selectedClient !== null}
                onOpenChange={(open) => !open && closeClient()}
            >
                <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
                    {props.selectedClient && (
                        <>
                            <SheetHeader className="border-b p-5 pr-12">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="outline">
                                        {props.selectedClient.code}
                                    </Badge>
                                    <Badge
                                        variant="secondary"
                                        className="capitalize"
                                    >
                                        {props.selectedClient.status}
                                    </Badge>
                                </div>
                                <SheetTitle className="mt-2 text-xl">
                                    {props.selectedClient.name}
                                </SheetTitle>
                                <SheetDescription className="capitalize">
                                    {props.selectedClient.type} client ·{' '}
                                    {props.selectedClient.sites.length} service
                                    sites
                                </SheetDescription>
                                <div className="mt-3 flex flex-wrap gap-2">
                                    {selectedListClient &&
                                        props.permissions.update && (
                                            <ClientDialog
                                                client={selectedListClient}
                                            >
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                >
                                                    <Pencil /> Edit client
                                                </Button>
                                            </ClientDialog>
                                        )}
                                    {selectedListClient &&
                                        props.permissions.createSite && (
                                            <Button
                                                asChild
                                                size="sm"
                                                className="bg-emerald-700 hover:bg-emerald-800"
                                            >
                                                <Link href="/service-sites">
                                                    <Plus /> Add site
                                                </Link>
                                            </Button>
                                        )}
                                </div>
                            </SheetHeader>

                            <div className="grid gap-6 p-5">
                                <section>
                                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Account details
                                    </h3>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="rounded-xl border p-3">
                                            <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                                <Phone className="size-3.5" />
                                                Primary contact
                                            </p>
                                            <p className="mt-2 text-sm font-medium">
                                                {props.selectedClient
                                                    .contactName ??
                                                    'No contact person'}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                {props.selectedClient.phone ??
                                                    'No phone'}
                                            </p>
                                        </div>
                                        <div className="rounded-xl border p-3">
                                            <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                                <Mail className="size-3.5" />
                                                Email
                                            </p>
                                            <p className="mt-2 text-sm font-medium break-all">
                                                {props.selectedClient.email ??
                                                    'No email recorded'}
                                            </p>
                                        </div>
                                        <div className="rounded-xl border p-3">
                                            <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                                <ReceiptIndianRupee className="size-3.5" />
                                                Billing terms
                                            </p>
                                            <p className="mt-2 text-sm font-medium">
                                                {
                                                    props.selectedClient
                                                        .creditTermsDays
                                                }{' '}
                                                days
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Tax ID:{' '}
                                                {props.selectedClient.taxId ??
                                                    'Not recorded'}
                                            </p>
                                        </div>
                                        <div className="rounded-xl border p-3">
                                            <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                                <MapPin className="size-3.5" />
                                                Billing address
                                            </p>
                                            <p className="mt-2 text-sm leading-5">
                                                {[
                                                    props.selectedClient
                                                        .billingAddress?.line_1,
                                                    props.selectedClient
                                                        .billingAddress?.line_2,
                                                    props.selectedClient
                                                        .billingAddress?.city,
                                                    props.selectedClient
                                                        .billingAddress?.state,
                                                    props.selectedClient
                                                        .billingAddress
                                                        ?.postal_code,
                                                ]
                                                    .filter(Boolean)
                                                    .join(', ') ||
                                                    'No billing address recorded'}
                                            </p>
                                        </div>
                                    </div>
                                    {props.selectedClient.notes && (
                                        <div className="mt-3 rounded-xl border bg-muted/30 p-3">
                                            <p className="text-xs font-semibold text-muted-foreground">
                                                Office notes
                                            </p>
                                            <p className="mt-1 text-sm leading-6 whitespace-pre-wrap">
                                                {props.selectedClient.notes}
                                            </p>
                                        </div>
                                    )}
                                </section>

                                <section>
                                    <div className="mb-3 flex items-center justify-between gap-3">
                                        <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Service sites
                                        </h3>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="ghost"
                                        >
                                            <Link href="/service-sites">
                                                View all <Eye />
                                            </Link>
                                        </Button>
                                    </div>
                                    <div className="space-y-2">
                                        {props.selectedClient.sites.length ===
                                        0 ? (
                                            <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                                No service site has been added.
                                            </p>
                                        ) : (
                                            props.selectedClient.sites.map(
                                                (site) => (
                                                    <div
                                                        key={site.id}
                                                        className="rounded-xl border p-3"
                                                    >
                                                        <div className="flex items-start justify-between gap-3">
                                                            <div>
                                                                <p className="text-sm font-semibold">
                                                                    {site.name}
                                                                </p>
                                                                <p className="mt-1 text-xs text-muted-foreground">
                                                                    {
                                                                        site.addressLine1
                                                                    }
                                                                    ,{' '}
                                                                    {site.city}
                                                                </p>
                                                            </div>
                                                            <Badge variant="outline">
                                                                {site.code}
                                                            </Badge>
                                                        </div>
                                                        {site.branch && (
                                                            <p className="mt-2 text-[11px] text-muted-foreground">
                                                                {
                                                                    site.branch
                                                                        .name
                                                                }{' '}
                                                                ·{' '}
                                                                {
                                                                    site.branch
                                                                        .code
                                                                }
                                                            </p>
                                                        )}
                                                    </div>
                                                ),
                                            )
                                        )}
                                    </div>
                                </section>

                                <section>
                                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Recent appointments
                                    </h3>
                                    <div className="space-y-2">
                                        {props.selectedClient.appointments
                                            .length === 0 ? (
                                            <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                                No appointment history yet.
                                            </p>
                                        ) : (
                                            props.selectedClient.appointments.map(
                                                (appointment) => (
                                                    <div
                                                        key={appointment.id}
                                                        className="flex items-start gap-3 rounded-xl border p-3"
                                                    >
                                                        <CalendarClock className="mt-0.5 size-4 text-emerald-700" />
                                                        <div className="min-w-0 flex-1">
                                                            <div className="flex flex-wrap items-center justify-between gap-2">
                                                                <p className="text-sm font-semibold">
                                                                    {
                                                                        appointment.serviceType
                                                                    }
                                                                </p>
                                                                <Badge
                                                                    variant="secondary"
                                                                    className="capitalize"
                                                                >
                                                                    {appointment.status.replaceAll(
                                                                        '_',
                                                                        ' ',
                                                                    )}
                                                                </Badge>
                                                            </div>
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                {new Intl.DateTimeFormat(
                                                                    'en-IN',
                                                                    {
                                                                        dateStyle:
                                                                            'medium',
                                                                        timeStyle:
                                                                            'short',
                                                                    },
                                                                ).format(
                                                                    new Date(
                                                                        appointment.scheduledStart,
                                                                    ),
                                                                )}{' '}
                                                                ·{' '}
                                                                {
                                                                    appointment.site
                                                                }
                                                            </p>
                                                        </div>
                                                    </div>
                                                ),
                                            )
                                        )}
                                    </div>
                                </section>

                                <section>
                                    <div className="mb-3 flex items-center justify-between gap-3">
                                        <h3 className="flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            <Activity className="size-3.5" />
                                            Recent activity
                                        </h3>
                                        <Button
                                            asChild
                                            size="sm"
                                            variant="ghost"
                                        >
                                            <Link href="/activity">
                                                Full log <Eye />
                                            </Link>
                                        </Button>
                                    </div>
                                    <div className="space-y-2">
                                        {props.selectedClient.activity
                                            .length === 0 ? (
                                            <p className="rounded-xl border border-dashed p-4 text-sm text-muted-foreground">
                                                No activity recorded for this
                                                account yet.
                                            </p>
                                        ) : (
                                            props.selectedClient.activity.map(
                                                (event) => (
                                                    <div
                                                        key={event.id}
                                                        className="flex items-center justify-between gap-3 rounded-xl border p-3"
                                                    >
                                                        <div>
                                                            <p className="text-sm font-medium capitalize">
                                                                {event.action.replaceAll(
                                                                    '.',
                                                                    ' ',
                                                                )}
                                                            </p>
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                {event.actor}
                                                            </p>
                                                        </div>
                                                        <p className="text-right text-[11px] text-muted-foreground">
                                                            {event.occurredAt
                                                                ? new Intl.DateTimeFormat(
                                                                      'en-IN',
                                                                      {
                                                                          dateStyle:
                                                                              'medium',
                                                                          timeStyle:
                                                                              'short',
                                                                      },
                                                                  ).format(
                                                                      new Date(
                                                                          event.occurredAt,
                                                                      ),
                                                                  )
                                                                : '—'}
                                                        </p>
                                                    </div>
                                                ),
                                            )
                                        )}
                                    </div>
                                </section>
                            </div>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

ClientsIndex.layout = {
    breadcrumbs: [{ title: 'Clients & sites', href: '/clients' }],
};
