import { Head, Link, router, usePage } from '@inertiajs/react';
import {
    AlertTriangle,
    Boxes,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    ClipboardCheck,
    PackageCheck,
    Plus,
    Search,
    ShieldCheck,
    Undo2,
} from 'lucide-react';
import { useMemo, useRef, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useTranslation } from '@/lib/i18n';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';

type Option = {
    id: string;
    name: string;
    code?: string;
    branchId?: string;
    custodianUserId?: number | null;
};
type EventRow = {
    id: string;
    type: string;
    quantity: string;
    unitCode: string;
    reason: string;
    actor: string;
    occurredAt: string | null;
    resolved: boolean;
    effective: boolean;
    correctionOfId: string | null;
    correctionTargetType: string | null;
    destinationLocationId: string | null;
};
type Allocation = {
    id: string;
    status: string;
    issuedQuantity: string;
    unitCode: string;
    accountedQuantity: string;
    remainingQuantity: string;
    issuedAt: string | null;
    workOrder: {
        id: string;
        number: string;
        status: string;
        branchId?: string;
        client: { name: string; code: string };
        site: { name: string; city: string };
        technician: { id: number; name: string; active: boolean };
    };
    product: { id: string; sku: string; name: string; baseUnit: string };
    batch: { id: string; lotNumber: string; expiresOn: string | null } | null;
    sourceLocation: { id: string; code: string; name: string };
    custodyLocation: { id: string; code: string; name: string };
    barcode: { id: string; code: string; status: string } | null;
    events: EventRow[];
};
type Props = {
    allocations: {
        data: Allocation[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    filters: { search?: string; status?: string; branchId?: string };
    summary: {
        total: number;
        open: number;
        exceptions: number;
        readyToReconcile: number;
        reconciled: number;
    };
    options: {
        branches?: Option[];
        workOrders: Array<
            Option & { technician: string; technicianId?: number }
        >;
        products: Array<Option & { baseUnit: string }>;
        batches: Array<
            Option & {
                productId: string;
                lotNumber: string;
                expiresOn: string | null;
            }
        >;
        sourceLocations: Option[];
        custodyLocations: Option[];
        destinationLocations: Option[];
        barcodes: Array<Option & { productId: string }>;
    };
    permissions: {
        issue: boolean;
        recordOutcome: boolean;
        recordOutcomeTakeover: boolean;
        receiveReturn: boolean;
        approveLoss: boolean;
        approveAdjustment: boolean;
        reconcile: boolean;
        requestCorrection: boolean;
        approveCorrection: boolean;
    };
};

function useCommand() {
    const key = useRef(crypto.randomUUID());
    const busy = useRef(false);
    const [processing, setProcessing] = useState(false);
    const [error, setError] = useState<string | null>(null);
    const reset = () => {
        if (!busy.current) key.current = crypto.randomUUID();
        setError(null);
    };
    const post = (
        url: string,
        payload: Record<string, unknown>,
        done?: () => void,
    ) => {
        if (busy.current) return;
        busy.current = true;
        setProcessing(true);
        setError(null);
        router.post(
            url,
            {
                ...payload,
                idempotency_key: key.current,
                device_captured_at: new Date().toISOString(),
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    key.current = crypto.randomUUID();
                    setError(null);
                    done?.();
                },
                onError: (errors) => {
                    setError(
                        Object.values(errors).find(
                            (message): message is string =>
                                typeof message === 'string' && message !== '',
                        ) ?? 'The action could not be saved.',
                    );
                },
                onFinish: () => {
                    busy.current = false;
                    setProcessing(false);
                },
            },
        );
    };
    return { post, processing, reset, error };
}

function CommandError({ message }: { message: string | null }) {
    const { t } = useTranslation();

    if (!message) return null;

    return (
        <div
            role="alert"
            className="rounded-lg border border-destructive/40 bg-destructive/10 p-3 text-sm text-destructive"
        >
            <p className="font-semibold">{t('actionCouldNotBeSaved')}</p>
            <p className="mt-1">{message}</p>
        </div>
    );
}

function positiveDecimal(value: string) {
    const quantity = Number(value);

    return Number.isFinite(quantity) && quantity > 0;
}

function nonNegativeDecimal(value: string) {
    const quantity = Number(value);

    return Number.isFinite(quantity) && quantity >= 0;
}
function readable(value: string) {
    return value.replaceAll('_', ' ');
}
function translatedStatus(
    status: string,
    t: ReturnType<typeof useTranslation>['t'],
) {
    if (status === 'open') return t('open');
    if (status === 'reconciled') return t('reconciled');
    return readable(status);
}
function dateTime(value: string | null, locale: string) {
    return value
        ? new Intl.DateTimeFormat(locale, {
              dateStyle: 'medium',
              timeStyle: 'short',
          }).format(new Date(value))
        : 'Not recorded';
}
function tone(status: string) {
    if (status === 'reconciled')
        return 'border-emerald-200 bg-emerald-50 text-emerald-800 dark:border-emerald-900 dark:bg-emerald-950/40 dark:text-emerald-300';
    if (status === 'open')
        return 'border-sky-200 bg-sky-50 text-sky-800 dark:border-sky-900 dark:bg-sky-950/40 dark:text-sky-300';
    return 'border-amber-200 bg-amber-50 text-amber-800 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-300';
}

function IssueDialog({ options }: Pick<Props, 'options'>) {
    const { t } = useTranslation();
    const command = useCommand();
    const firstOrder = options.workOrders[0];
    const [open, setOpen] = useState(false);
    const [workOrder, setWorkOrder] = useState(firstOrder?.id ?? '');
    const [product, setProduct] = useState(options.products[0]?.id ?? '');
    const [batch, setBatch] = useState('none');
    const [source, setSource] = useState(
        options.sourceLocations.find(
            (item) =>
                !firstOrder?.branchId || item.branchId === firstOrder.branchId,
        )?.id ?? '',
    );
    const [custody, setCustody] = useState(
        options.custodyLocations.find(
            (item) =>
                (!firstOrder?.branchId ||
                    item.branchId === firstOrder.branchId) &&
                (!firstOrder?.technicianId ||
                    !item.custodianUserId ||
                    item.custodianUserId === firstOrder.technicianId),
        )?.id ?? '',
    );
    const [barcode, setBarcode] = useState('none');
    const [quantity, setQuantity] = useState('');
    const selectedWorkOrder = options.workOrders.find(
        (item) => item.id === workOrder,
    );
    const selectedProduct = options.products.find(
        (item) => item.id === product,
    );
    const batches = options.batches.filter(
        (item) => item.productId === product,
    );
    const barcodes = options.barcodes.filter(
        (item) => item.productId === product,
    );
    const sourceLocations = options.sourceLocations.filter(
        (item) =>
            !selectedWorkOrder?.branchId ||
            item.branchId === selectedWorkOrder.branchId,
    );
    const custodyLocations = options.custodyLocations.filter(
        (item) =>
            (!selectedWorkOrder?.branchId ||
                item.branchId === selectedWorkOrder.branchId) &&
            (!selectedWorkOrder?.technicianId ||
                !item.custodianUserId ||
                item.custodianUserId === selectedWorkOrder.technicianId),
    );
    const chooseWorkOrder = (value: string) => {
        const order = options.workOrders.find((item) => item.id === value);
        setWorkOrder(value);
        setSource(
            options.sourceLocations.find(
                (item) => !order?.branchId || item.branchId === order.branchId,
            )?.id ?? '',
        );
        setCustody(
            options.custodyLocations.find(
                (item) =>
                    (!order?.branchId || item.branchId === order.branchId) &&
                    (!order?.technicianId ||
                        !item.custodianUserId ||
                        item.custodianUserId === order.technicianId),
            )?.id ?? '',
        );
    };
    return (
        <>
            <Button className="min-h-11" onClick={() => setOpen(true)}>
                <Plus /> {t('issueMaterial')}
            </Button>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    if (!next) command.reset();
                    setOpen(next);
                }}
            >
                <DialogContent className="max-h-[92vh] overflow-y-auto sm:max-w-2xl">
                    <DialogHeader>
                        <DialogTitle>{t('materialIssue')}</DialogTitle>
                        <DialogDescription>
                            Creates linked stock movement and custody evidence.
                            Expired, recalled, or unavailable stock is rejected
                            by Laravel.
                        </DialogDescription>
                    </DialogHeader>
                    <CommandError message={command.error} />
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2 sm:col-span-2">
                            <Label>Issued work order</Label>
                            <Select
                                value={workOrder}
                                onValueChange={chooseWorkOrder}
                            >
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Issued work order"
                                >
                                    <SelectValue placeholder="Choose work order" />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.workOrders.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={item.id}
                                        >
                                            {item.code ?? item.name} ·{' '}
                                            {item.technician}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>Product</Label>
                            <Select
                                value={product}
                                onValueChange={(value) => {
                                    setProduct(value);
                                    setBatch('none');
                                    setBarcode('none');
                                }}
                            >
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Product"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {options.products.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={item.id}
                                        >
                                            {item.code ? `${item.code} · ` : ''}
                                            {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>Batch / lot</Label>
                            <Select value={batch} onValueChange={setBatch}>
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Batch or lot"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        No batch
                                    </SelectItem>
                                    {batches.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={item.id}
                                        >
                                            {item.lotNumber}
                                            {item.expiresOn
                                                ? ` · expires ${item.expiresOn}`
                                                : ''}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>Warehouse source</Label>
                            <Select value={source} onValueChange={setSource}>
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Warehouse source"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {sourceLocations.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={item.id}
                                        >
                                            {item.code} · {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label>Technician custody</Label>
                            <Select value={custody} onValueChange={setCustody}>
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Technician custody location"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {custodyLocations.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={item.id}
                                        >
                                            {item.code} · {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="issue-quantity">
                                Quantity ({selectedProduct?.baseUnit ?? 'unit'})
                            </Label>
                            <Input
                                id="issue-quantity"
                                inputMode="decimal"
                                value={quantity}
                                aria-invalid={
                                    quantity !== '' &&
                                    !positiveDecimal(quantity)
                                }
                                onChange={(event) =>
                                    setQuantity(event.target.value)
                                }
                            />
                            {quantity !== '' && !positiveDecimal(quantity) && (
                                <p className="text-xs text-destructive">
                                    {t('validPositiveQuantityRequired')}
                                </p>
                            )}
                        </div>
                        <div className="grid gap-2">
                            <Label>One-time barcode (optional)</Label>
                            <Select value={barcode} onValueChange={setBarcode}>
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="One-time barcode"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="none">
                                        No token
                                    </SelectItem>
                                    {barcodes.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={item.id}
                                        >
                                            {item.code ?? item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={
                                !workOrder ||
                                !product ||
                                !source ||
                                !custody ||
                                !positiveDecimal(quantity) ||
                                command.processing
                            }
                            onClick={() =>
                                command.post(
                                    '/visit-material-allocations',
                                    {
                                        work_order_id: workOrder,
                                        product_id: product,
                                        product_batch_id:
                                            batch === 'none' ? null : batch,
                                        source_location_id: source,
                                        custody_location_id: custody,
                                        barcode_token_id:
                                            barcode === 'none' ? null : barcode,
                                        quantity,
                                        unit_code:
                                            selectedProduct?.baseUnit ?? '',
                                        reason: 'Issued for the assigned service visit.',
                                    },
                                    () => setOpen(false),
                                )
                            }
                        >
                            Post issue
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function OutcomeDialog({ allocation }: { allocation: Allocation }) {
    const { t } = useTranslation();
    const currentUserId = usePage().props.auth.user.id;
    const isTakeover =
        currentUserId !== allocation.workOrder.technician.id &&
        !allocation.workOrder.technician.active;
    const command = useCommand();
    const [open, setOpen] = useState(false);
    const [type, setType] = useState('consumed');
    const [quantity, setQuantity] = useState(allocation.remainingQuantity);
    const [reason, setReason] = useState(
        'Recorded against actual service activity.',
    );
    return (
        <>
            <Button className="min-h-11" onClick={() => setOpen(true)}>
                <ClipboardCheck /> {t('recordOutcome')}
            </Button>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    if (!next) command.reset();
                    setOpen(next);
                }}
            >
                <DialogContent className="sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle>{t('materialOutcome')}</DialogTitle>
                        <DialogDescription>
                            Issued = consumed + received return + waste/damage +
                            approved loss. Reports do not become resolved until
                            independently received or approved.
                        </DialogDescription>
                    </DialogHeader>
                    <CommandError message={command.error} />
                    {isTakeover && (
                        <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-900 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200">
                            Office takeover: the assigned technician is
                            unavailable. This outcome will retain both the
                            original custody and your acting identity.
                        </div>
                    )}
                    <div className="grid gap-4 sm:grid-cols-2">
                        <div className="grid gap-2">
                            <Label>Outcome</Label>
                            <Select value={type} onValueChange={setType}>
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Material outcome"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="consumed">
                                        {t('consumed')}
                                    </SelectItem>
                                    <SelectItem value="return_reported">
                                        {t('returnReported')}
                                    </SelectItem>
                                    <SelectItem value="waste_reported">
                                        {t('wasteReported')}
                                    </SelectItem>
                                    <SelectItem value="damage_reported">
                                        {t('damageReported')}
                                    </SelectItem>
                                    <SelectItem value="loss_reported">
                                        {t('lossReported')}
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor="outcome-quantity">
                                Quantity ({allocation.unitCode})
                            </Label>
                            <Input
                                id="outcome-quantity"
                                inputMode="decimal"
                                value={quantity}
                                aria-invalid={!positiveDecimal(quantity)}
                                onChange={(event) =>
                                    setQuantity(event.target.value)
                                }
                            />
                            {!positiveDecimal(quantity) && (
                                <p className="text-xs text-destructive">
                                    {t('validPositiveQuantityRequired')}
                                </p>
                            )}
                        </div>
                        <div className="grid gap-2 sm:col-span-2">
                            <Label htmlFor="outcome-reason">
                                Evidence note
                            </Label>
                            <textarea
                                id="outcome-reason"
                                rows={3}
                                value={reason}
                                onChange={(event) =>
                                    setReason(event.target.value)
                                }
                                className="rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={
                                !positiveDecimal(quantity) ||
                                reason.trim().length < 5 ||
                                command.processing
                            }
                            onClick={() =>
                                command.post(
                                    `/visit-material-allocations/${allocation.id}/outcomes`,
                                    {
                                        event_type: type,
                                        quantity,
                                        unit_code: allocation.unitCode,
                                        reason,
                                        takeover_reason: isTakeover
                                            ? 'Assigned technician is unavailable; office outcome takeover recorded.'
                                            : null,
                                    },
                                    () => setOpen(false),
                                )
                            }
                        >
                            Post outcome
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function ExceptionDialog({
    event,
    allocation,
    options,
    mode,
}: {
    event: EventRow;
    allocation: Allocation;
    options: Props['options'];
    mode: 'return' | 'loss' | 'adjustment';
}) {
    const { t } = useTranslation();
    const command = useCommand();
    const destinations = options.destinationLocations.filter(
        (item) =>
            !allocation.workOrder.branchId ||
            item.branchId === allocation.workOrder.branchId,
    );
    const [open, setOpen] = useState(false);
    const [destination, setDestination] = useState(destinations[0]?.id ?? '');
    const [receivedQuantity, setReceivedQuantity] = useState(event.quantity);
    const [decision, setDecision] = useState('approved');
    const [reason, setReason] = useState(
        mode === 'return'
            ? 'Physical quantity counted and accepted into office custody.'
            : 'Loss evidence independently reviewed.',
    );
    const url =
        mode === 'return'
            ? `/visit-material-returns/${event.id}/receive`
            : mode === 'loss'
              ? `/visit-material-losses/${event.id}/decision`
              : `/visit-material-adjustments/${event.id}/decision`;
    return (
        <>
            <Button
                size="sm"
                variant="outline"
                className="min-h-10"
                onClick={() => setOpen(true)}
            >
                {mode === 'return' ? <Undo2 /> : <ShieldCheck />}
                {mode === 'return'
                    ? t('receiveReturn')
                    : mode === 'loss'
                      ? t('decideLoss')
                      : t('decideAdjustment')}
            </Button>
            <Dialog
                open={open}
                onOpenChange={(next) => {
                    if (!next) command.reset();
                    setOpen(next);
                }}
            >
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            {mode === 'return'
                                ? 'Confirm physical return'
                                : mode === 'loss'
                                  ? 'Independent loss decision'
                                  : 'Independent waste / damage decision'}
                        </DialogTitle>
                        <DialogDescription>
                            {event.quantity} {allocation.unitCode} ·{' '}
                            {allocation.product.name}. The reporting technician
                            cannot approve or receive their own exception.
                        </DialogDescription>
                    </DialogHeader>
                    <CommandError message={command.error} />
                    {mode === 'return' ? (
                        <div className="grid gap-2">
                            <Label>Destination stock location</Label>
                            <Select
                                value={destination}
                                onValueChange={setDestination}
                            >
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Return destination stock location"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {destinations.map((item) => (
                                        <SelectItem
                                            key={item.id}
                                            value={item.id}
                                        >
                                            {item.code} · {item.name}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                            <div className="mt-3 grid gap-2">
                                <Label htmlFor={`received-${event.id}`}>
                                    Physically counted ({allocation.unitCode})
                                </Label>
                                <Input
                                    id={`received-${event.id}`}
                                    inputMode="decimal"
                                    value={receivedQuantity}
                                    aria-invalid={
                                        !nonNegativeDecimal(receivedQuantity)
                                    }
                                    onChange={(entry) =>
                                        setReceivedQuantity(entry.target.value)
                                    }
                                />
                                {!nonNegativeDecimal(receivedQuantity) && (
                                    <p className="text-xs text-destructive">
                                        {t('validNonNegativeQuantityRequired')}
                                    </p>
                                )}
                                <p className="text-xs text-muted-foreground">
                                    A lower count rejects this report and
                                    requires corrected field outcomes.
                                </p>
                            </div>
                        </div>
                    ) : (
                        <div className="grid gap-2">
                            <Label>Decision</Label>
                            <Select
                                value={decision}
                                onValueChange={setDecision}
                            >
                                <SelectTrigger
                                    className="min-h-11 w-full"
                                    aria-label="Exception decision"
                                >
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="approved">
                                        {mode === 'loss'
                                            ? 'Approve loss'
                                            : 'Approve adjustment'}
                                    </SelectItem>
                                    <SelectItem value="rejected">
                                        Reject report
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                    )}
                    <div className="grid gap-2">
                        <Label htmlFor={`exception-${event.id}`}>
                            Decision note
                        </Label>
                        <textarea
                            id={`exception-${event.id}`}
                            rows={3}
                            value={reason}
                            onChange={(e) => setReason(e.target.value)}
                            className="rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                        />
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={
                                (mode === 'return' && !destination) ||
                                (mode === 'return' &&
                                    !nonNegativeDecimal(receivedQuantity)) ||
                                reason.trim().length < 5 ||
                                command.processing
                            }
                            onClick={() =>
                                command.post(
                                    url,
                                    mode === 'return'
                                        ? {
                                              destination_location_id:
                                                  destination,
                                              received_quantity:
                                                  receivedQuantity,
                                              reason,
                                          }
                                        : { decision, reason },
                                    () => setOpen(false),
                                )
                            }
                        >
                            Record decision
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

const finalOutcomeTypes = [
    'consumed',
    'return_received',
    'waste_approved',
    'damage_approved',
    'loss_approved',
];

function CorrectionRequestDialog({
    event,
    allocation,
    options,
}: {
    event: EventRow;
    allocation: Allocation;
    options: Props['options'];
}) {
    const command = useCommand();
    const [open, setOpen] = useState(false);
    const alternatives = finalOutcomeTypes.filter(
        (type) => type !== event.type,
    );
    const [type, setType] = useState(alternatives[0] ?? 'consumed');
    const destinations = options.destinationLocations.filter(
        (item) => item.branchId === allocation.workOrder.branchId,
    );
    const [destination, setDestination] = useState(destinations[0]?.id ?? '');
    const [reason, setReason] = useState('');

    return (
        <>
            <Button
                size="sm"
                variant="outline"
                className="min-h-9"
                onClick={() => setOpen(true)}
            >
                <Undo2 /> Request correction
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>Request ledger correction</DialogTitle>
                        <DialogDescription>
                            The original {event.type.replaceAll('_', ' ')} entry
                            remains permanent. A different authorized person
                            must approve the linked stock and barcode
                            reversal/repost. Quantity remains fixed at{' '}
                            {event.quantity} {event.unitCode}.
                        </DialogDescription>
                    </DialogHeader>
                    <CommandError message={command.error} />
                    <div className="grid gap-4">
                        <div className="grid gap-2">
                            <Label>Correct final outcome</Label>
                            <Select value={type} onValueChange={setType}>
                                <SelectTrigger className="min-h-11 w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    {alternatives.map((value) => (
                                        <SelectItem key={value} value={value}>
                                            {readable(value)}
                                        </SelectItem>
                                    ))}
                                </SelectContent>
                            </Select>
                        </div>
                        {type === 'return_received' && (
                            <div className="grid gap-2">
                                <Label>Return destination</Label>
                                <Select
                                    value={destination}
                                    onValueChange={setDestination}
                                >
                                    <SelectTrigger className="min-h-11 w-full">
                                        <SelectValue placeholder="Choose stock location" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        {destinations.map((item) => (
                                            <SelectItem
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.code} · {item.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                            </div>
                        )}
                        <div className="grid gap-2">
                            <Label htmlFor={`correction-${event.id}`}>
                                Correction evidence
                            </Label>
                            <textarea
                                id={`correction-${event.id}`}
                                rows={4}
                                value={reason}
                                onChange={(entry) =>
                                    setReason(entry.target.value)
                                }
                                className="rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={
                                reason.trim().length < 10 ||
                                (type === 'return_received' && !destination) ||
                                command.processing
                            }
                            onClick={() =>
                                command.post(
                                    `/visit-material-outcomes/${event.id}/corrections`,
                                    {
                                        corrected_event_type: type,
                                        destination_location_id:
                                            type === 'return_received'
                                                ? destination
                                                : null,
                                        reason,
                                    },
                                    () => setOpen(false),
                                )
                            }
                        >
                            Send for approval
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function CorrectionDecisionDialog({ event }: { event: EventRow }) {
    const command = useCommand();
    const [open, setOpen] = useState(false);
    const [decision, setDecision] = useState('approved');
    const [reason, setReason] = useState('');

    return (
        <>
            <Button size="sm" className="min-h-9" onClick={() => setOpen(true)}>
                <ShieldCheck /> Review correction
            </Button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="sm:max-w-lg">
                    <DialogHeader>
                        <DialogTitle>
                            Independent correction decision
                        </DialogTitle>
                        <DialogDescription>
                            Proposed outcome:{' '}
                            {readable(event.correctionTargetType ?? '')}.
                            Approval atomically reverses the original stock and
                            barcode evidence and posts the corrected outcome.
                        </DialogDescription>
                    </DialogHeader>
                    <CommandError message={command.error} />
                    <div className="grid gap-4">
                        <div className="grid gap-2">
                            <Label>Decision</Label>
                            <Select
                                value={decision}
                                onValueChange={setDecision}
                            >
                                <SelectTrigger className="min-h-11 w-full">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="approved">
                                        Approve and post
                                    </SelectItem>
                                    <SelectItem value="rejected">
                                        Reject request
                                    </SelectItem>
                                </SelectContent>
                            </Select>
                        </div>
                        <div className="grid gap-2">
                            <Label htmlFor={`correction-decision-${event.id}`}>
                                Decision evidence
                            </Label>
                            <textarea
                                id={`correction-decision-${event.id}`}
                                rows={4}
                                value={reason}
                                onChange={(entry) =>
                                    setReason(entry.target.value)
                                }
                                className="rounded-md border border-input bg-background px-3 py-2 text-sm outline-none focus-visible:ring-2 focus-visible:ring-ring"
                            />
                        </div>
                    </div>
                    <DialogFooter>
                        <Button
                            variant="outline"
                            onClick={() => setOpen(false)}
                        >
                            Cancel
                        </Button>
                        <Button
                            disabled={
                                reason.trim().length < 10 || command.processing
                            }
                            onClick={() =>
                                command.post(
                                    `/visit-material-corrections/${event.id}/decision`,
                                    { decision, reason },
                                    () => setOpen(false),
                                )
                            }
                        >
                            Record decision
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </>
    );
}

function AllocationCard({
    allocation,
    options,
    permissions,
}: {
    allocation: Allocation;
    options: Props['options'];
    permissions: Props['permissions'];
}) {
    const { t, locale } = useTranslation();
    const currentUserId = usePage().props.auth.user.id;
    const canRecordOutcome =
        permissions.recordOutcome &&
        (currentUserId === allocation.workOrder.technician.id ||
            (permissions.recordOutcomeTakeover &&
                !allocation.workOrder.technician.active));
    const command = useCommand();
    const exceptions = allocation.events.filter(
        (event) =>
            !event.resolved &&
            [
                'return_reported',
                'loss_reported',
                'waste_reported',
                'damage_reported',
            ].includes(event.type),
    );
    return (
        <Card className="overflow-hidden">
            <CardContent className="p-0">
                <div className="grid gap-4 p-4 xl:grid-cols-[minmax(0,1.2fr)_minmax(0,.8fr)_auto] xl:items-start">
                    <div className="space-y-2">
                        <div className="flex flex-wrap items-center gap-2">
                            <span className="font-mono text-xs font-semibold text-muted-foreground">
                                {allocation.workOrder.number}
                            </span>
                            <Badge
                                variant="outline"
                                className={tone(allocation.status)}
                            >
                                {translatedStatus(allocation.status, t)}
                            </Badge>
                            {allocation.barcode && (
                                <Badge variant="outline">
                                    Token {allocation.barcode.code}
                                </Badge>
                            )}
                        </div>
                        <div>
                            <h3 className="font-semibold">
                                {allocation.product.name}
                            </h3>
                            <p className="text-sm text-muted-foreground">
                                {allocation.product.sku}
                                {allocation.batch
                                    ? ` · Lot ${allocation.batch.lotNumber}`
                                    : ''}
                            </p>
                        </div>
                        <p className="text-xs text-muted-foreground">
                            {allocation.workOrder.client.name} ·{' '}
                            {allocation.workOrder.site.name} ·{' '}
                            {allocation.workOrder.technician.name}
                        </p>
                        <p className="text-xs text-muted-foreground">
                            Issued {dateTime(allocation.issuedAt, locale)} from{' '}
                            {allocation.sourceLocation.name} to{' '}
                            {allocation.custodyLocation.name}
                        </p>
                    </div>
                    <div className="space-y-2">
                        <div className="rounded-lg border bg-muted/25 p-3">
                            <div className="flex items-end justify-between gap-3">
                                <div>
                                    <p className="text-xs text-muted-foreground">
                                        Reconciliation
                                    </p>
                                    <p className="mt-1 text-lg font-semibold tabular-nums">
                                        {allocation.accountedQuantity} /{' '}
                                        {allocation.issuedQuantity}{' '}
                                        {allocation.unitCode}
                                    </p>
                                </div>
                                <p className="text-xs text-muted-foreground">
                                    {allocation.remainingQuantity} remaining
                                </p>
                            </div>
                            <div className="mt-2 h-2 overflow-hidden rounded-full bg-muted">
                                <div
                                    className="h-full rounded-full bg-emerald-500"
                                    style={{
                                        width: `${Math.min(100, Number(allocation.issuedQuantity) ? (Number(allocation.accountedQuantity) / Number(allocation.issuedQuantity)) * 100 : 0)}%`,
                                    }}
                                />
                            </div>
                        </div>
                        {exceptions.map((event) => (
                            <div
                                key={event.id}
                                className="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-xs text-amber-950 dark:border-amber-900 dark:bg-amber-950/40 dark:text-amber-200"
                            >
                                <div className="flex items-start gap-2">
                                    <AlertTriangle className="mt-0.5 size-4 shrink-0" />
                                    <div>
                                        <p className="font-semibold">
                                            {readable(event.type)} ·{' '}
                                            {event.quantity} {event.unitCode}
                                        </p>
                                        <p>{event.reason}</p>
                                    </div>
                                </div>
                                {event.type === 'return_reported' &&
                                    permissions.receiveReturn && (
                                        <ExceptionDialog
                                            event={event}
                                            allocation={allocation}
                                            options={options}
                                            mode="return"
                                        />
                                    )}
                                {event.type === 'loss_reported' &&
                                    permissions.approveLoss && (
                                        <ExceptionDialog
                                            event={event}
                                            allocation={allocation}
                                            options={options}
                                            mode="loss"
                                        />
                                    )}
                                {['waste_reported', 'damage_reported'].includes(
                                    event.type,
                                ) &&
                                    permissions.approveAdjustment && (
                                        <ExceptionDialog
                                            event={event}
                                            allocation={allocation}
                                            options={options}
                                            mode="adjustment"
                                        />
                                    )}
                            </div>
                        ))}
                    </div>
                    <div className="flex min-w-44 flex-col gap-2">
                        {canRecordOutcome &&
                            allocation.status !== 'reconciled' && (
                                <OutcomeDialog allocation={allocation} />
                            )}
                        {permissions.reconcile &&
                            allocation.status !== 'reconciled' &&
                            Number(allocation.remainingQuantity) === 0 &&
                            exceptions.length === 0 && (
                                <Button
                                    className="min-h-11"
                                    variant="outline"
                                    disabled={command.processing}
                                    onClick={() =>
                                        command.post(
                                            `/visit-material-allocations/${allocation.id}/reconcile`,
                                            {
                                                reason: 'Issue equation verified and all exceptions resolved.',
                                            },
                                        )
                                    }
                                >
                                    <CheckCircle2 /> {t('reconcileAllocation')}
                                </Button>
                            )}
                        <Button className="min-h-11" variant="outline" asChild>
                            <Link
                                href={`/work-orders?selected=${allocation.workOrder.id}`}
                            >
                                <PackageCheck /> Work order
                            </Link>
                        </Button>
                        <CommandError message={command.error} />
                    </div>
                </div>
                {allocation.events.length > 0 && (
                    <details className="border-t bg-muted/15 px-4 py-3">
                        <summary className="cursor-pointer text-xs font-semibold">
                            Ledger history ({allocation.events.length})
                        </summary>
                        <div className="mt-3 space-y-2">
                            {allocation.events.map((event) => (
                                <div
                                    key={event.id}
                                    className={`grid gap-2 border-l-2 pl-3 text-xs sm:grid-cols-[150px_1fr_auto] ${event.effective ? 'border-emerald-500/40' : 'border-slate-400/40 opacity-65'}`}
                                >
                                    <div className="flex flex-wrap items-center gap-1">
                                        <span className="font-semibold">
                                            {readable(event.type)}
                                        </span>
                                        {!event.effective && (
                                            <Badge variant="outline">
                                                Superseded
                                            </Badge>
                                        )}
                                        {event.type ===
                                            'correction_requested' &&
                                            !event.resolved && (
                                                <Badge variant="outline">
                                                    Pending approval
                                                </Badge>
                                            )}
                                    </div>
                                    <span>
                                        {event.quantity} {event.unitCode} ·{' '}
                                        {event.reason}
                                    </span>
                                    <div className="flex flex-col items-start gap-2 sm:items-end">
                                        <span className="text-muted-foreground">
                                            {event.actor} ·{' '}
                                            {dateTime(event.occurredAt, locale)}
                                        </span>
                                        {permissions.requestCorrection &&
                                            allocation.status ===
                                                'reconciled' &&
                                            event.effective &&
                                            finalOutcomeTypes.includes(
                                                event.type,
                                            ) && (
                                                <CorrectionRequestDialog
                                                    event={event}
                                                    allocation={allocation}
                                                    options={options}
                                                />
                                            )}
                                        {permissions.approveCorrection &&
                                            event.type ===
                                                'correction_requested' &&
                                            !event.resolved && (
                                                <CorrectionDecisionDialog
                                                    event={event}
                                                />
                                            )}
                                    </div>
                                </div>
                            ))}
                        </div>
                    </details>
                )}
            </CardContent>
        </Card>
    );
}

export default function VisitMaterialsIndex({
    allocations,
    filters,
    summary,
    options,
    permissions,
}: Props) {
    const { t } = useTranslation();
    const fieldMode = usePage().props.authorization.fieldMode;
    const [search, setSearch] = useState(filters.search ?? '');
    const [status, setStatus] = useState(filters.status ?? 'all');
    const [branchId, setBranchId] = useState(filters.branchId ?? 'all');
    const cards = useMemo(
        () =>
            [
                [t('openAllocations'), summary.open, Boxes],
                [t('exceptions'), summary.exceptions, AlertTriangle],
                [
                    t('readyToReconcile'),
                    summary.readyToReconcile,
                    ClipboardCheck,
                ],
                [t('reconciled'), summary.reconciled, ShieldCheck],
            ] as const,
        [summary, t],
    );
    const apply = (page?: number) =>
        router.get(
            '/visit-materials',
            { search: search || undefined, status, branch_id: branchId, page },
            { preserveState: true, replace: true },
        );
    return (
        <div className="space-y-5 p-4 md:p-6">
            <Head title={t('visitMaterials')} />
            <div className="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <div>
                    <p className="text-xs font-semibold tracking-[0.18em] text-emerald-600 uppercase">
                        {fieldMode ? t('myWork') : 'Inventory evidence'}
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight md:text-3xl">
                        {fieldMode ? t('materials') : t('visitMaterials')}
                    </h1>
                    <p className="mt-1 max-w-3xl text-sm text-muted-foreground">
                        {fieldMode
                            ? t('materialsFieldHint')
                            : 'Issue to technician custody, record field outcomes, independently resolve returns or loss, and prove the quantity equation.'}
                    </p>
                </div>
                {permissions.issue && <IssueDialog options={options} />}
            </div>
            <div
                className={
                    fieldMode
                        ? 'hidden'
                        : 'grid gap-3 sm:grid-cols-2 xl:grid-cols-4'
                }
            >
                {cards.map(([label, value, Icon]) => (
                    <Card key={label}>
                        <CardContent className="flex items-center gap-3 p-4">
                            <div className="rounded-lg bg-emerald-500/10 p-2 text-emerald-600">
                                <Icon className="size-5" />
                            </div>
                            <div>
                                <p className="text-2xl font-semibold tabular-nums">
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
            <Card className={fieldMode ? 'hidden' : undefined}>
                <CardContent className="p-3">
                    <form
                        className="grid gap-2 md:grid-cols-[minmax(240px,1fr)_180px_190px_auto]"
                        onSubmit={(event) => {
                            event.preventDefault();
                            apply();
                        }}
                    >
                        <div className="relative">
                            <Search className="absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground" />
                            <Input
                                className="min-h-11 pl-9"
                                value={search}
                                onChange={(event) =>
                                    setSearch(event.target.value)
                                }
                                placeholder="Search allocation, work order, product, lot, client…"
                            />
                        </div>
                        <Select value={status} onValueChange={setStatus}>
                            <SelectTrigger
                                className="min-h-11 w-full"
                                aria-label="Allocation status"
                            >
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                {[
                                    'all',
                                    'open',
                                    'exceptions',
                                    'reconciled',
                                ].map((value) => (
                                    <SelectItem key={value} value={value}>
                                        {value === 'all'
                                            ? t('allStatuses')
                                            : translatedStatus(value, t)}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Select value={branchId} onValueChange={setBranchId}>
                            <SelectTrigger
                                className="min-h-11 w-full"
                                aria-label="Branch"
                            >
                                <SelectValue placeholder="All branches" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">
                                    All branches
                                </SelectItem>
                                {(options.branches ?? []).map((branch) => (
                                    <SelectItem
                                        key={branch.id}
                                        value={branch.id}
                                    >
                                        {branch.code} · {branch.name}
                                    </SelectItem>
                                ))}
                            </SelectContent>
                        </Select>
                        <Button className="min-h-11" type="submit">
                            {t('apply')}
                        </Button>
                    </form>
                </CardContent>
            </Card>
            <div className="space-y-3">
                {allocations.data.length ? (
                    allocations.data.map((allocation) => (
                        <AllocationCard
                            key={allocation.id}
                            allocation={allocation}
                            options={options}
                            permissions={permissions}
                        />
                    ))
                ) : (
                    <Card>
                        <CardContent className="flex flex-col items-center gap-2 py-14 text-center">
                            <Boxes className="size-8 text-muted-foreground" />
                            <h2 className="font-semibold">
                                {t('emptyAllocations')}
                            </h2>
                            <p className="text-sm text-muted-foreground">
                                Issue a product from an eligible batch to an
                                assigned technician.
                            </p>
                        </CardContent>
                    </Card>
                )}
            </div>
            {allocations.meta.lastPage > 1 && (
                <div className="flex items-center justify-between gap-3">
                    <p className="text-sm text-muted-foreground">
                        Showing {allocations.meta.from ?? 0}–
                        {allocations.meta.to ?? 0} of {allocations.meta.total}
                    </p>
                    <div className="flex gap-2">
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Previous page"
                            disabled={allocations.meta.currentPage <= 1}
                            onClick={() =>
                                apply(allocations.meta.currentPage - 1)
                            }
                        >
                            <ChevronLeft />
                        </Button>
                        <Button
                            variant="outline"
                            size="icon"
                            aria-label="Next page"
                            disabled={
                                allocations.meta.currentPage >=
                                allocations.meta.lastPage
                            }
                            onClick={() =>
                                apply(allocations.meta.currentPage + 1)
                            }
                        >
                            <ChevronRight />
                        </Button>
                    </div>
                </div>
            )}
            <div className="flex gap-3 rounded-lg border bg-muted/25 p-3 text-xs text-muted-foreground">
                <ShieldCheck className="size-4 shrink-0 text-emerald-600" />
                <p>
                    {fieldMode
                        ? t('materialsOnlineHint')
                        : `${t('onlineValidationWarning')} Stock posting and exception decisions are confirmed by the server, not by this screen.`}
                </p>
            </div>
        </div>
    );
}

VisitMaterialsIndex.layout = {
    breadcrumbs: [{ title: 'Visit materials', href: '/visit-materials' }],
};
