import { Head, Link, router } from '@inertiajs/react';
import {
    Barcode,
    ChevronLeft,
    ChevronRight,
    PackageCheck,
    Search,
    ScanLine,
} from 'lucide-react';
import { useState } from 'react';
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
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';

type Token = {
    id: string;
    code: string;
    status: string;
    quantity: string;
    unitCode: string;
    product: { sku: string; name: string };
    batch: { lotNumber: string; expiresOn: string | null } | null;
    assignee: string | null;
    sourceType: string | null;
    sourceId: string | null;
    lastScannedAt: string | null;
    consumedAt: string | null;
    metadata: Record<string, unknown> | null;
};
type Props = {
    tokens: {
        data: Token[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    summary: {
        total: number;
        available: number;
        issued: number;
        consumed: number;
    };
    filters: { search: string; status: string; productId: string };
    options: {
        statuses: string[];
        products: { id: string; sku: string; name: string }[];
    };
};

export default function BarcodeRegistry({
    tokens,
    summary,
    filters,
    options,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [productId, setProductId] = useState(filters.productId);
    const [selected, setSelected] = useState<Token | null>(null);
    const apply = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/inventory/barcodes',
            { search, status, product_id: productId },
            { preserveState: true, replace: true },
        );
    };
    const pageHref = (page: number) =>
        `/inventory/barcodes?page=${page}&search=${encodeURIComponent(search)}&status=${status}&product_id=${productId}`;
    return (
        <>
            <Head title="Barcode registry" />
            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <p className="text-xs font-semibold tracking-[.15em] text-emerald-700 uppercase">
                        Material identity
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                        Barcode & sticker registry
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Inspect durable digital evidence after the physical
                        sticker has been collected or destroyed.
                    </p>
                </section>
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {[
                        {
                            label: 'Total tokens',
                            value: summary.total,
                            icon: Barcode,
                        },
                        {
                            label: 'Available',
                            value: summary.available,
                            icon: PackageCheck,
                        },
                        {
                            label: 'Issued',
                            value: summary.issued,
                            icon: ScanLine,
                        },
                        {
                            label: 'Consumed',
                            value: summary.consumed,
                            icon: Barcode,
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
                                <CardTitle>Token evidence</CardTitle>
                                <CardDescription>
                                    {tokens.meta.from ?? 0}–
                                    {tokens.meta.to ?? 0} of {tokens.meta.total}
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={apply}
                                className="flex w-full flex-wrap gap-2 xl:max-w-3xl"
                            >
                                <div className="relative min-w-52 flex-1">
                                    <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                    <Input
                                        value={search}
                                        onChange={(e) =>
                                            setSearch(e.target.value)
                                        }
                                        className="pl-9"
                                        placeholder="Scan or enter barcode"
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
                                        {options.statuses.map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {item === 'all'
                                                    ? 'All statuses'
                                                    : item}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={productId}
                                    onValueChange={setProductId}
                                >
                                    <SelectTrigger className="w-48">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All products
                                        </SelectItem>
                                        {options.products.map((item) => (
                                            <SelectItem
                                                key={item.id}
                                                value={item.id}
                                            >
                                                {item.sku} · {item.name}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Find
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {tokens.data.length === 0 ? (
                            <div className="flex min-h-72 flex-col items-center justify-center text-center">
                                <Barcode className="mb-3 size-10 text-emerald-700" />
                                <p className="font-medium">
                                    No matching tokens
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y">
                                {tokens.data.map((token) => (
                                    <button
                                        key={token.id}
                                        type="button"
                                        onClick={() => setSelected(token)}
                                        className="grid w-full gap-3 p-4 text-left transition-colors hover:bg-muted/40 lg:grid-cols-[minmax(180px,.8fr)_minmax(220px,1fr)_120px_130px_minmax(180px,.8fr)] lg:items-center"
                                    >
                                        <div>
                                            <p className="font-mono text-xs font-semibold text-emerald-700">
                                                {token.code}
                                            </p>
                                            <Badge
                                                variant="outline"
                                                className="mt-1 capitalize"
                                            >
                                                {token.status}
                                            </Badge>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {token.product.name}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {token.product.sku} ·{' '}
                                                {token.batch?.lotNumber ??
                                                    'No lot'}
                                            </p>
                                        </div>
                                        <p className="font-semibold tabular-nums">
                                            {Number(
                                                token.quantity,
                                            ).toLocaleString('en-IN')}{' '}
                                            {token.unitCode}
                                        </p>
                                        <p className="text-xs">
                                            {token.assignee ?? 'Not assigned'}
                                        </p>
                                        <div>
                                            <p className="truncate text-xs capitalize">
                                                {token.sourceType?.replaceAll(
                                                    '_',
                                                    ' ',
                                                ) ?? 'Manual'}
                                            </p>
                                            <p className="mt-1 truncate text-[11px] text-muted-foreground">
                                                {token.consumedAt
                                                    ? new Intl.DateTimeFormat(
                                                          'en-IN',
                                                          {
                                                              dateStyle:
                                                                  'medium',
                                                          },
                                                      ).format(
                                                          new Date(
                                                              token.consumedAt,
                                                          ),
                                                      )
                                                    : 'No consumption time'}
                                            </p>
                                        </div>
                                    </button>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
                {tokens.meta.lastPage > 1 && (
                    <div className="flex items-center justify-between">
                        <p className="text-xs text-muted-foreground">
                            Page {tokens.meta.currentPage} of{' '}
                            {tokens.meta.lastPage}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={tokens.meta.currentPage === 1}
                            >
                                <Link
                                    href={pageHref(
                                        Math.max(
                                            1,
                                            tokens.meta.currentPage - 1,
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
                                    tokens.meta.currentPage ===
                                    tokens.meta.lastPage
                                }
                            >
                                <Link
                                    href={pageHref(
                                        Math.min(
                                            tokens.meta.lastPage,
                                            tokens.meta.currentPage + 1,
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
                open={selected !== null}
                onOpenChange={(open) => !open && setSelected(null)}
            >
                <SheetContent className="w-full overflow-y-auto sm:max-w-xl">
                    {selected && (
                        <>
                            <SheetHeader className="border-b p-5 pr-12">
                                <SheetTitle className="font-mono">
                                    {selected.code}
                                </SheetTitle>
                                <SheetDescription>
                                    {selected.product.sku} ·{' '}
                                    {selected.product.name}
                                </SheetDescription>
                            </SheetHeader>
                            <div className="grid gap-4 p-5 text-sm">
                                <div className="grid grid-cols-2 gap-3">
                                    {[
                                        ['Status', selected.status],
                                        [
                                            'Quantity',
                                            `${selected.quantity} ${selected.unitCode}`,
                                        ],
                                        [
                                            'Batch',
                                            selected.batch?.lotNumber ??
                                                'No batch',
                                        ],
                                        [
                                            'Assigned to',
                                            selected.assignee ?? 'Not assigned',
                                        ],
                                        [
                                            'Source',
                                            selected.sourceType ?? 'Manual',
                                        ],
                                        [
                                            'Source ID',
                                            selected.sourceId ?? 'Not recorded',
                                        ],
                                    ].map(([label, value]) => (
                                        <div
                                            key={label}
                                            className="rounded-xl border p-3"
                                        >
                                            <p className="text-xs text-muted-foreground">
                                                {label}
                                            </p>
                                            <p className="mt-1 font-medium break-all capitalize">
                                                {value}
                                            </p>
                                        </div>
                                    ))}
                                </div>
                                <div>
                                    <p className="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Imported evidence
                                    </p>
                                    <pre className="max-h-96 overflow-auto rounded-xl border bg-muted/40 p-4 text-xs whitespace-pre-wrap">
                                        {JSON.stringify(
                                            selected.metadata ?? {},
                                            null,
                                            2,
                                        )}
                                    </pre>
                                </div>
                            </div>
                        </>
                    )}
                </SheetContent>
            </Sheet>
        </>
    );
}

BarcodeRegistry.layout = {
    breadcrumbs: [{ title: 'Barcode registry', href: '/inventory/barcodes' }],
};
