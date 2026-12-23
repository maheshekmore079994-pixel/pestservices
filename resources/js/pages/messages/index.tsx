import { Head, Link, router } from '@inertiajs/react';
import {
    AlertTriangle,
    ChevronLeft,
    ChevronRight,
    MessageSquareText,
    Search,
    Settings2,
    ShieldAlert,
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
import { cn } from '@/lib/utils';

type Message = {
    id: string;
    channel: string;
    template: string;
    event: string;
    recipientType: string;
    recipientName: string | null;
    toPhone: string;
    body: string;
    status: string;
    provider: string | null;
    providerMessageId: string | null;
    error: string | null;
    attempts: number;
    createdAt: string;
    sentAt: string | null;
};

type Props = {
    messages: {
        data: Message[];
        meta: {
            currentPage: number;
            lastPage: number;
            total: number;
            from: number | null;
            to: number | null;
        };
    };
    counts: { sent: number; logged: number; failed: number; queued: number };
    gateway: { name: string; delivers: boolean };
    filters: {
        search: string;
        status: string;
        channel: string;
        template: string;
    };
    options: { templates: Record<string, string> };
    canConfigure: boolean;
};

const statusStyle: Record<string, string> = {
    sent: 'border-emerald-300 bg-emerald-50 text-emerald-800',
    logged: 'border-slate-300 bg-slate-50 text-slate-700',
    queued: 'border-sky-300 bg-sky-50 text-sky-800',
    failed: 'border-rose-300 bg-rose-50 text-rose-800',
    skipped: 'border-amber-300 bg-amber-50 text-amber-800',
};

const statusLabel: Record<string, string> = {
    sent: 'Sent',
    logged: 'Logged only',
    queued: 'Waiting to send',
    failed: 'Failed',
    skipped: 'Skipped',
};

const when = new Intl.DateTimeFormat('en-IN', {
    day: '2-digit',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
});

export default function MessagesIndex({
    messages,
    counts,
    gateway,
    filters,
    options,
    canConfigure,
}: Props) {
    const [search, setSearch] = useState(filters.search);
    const [status, setStatus] = useState(filters.status);
    const [channel, setChannel] = useState(filters.channel);
    const [template, setTemplate] = useState(filters.template);
    const [expanded, setExpanded] = useState<string | null>(null);

    const applyFilters = (event: React.FormEvent) => {
        event.preventDefault();
        router.get(
            '/messages',
            { search, status, channel, template },
            { preserveState: true, replace: true },
        );
    };
    const pageHref = (page: number) =>
        `/messages?page=${page}&search=${encodeURIComponent(search)}&status=${status}&channel=${channel}&template=${template}`;

    const tiles = [
        {
            label: 'Delivered (30 days)',
            value: counts.sent,
            tone: 'bg-emerald-500',
        },
        { label: 'Failed', value: counts.failed, tone: 'bg-rose-500' },
        { label: 'Waiting', value: counts.queued, tone: 'bg-sky-500' },
        { label: 'Logged only', value: counts.logged, tone: 'bg-slate-400' },
    ];

    return (
        <>
            <Head title="Messages sent" />
            <div className="mx-auto flex w-full max-w-[1400px] flex-1 flex-col gap-5 p-4 md:p-6">
                <section className="flex flex-col gap-4 rounded-2xl border bg-card p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between md:p-6">
                    <div>
                        <p className="eyebrow text-emerald-700">
                            <MessageSquareText className="mr-1 inline size-4" />{' '}
                            Client & staff messages
                        </p>
                        <h1 className="mt-1 text-2xl font-semibold tracking-tight">
                            Messages sent
                        </h1>
                        <p className="mt-1 max-w-2xl text-sm text-muted-foreground">
                            Every SMS or WhatsApp the system queued, with what
                            happened to it. Nothing is deleted; failures stay
                            visible until they are understood.
                        </p>
                    </div>
                    {canConfigure && (
                        <Button variant="outline" asChild>
                            <Link href="/settings/messaging">
                                <Settings2 /> Messaging settings
                            </Link>
                        </Button>
                    )}
                </section>

                {!gateway.delivers && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50/70 p-4 text-sm dark:bg-amber-950/30">
                        <ShieldAlert className="mt-0.5 size-5 shrink-0 text-amber-700" />
                        <p>
                            <span className="font-semibold">
                                No SMS provider is connected yet.
                            </span>{' '}
                            Messages are written to the server log only and show
                            here as “Logged only”. Nothing reaches a phone until
                            the provider is configured on the server.
                        </p>
                    </div>
                )}

                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {tiles.map((tile) => (
                        <Card
                            key={tile.label}
                            className="stat-tile relative overflow-hidden py-4 shadow-none"
                        >
                            <CardContent className="px-4">
                                <p className="text-2xl font-semibold tabular">
                                    {tile.value}
                                </p>
                                <p className="text-xs text-muted-foreground">
                                    {tile.label}
                                </p>
                                <span
                                    className={cn(
                                        'absolute inset-x-0 bottom-0 h-1 opacity-80',
                                        tile.tone,
                                    )}
                                />
                            </CardContent>
                        </Card>
                    ))}
                </div>

                <Card className="gap-0 overflow-hidden py-0 shadow-none">
                    <CardHeader className="border-b py-4">
                        <div className="flex flex-col gap-3 xl:flex-row xl:items-center xl:justify-between">
                            <div>
                                <CardTitle>Message log</CardTitle>
                                <CardDescription>
                                    {messages.meta.from ?? 0}–
                                    {messages.meta.to ?? 0} of{' '}
                                    {messages.meta.total}
                                </CardDescription>
                            </div>
                            <form
                                onSubmit={applyFilters}
                                className="flex w-full flex-wrap gap-2 xl:max-w-3xl"
                            >
                                <div className="relative min-w-48 flex-1">
                                    <Search className="absolute top-2.5 left-3 size-4 text-muted-foreground" />
                                    <Input
                                        value={search}
                                        onChange={(event) =>
                                            setSearch(event.target.value)
                                        }
                                        className="pl-9"
                                        placeholder="Name, number or text"
                                    />
                                </div>
                                <Select
                                    value={status}
                                    onValueChange={setStatus}
                                >
                                    <SelectTrigger
                                        className="w-40"
                                        aria-label="Delivery status"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All outcomes
                                        </SelectItem>
                                        {Object.entries(statusLabel).map(
                                            ([key, label]) => (
                                                <SelectItem
                                                    key={key}
                                                    value={key}
                                                >
                                                    {label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={channel}
                                    onValueChange={setChannel}
                                >
                                    <SelectTrigger
                                        className="w-36"
                                        aria-label="Channel"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            SMS & WhatsApp
                                        </SelectItem>
                                        <SelectItem value="sms">SMS</SelectItem>
                                        <SelectItem value="whatsapp">
                                            WhatsApp
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <Select
                                    value={template}
                                    onValueChange={setTemplate}
                                >
                                    <SelectTrigger
                                        className="w-56"
                                        aria-label="Message type"
                                    >
                                        <SelectValue />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="all">
                                            All message types
                                        </SelectItem>
                                        {Object.entries(options.templates).map(
                                            ([key, label]) => (
                                                <SelectItem
                                                    key={key}
                                                    value={key}
                                                >
                                                    {label}
                                                </SelectItem>
                                            ),
                                        )}
                                    </SelectContent>
                                </Select>
                                <Button type="submit" variant="outline">
                                    Apply
                                </Button>
                            </form>
                        </div>
                    </CardHeader>
                    <CardContent className="p-0">
                        {messages.data.length === 0 ? (
                            <div className="flex min-h-64 flex-col items-center justify-center px-6 text-center">
                                <MessageSquareText className="mb-3 size-10 text-emerald-700" />
                                <p className="font-medium">No messages yet</p>
                                <p className="mt-1 max-w-sm text-sm text-muted-foreground">
                                    Messages appear here when a visit is booked,
                                    moved, on the way or completed for a client
                                    with a mobile number.
                                </p>
                            </div>
                        ) : (
                            <ul className="divide-y">
                                {messages.data.map((message) => {
                                    const open = expanded === message.id;

                                    return (
                                        <li key={message.id}>
                                            <button
                                                type="button"
                                                onClick={() =>
                                                    setExpanded(
                                                        open
                                                            ? null
                                                            : message.id,
                                                    )
                                                }
                                                aria-expanded={open}
                                                className="grid w-full gap-2 p-4 text-left transition-colors hover:bg-muted/40 focus-visible:bg-muted focus-visible:outline-none sm:grid-cols-[130px_minmax(180px,.9fr)_minmax(240px,1.6fr)_130px] sm:items-center"
                                            >
                                                <div>
                                                    <p className="text-xs font-semibold tabular">
                                                        {when.format(
                                                            new Date(
                                                                message.createdAt,
                                                            ),
                                                        )}
                                                    </p>
                                                    <p className="mt-1 text-[11px] text-muted-foreground uppercase">
                                                        {message.channel}
                                                    </p>
                                                </div>
                                                <div className="min-w-0">
                                                    <p className="truncate text-sm font-semibold">
                                                        {message.recipientName ??
                                                            'Unknown recipient'}
                                                    </p>
                                                    <p className="mt-0.5 truncate font-mono text-xs text-muted-foreground">
                                                        {message.toPhone}
                                                    </p>
                                                </div>
                                                <div className="min-w-0">
                                                    <p className="text-xs font-medium text-emerald-800">
                                                        {message.event}
                                                    </p>
                                                    <p
                                                        className={cn(
                                                            'mt-0.5 text-sm text-muted-foreground',
                                                            !open && 'truncate',
                                                        )}
                                                    >
                                                        {message.body}
                                                    </p>
                                                    {open && message.error && (
                                                        <p className="mt-2 flex items-start gap-1.5 rounded-lg bg-rose-50 p-2 text-xs text-rose-800">
                                                            <AlertTriangle className="mt-0.5 size-3.5 shrink-0" />
                                                            {message.error}
                                                        </p>
                                                    )}
                                                    {open && (
                                                        <p className="mt-1 text-[11px] text-muted-foreground">
                                                            {message.provider
                                                                ? `via ${message.provider}`
                                                                : 'not sent yet'}
                                                            {message.providerMessageId
                                                                ? ` · ref ${message.providerMessageId}`
                                                                : ''}
                                                            {message.attempts >
                                                            1
                                                                ? ` · ${message.attempts} attempts`
                                                                : ''}
                                                        </p>
                                                    )}
                                                </div>
                                                <div className="sm:justify-self-end">
                                                    <Badge
                                                        variant="outline"
                                                        className={cn(
                                                            'text-[11px]',
                                                            statusStyle[
                                                                message.status
                                                            ],
                                                        )}
                                                    >
                                                        {statusLabel[
                                                            message.status
                                                        ] ?? message.status}
                                                    </Badge>
                                                </div>
                                            </button>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </CardContent>
                    {messages.meta.lastPage > 1 && (
                        <div className="flex items-center justify-between border-t px-4 py-3 text-sm">
                            <span className="text-muted-foreground">
                                Page {messages.meta.currentPage} of{' '}
                                {messages.meta.lastPage}
                            </span>
                            <div className="flex gap-2">
                                <Button
                                    variant="outline"
                                    size="sm"
                                    asChild
                                    disabled={messages.meta.currentPage <= 1}
                                >
                                    <Link
                                        href={pageHref(
                                            Math.max(
                                                1,
                                                messages.meta.currentPage - 1,
                                            ),
                                        )}
                                        aria-label="Previous page"
                                    >
                                        <ChevronLeft /> Previous
                                    </Link>
                                </Button>
                                <Button
                                    variant="outline"
                                    size="sm"
                                    asChild
                                    disabled={
                                        messages.meta.currentPage >=
                                        messages.meta.lastPage
                                    }
                                >
                                    <Link
                                        href={pageHref(
                                            Math.min(
                                                messages.meta.lastPage,
                                                messages.meta.currentPage + 1,
                                            ),
                                        )}
                                        aria-label="Next page"
                                    >
                                        Next <ChevronRight />
                                    </Link>
                                </Button>
                            </div>
                        </div>
                    )}
                </Card>
            </div>
        </>
    );
}

MessagesIndex.layout = {
    breadcrumbs: [{ title: 'Messages sent', href: '/messages' }],
};
