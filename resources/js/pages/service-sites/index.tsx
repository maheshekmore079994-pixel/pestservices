import { Form, Head, Link, router } from '@inertiajs/react';
import {
    Archive,
    Building2,
    CalendarClock,
    ChevronLeft,
    ChevronRight,
    MapPin,
    MoreHorizontal,
    Pencil,
    Phone,
    Plus,
    Search,
    ShieldAlert,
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

type ClientOption = { id: string; code: string; name: string };
type BranchOption = { id: string; code: string; name: string };
type Site = {
    id: string;
    client: ClientOption;
    branch: BranchOption | null;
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
    latitude: string | null;
    longitude: string | null;
    timezone: string;
    accessInstructions: string | null;
    status: string;
    appointmentsCount: number;
    updatedAt: string | null;
};
type Props = {
    sites: {
        data: Site[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    summary: { total: number; active: number; withoutBranch: number };
    filters: { search: string; status: string; branchId: string };
    options: { clients: ClientOption[]; branches: BranchOption[] };
    permissions: { create: boolean; update: boolean; archive: boolean };
};

function SiteDialog({
    site,
    options,
    children,
}: {
    site?: Site;
    options: Props['options'];
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [clientId, setClientId] = useState(
        site?.client.id ?? options.clients[0]?.id ?? '',
    );
    const editing = site !== undefined;

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing ? 'Edit service site' : 'Add service site'}
                    </DialogTitle>
                    <DialogDescription>
                        Record the visitable location, branch ownership, field
                        contact, and access instructions.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={
                        editing
                            ? `/clients/${site.client.id}/sites/${site.id}`
                            : `/clients/${clientId}/sites`
                    }
                    method={editing ? 'put' : 'post'}
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-5"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="workspace"
                                value="service-sites"
                            />
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Client account</Label>
                                    <Select
                                        value={clientId}
                                        onValueChange={setClientId}
                                        disabled={editing}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Choose client" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.clients.map((client) => (
                                                <SelectItem
                                                    key={client.id}
                                                    value={client.id}
                                                >
                                                    {client.code} ·{' '}
                                                    {client.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    {!editing && clientId === '' && (
                                        <p className="text-xs text-destructive">
                                            Create an active client first.
                                        </p>
                                    )}
                                </div>
                                <div className="grid gap-2">
                                    <Label>Responsible branch</Label>
                                    <Select
                                        name="branch_id"
                                        defaultValue={site?.branch?.id}
                                        required
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Choose branch" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.branches.map((branch) => (
                                                <SelectItem
                                                    key={branch.id}
                                                    value={branch.id}
                                                >
                                                    {branch.code} ·{' '}
                                                    {branch.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.branch_id} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-[150px_minmax(0,1fr)_160px]">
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
                                <div className="grid gap-2">
                                    <Label>Status</Label>
                                    <Select
                                        name="status"
                                        defaultValue={site?.status ?? 'active'}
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
                                    <Label>Site contact</Label>
                                    <Input
                                        name="contact_name"
                                        defaultValue={site?.contactName ?? ''}
                                        placeholder="Contact at this location"
                                    />
                                    <InputError message={errors.contact_name} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Contact phone</Label>
                                    <Input
                                        name="phone"
                                        defaultValue={site?.phone ?? ''}
                                        placeholder="+91 98765 43210"
                                    />
                                    <InputError message={errors.phone} />
                                </div>
                            </div>
                            <fieldset className="grid gap-3 rounded-xl border p-4">
                                <legend className="px-1 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                    Service address
                                </legend>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <Input
                                        name="address_line_1"
                                        required
                                        defaultValue={site?.addressLine1}
                                        placeholder="Building, street, area"
                                        className="sm:col-span-2"
                                    />
                                    <Input
                                        name="address_line_2"
                                        defaultValue={site?.addressLine2 ?? ''}
                                        placeholder="Floor, unit, landmark"
                                        className="sm:col-span-2"
                                    />
                                    <Input
                                        name="city"
                                        required
                                        defaultValue={site?.city}
                                        placeholder="City"
                                    />
                                    <Input
                                        name="state"
                                        defaultValue={site?.state ?? ''}
                                        placeholder="State"
                                    />
                                    <Input
                                        name="postal_code"
                                        defaultValue={site?.postalCode ?? ''}
                                        placeholder="Postal code"
                                    />
                                    <Input
                                        name="country_code"
                                        required
                                        maxLength={2}
                                        defaultValue={site?.countryCode ?? 'IN'}
                                        placeholder="Country code"
                                        className="uppercase"
                                    />
                                </div>
                            </fieldset>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label>Timezone</Label>
                                    <Input
                                        name="timezone"
                                        required
                                        defaultValue={
                                            site?.timezone ?? 'Asia/Kolkata'
                                        }
                                    />
                                    <InputError message={errors.timezone} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Latitude</Label>
                                    <Input
                                        name="latitude"
                                        type="number"
                                        step="0.0000001"
                                        defaultValue={site?.latitude ?? ''}
                                        placeholder="Optional"
                                    />
                                    <InputError message={errors.latitude} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Longitude</Label>
                                    <Input
                                        name="longitude"
                                        type="number"
                                        step="0.0000001"
                                        defaultValue={site?.longitude ?? ''}
                                        placeholder="Optional"
                                    />
                                    <InputError message={errors.longitude} />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label>Technician access instructions</Label>
                                <textarea
                                    name="access_instructions"
                                    rows={3}
                                    defaultValue={
                                        site?.accessInstructions ?? ''
                                    }
                                    placeholder="Gate, security desk, PPE, restricted areas, parking, or contact instructions"
                                    className="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                />
                                <InputError
                                    message={errors.access_instructions}
                                />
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
                                    disabled={processing || clientId === ''}
                                    className="bg-emerald-700 hover:bg-emerald-800"
                                >
                                    {processing ? <Spinner /> : <MapPin />}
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

export default function ServiceSitesIndex({
    sites,
    summary,
    filters,
    options,
    permissions,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [branchId, setBranchId] = useState(filters.branchId);
    const [selected, setSelected] = useState<Site | null>(null);
    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/service-sites',
            { search, status, branch_id: branchId },
            { preserveState: true, replace: true },
        );
    };
    const pageHref = (page: number) =>
        `/service-sites?page=${page}&search=${encodeURIComponent(search)}&status=${status}&branch_id=${branchId}`;

    return (
        <>
            <Head title="Service sites" />
            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="flex flex-col gap-4 rounded-2xl border bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between md:p-6">
                    <div>
                        <p className="text-xs font-semibold tracking-[0.15em] text-emerald-700 uppercase">
                            Client operations
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                            Service sites
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            Physical locations where technicians perform work,
                            with branch ownership and field access details.
                        </p>
                    </div>
                    {permissions.create && (
                        <SiteDialog options={options}>
                            <Button className="bg-emerald-700 hover:bg-emerald-800">
                                <Plus /> Add service site
                            </Button>
                        </SiteDialog>
                    )}
                </section>

                <div className="grid gap-3 sm:grid-cols-3">
                    {[
                        {
                            label: 'Total sites',
                            value: summary.total,
                            icon: Building2,
                        },
                        {
                            label: 'Active sites',
                            value: summary.active,
                            icon: MapPin,
                        },
                        {
                            label: 'Needs branch',
                            value: summary.withoutBranch,
                            icon: ShieldAlert,
                        },
                    ].map(({ label, value, icon: Icon }) => (
                        <Card key={label} className="py-4 shadow-none">
                            <CardContent className="flex items-center gap-3 px-4">
                                <Icon className="size-5 text-emerald-700" />
                                <div>
                                    <p className="text-xl font-semibold tabular-nums">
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

                <Card className="gap-0 overflow-hidden py-0 shadow-none">
                    <CardHeader className="border-b py-4">
                        <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle>Location directory</CardTitle>
                                <CardDescription>
                                    {sites.meta.from ?? 0}–{sites.meta.to ?? 0}{' '}
                                    of {sites.meta.total}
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
                                        placeholder="Site, client, city, address"
                                    />
                                </div>
                                <Select
                                    value={status}
                                    onValueChange={setStatus}
                                >
                                    <SelectTrigger className="w-36">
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
                                <Select
                                    value={branchId}
                                    onValueChange={setBranchId}
                                >
                                    <SelectTrigger className="w-40">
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
                                <Button type="submit" variant="outline">
                                    Apply
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {sites.data.length === 0 ? (
                            <div className="flex min-h-72 flex-col items-center justify-center px-6 text-center">
                                <MapPin className="mb-3 size-10 text-emerald-700" />
                                <p className="font-medium">
                                    No service sites found
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Add a location or change the filters.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y">
                                {sites.data.map((site) => (
                                    <div
                                        key={site.id}
                                        role="button"
                                        tabIndex={0}
                                        onClick={() => setSelected(site)}
                                        onKeyDown={(event) => {
                                            if (
                                                event.key === 'Enter' ||
                                                event.key === ' '
                                            ) {
                                                event.preventDefault();
                                                setSelected(site);
                                            }
                                        }}
                                        className="grid cursor-pointer gap-3 p-4 transition-colors hover:bg-muted/40 focus-visible:bg-muted focus-visible:outline-none lg:grid-cols-[130px_minmax(220px,1fr)_minmax(250px,1.2fr)_140px_100px_44px] lg:items-center"
                                    >
                                        <div>
                                            <p className="font-mono text-xs font-semibold text-emerald-700">
                                                {site.code}
                                            </p>
                                            <Badge
                                                variant="outline"
                                                className="mt-1 capitalize"
                                            >
                                                {site.status}
                                            </Badge>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {site.name}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {site.client.code} ·{' '}
                                                {site.client.name}
                                            </p>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm">
                                                {site.addressLine1}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {site.city}
                                                {site.state
                                                    ? `, ${site.state}`
                                                    : ''}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-sm font-medium">
                                                {site.branch?.code ??
                                                    'Unassigned'}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {site.branch?.name ??
                                                    'Needs branch'}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-lg font-semibold tabular-nums">
                                                {site.appointmentsCount}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                appointments
                                            </p>
                                        </div>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    title={`Actions for ${site.name}`}
                                                    aria-label={`Actions for ${site.name}`}
                                                    onClick={(event) =>
                                                        event.stopPropagation()
                                                    }
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {permissions.update &&
                                                    site.status !==
                                                        'archived' && (
                                                        <SiteDialog
                                                            site={site}
                                                            options={options}
                                                        >
                                                            <DropdownMenuItem
                                                                onSelect={(
                                                                    event,
                                                                ) =>
                                                                    event.preventDefault()
                                                                }
                                                            >
                                                                <Pencil /> Edit
                                                                site
                                                            </DropdownMenuItem>
                                                        </SiteDialog>
                                                    )}
                                                {permissions.archive &&
                                                    site.status !==
                                                        'archived' && (
                                                        <>
                                                            <DropdownMenuSeparator />
                                                            <DropdownMenuItem
                                                                className="text-destructive"
                                                                onClick={() => {
                                                                    if (
                                                                        window.confirm(
                                                                            `Archive ${site.name}? It will no longer be available for new appointments.`,
                                                                        )
                                                                    ) {
                                                                        router.patch(
                                                                            `/clients/${site.client.id}/sites/${site.id}/archive`,
                                                                            {
                                                                                workspace:
                                                                                    'service-sites',
                                                                            },
                                                                            {
                                                                                preserveScroll: true,
                                                                            },
                                                                        );
                                                                    }
                                                                }}
                                                            >
                                                                <Archive />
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

                {sites.meta.lastPage > 1 && (
                    <nav className="flex items-center justify-between gap-3">
                        <p className="text-xs text-muted-foreground">
                            Page {sites.meta.currentPage} of{' '}
                            {sites.meta.lastPage}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={sites.meta.currentPage === 1}
                            >
                                <Link
                                    href={pageHref(
                                        Math.max(1, sites.meta.currentPage - 1),
                                    )}
                                >
                                    <ChevronLeft /> Previous
                                </Link>
                            </Button>
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={
                                    sites.meta.currentPage ===
                                    sites.meta.lastPage
                                }
                            >
                                <Link
                                    href={pageHref(
                                        Math.min(
                                            sites.meta.lastPage,
                                            sites.meta.currentPage + 1,
                                        ),
                                    )}
                                >
                                    Next <ChevronRight />
                                </Link>
                            </Button>
                        </div>
                    </nav>
                )}
            </div>

            <Sheet
                open={selected !== null}
                onOpenChange={(open) => !open && setSelected(null)}
            >
                <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
                    {selected && (
                        <>
                            <SheetHeader className="border-b p-5 pr-12">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="outline">
                                        {selected.code}
                                    </Badge>
                                    <Badge
                                        variant="secondary"
                                        className="capitalize"
                                    >
                                        {selected.status}
                                    </Badge>
                                </div>
                                <SheetTitle className="mt-2 text-xl">
                                    {selected.name}
                                </SheetTitle>
                                <SheetDescription>
                                    {selected.client.code} ·{' '}
                                    {selected.client.name}
                                </SheetDescription>
                            </SheetHeader>
                            <div className="grid gap-5 p-5">
                                <section className="rounded-xl border p-4">
                                    <p className="flex items-center gap-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        <MapPin className="size-4" /> Address
                                    </p>
                                    <p className="mt-3 text-sm leading-6">
                                        {[
                                            selected.addressLine1,
                                            selected.addressLine2,
                                            selected.city,
                                            selected.state,
                                            selected.postalCode,
                                        ]
                                            .filter(Boolean)
                                            .join(', ')}
                                    </p>
                                    <p className="mt-2 text-xs text-muted-foreground">
                                        {selected.branch?.name ??
                                            'No branch assigned'}{' '}
                                        · {selected.timezone}
                                    </p>
                                </section>
                                <div className="grid gap-3 sm:grid-cols-2">
                                    <div className="rounded-xl border p-4">
                                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <Phone className="size-4" /> Site
                                            contact
                                        </p>
                                        <p className="mt-2 text-sm font-medium">
                                            {selected.contactName ??
                                                'Not recorded'}
                                        </p>
                                        <p className="mt-1 text-xs text-muted-foreground">
                                            {selected.phone ?? 'No phone'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl border p-4">
                                        <p className="flex items-center gap-2 text-xs text-muted-foreground">
                                            <CalendarClock className="size-4" />
                                            Service history
                                        </p>
                                        <p className="mt-2 text-xl font-semibold">
                                            {selected.appointmentsCount}
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            appointments linked
                                        </p>
                                    </div>
                                </div>
                                <section>
                                    <p className="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Field access instructions
                                    </p>
                                    <p className="rounded-xl border bg-muted/30 p-4 text-sm leading-6 whitespace-pre-wrap">
                                        {selected.accessInstructions ??
                                            'No special instructions recorded.'}
                                    </p>
                                </section>
                                {selected.latitude && selected.longitude && (
                                    <section className="rounded-xl border p-4">
                                        <p className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Coordinates
                                        </p>
                                        <p className="mt-2 font-mono text-sm">
                                            {selected.latitude},{' '}
                                            {selected.longitude}
                                        </p>
                                    </section>
                                )}
                            </div>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

ServiceSitesIndex.layout = {
    breadcrumbs: [{ title: 'Service sites', href: '/service-sites' }],
};
