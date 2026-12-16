import { router } from '@inertiajs/react';
import {
    CloudOff,
    CloudUpload,
    RefreshCw,
    ShieldAlert,
    Trash2,
    Wifi,
} from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { useOutbox } from '@/hooks/use-outbox';
import { removeEntry, type OutboxEntry } from '@/lib/outbox';
import { cn } from '@/lib/utils';

const statusTone: Record<OutboxEntry['status'], string> = {
    pending: 'bg-amber-500/10 text-amber-700 dark:text-amber-300',
    syncing: 'bg-sky-500/10 text-sky-700 dark:text-sky-300',
    conflict: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
    rejected: 'bg-rose-500/10 text-rose-700 dark:text-rose-300',
};

function when(value: string): string {
    return new Intl.DateTimeFormat(undefined, {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(new Date(value));
}

export function SyncIndicator({ className }: { className?: string }) {
    const outbox = useOutbox();
    const [open, setOpen] = useState(false);
    const attention = outbox.conflicts > 0;
    const queued = outbox.pending > 0;
    const Icon = !outbox.online ? CloudOff : queued ? CloudUpload : Wifi;
    const label = !outbox.online
        ? 'Offline'
        : outbox.syncing
          ? 'Syncing'
          : queued
            ? `${outbox.pending} queued`
            : 'Online';

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                aria-label="Offline outbox and sync status"
                className={cn(
                    'flex h-9 items-center gap-1.5 rounded-full border px-3 text-xs font-medium transition-colors',
                    !outbox.online
                        ? 'border-amber-300 bg-amber-50 text-amber-900 dark:border-amber-800 dark:bg-amber-950/40 dark:text-amber-200'
                        : attention
                          ? 'border-rose-300 bg-rose-50 text-rose-900 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200'
                          : 'bg-card text-muted-foreground hover:text-foreground',
                    className,
                )}
            >
                <Icon
                    className={cn('size-3.5', outbox.syncing && 'animate-spin')}
                />
                <span className="hidden sm:inline">{label}</span>
                {attention && (
                    <span className="rounded-full bg-rose-600 px-1.5 text-[10px] font-semibold text-white tabular">
                        {outbox.conflicts}
                    </span>
                )}
            </button>
            <Dialog open={open} onOpenChange={setOpen}>
                <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-xl">
                    <DialogHeader>
                        <DialogTitle className="flex items-center gap-2">
                            <Icon className="size-5" /> Offline outbox
                        </DialogTitle>
                        <DialogDescription>
                            Field commands saved while offline are encrypted on
                            this device and replayed to the server, which
                            answers each one with a permanent receipt. Nothing
                            is marked done until the server confirms it.
                        </DialogDescription>
                    </DialogHeader>
                    <div className="flex flex-wrap items-center gap-2 text-xs">
                        <Badge variant="outline">
                            {outbox.online ? 'Connected' : 'No connection'}
                        </Badge>
                        <Badge variant="outline" className="tabular">
                            {outbox.pending} pending
                        </Badge>
                        <Badge
                            variant="outline"
                            className={cn(
                                'tabular',
                                attention && statusTone.conflict,
                            )}
                        >
                            {outbox.conflicts} need attention
                        </Badge>
                        <span className="flex-1" />
                        <Button
                            size="sm"
                            variant="outline"
                            disabled={!outbox.online || outbox.syncing}
                            onClick={() => void outbox.sync()}
                        >
                            <RefreshCw
                                className={cn(
                                    'size-4',
                                    outbox.syncing && 'animate-spin',
                                )}
                            />
                            Sync now
                        </Button>
                    </div>
                    {outbox.lastOutcome?.error && (
                        <p className="rounded-lg border border-rose-300/60 bg-rose-50 p-2 text-xs text-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                            <ShieldAlert className="mr-1 inline size-3.5" />
                            {outbox.lastOutcome.error}
                        </p>
                    )}
                    {outbox.entries.length === 0 ? (
                        <p className="rounded-lg border border-dashed p-4 text-center text-sm text-muted-foreground">
                            The outbox is empty. Everything recorded on this
                            device has been confirmed by the server.
                        </p>
                    ) : (
                        <ul className="divide-y rounded-lg border">
                            {outbox.entries.map((entry) => (
                                <li
                                    key={entry.id}
                                    className="flex flex-wrap items-start justify-between gap-2 p-3 text-sm"
                                >
                                    <div className="min-w-0">
                                        <p className="flex flex-wrap items-center gap-2 font-medium">
                                            {entry.label}
                                            <Badge
                                                variant="outline"
                                                className={
                                                    statusTone[entry.status]
                                                }
                                            >
                                                {entry.status}
                                            </Badge>
                                        </p>
                                        <p className="text-xs text-muted-foreground">
                                            Captured{' '}
                                            {when(entry.deviceCapturedAt)} ·
                                            queued {when(entry.queuedAt)} ·{' '}
                                            {entry.attempts} attempt
                                            {entry.attempts === 1 ? '' : 's'}
                                        </p>
                                        {entry.message && (
                                            <p className="mt-1 text-xs text-rose-700 dark:text-rose-300">
                                                {entry.message}
                                            </p>
                                        )}
                                        {entry.receiptId && (
                                            <p className="font-mono text-[10px] text-muted-foreground">
                                                receipt {entry.receiptId}
                                            </p>
                                        )}
                                    </div>
                                    {(entry.status === 'conflict' ||
                                        entry.status === 'rejected') && (
                                        <Button
                                            size="sm"
                                            variant="ghost"
                                            title="Dismiss from this device. The server receipt stays in the audit trail."
                                            onClick={() => {
                                                void removeEntry(entry.id).then(
                                                    () => router.reload(),
                                                );
                                            }}
                                        >
                                            <Trash2 className="size-4" />{' '}
                                            Dismiss
                                        </Button>
                                    )}
                                </li>
                            ))}
                        </ul>
                    )}
                    <p className="text-[11px] text-muted-foreground">
                        Conflicts mean the ledger changed before this command
                        arrived (for example the visit was already submitted by
                        the office). Re-enter the facts online with a reason;
                        the refused attempt is already recorded for audit.
                    </p>
                </DialogContent>
            </Dialog>
        </>
    );
}
