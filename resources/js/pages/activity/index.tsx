import { Head, Link, router } from '@inertiajs/react';
import {
    Activity,
    ChevronLeft,
    ChevronRight,
    Eye,
    Search,
    ShieldCheck,
    UserRound,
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

type AuditEvent = {
    id: string;
    action: string;
    result: string;
    source: string;
    subjectType: string | null;
    subjectId: string | null;
    actor: { name: string; email: string } | null;
    occurredAt: string | null;
    requestId: string | null;
    metadata: Record<string, unknown> | null;
};
type Props = {
    events: {
        data: AuditEvent[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    filters: { search: string; action: string; result: string };
    options: { actions: string[] };
};

const actionLabel = (action: string) =>
    action
        .replaceAll('.', ' ')
        .replace(/\b\w/g, (letter) => letter.toUpperCase());

export default function ActivityIndex({ events, filters, options }: Props) {
    const [search, setSearch] = useState(filters.search);
    const [action, setAction] = useState(filters.action);
    const [result, setResult] = useState(filters.result);
    const [selected, setSelected] = useState<AuditEvent | null>(null);
    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/activity',
            { search, action, result },
            { preserveState: true, replace: true },
        );
    };
    const pageHref = (page: number) =>
        `/activity?page=${page}&search=${encodeURIComponent(search)}&action=${encodeURIComponent(action)}&result=${result}`;
    const pages = Array.from(
        { length: Math.min(events.meta.lastPage, 5) },
        (_, index) => {
            const start = Math.max(
                1,
                Math.min(events.meta.currentPage - 2, events.meta.lastPage - 4),
            );

            return start + index;
        },
    );

    return (
        <>
            <Head title="Activity log" />
            <div className="mx-auto flex w-full max-w-[1500px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="flex flex-col gap-4 rounded-2xl border bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between md:p-6">
                    <div>
                        <p className="text-xs font-semibold tracking-[0.15em] text-emerald-700 uppercase">
                            Evidence & governance
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                            Organization activity
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            An append-only history of access, configuration, and
                            operational changes.
                        </p>
                    </div>
                    <div className="flex items-center gap-3 rounded-xl border bg-muted/30 px-4 py-3">
                        <ShieldCheck className="size-5 text-emerald-700" />
                        <div>
                            <p className="text-lg font-semibold tabular-nums">
                                {events.meta.total}
                            </p>
                            <p className="text-xs text-muted-foreground">
                                recorded events
                            </p>
                        </div>
                    </div>
                </section>

                <Card className="gap-0 overflow-hidden py-0 shadow-none">
                    <CardHeader className="border-b py-4">
                        <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle>Activity stream</CardTitle>
                                <CardDescription>
                                    {events.meta.from ?? 0}–
                                    {events.meta.to ?? 0} of {events.meta.total}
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
                                        placeholder="Action, actor, or record ID"
                                    />
                                </div>
                                <Select
                                    value={action}
                                    onValueChange={setAction}
                                >
                                    <SelectTrigger className="w-48">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All actions
                                        </SelectItem>
                                        {options.actions.map((option) => (
                                            <SelectItem
                                                key={option}
                                                value={option}
                                            >
                                                {actionLabel(option)}
                                            </SelectItem>
                                        ))}
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={result}
                                    onValueChange={setResult}
                                >
                                    <SelectTrigger className="w-32">
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All results
                                        </SelectItem>
                                        <SelectItem value="success">
                                            Success
                                        </SelectItem>
                                        <SelectItem value="failed">
                                            Failed
                                        </SelectItem>
                                        <SelectItem value="denied">
                                            Denied
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Apply
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {events.data.length === 0 ? (
                            <div className="flex min-h-72 flex-col items-center justify-center px-6 text-center">
                                <Activity className="mb-3 size-10 text-emerald-700" />
                                <p className="font-medium">
                                    No matching activity
                                </p>
                                <p className="mt-1 text-sm text-muted-foreground">
                                    Change the filters or complete an audited
                                    action.
                                </p>
                            </div>
                        ) : (
                            <div className="divide-y">
                                {events.data.map((event) => (
                                    <button
                                        key={event.id}
                                        type="button"
                                        onClick={() => setSelected(event)}
                                        className="grid w-full gap-3 p-4 text-left transition-colors hover:bg-muted/40 focus-visible:bg-muted focus-visible:outline-none sm:grid-cols-[150px_minmax(220px,1fr)_minmax(180px,.8fr)_120px_44px] sm:items-center"
                                    >
                                        <div>
                                            <p className="text-xs font-semibold">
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
                                                    : 'Unknown time'}
                                            </p>
                                            <p className="mt-1 text-[11px] text-muted-foreground capitalize">
                                                {event.source}
                                            </p>
                                        </div>
                                        <div className="min-w-0">
                                            <p className="truncate text-sm font-semibold">
                                                {actionLabel(event.action)}
                                            </p>
                                            <p className="mt-1 truncate font-mono text-[11px] text-muted-foreground">
                                                {event.subjectType ?? 'Record'}{' '}
                                                · {event.subjectId ?? '—'}
                                            </p>
                                        </div>
                                        <div className="flex min-w-0 items-center gap-2">
                                            <UserRound className="size-4 shrink-0 text-muted-foreground" />
                                            <div className="min-w-0">
                                                <p className="truncate text-xs font-medium">
                                                    {event.actor?.name ??
                                                        'System'}
                                                </p>
                                                <p className="truncate text-[11px] text-muted-foreground">
                                                    {event.actor?.email ??
                                                        'Automated event'}
                                                </p>
                                            </div>
                                        </div>
                                        <Badge
                                            variant={
                                                event.result === 'success'
                                                    ? 'secondary'
                                                    : 'destructive'
                                            }
                                            className="w-fit capitalize"
                                        >
                                            {event.result}
                                        </Badge>
                                        <Eye className="size-4 text-muted-foreground" />
                                    </button>
                                ))}
                            </div>
                        )}
                    </CardContent>
                </Card>

                {events.meta.lastPage > 1 && (
                    <nav
                        aria-label="Activity pagination"
                        className="flex flex-wrap items-center justify-between gap-3"
                    >
                        <p className="text-xs text-muted-foreground">
                            Page {events.meta.currentPage} of{' '}
                            {events.meta.lastPage}
                        </p>
                        <div className="flex items-center gap-1">
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={events.meta.currentPage === 1}
                            >
                                <Link
                                    href={pageHref(
                                        Math.max(
                                            1,
                                            events.meta.currentPage - 1,
                                        ),
                                    )}
                                >
                                    <ChevronLeft /> Previous
                                </Link>
                            </Button>
                            <div className="hidden items-center gap-1 sm:flex">
                                {pages.map((page) => (
                                    <Button
                                        key={page}
                                        asChild
                                        variant={
                                            page === events.meta.currentPage
                                                ? 'default'
                                                : 'outline'
                                        }
                                        size="icon"
                                        className="size-8"
                                    >
                                        <Link href={pageHref(page)}>
                                            {page}
                                        </Link>
                                    </Button>
                                ))}
                            </div>
                            <Button
                                asChild
                                variant="outline"
                                size="sm"
                                disabled={
                                    events.meta.currentPage ===
                                    events.meta.lastPage
                                }
                            >
                                <Link
                                    href={pageHref(
                                        Math.min(
                                            events.meta.lastPage,
                                            events.meta.currentPage + 1,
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
                                <SheetTitle>
                                    {actionLabel(selected.action)}
                                </SheetTitle>
                                <SheetDescription>
                                    Append-only event {selected.id}
                                </SheetDescription>
                            </SheetHeader>
                            <div className="grid gap-5 p-5 text-sm">
                                <div className="grid grid-cols-2 gap-3">
                                    <div className="rounded-xl border p-3">
                                        <p className="text-xs text-muted-foreground">
                                            Actor
                                        </p>
                                        <p className="mt-1 font-medium">
                                            {selected.actor?.name ?? 'System'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl border p-3">
                                        <p className="text-xs text-muted-foreground">
                                            Result
                                        </p>
                                        <p className="mt-1 font-medium capitalize">
                                            {selected.result}
                                        </p>
                                    </div>
                                    <div className="rounded-xl border p-3">
                                        <p className="text-xs text-muted-foreground">
                                            Record
                                        </p>
                                        <p className="mt-1 font-mono text-xs break-all">
                                            {selected.subjectType ?? 'Record'} ·{' '}
                                            {selected.subjectId ?? '—'}
                                        </p>
                                    </div>
                                    <div className="rounded-xl border p-3">
                                        <p className="text-xs text-muted-foreground">
                                            Request ID
                                        </p>
                                        <p className="mt-1 font-mono text-xs break-all">
                                            {selected.requestId ??
                                                'Not supplied'}
                                        </p>
                                    </div>
                                </div>
                                <div>
                                    <p className="mb-2 text-xs font-semibold tracking-wide text-muted-foreground uppercase">
                                        Event evidence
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

ActivityIndex.layout = {
    breadcrumbs: [{ title: 'Activity log', href: '/activity' }],
};
