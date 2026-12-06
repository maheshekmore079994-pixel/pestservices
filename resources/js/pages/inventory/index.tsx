import { Form, Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    Barcode,
    Boxes,
    ChevronLeft,
    ChevronRight,
    Clock3,
    MapPin,
    MoreHorizontal,
    PackageCheck,
    Plus,
    Search,
    ShieldCheck,
    Warehouse,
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

type Batch = {
    id: string;
    lotNumber: string;
    manufacturedOn: string | null;
    expiresOn: string | null;
    status: string;
    quantity: string;
    unitCostMinor: number | null;
    currency: string | null;
};
type Product = {
    id: string;
    sku: string;
    name: string;
    type: string;
    baseUnit: string;
    requiresBatch: boolean;
    requiresExpiry: boolean;
    status: string;
    tokenCount: number;
    legacyChecklist: {
        package?: string | null;
        recorded_total?: string | null;
        code_summary?: string | null;
        checklist_date?: string | null;
    } | null;
    totalQuantity: string;
    batches: Batch[];
    locationBalances: {
        locationId: string;
        batchId: string | null;
        quantity: string;
    }[];
};
type Location = {
    id: string;
    branchId: string;
    type: string;
    code: string;
    name: string;
};
type Movement = {
    id: string;
    type: string;
    quantity: string;
    unitCode: string;
    occurredAt: string;
    reason: string | null;
    product: { sku: string; name: string };
    lotNumber: string | null;
    fromLocation: string | null;
    toLocation: string | null;
    actorName: string;
};
type Props = {
    products: {
        data: Product[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    recentMovements: Movement[];
    metrics: {
        activeProducts: number;
        expiredBatches: number;
        expiringIn30Days: number;
        quarantinedBatches: number;
        barcodeTokens: number;
    };
    filters: {
        search?: string;
        status?: string;
        expiry?: string;
        locationId?: string;
    };
    options: {
        locations: Location[];
        branches: { id: string; name: string; code: string }[];
        units: string[];
    };
    permissions: {
        createProduct: boolean;
        updateProduct: boolean;
        createLocation: boolean;
        receive: boolean;
        lookupBarcode: boolean;
        viewCost: boolean;
    };
};

const expiryTone = (expiresOn: string | null) => {
    if (!expiresOn) return 'text-muted-foreground';
    const days = Math.ceil(
        (new Date(expiresOn).getTime() - Date.now()) / 86_400_000,
    );
    if (days < 0) return 'text-rose-700';
    if (days <= 30) return 'text-amber-700';
    return 'text-emerald-700';
};

function ProductDialog({
    product,
    units,
    children,
}: {
    product?: Product;
    units: string[];
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const editing = product !== undefined;
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing ? 'Edit product' : 'Add product'}
                    </DialogTitle>
                    <DialogDescription>
                        Define the canonical SKU and base unit used by every
                        stock movement.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={
                        editing
                            ? `/inventory/products/${product.id}`
                            : '/inventory/products'
                    }
                    method={editing ? 'put' : 'post'}
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-[160px_1fr]">
                                <div className="grid gap-2">
                                    <Label>SKU</Label>
                                    <Input
                                        name="sku"
                                        required
                                        defaultValue={product?.sku}
                                        className="uppercase"
                                        placeholder="CHEM-001"
                                    />
                                    <InputError message={errors.sku} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Product name</Label>
                                    <Input
                                        name="name"
                                        required
                                        defaultValue={product?.name}
                                        placeholder="Product or chemical name"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label>Type</Label>
                                    <Select
                                        name="type"
                                        defaultValue={
                                            product?.type ?? 'chemical'
                                        }
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="chemical">
                                                Chemical
                                            </SelectItem>
                                            <SelectItem value="consumable">
                                                Consumable
                                            </SelectItem>
                                            <SelectItem value="material">
                                                Material
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.type} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Base unit</Label>
                                    <Select
                                        name="base_unit"
                                        defaultValue={product?.baseUnit ?? 'ml'}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {units.map((unit) => (
                                                <SelectItem
                                                    key={unit}
                                                    value={unit}
                                                >
                                                    {unit}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.base_unit} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Status</Label>
                                    <Select
                                        name="status"
                                        defaultValue={
                                            product?.status ?? 'active'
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
                                            {product?.status === 'recalled' && (
                                                <SelectItem value="recalled">
                                                    Recalled
                                                </SelectItem>
                                            )}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.status} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Track batch / lot</Label>
                                    <Select
                                        name="requires_batch"
                                        defaultValue={
                                            product?.requiresBatch === false
                                                ? '0'
                                                : '1'
                                        }
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="1">
                                                Required
                                            </SelectItem>
                                            <SelectItem value="0">
                                                Not required
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.requires_batch}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Track expiry</Label>
                                    <Select
                                        name="requires_expiry"
                                        defaultValue={
                                            product?.requiresExpiry === false
                                                ? '0'
                                                : '1'
                                        }
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="1">
                                                Required
                                            </SelectItem>
                                            <SelectItem value="0">
                                                Not required
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.requires_expiry}
                                    />
                                </div>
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
                                    {processing ? <Spinner /> : <Boxes />}{' '}
                                    {editing ? 'Save product' : 'Add product'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function LocationDialog({
    options,
    children,
}: {
    options: Props['options'];
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Add stock location</DialogTitle>
                    <DialogDescription>
                        Create an auditable warehouse or quarantine location
                        within a branch.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action="/inventory/locations"
                    method="post"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Branch</Label>
                                    <Select
                                        name="branch_id"
                                        defaultValue={options.branches[0]?.id}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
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
                                <div className="grid gap-2">
                                    <Label>Location type</Label>
                                    <Select
                                        name="type"
                                        defaultValue="warehouse"
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="warehouse">
                                                Warehouse
                                            </SelectItem>
                                            <SelectItem value="quarantine">
                                                Quarantine
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.type} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-[140px_1fr]">
                                <div className="grid gap-2">
                                    <Label>Code</Label>
                                    <Input
                                        name="code"
                                        required
                                        className="uppercase"
                                        placeholder="MUM-WH"
                                    />
                                    <InputError message={errors.code} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Name</Label>
                                    <Input
                                        name="name"
                                        required
                                        placeholder="Mumbai central store"
                                    />
                                    <InputError message={errors.name} />
                                </div>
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
                                    {processing ? <Spinner /> : <Warehouse />}{' '}
                                    Add location
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function ReceiptDialog({
    products,
    options,
    children,
}: {
    products: Product[];
    options: Props['options'];
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [productId, setProductId] = useState(products[0]?.id ?? '');
    const product = products.find((item) => item.id === productId);
    const [key, setKey] = useState(() => crypto.randomUUID());
    return (
        <Dialog
            open={open}
            onOpenChange={(value) => {
                setOpen(value);
                if (value) setKey(crypto.randomUUID());
            }}
        >
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                <DialogHeader>
                    <DialogTitle>Receive stock</DialogTitle>
                    <DialogDescription>
                        Post a supplier receipt to the append-only ledger.
                        Quantities must use the product base unit.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action="/inventory/receipts"
                    method="post"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Product</Label>
                                    <Select
                                        name="product_id"
                                        value={productId}
                                        onValueChange={setProductId}
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Choose product" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {products
                                                .filter(
                                                    (item) =>
                                                        item.status ===
                                                        'active',
                                                )
                                                .map((item) => (
                                                    <SelectItem
                                                        key={item.id}
                                                        value={item.id}
                                                    >
                                                        {item.sku} · {item.name}
                                                    </SelectItem>
                                                ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.product_id} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Destination</Label>
                                    <Select
                                        name="destination_location_id"
                                        defaultValue={
                                            options.locations.find(
                                                (item) =>
                                                    item.type === 'warehouse',
                                            )?.id ?? options.locations[0]?.id
                                        }
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Choose location" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {options.locations.map((item) => (
                                                <SelectItem
                                                    key={item.id}
                                                    value={item.id}
                                                >
                                                    {item.code} · {item.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.destination_location_id}
                                    />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label>Lot / batch</Label>
                                    <Input
                                        name="lot_number"
                                        required
                                        className="uppercase"
                                        placeholder="LOT-2026-01"
                                    />
                                    <InputError message={errors.lot_number} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Manufactured</Label>
                                    <Input name="manufactured_on" type="date" />
                                    <InputError
                                        message={errors.manufactured_on}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label>
                                        Expires {product?.requiresExpiry && '*'}
                                    </Label>
                                    <Input
                                        name="expires_on"
                                        type="date"
                                        required={product?.requiresExpiry}
                                    />
                                    <InputError message={errors.expires_on} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label>Quantity</Label>
                                    <Input
                                        name="quantity"
                                        inputMode="decimal"
                                        required
                                        placeholder="0.0000"
                                    />
                                    <InputError message={errors.quantity} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Unit</Label>
                                    <Input
                                        name="unit_code"
                                        readOnly
                                        value={product?.baseUnit ?? ''}
                                    />
                                    <InputError message={errors.unit_code} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Batch status</Label>
                                    <Select
                                        name="batch_status"
                                        defaultValue="available"
                                    >
                                        <SelectTrigger className="w-full">
                                            <SelectValue />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="available">
                                                Available
                                            </SelectItem>
                                            <SelectItem value="quarantined">
                                                Quarantined
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError message={errors.batch_status} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <div className="grid gap-2">
                                    <Label>Supplier reference</Label>
                                    <Input
                                        name="supplier_reference"
                                        placeholder="Invoice / GRN number"
                                    />
                                    <InputError
                                        message={errors.supplier_reference}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Unit cost (paise)</Label>
                                    <Input
                                        name="unit_cost_minor"
                                        type="number"
                                        min="0"
                                        placeholder="Optional"
                                    />
                                    <InputError
                                        message={errors.unit_cost_minor}
                                    />
                                </div>
                            </div>
                            <div className="grid gap-2">
                                <Label>Receipt reason / note</Label>
                                <Input
                                    name="reason"
                                    placeholder="Opening stock, purchase receipt, or return reference"
                                />
                                <InputError message={errors.reason} />
                                <InputError message={errors.receipt} />
                            </div>
                            <input type="hidden" name="currency" value="INR" />
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={key}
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
                                    disabled={
                                        processing ||
                                        !product ||
                                        options.locations.length === 0
                                    }
                                >
                                    {processing ? (
                                        <Spinner />
                                    ) : (
                                        <PackageCheck />
                                    )}{' '}
                                    Post receipt
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function InventoryIndex({
    products,
    recentMovements,
    metrics,
    filters,
    options,
    permissions,
}: Props) {
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const [expiry, setExpiry] = useState(filters.expiry ?? 'all');
    const [locationId, setLocationId] = useState(filters.locationId ?? 'all');
    const locations = useMemo(
        () => new Map(options.locations.map((item) => [item.id, item])),
        [options.locations],
    );
    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/inventory',
            {
                search,
                status,
                expiry,
                location_id: locationId === 'all' ? undefined : locationId,
            },
            { preserveState: true, replace: true },
        );
    };
    const href = (page: number) =>
        `/inventory?page=${page}&search=${encodeURIComponent(search)}&status=${status}&expiry=${expiry}&location_id=${locationId === 'all' ? '' : locationId}`;
    const metricCards = [
        {
            icon: Boxes,
            value: metrics.activeProducts,
            label: 'Active products',
            tone: 'text-emerald-700 bg-emerald-50',
        },
        {
            icon: AlertTriangle,
            value: metrics.expiredBatches,
            label: 'Expired batches',
            tone: 'text-rose-700 bg-rose-50',
        },
        {
            icon: Clock3,
            value: metrics.expiringIn30Days,
            label: 'Expiring in 30 days',
            tone: 'text-amber-700 bg-amber-50',
        },
        {
            icon: ShieldCheck,
            value: metrics.quarantinedBatches,
            label: 'Quarantined',
            tone: 'text-violet-700 bg-violet-50',
        },
        {
            icon: Barcode,
            value: metrics.barcodeTokens,
            label: 'Sticker records',
            tone: 'text-sky-700 bg-sky-50',
        },
    ];
    return (
        <>
            <Head title="Stock & expiry" />
            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section
                    id="locations"
                    className="flex scroll-mt-6 flex-col gap-4 rounded-2xl border bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between md:p-6"
                >
                    <div>
                        <div className="mb-2 flex items-center gap-2 text-xs font-semibold tracking-[0.14em] text-emerald-700 uppercase">
                            <ShieldCheck className="size-4" /> Ledger-controlled
                            inventory
                        </div>
                        <h1 className="text-2xl font-semibold tracking-tight">
                            Stock, batches & expiry
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Every receipt and movement is traceable by product,
                            batch, location, actor, and time.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {permissions.createLocation && (
                            <LocationDialog options={options}>
                                <Button variant="outline">
                                    <MapPin /> Add location
                                </Button>
                            </LocationDialog>
                        )}
                        {permissions.createProduct && (
                            <ProductDialog units={options.units}>
                                <Button variant="outline">
                                    <Plus /> Add product
                                </Button>
                            </ProductDialog>
                        )}
                        {permissions.receive && (
                            <ReceiptDialog
                                products={products.data}
                                options={options}
                            >
                                <Button className="bg-emerald-700 hover:bg-emerald-800">
                                    <PackageCheck /> Receive stock
                                </Button>
                            </ReceiptDialog>
                        )}
                    </div>
                </section>
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    {metricCards.map(
                        ({ icon: MetricIcon, value, label, tone }) => {
                            return (
                                <Card key={label} className="py-4 shadow-none">
                                    <CardContent className="flex items-center gap-3 px-4">
                                        <div
                                            className={`flex size-10 items-center justify-center rounded-xl ${tone}`}
                                        >
                                            <MetricIcon className="size-5" />
                                        </div>
                                        <div>
                                            <p className="text-2xl font-semibold">
                                                {value}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {label}
                                            </p>
                                        </div>
                                    </CardContent>
                                </Card>
                            );
                        },
                    )}
                </div>
                <Card
                    id="products"
                    className="scroll-mt-6 gap-0 overflow-hidden py-0 shadow-none"
                >
                    <CardHeader className="border-b py-4">
                        <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle>Product catalogue</CardTitle>
                                <CardDescription>
                                    {products.meta.from ?? 0}–
                                    {products.meta.to ?? 0} of{' '}
                                    {products.meta.total}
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
                                        placeholder="SKU, product, lot, barcode..."
                                    />
                                </div>
                                <Select
                                    value={status}
                                    onValueChange={setStatus}
                                >
                                    <SelectTrigger className="w-32">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {[
                                            'all',
                                            'active',
                                            'inactive',
                                            'recalled',
                                        ].map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {item}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={expiry}
                                    onValueChange={setExpiry}
                                >
                                    <SelectTrigger className="w-40">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All expiry
                                        </SelectItem>
                                        <SelectItem value="expired">
                                            Expired
                                        </SelectItem>
                                        <SelectItem value="expiring_30">
                                            Next 30 days
                                        </SelectItem>
                                        <SelectItem value="expiring_90">
                                            Next 90 days
                                        </SelectItem>
                                        <SelectItem value="missing">
                                            Missing expiry
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={locationId}
                                    onValueChange={setLocationId}
                                >
                                    <SelectTrigger className="w-40">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All locations
                                        </SelectItem>
                                        {options.locations.map((item) => (
                                            <SelectItem
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.code}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Filter
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {products.data.length === 0 ? (
                            <div className="flex min-h-72 flex-col items-center justify-center px-6 text-center">
                                <Boxes className="mb-3 size-10 text-emerald-700" />
                                <p className="font-medium">
                                    No stock products found
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Add a product and stock location, then post
                                    the first receipt.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y">
                                {products.data.map((product) => (
                                    <div
                                        key={product.id}
                                        className="grid gap-4 p-4 hover:bg-muted/30 lg:grid-cols-[130px_minmax(220px,1fr)_110px_minmax(260px,1.3fr)_44px] lg:items-start"
                                    >
                                        <div>
                                            <p className="font-mono text-xs font-semibold text-emerald-700">
                                                {product.sku}
                                            </p>
                                            <Badge
                                                variant="outline"
                                                className="mt-1 capitalize"
                                            >
                                                {product.type}
                                            </Badge>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {product.name}
                                            </p>
                                            <p className="mt-1 text-xs text-muted-foreground">
                                                Base: {product.baseUnit} ·{' '}
                                                {product.requiresBatch
                                                    ? 'Batch tracked'
                                                    : 'No batch'}{' '}
                                                ·{' '}
                                                {product.requiresExpiry
                                                    ? 'Expiry required'
                                                    : 'No expiry'}
                                            </p>
                                            {(product.legacyChecklist ||
                                                product.tokenCount > 0) && (
                                                <div className="mt-2 flex flex-wrap gap-1.5">
                                                    {product.tokenCount > 0 && (
                                                        <Badge variant="secondary">
                                                            <Barcode className="size-3" />
                                                            {product.tokenCount.toLocaleString(
                                                                'en-IN',
                                                            )}{' '}
                                                            stickers
                                                        </Badge>
                                                    )}
                                                    {product.legacyChecklist
                                                        ?.package && (
                                                        <Badge variant="outline">
                                                            Pack{' '}
                                                            {
                                                                product
                                                                    .legacyChecklist
                                                                    .package
                                                            }
                                                        </Badge>
                                                    )}
                                                    {product.legacyChecklist
                                                        ?.recorded_total && (
                                                        <Badge variant="outline">
                                                            Register:{' '}
                                                            {
                                                                product
                                                                    .legacyChecklist
                                                                    .recorded_total
                                                            }
                                                        </Badge>
                                                    )}
                                                </div>
                                            )}
                                        </div>
                                        <div>
                                            <p className="text-lg font-semibold tabular-nums">
                                                {Number(
                                                    product.totalQuantity,
                                                ).toLocaleString('en-IN')}
                                            </p>
                                            <p className="text-xs text-muted-foreground">
                                                {product.baseUnit} on hand
                                            </p>
                                        </div>
                                        <div className="space-y-1.5">
                                            {product.batches.length ? (
                                                product.batches
                                                    .slice(0, 3)
                                                    .map((batch) => (
                                                        <div
                                                            key={batch.id}
                                                            className="flex items-center justify-between gap-2 rounded-lg border bg-background px-2.5 py-1.5 text-xs"
                                                        >
                                                            <span className="min-w-0 truncate font-mono">
                                                                {
                                                                    batch.lotNumber
                                                                }
                                                            </span>
                                                            <span className="tabular-nums">
                                                                {Number(
                                                                    batch.quantity,
                                                                ).toLocaleString(
                                                                    'en-IN',
                                                                )}{' '}
                                                                {
                                                                    product.baseUnit
                                                                }
                                                            </span>
                                                            <span
                                                                className={expiryTone(
                                                                    batch.expiresOn,
                                                                )}
                                                            >
                                                                {batch.expiresOn ??
                                                                    'No expiry'}
                                                            </span>
                                                        </div>
                                                    ))
                                            ) : (
                                                <p className="text-xs text-muted-foreground">
                                                    No positive batch balance
                                                </p>
                                            )}
                                            {product.locationBalances.length >
                                                0 && (
                                                <p className="truncate text-[11px] text-muted-foreground">
                                                    {[
                                                        ...new Set(
                                                            product.locationBalances
                                                                .map(
                                                                    (balance) =>
                                                                        locations.get(
                                                                            balance.locationId,
                                                                        )?.code,
                                                                )
                                                                .filter(
                                                                    Boolean,
                                                                ),
                                                        ),
                                                    ].join(' · ')}
                                                </p>
                                            )}
                                        </div>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                {permissions.updateProduct && (
                                                    <ProductDialog
                                                        product={product}
                                                        units={options.units}
                                                    >
                                                        <DropdownMenuItem
                                                            onSelect={(event) =>
                                                                event.preventDefault()
                                                            }
                                                        >
                                                            Edit product
                                                        </DropdownMenuItem>
                                                    </ProductDialog>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
                <div className="grid gap-5 xl:grid-cols-[minmax(0,1.5fr)_minmax(320px,.7fr)]">
                    <Card className="gap-0 py-0 shadow-none">
                        <CardHeader className="border-b py-4">
                            <CardTitle>Recent stock movements</CardTitle>
                            <CardDescription>
                                Append-only ledger activity in permitted
                                locations
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="p-0">
                            {recentMovements.length ? (
                                <div className="divide-y">
                                    {recentMovements
                                        .slice(0, 10)
                                        .map((movement) => (
                                            <div
                                                key={movement.id}
                                                className="grid gap-2 px-4 py-3 sm:grid-cols-[100px_1fr_130px_150px] sm:items-center"
                                            >
                                                <Badge
                                                    variant="outline"
                                                    className="w-fit capitalize"
                                                >
                                                    {movement.type}
                                                </Badge>
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-medium">
                                                        {movement.product.name}
                                                    </p>
                                                    <p className="truncate text-xs text-muted-foreground">
                                                        {movement.product.sku} ·{' '}
                                                        {movement.lotNumber ??
                                                            'No lot'}{' '}
                                                        · {movement.actorName}
                                                    </p>
                                                </div>
                                                <p className="text-sm font-semibold tabular-nums">
                                                    {Number(
                                                        movement.quantity,
                                                    ).toLocaleString(
                                                        'en-IN',
                                                    )}{' '}
                                                    {movement.unitCode}
                                                </p>
                                                <p className="text-xs text-muted-foreground">
                                                    {new Intl.DateTimeFormat(
                                                        'en-IN',
                                                        {
                                                            dateStyle: 'medium',
                                                            timeStyle: 'short',
                                                        },
                                                    ).format(
                                                        new Date(
                                                            movement.occurredAt,
                                                        ),
                                                    )}
                                                </p>
                                            </div>
                                        ))}
                                </div>
                            ) : (
                                <div className="p-8 text-center text-sm text-muted-foreground">
                                    No movements posted yet.
                                </div>
                            )}
                        </CardContent>
                    </Card>
                    <Card id="barcodes" className="scroll-mt-6 shadow-none">
                        <CardHeader>
                            <CardTitle className="flex items-center gap-2">
                                <Barcode className="size-5 text-emerald-700" />{' '}
                                Barcode controls
                            </CardTitle>
                            <CardDescription>
                                Disposable tokens remain evidence after their
                                physical sticker is destroyed.
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3 text-sm">
                            <div className="rounded-xl border bg-muted/30 p-3">
                                <p className="font-medium">Single-use tokens</p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Duplicate scans and offline retries cannot
                                    post consumption twice.
                                </p>
                            </div>
                            <div className="rounded-xl border bg-muted/30 p-3">
                                <p className="font-medium">
                                    Permanent asset tags
                                </p>
                                <p className="mt-1 text-xs text-muted-foreground">
                                    Equipment barcodes will track custody,
                                    condition, maintenance, and calibration.
                                </p>
                            </div>
                            {permissions.lookupBarcode && (
                                <Button variant="outline" className="w-full">
                                    <Barcode /> Scanner workspace next
                                </Button>
                            )}
                        </CardContent>
                    </Card>
                </div>
                {products.meta.lastPage > 1 && (
                    <div className="flex items-center justify-between">
                        <p className="text-xs text-muted-foreground">
                            Page {products.meta.currentPage} of{' '}
                            {products.meta.lastPage}
                        </p>
                        <div className="flex gap-2">
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={href(
                                        Math.max(
                                            1,
                                            products.meta.currentPage - 1,
                                        ),
                                    )}
                                >
                                    <ChevronLeft /> Previous
                                </Link>
                            </Button>
                            <Button asChild variant="outline" size="sm">
                                <Link
                                    href={href(
                                        Math.min(
                                            products.meta.lastPage,
                                            products.meta.currentPage + 1,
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

InventoryIndex.layout = {
    breadcrumbs: [{ title: 'Stock & expiry', href: '/inventory' }],
};
