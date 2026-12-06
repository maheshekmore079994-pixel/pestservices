import { Head, Link, router } from '@inertiajs/react';
import {
    ArrowRight,
    ChevronLeft,
    ChevronRight,
    History,
    Search,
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

type Movement = {
    id: string;
    type: string;
    quantity: string;
    unitCode: string;
    occurredAt: string;
    reason: string | null;
    sourceType: string;
    sourceId: string;
    reversalOfId: string | null;
    product: { sku: string; name: string };
    lotNumber: string | null;
    fromLocation: string | null;
    toLocation: string | null;
    actorName: string;
};
type Props = {
    movements: {
        data: Movement[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    filters: { search: string; type: string; locationId: string };
    options: {
        types: string[];
        locations: { id: string; code: string; name: string }[];
    };
};

export default function StockMovements({ movements, filters, options }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [type, setType] = useState(filters.type);
    const [locationId, setLocationId] = useState(filters.locationId);
    const apply = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/inventory/movements',
            { search, type, location_id: locationId },
            { preserveState: true, replace: true },
        );
    };
    const pageHref = (page: number) =>
        `/inventory/movements?page=${page}&search=${encodeURIComponent(search)}&type=${type}&location_id=${locationId}`;

    return (
        <>
            <Head title="Stock movements" />
            <div className="mx-auto flex w-full max-w-[1600px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="rounded-2xl border bg-card p-5 shadow-sm md:p-6">
                    <p className="text-xs font-semibold tracking-[.15em] text-emerald-700 uppercase">
                        Inventory evidence
                    </p>
                    <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                        Stock movement ledger
                    </h1>
                    <p className="mt-1 text-sm text-muted-foreground">
                        Append-only receipts, issues, returns, transfers,
                        adjustments, and linked reversals.
                    </p>
                </section>
                <Card className="gap-0 overflow-hidden py-0 shadow-none">
                    <CardHeader className="border-b py-4">
                        <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle>Ledger entries</CardTitle>
                                <CardDescription>
                                    {movements.meta.from ?? 0}–
                                    {movements.meta.to ?? 0} of{' '}
                                    {movements.meta.total}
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
                                        placeholder="Product, lot, or source"
                                    />
                                </div>
                                <Select value={type} onValueChange={setType}>
                                    <SelectTrigger className="w-40">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All movement types
                                        </SelectItem>
                                        {options.types.map((item) => (
                                            <SelectItem key={item} value={item}>
                                                {item.replaceAll('_', ' ')}
                                            </SelectItem>
                                        ))}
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
                                    Apply
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {movements.data.length === 0 ? (
                            <div className="flex min-h-72 flex-col items-center justify-center text-center">
                                <History className="mb-3 size-10 text-emerald-700" />
                                <p className="font-medium">
                                    No matching movements
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Posted stock evidence will appear here.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y">
                                {movements.data.map((movement) => (
                                    <div
                                        key={movement.id}
                                        className="grid gap-3 p-4 lg:grid-cols-[130px_minmax(220px,1fr)_170px_130px_minmax(200px,.8fr)] lg:items-center"
                                    >
                                        <div>
                                            <Badge
                                                variant="outline"
                                                className="capitalize"
                                            >
                                                {movement.type.replaceAll(
                                                    '_',
                                                    ' ',
                                                )}
                                            </Badge>
                                            <p className="mt-1 font-mono text-[10px] text-muted-foreground">
                                                {movement.id}
                                            </p>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {movement.product.name}
                                            </p>
                                            <p className="mt-1 truncate text-xs text-muted-foreground">
                                                {movement.product.sku} ·{' '}
                                                {movement.lotNumber ?? 'No lot'}{' '}
                                                · {movement.actorName}
                                            </p>
                                        </div>
                                        <div className="flex items-center gap-2 text-xs">
                                            <span className="truncate">
                                                {movement.fromLocation ??
                                                    'External'}
                                            </span>
                                            <ArrowRight className="size-3.5 shrink-0 text-muted-foreground" />
                                            <span className="truncate">
                                                {movement.toLocation ??
                                                    'External'}
                                            </span>
                                        </div>
                                        <div>
                                            <p className="font-semibold tabular-nums">
                                                {Number(
                                                    movement.quantity,
                                                ).toLocaleString('en-IN')}{' '}
                                                {movement.unitCode}
                                            </p>
                                            <p className="text-[11px] text-muted-foreground">
                                                {movement.reversalOfId
                                                    ? 'Linked reversal'
                                                    : movement.sourceType}
                                            </p>
                                        </div>
                                        <div>
                                            <p className="text-xs">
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
                                            <p
                                                className="mt-1 truncate text-[11px] text-muted-foreground"
                                                title={
                                                    movement.reason ??
                                                    movement.sourceId
                                                }
                                            >
                                                {movement.reason ??
                                                    movement.sourceId}
                                            </p>
                                        </div>
                                    </div>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>
                {movements.meta.lastPage > 1 && (
                    <div className="flex items-center justify-between">
                        <p className="text-xs text-muted-foreground">
                            Page {movements.meta.currentPage} of{' '}
                            {movements.meta.lastPage}
                        </p>
                        <div className="flex gap-2">
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={movements.meta.currentPage === 1}
                            >
                                <Link
                                    href={pageHref(
                                        Math.max(
                                            1,
                                            movements.meta.currentPage - 1,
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
                                    movements.meta.currentPage ===
                                    movements.meta.lastPage
                                }
                            >
                                <Link
                                    href={pageHref(
                                        Math.min(
                                            movements.meta.lastPage,
                                            movements.meta.currentPage + 1,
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

StockMovements.layout = {
    breadcrumbs: [{ title: 'Stock movements', href: '/inventory/movements' }],
};
