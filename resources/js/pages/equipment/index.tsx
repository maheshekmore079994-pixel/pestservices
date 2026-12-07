import { Form, Head, Link, router } from '@inertiajs/react';
import {
    ArchiveRestore,
    Barcode,
    CalendarClock,
    ChevronLeft,
    ChevronRight,
    CircleCheck,
    ClipboardCheck,
    History,
    MoreHorizontal,
    Pencil,
    Plus,
    ScanLine,
    Search,
    ShieldAlert,
    UserRound,
    Wrench,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { Spinner } from '@/components/ui/spinner';

type Branch = { id: string; code: string; name: string };
type Location = {
    id: string;
    branch_id?: string;
    branchId?: string;
    code: string;
    name: string;
    type: string;
};
type Staff = {
    id: number;
    name: string;
    branchIds: string[];
};
type CustodyEvent = {
    id: string;
    type: string;
    conditionBefore: string;
    conditionAfter: string;
    fromCustodian: string | null;
    toCustodian: string | null;
    fromLocation: string | null;
    toLocation: string | null;
    actor: string;
    reason: string;
    reversalOfId: string | null;
    occurredAt: string | null;
    deviceCapturedAt: string | null;
};
type ServiceEvent = {
    id: string;
    type: string;
    performedAt: string | null;
    provider: string | null;
    referenceNumber: string | null;
    costMinor: number | null;
    currency: string;
    conditionBefore: string;
    conditionAfter: string;
    nextDueOn: string | null;
    actor: string;
    reason: string;
};
type Asset = {
    id: string;
    assetCode: string;
    name: string;
    category: string;
    manufacturer: string | null;
    modelNumber: string | null;
    serialNumber: string | null;
    purchasedOn: string | null;
    warrantyExpiresOn: string | null;
    status: string;
    condition: string;
    maintenanceDueOn: string | null;
    calibrationDueOn: string | null;
    notes: string | null;
    branch: Branch | null;
    location: Location | null;
    custodian: { id: number; name: string } | null;
    updatedAt: string | null;
};
type SelectedAsset = Asset & {
    custodyEvents: CustodyEvent[];
    serviceEvents: ServiceEvent[];
};
type Props = {
    assets: {
        data: Asset[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    selectedAsset: SelectedAsset | null;
    summary: {
        total: number;
        assigned: number;
        maintenance: number;
        missing: number;
        dueSoon: number;
    };
    filters: {
        search: string;
        status: string;
        condition: string;
        branchId: string;
        attention: string;
    };
    options: {
        branches: Branch[];
        locations: Location[];
        staff: Staff[];
        conditions: string[];
        serviceTypes: string[];
    };
    permissions: {
        create: boolean;
        update: boolean;
        assign: boolean;
        maintain: boolean;
        viewCost: boolean;
        correct: boolean;
    };
};

function uuid(): string {
    return crypto.randomUUID();
}

type CommandAttempt = {
    idempotencyKey: string;
    capturedAt: string;
};

function newCommandAttempt(): CommandAttempt {
    return {
        idempotencyKey: uuid(),
        capturedAt: new Date().toISOString(),
    };
}

function tone(value: string): string {
    if (['available', 'good', 'recovered'].includes(value))
        return 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300';
    if (['assigned', 'fair'].includes(value))
        return 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300';
    if (['maintenance', 'damaged'].includes(value))
        return 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300';
    if (['missing', 'unserviceable'].includes(value))
        return 'border-red-200 bg-red-50 text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-300';
    return '';
}

function readable(value: string): string {
    return value.replaceAll('_', ' ');
}

function formattedDate(value: string | null): string {
    if (!value) return 'Not set';
    return new Intl.DateTimeFormat('en-IN', { dateStyle: 'medium' }).format(
        new Date(value),
    );
}

function isDue(value: string | null): boolean {
    if (!value) return false;
    const threshold = new Date();
    threshold.setDate(threshold.getDate() + 30);
    return new Date(value) <= threshold;
}

function AssetDialog({
    asset,
    options,
    children,
}: {
    asset?: Asset;
    options: Props['options'];
    children: React.ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [branchId, setBranchId] = useState(asset?.branch?.id ?? '');
    const [locationId, setLocationId] = useState('');
    const commandAttempt = useRef(newCommandAttempt());
    const editing = asset !== undefined;
    const locations = options.locations.filter(
        (item) => (item.branch_id ?? item.branchId) === branchId,
    );

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen && !open) {
            commandAttempt.current = newCommandAttempt();
            setBranchId(asset?.branch?.id ?? '');
            setLocationId('');
        }

        setOpen(nextOpen);
    };

    const selectBranch = (nextBranchId: string) => {
        setBranchId(nextBranchId);
        setLocationId('');
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-3xl">
                <DialogHeader>
                    <DialogTitle>
                        {editing
                            ? `Edit ${asset.assetCode}`
                            : 'Register equipment'}
                    </DialogTitle>
                    <DialogDescription>
                        Identity details remain editable; custody and condition
                        change only through ledger transitions.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={editing ? `/equipment/${asset.id}` : '/equipment'}
                    method={editing ? 'patch' : 'post'}
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-5"
                >
                    {({ errors, processing }) => (
                        <>
                            {!editing && (
                                <input
                                    type="hidden"
                                    name="idempotency_key"
                                    value={
                                        commandAttempt.current.idempotencyKey
                                    }
                                />
                            )}
                            {!editing && (
                                <div className="grid gap-4 sm:grid-cols-2">
                                    <div className="grid gap-2">
                                        <Label>Responsible branch</Label>
                                        <Select
                                            name="branch_id"
                                            value={branchId}
                                            onValueChange={selectBranch}
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue placeholder="Choose branch" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {options.branches.map(
                                                    (branch) => (
                                                        <SelectItem
                                                            key={branch.id}
                                                            value={branch.id}
                                                        >
                                                            {branch.code} ·{' '}
                                                            {branch.name}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.branch_id}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label>Initial verified location</Label>
                                        <Select
                                            name="stock_location_id"
                                            value={locationId}
                                            onValueChange={setLocationId}
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue placeholder="Choose store or vehicle" />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {locations.map((location) => (
                                                    <SelectItem
                                                        key={location.id}
                                                        value={location.id}
                                                    >
                                                        {location.code} ·{' '}
                                                        {location.name}
                                                    </SelectItem>
                                                ))}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.stock_location_id}
                                        />
                                    </div>
                                </div>
                            )}
                            <div className="grid gap-4 sm:grid-cols-[160px_minmax(0,1fr)]">
                                <div className="grid gap-2">
                                    <Label>Permanent asset tag</Label>
                                    <Input
                                        name="asset_code"
                                        required={!editing}
                                        disabled={editing}
                                        defaultValue={asset?.assetCode}
                                        placeholder="EQ-0001"
                                        className="font-mono uppercase"
                                    />
                                    {editing && (
                                        <p className="text-xs text-muted-foreground">
                                            Permanent after registration
                                        </p>
                                    )}
                                    <InputError message={errors.asset_code} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Equipment name</Label>
                                    <Input
                                        name="name"
                                        required
                                        defaultValue={asset?.name}
                                        placeholder="Compression sprayer"
                                    />
                                    <InputError message={errors.name} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label>Category</Label>
                                    <Input
                                        name="category"
                                        required
                                        defaultValue={asset?.category}
                                        placeholder="Sprayer"
                                    />
                                    <InputError message={errors.category} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Manufacturer</Label>
                                    <Input
                                        name="manufacturer"
                                        defaultValue={asset?.manufacturer ?? ''}
                                    />
                                    <InputError message={errors.manufacturer} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Model</Label>
                                    <Input
                                        name="model_number"
                                        defaultValue={asset?.modelNumber ?? ''}
                                    />
                                    <InputError message={errors.model_number} />
                                </div>
                            </div>
                            <div className="grid gap-4 sm:grid-cols-3">
                                <div className="grid gap-2">
                                    <Label>Serial number</Label>
                                    <Input
                                        name="serial_number"
                                        defaultValue={asset?.serialNumber ?? ''}
                                    />
                                    <InputError
                                        message={errors.serial_number}
                                    />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Purchased on</Label>
                                    <Input
                                        name="purchased_on"
                                        type="date"
                                        defaultValue={asset?.purchasedOn ?? ''}
                                    />
                                    <InputError message={errors.purchased_on} />
                                </div>
                                <div className="grid gap-2">
                                    <Label>Warranty expires</Label>
                                    <Input
                                        name="warranty_expires_on"
                                        type="date"
                                        defaultValue={
                                            asset?.warrantyExpiresOn ?? ''
                                        }
                                    />
                                    <InputError
                                        message={errors.warranty_expires_on}
                                    />
                                </div>
                            </div>
                            {!editing && (
                                <div className="grid gap-4 sm:grid-cols-3">
                                    <div className="grid gap-2">
                                        <Label>Initial condition</Label>
                                        <Select
                                            name="condition"
                                            defaultValue="good"
                                        >
                                            <SelectTrigger className="w-full">
                                                <SelectValue />
                                            </SelectTrigger>
                                            <SelectContent>
                                                {options.conditions.map(
                                                    (item) => (
                                                        <SelectItem
                                                            key={item}
                                                            value={item}
                                                        >
                                                            {readable(item)}
                                                        </SelectItem>
                                                    ),
                                                )}
                                            </SelectContent>
                                        </Select>
                                        <InputError
                                            message={errors.condition}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label>Maintenance due</Label>
                                        <Input
                                            name="maintenance_due_on"
                                            type="date"
                                        />
                                        <InputError
                                            message={errors.maintenance_due_on}
                                        />
                                    </div>
                                    <div className="grid gap-2">
                                        <Label>Calibration due</Label>
                                        <Input
                                            name="calibration_due_on"
                                            type="date"
                                        />
                                        <InputError
                                            message={errors.calibration_due_on}
                                        />
                                    </div>
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label>Office notes</Label>
                                <textarea
                                    name="notes"
                                    defaultValue={asset?.notes ?? ''}
                                    rows={3}
                                    placeholder="Accessories, warranty notes, or handling instructions"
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
                                    disabled={
                                        processing ||
                                        (!editing && (!branchId || !locationId))
                                    }
                                >
                                    {processing && <Spinner />}
                                    {editing
                                        ? 'Save details'
                                        : 'Register asset'}
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

const transitions: Record<string, { value: string; label: string }[]> = {
    available: [
        { value: 'assigned', label: 'Assign to staff' },
        { value: 'maintenance_started', label: 'Start maintenance' },
        { value: 'missing_reported', label: 'Report missing' },
    ],
    assigned: [
        { value: 'transferred', label: 'Transfer custody' },
        { value: 'returned', label: 'Return to location' },
        { value: 'maintenance_started', label: 'Start maintenance' },
        { value: 'missing_reported', label: 'Report missing' },
    ],
    maintenance: [
        { value: 'maintenance_completed', label: 'Complete maintenance' },
        { value: 'missing_reported', label: 'Report missing' },
    ],
    missing: [{ value: 'recovered', label: 'Record recovery' }],
};

function permittedTransitions(
    status: string,
    permissions: Props['permissions'],
) {
    return (transitions[status] ?? []).filter((item) =>
        item.value.startsWith('maintenance_')
            ? permissions.maintain
            : permissions.assign,
    );
}

function TransitionDialog({
    asset,
    options,
    permissions,
    children,
}: {
    asset: Asset;
    options: Props['options'];
    permissions: Props['permissions'];
    children: React.ReactNode;
}) {
    const available = permittedTransitions(asset.status, permissions);
    const [open, setOpen] = useState(false);
    const [eventType, setEventType] = useState(available[0]?.value ?? '');
    const commandAttempt = useRef(newCommandAttempt());
    const locations = options.locations.filter(
        (item) => (item.branch_id ?? item.branchId) === asset.branch?.id,
    );
    const staff = options.staff.filter((member) =>
        asset.branch ? member.branchIds.includes(asset.branch.id) : false,
    );
    const needsUser = ['assigned', 'transferred'].includes(eventType);
    const needsLocation = [
        'returned',
        'maintenance_started',
        'maintenance_completed',
        'recovered',
    ].includes(eventType);
    const completion = eventType === 'maintenance_completed';

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen && !open) {
            commandAttempt.current = newCommandAttempt();
            setEventType(available[0]?.value ?? '');
        }

        setOpen(nextOpen);
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>{children}</DialogTrigger>
            <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-xl">
                <DialogHeader>
                    <DialogTitle>Record equipment transition</DialogTitle>
                    <DialogDescription>
                        {asset.assetCode} · {asset.name}. The current projection
                        is locked and the evidence entry cannot be edited later.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={`/equipment/${asset.id}/transitions`}
                    method="post"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={commandAttempt.current.idempotencyKey}
                            />
                            <input
                                type="hidden"
                                name="device_captured_at"
                                value={commandAttempt.current.capturedAt}
                            />
                            {completion && (
                                <input
                                    type="hidden"
                                    name="performed_at"
                                    value={commandAttempt.current.capturedAt}
                                />
                            )}
                            <div className="grid gap-2">
                                <Label>Action</Label>
                                <Select
                                    name="event_type"
                                    value={eventType}
                                    onValueChange={setEventType}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {available.map((item) => (
                                            <SelectItem
                                                key={item.value}
                                                value={item.value}
                                            >
                                                {item.label}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.event_type} />
                            </div>
                            {needsUser && (
                                <div className="grid gap-2">
                                    <Label>Destination custodian</Label>
                                    <Select name="to_custodian_user_id">
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Choose active staff" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {staff.map((member) => (
                                                <SelectItem
                                                    key={member.id}
                                                    value={String(member.id)}
                                                >
                                                    {member.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.to_custodian_user_id}
                                    />
                                </div>
                            )}
                            {needsLocation && (
                                <div className="grid gap-2">
                                    <Label>Verified destination location</Label>
                                    <Select name="to_stock_location_id">
                                        <SelectTrigger className="w-full">
                                            <SelectValue placeholder="Choose location" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            {locations.map((location) => (
                                                <SelectItem
                                                    key={location.id}
                                                    value={location.id}
                                                >
                                                    {location.code} ·{' '}
                                                    {location.name}
                                                </SelectItem>
                                            ))}
                                        </SelectContent>
                                    </Select>
                                    <InputError
                                        message={errors.to_stock_location_id}
                                    />
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label>Condition after action</Label>
                                <Select
                                    name="condition_after"
                                    defaultValue={asset.condition}
                                >
                                    <SelectTrigger className="w-full">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {options.conditions.map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {readable(item)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <InputError message={errors.condition_after} />
                            </div>
                            {completion && (
                                <div className="grid gap-4 rounded-xl border bg-muted/20 p-4">
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label>Service type</Label>
                                            <Select
                                                name="service_type"
                                                defaultValue="maintenance"
                                            >
                                                <SelectTrigger className="w-full">
                                                    <SelectValue />
                                                </SelectTrigger>
                                                <SelectContent>
                                                    {options.serviceTypes.map(
                                                        (item) => (
                                                            <SelectItem
                                                                key={item}
                                                                value={item}
                                                            >
                                                                {readable(item)}
                                                            </SelectItem>
                                                        ),
                                                    )}
                                                </SelectContent>
                                            </Select>
                                            <InputError
                                                message={errors.service_type}
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label>Provider</Label>
                                            <Input
                                                name="provider"
                                                placeholder="Internal / vendor"
                                            />
                                            <InputError
                                                message={errors.provider}
                                            />
                                        </div>
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <div className="grid gap-2">
                                            <Label>
                                                Reference / certificate
                                            </Label>
                                            <Input name="reference_number" />
                                            <InputError
                                                message={
                                                    errors.reference_number
                                                }
                                            />
                                        </div>
                                        <div className="grid gap-2">
                                            <Label>Next maintenance due</Label>
                                            <Input
                                                name="maintenance_due_on"
                                                type="date"
                                                required
                                            />
                                            <InputError
                                                message={
                                                    errors.maintenance_due_on
                                                }
                                            />
                                        </div>
                                    </div>
                                    <div className="grid gap-2 sm:max-w-[calc(50%-0.5rem)]">
                                        <Label>Calibration due</Label>
                                        <Input
                                            name="calibration_due_on"
                                            type="date"
                                        />
                                        <InputError
                                            message={errors.calibration_due_on}
                                        />
                                    </div>
                                </div>
                            )}
                            <div className="grid gap-2">
                                <Label>Reason and evidence note</Label>
                                <textarea
                                    name="reason"
                                    required
                                    rows={3}
                                    placeholder="Why this action occurred and any relevant condition findings"
                                    className="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                />
                                <InputError message={errors.reason} />
                                <InputError message={errors.transition} />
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
                                    disabled={
                                        processing || available.length === 0
                                    }
                                >
                                    {processing && <Spinner />}
                                    Record transition
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

function CorrectionDialog({
    asset,
    event,
}: {
    asset: Asset;
    event: CustodyEvent;
}) {
    const [open, setOpen] = useState(false);
    const commandAttempt = useRef(newCommandAttempt());

    const handleOpenChange = (nextOpen: boolean) => {
        if (nextOpen && !open) {
            commandAttempt.current = newCommandAttempt();
        }

        setOpen(nextOpen);
    };

    return (
        <Dialog open={open} onOpenChange={handleOpenChange}>
            <DialogTrigger asChild>
                <Button variant="outline" size="sm">
                    <ArchiveRestore /> Correct latest
                </Button>
            </DialogTrigger>
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Correct latest custody entry?</DialogTitle>
                    <DialogDescription>
                        This appends a linked correction for {asset.assetCode}.
                        The original {readable(event.type)} evidence remains.
                    </DialogDescription>
                </DialogHeader>
                <Form
                    action={`/equipment/${asset.id}/corrections`}
                    method="post"
                    disableWhileProcessing
                    onSuccess={() => setOpen(false)}
                    className="grid gap-4"
                >
                    {({ errors, processing }) => (
                        <>
                            <input
                                type="hidden"
                                name="reversal_of_id"
                                value={event.id}
                            />
                            <input
                                type="hidden"
                                name="idempotency_key"
                                value={commandAttempt.current.idempotencyKey}
                            />
                            <input
                                type="hidden"
                                name="device_captured_at"
                                value={commandAttempt.current.capturedAt}
                            />
                            <div className="grid gap-2">
                                <Label>Correction reason</Label>
                                <textarea
                                    name="reason"
                                    rows={4}
                                    required
                                    placeholder="Explain the data-entry error and why the previous projection must be restored"
                                    className="min-h-20 w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50"
                                />
                                <InputError message={errors.reason} />
                                <InputError message={errors.correction} />
                            </div>
                            <DialogFooter>
                                <Button type="submit" disabled={processing}>
                                    {processing && <Spinner />}
                                    Append correction
                                </Button>
                            </DialogFooter>
                        </>
                    )}
                </Form>
            </DialogContent>
        </Dialog>
    );
}

export default function EquipmentIndex({
    assets,
    selectedAsset,
    summary,
    filters,
    options,
    permissions,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [condition, setCondition] = useState(filters.condition);
    const [branchId, setBranchId] = useState(filters.branchId);
    const [attention, setAttention] = useState(filters.attention);
    const [detailOpen, setDetailOpen] = useState(selectedAsset !== null);
    const query = useMemo(
        () => ({
            search,
            status,
            condition,
            branch_id: branchId,
            attention,
        }),
        [attention, branchId, condition, search, status],
    );

    const apply = (event: React.FormEvent) => {
        event.preventDefault();
        router.get('/equipment', query, { preserveState: true, replace: true });
    };
    const pageHref = (page: number) =>
        `/equipment?${new URLSearchParams({
            ...query,
            page: String(page),
        }).toString()}`;
    const openAsset = (asset: Asset) => {
        router.get(
            '/equipment',
            { ...query, selected: asset.id },
            {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: ['selectedAsset'],
                onSuccess: () => setDetailOpen(true),
            },
        );
    };
    const closeAsset = () => {
        setDetailOpen(false);
        router.get('/equipment', query, {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['selectedAsset'],
        });
    };
    const latestEvent = selectedAsset?.custodyEvents[0];
    const canCorrectLatest =
        permissions.correct &&
        latestEvent &&
        !['registered', 'correction', 'maintenance_completed'].includes(
            latestEvent.type,
        );

    return (
        <>
            <Head title="Equipment" />
            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="flex flex-col gap-4 rounded-2xl border bg-card p-5 shadow-sm md:flex-row md:items-center md:justify-between md:p-6">
                    <div>
                        <p className="text-xs font-semibold tracking-[.15em] text-emerald-700 uppercase">
                            Permanent asset control
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                            Equipment register
                        </h1>
                        <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                            Know where every reusable asset is, who holds it,
                            its condition, and the evidence behind each change.
                        </p>
                    </div>
                    {permissions.create && (
                        <AssetDialog options={options}>
                            <Button className="bg-emerald-700 hover:bg-emerald-800">
                                <Plus /> Register equipment
                            </Button>
                        </AssetDialog>
                    )}
                </section>

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    {[
                        {
                            label: 'Total assets',
                            value: summary.total,
                            icon: Wrench,
                        },
                        {
                            label: 'With staff',
                            value: summary.assigned,
                            icon: UserRound,
                        },
                        {
                            label: 'In maintenance',
                            value: summary.maintenance,
                            icon: ClipboardCheck,
                        },
                        {
                            label: 'Missing',
                            value: summary.missing,
                            icon: ShieldAlert,
                        },
                        {
                            label: 'Due ≤30 days',
                            value: summary.dueSoon,
                            icon: CalendarClock,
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
                                <CardTitle>Asset custody</CardTitle>
                                <CardDescription>
                                    {assets.meta.from ?? 0}–
                                    {assets.meta.to ?? 0} of {assets.meta.total}{' '}
                                    scoped assets
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={apply}
                                className="flex w-full flex-wrap gap-2 xl:max-w-5xl"
                            >
                                <div className="relative min-w-52 flex-1">
                                    <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                    <Input
                                        value={search}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                        className="pl-9"
                                        placeholder="Scan tag, serial, equipment..."
                                        aria-label="Search or scan equipment"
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
                                        {[
                                            'all',
                                            'available',
                                            'assigned',
                                            'maintenance',
                                            'missing',
                                        ].map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {item === 'all'
                                                    ? 'All statuses'
                                                    : readable(item)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={condition}
                                    onValueChange={setCondition}
                                >
                                    <SelectTrigger className="w-36">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All conditions
                                        </SelectItem>
                                        {options.conditions.map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {readable(item)}
                                            </SelectItem>
                                        ))}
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
                                <Select
                                    value={attention}
                                    onValueChange={setAttention}
                                >
                                    <SelectTrigger className="w-40">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All attention
                                        </SelectItem>
                                        <SelectItem value="due">
                                            Due soon
                                        </SelectItem>
                                        <SelectItem value="missing">
                                            Missing
                                        </SelectItem>
                                        <SelectItem value="condition">
                                            Poor condition
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Filter
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {assets.data.length === 0 ? (
                            <div className="flex min-h-72 flex-col items-center justify-center px-6 text-center">
                                <ScanLine className="mb-3 size-10 text-emerald-700" />
                                <p className="font-medium">
                                    No matching equipment
                                </p>
                                <p className="mt-1 max-w-md text-sm text-muted-foreground">
                                    Register the permanent asset tag, or adjust
                                    the filters to inspect another custody
                                    state.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y">
                                {assets.data.map((asset) => (
                                    <div
                                        key={asset.id}
                                        role="button"
                                        tabIndex={0}
                                        onClick={() => openAsset(asset)}
                                        onKeyDown={(event) => {
                                            if (event.key === 'Enter')
                                                openAsset(asset);
                                        }}
                                        className="grid cursor-pointer gap-3 p-4 text-left transition-colors hover:bg-muted/40 focus-visible:bg-muted/40 focus-visible:outline-none lg:grid-cols-[160px_minmax(220px,1fr)_150px_minmax(180px,.8fr)_190px_44px] lg:items-center"
                                    >
                                        <div>
                                            <p className="font-mono text-xs font-semibold text-emerald-700">
                                                {asset.assetCode}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {asset.serialNumber ??
                                                    'No serial'}
                                            </p>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {asset.name}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground capitalize">
                                                {asset.category} ·{' '}
                                                {asset.manufacturer ??
                                                    'Maker not set'}
                                            </p>
                                        </div>
                                        <div className="flex flex-wrap gap-1.5">
                                            <Badge
                                                variant="outline"
                                                className={tone(asset.status)}
                                            >
                                                {readable(asset.status)}
                                            </Badge>
                                            <Badge
                                                variant="outline"
                                                className={tone(
                                                    asset.condition,
                                                )}
                                            >
                                                {readable(asset.condition)}
                                            </Badge>
                                        </div>
                                        <div className="min-w-0 text-xs">
                                            <p className="truncate font-medium">
                                                {asset.custodian?.name ??
                                                    asset.location?.name ??
                                                    'No verified custody'}
                                            </p>
                                            <p className="mt-1 truncate text-muted-foreground">
                                                {asset.branch?.code ??
                                                    'No branch'}
                                            </p>
                                        </div>
                                        <div className="text-xs">
                                            <p
                                                className={
                                                    isDue(
                                                        asset.maintenanceDueOn,
                                                    )
                                                        ? 'font-medium text-amber-700'
                                                        : ''
                                                }
                                            >
                                                Maint.{' '}
                                                {formattedDate(
                                                    asset.maintenanceDueOn,
                                                )}
                                            </p>
                                            <p
                                                className={`mt-1 ${isDue(asset.calibrationDueOn) ? 'font-medium text-amber-700' : 'text-muted-foreground'}`}
                                            >
                                                Cal.{' '}
                                                {formattedDate(
                                                    asset.calibrationDueOn,
                                                )}
                                            </p>
                                        </div>
                                        <DropdownMenu>
                                            <DropdownMenuTrigger asChild>
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    title={`Actions for ${asset.assetCode}`}
                                                    aria-label={`Actions for ${asset.assetCode}`}
                                                    onClick={(event) =>
                                                        event.stopPropagation()
                                                    }
                                                >
                                                    <MoreHorizontal />
                                                </Button>
                                            </DropdownMenuTrigger>
                                            <DropdownMenuContent align="end">
                                                <DropdownMenuItem
                                                    onClick={() =>
                                                        openAsset(asset)
                                                    }
                                                >
                                                    <History /> View evidence
                                                </DropdownMenuItem>
                                                {permissions.update && (
                                                    <AssetDialog
                                                        asset={asset}
                                                        options={options}
                                                    >
                                                        <DropdownMenuItem
                                                            onSelect={(event) =>
                                                                event.preventDefault()
                                                            }
                                                        >
                                                            <Pencil /> Edit
                                                            details
                                                        </DropdownMenuItem>
                                                    </AssetDialog>
                                                )}
                                            </DropdownMenuContent>
                                        </DropdownMenu>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {assets.meta.lastPage > 1 && (
                    <div className="flex items-center justify-between">
                        <p className="text-xs text-muted-foreground">
                            Page {assets.meta.currentPage} of{' '}
                            {assets.meta.lastPage}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={assets.meta.currentPage === 1}
                            >
                                <Link
                                    href={pageHref(
                                        Math.max(
                                            1,
                                            assets.meta.currentPage - 1,
                                        ),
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
                                    assets.meta.currentPage ===
                                    assets.meta.lastPage
                                }
                            >
                                <Link
                                    href={pageHref(
                                        Math.min(
                                            assets.meta.lastPage,
                                            assets.meta.currentPage + 1,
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

            <Sheet
                open={detailOpen && selectedAsset !== null}
                onOpenChange={(open) => !open && closeAsset()}
            >
                <SheetContent className="w-full overflow-y-auto sm:max-w-2xl">
                    {selectedAsset && (
                        <>
                            <SheetHeader className="border-b p-5 pr-12">
                                <div className="flex flex-wrap items-center gap-2">
                                    <SheetTitle>
                                        {selectedAsset.name}
                                    </SheetTitle>
                                    <Badge
                                        variant="outline"
                                        className={tone(selectedAsset.status)}
                                    >
                                        {readable(selectedAsset.status)}
                                    </Badge>
                                    <Badge
                                        variant="outline"
                                        className={tone(
                                            selectedAsset.condition,
                                        )}
                                    >
                                        {readable(selectedAsset.condition)}
                                    </Badge>
                                </div>
                                <SheetDescription className="font-mono">
                                    {selectedAsset.assetCode} ·{' '}
                                    {selectedAsset.serialNumber ??
                                        'No serial number'}
                                </SheetDescription>
                            </SheetHeader>
                            <div className="grid gap-6 p-5">
                                <div className="flex flex-wrap gap-2">
                                    {permittedTransitions(
                                        selectedAsset.status,
                                        permissions,
                                    ).length > 0 && (
                                        <TransitionDialog
                                            asset={selectedAsset}
                                            options={options}
                                            permissions={permissions}
                                        >
                                            <Button size="sm">
                                                <ScanLine /> Record action
                                            </Button>
                                        </TransitionDialog>
                                    )}
                                    {permissions.update && (
                                        <AssetDialog
                                            asset={selectedAsset}
                                            options={options}
                                        >
                                            <Button variant="outline" size="sm">
                                                <Pencil /> Edit details
                                            </Button>
                                        </AssetDialog>
                                    )}
                                    {canCorrectLatest && latestEvent && (
                                        <CorrectionDialog
                                            asset={selectedAsset}
                                            event={latestEvent}
                                        />
                                    )}
                                </div>

                                <section>
                                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Current custody
                                    </h3>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        {[
                                            [
                                                'Branch',
                                                selectedAsset.branch
                                                    ? `${selectedAsset.branch.code} · ${selectedAsset.branch.name}`
                                                    : 'Not assigned',
                                            ],
                                            [
                                                'Custodian',
                                                selectedAsset.custodian?.name ??
                                                    'Office custody',
                                            ],
                                            [
                                                'Location',
                                                selectedAsset.location
                                                    ? `${selectedAsset.location.code} · ${selectedAsset.location.name}`
                                                    : 'With staff / missing',
                                            ],
                                            [
                                                'Category',
                                                readable(
                                                    selectedAsset.category,
                                                ),
                                            ],
                                        ].map(([label, value]) => (
                                            <div
                                                key={label}
                                                className="rounded-xl border p-3"
                                            >
                                                <p className="text-xs text-muted-foreground">
                                                    {label}
                                                </p>
                                                <p className="mt-1 font-medium">
                                                    {value}
                                                </p>
                                            </div>
                                        ))}
                                    </div>
                                </section>

                                <section>
                                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Lifecycle
                                    </h3>
                                    <div className="grid gap-3 sm:grid-cols-2">
                                        <div className="rounded-xl border p-3">
                                            <p className="text-xs text-muted-foreground">
                                                Manufacturer / model
                                            </p>
                                            <p className="mt-1 font-medium">
                                                {[
                                                    selectedAsset.manufacturer,
                                                    selectedAsset.modelNumber,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ') ||
                                                    'Not recorded'}
                                            </p>
                                        </div>
                                        <div className="rounded-xl border p-3">
                                            <p className="text-xs text-muted-foreground">
                                                Purchase / warranty
                                            </p>
                                            <p className="mt-1 font-medium">
                                                {formattedDate(
                                                    selectedAsset.purchasedOn,
                                                )}{' '}
                                                ·{' '}
                                                {formattedDate(
                                                    selectedAsset.warrantyExpiresOn,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-xl border p-3">
                                            <p className="text-xs text-muted-foreground">
                                                Maintenance due
                                            </p>
                                            <p
                                                className={`mt-1 font-medium ${isDue(selectedAsset.maintenanceDueOn) ? 'text-amber-700' : ''}`}
                                            >
                                                {formattedDate(
                                                    selectedAsset.maintenanceDueOn,
                                                )}
                                            </p>
                                        </div>
                                        <div className="rounded-xl border p-3">
                                            <p className="text-xs text-muted-foreground">
                                                Calibration due
                                            </p>
                                            <p
                                                className={`mt-1 font-medium ${isDue(selectedAsset.calibrationDueOn) ? 'text-amber-700' : ''}`}
                                            >
                                                {formattedDate(
                                                    selectedAsset.calibrationDueOn,
                                                )}
                                            </p>
                                        </div>
                                    </div>
                                    {selectedAsset.notes && (
                                        <p className="mt-3 rounded-xl border bg-muted/20 p-3 text-sm whitespace-pre-wrap">
                                            {selectedAsset.notes}
                                        </p>
                                    )}
                                </section>

                                <section>
                                    <div className="mb-3 flex items-center justify-between">
                                        <h3 className="text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                            Custody evidence
                                        </h3>
                                        <Badge variant="outline">
                                            <Barcode /> Permanent tag
                                        </Badge>
                                    </div>
                                    <div className="space-y-3">
                                        {selectedAsset.custodyEvents.map(
                                            (event) => (
                                                <div
                                                    key={event.id}
                                                    className="relative rounded-xl border p-4 pl-11"
                                                >
                                                    <div className="absolute top-4 left-4 flex size-6 items-center justify-center rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300">
                                                        {event.type ===
                                                        'correction' ? (
                                                            <ArchiveRestore className="size-3.5" />
                                                        ) : (
                                                            <CircleCheck className="size-3.5" />
                                                        )}
                                                    </div>
                                                    <div className="flex flex-wrap items-start justify-between gap-2">
                                                        <div>
                                                            <p className="text-sm font-semibold capitalize">
                                                                {readable(
                                                                    event.type,
                                                                )}
                                                            </p>
                                                            <p className="mt-1 text-xs text-muted-foreground">
                                                                {event.fromCustodian ??
                                                                    event.fromLocation ??
                                                                    'Registration'}{' '}
                                                                →{' '}
                                                                {event.toCustodian ??
                                                                    event.toLocation ??
                                                                    'No active custody'}
                                                            </p>
                                                        </div>
                                                        <p className="text-[11px] text-muted-foreground">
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
                                                    <p className="mt-2 text-sm">
                                                        {event.reason}
                                                    </p>
                                                    <p className="mt-2 text-[11px] text-muted-foreground">
                                                        {event.actor} ·{' '}
                                                        {event.conditionBefore}{' '}
                                                        → {event.conditionAfter}
                                                        {event.reversalOfId
                                                            ? ' · linked correction'
                                                            : ''}
                                                    </p>
                                                </div>
                                            ),
                                        )}
                                    </div>
                                </section>

                                <section>
                                    <h3 className="mb-3 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Service and calibration evidence
                                    </h3>
                                    {selectedAsset.serviceEvents.length ? (
                                        <div className="space-y-3">
                                            {selectedAsset.serviceEvents.map(
                                                (event) => (
                                                    <div
                                                        key={event.id}
                                                        className="rounded-xl border p-4"
                                                    >
                                                        <div className="flex flex-wrap justify-between gap-2">
                                                            <p className="text-sm font-semibold capitalize">
                                                                {readable(
                                                                    event.type,
                                                                )}
                                                            </p>
                                                            <p className="text-xs text-muted-foreground">
                                                                {formattedDate(
                                                                    event.performedAt,
                                                                )}
                                                            </p>
                                                        </div>
                                                        <p className="mt-2 text-sm">
                                                            {event.reason}
                                                        </p>
                                                        <p className="mt-2 text-xs text-muted-foreground">
                                                            {event.provider ??
                                                                'Internal'}{' '}
                                                            ·{' '}
                                                            {event.referenceNumber ??
                                                                'No reference'}{' '}
                                                            · next{' '}
                                                            {formattedDate(
                                                                event.nextDueOn,
                                                            )}
                                                        </p>
                                                    </div>
                                                ),
                                            )}
                                        </div>
                                    ) : (
                                        <div className="rounded-xl border border-dashed p-5 text-sm text-muted-foreground">
                                            No completed maintenance or
                                            calibration evidence yet.
                                        </div>
                                    )}
                                </section>
                            </div>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

EquipmentIndex.layout = {
    breadcrumbs: [{ title: 'Equipment', href: '/equipment' }],
};
