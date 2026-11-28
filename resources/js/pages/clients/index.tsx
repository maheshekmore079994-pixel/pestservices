import { Form, Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    Building2,
    ChevronLeft,
    ChevronRight,
    MapPin,
    MoreHorizontal,
    Pencil,
    Plus,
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
    status: string;
    sitesCount: number;
    updatedAt: string;
    sites: Site[];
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
                            <input
                                type="hidden"
                                name="credit_terms_days"
                                value="0"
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

function SiteDialog({
    client,
    site,
    children,
}: {
    client: Client;
    site?: Site;
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const editing = site !== undefined;
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing ? 'Edit service site' : 'Add service site'}
                    </DialogTitle>
                    <DialogDescription>
                        {editing ? 'Update' : 'Create'} a visitable location for{' '}
                        {client.name}.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={
                        editing
                            ? `/clients/${client.id}/sites/${site.id}`
                            : `/clients/${client.id}/sites`
                    }
                    method={editing ? 'put' : 'post'}
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-[140px_1fr]">
                                <div className="grid gap-2">
                                    <Label>Site code</Label>
                                    <Input
                                        name="code"
                                        required
                                        defaultValue={site?.code}
                                        placeholder="SITE-01"
                                        className="uppercase"
                                    />
                                    <InputError message={errors.code} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Site name</Label>
                                    <Input
                                        name="name"
                                        required
                                        defaultValue={site?.name}
                                        placeholder="Head office / Plant 1"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label>Address</Label>
                                <Input
                                    name="address_line_1"
                                    required
                                    defaultValue={site?.addressLine1}
                                    placeholder="Building, street, area"
                                />
                                <InputError message={errors.address_line_1} />
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>City</Label>
                                    <Input
                                        name="city"
                                        required
                                        defaultValue={site?.city}
                                    />
                                    <InputError message={errors.city} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>State</Label>
                                    <Input
                                        name="state"
                                        defaultValue={site?.state ?? ''}
                                        placeholder="Maharashtra"
                                    />
                                    <InputError message={errors.state} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Postal code</Label>
                                    <Input
                                        name="postal_code"
                                        defaultValue={site?.postalCode ?? ''}
                                    />
                                    <InputError message={errors.postal_code} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Contact phone</Label>
                                    <Input
                                        name="phone"
                                        defaultValue={site?.phone ?? ''}
                                    />
                                    <InputError message={errors.phone} />
                                </div>
                            </div>
                            <input
                                type="hidden"
                                name="country_code"
                                value={site?.countryCode ?? 'IN'}
                            />
                            <input
                                type="hidden"
                                name="timezone"
                                value={site?.timezone ?? 'Asia/Kolkata'}
                            />
                            <input type="hidden" name="status" value="active" />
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
                                    {processing ? <Spinner /> : <MapPin />}{' '}
                                    {editing ? 'Save site' : 'Add site'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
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
                                {meta.total}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Total client records
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="gap-1 py-4 shadow-none">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold tabular-nums">
                                {
                                    data.filter(
                                        (client) => client.status === 'active',
                                    ).length
                                }
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Active on this page
                            </p>
                        </CardContent>
                    </Card>
                    <Card className="col-span-2 gap-1 py-4 shadow-none sm:col-span-1">
                        <CardContent className="px-4">
                            <p className="text-2xl font-semibold tabular-nums">
                                {data.reduce(
                                    (sum, client) => sum + client.sitesCount,
                                    0,
                                )}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                Service sites on this page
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
                                        className="grid gap-3 p-4 transition-colors hover:bg-muted/30 lg:grid-cols-[120px_minmax(220px,1.1fr)_minmax(220px,1fr)_100px_44px] lg:items-center"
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
                                                                {props
                                                                    .permissions
                                                                    .updateSite &&
                                                                    site.status !==
                                                                        'archived' && (
                                                                        <SiteDialog
                                                                            client={
                                                                                client
                                                                            }
                                                                            site={
                                                                                site
                                                                            }
                                                                        >
                                                                            <Button
                                                                                type="button"
                                                                                variant="ghost"
                                                                                size="icon"
                                                                                className="size-7"
                                                                                aria-label={`Edit ${site.name}`}
                                                                            >
                                                                                <Pencil className="size-3" />
                                                                            </Button>
                                                                        </SiteDialog>
                                                                    )}
                                                                {props
                                                                    .permissions
                                                                    .archiveSite &&
                                                                    site.status !==
                                                                        'archived' && (
                                                                        <Button
                                                                            type="button"
                                                                            variant="ghost"
                                                                            size="icon"
                                                                            className="size-7 text-muted-foreground hover:text-destructive"
                                                                            aria-label={`Archive ${site.name}`}
                                                                            onClick={() =>
                                                                                router.patch(
                                                                                    `/clients/${client.id}/sites/${site.id}/archive`,
                                                                                    {},
                                                                                    {
                                                                                        preserveScroll: true,
                                                                                    },
                                                                                )
                                                                            }
                                                                        >
                                                                            <Archive className="size-3" />
                                                                        </Button>
                                                                    )}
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
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {props.permissions
                                                    .createSite && (
                                                    <SiteDialog client={client}>
                                                        <DropdownMenuItem
                                                            onSelect={(event) =>
                                                                event.preventDefault()
                                                            }
                                                        >
                                                            <Building2 /> Add
                                                            service site
                                                        </DropdownMenuItem>
                                                    </SiteDialog>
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
                                                {props.permissions.archive &&
                                                    client.status !==
                                                        'archived' && (
                                                        <>
                                                            <DropdownMenuSeparator />
                                                            <DropdownMenuItem
                                                                className="text-destructive"
                                                                onClick={() =>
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
        </>
    );
}

ClientsIndex.layout = {
    breadcrumbs: [{ title: 'Clients & sites', href: '/clients' }],
};
