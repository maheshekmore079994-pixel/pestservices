import { useCallback, useEffect, useState } from 'react';
import {
    listOutbox,
    onOutboxChange,
    replayOutbox,
    type OutboxEntry,
    type ReplayOutcome,
} from '@/lib/outbox';

export type OutboxState = {
    online: boolean;
    entries: OutboxEntry[];
    pending: number;
    conflicts: number;
    syncing: boolean;
    lastOutcome: ReplayOutcome | null;
    sync: () => Promise<ReplayOutcome | null>;
    refresh: () => Promise<void>;
};

const REPLAY_INTERVAL_MS = 30_000;

export function useOutbox(): OutboxState {
    const [online, setOnline] = useState(
        typeof navigator === 'undefined' ? true : navigator.onLine,
    );
    const [entries, setEntries] = useState<OutboxEntry[]>([]);
    const [syncing, setSyncing] = useState(false);
    const [lastOutcome, setLastOutcome] = useState<ReplayOutcome | null>(null);

    const refresh = useCallback(async () => {
        setEntries(await listOutbox().catch(() => []));
    }, []);

    const sync = useCallback(async () => {
        if (!navigator.onLine) return null;
        setSyncing(true);
        try {
            const outcome = await replayOutbox();
            setLastOutcome(outcome);
            return outcome;
        } finally {
            setSyncing(false);
            await refresh();
        }
    }, [refresh]);

    useEffect(() => {
        void refresh();
        const stop = onOutboxChange(() => void refresh());
        const goOnline = () => {
            setOnline(true);
            void sync();
        };
        const goOffline = () => setOnline(false);
        const onVisible = () => {
            if (document.visibilityState === 'visible') void sync();
        };
        window.addEventListener('online', goOnline);
        window.addEventListener('offline', goOffline);
        document.addEventListener('visibilitychange', onVisible);
        const timer = window.setInterval(() => void sync(), REPLAY_INTERVAL_MS);
        void sync();
        return () => {
            stop();
            window.removeEventListener('online', goOnline);
            window.removeEventListener('offline', goOffline);
            document.removeEventListener('visibilitychange', onVisible);
            window.clearInterval(timer);
        };
    }, [refresh, sync]);

    return {
        online,
        entries,
        pending: entries.filter(
            (entry) => entry.status === 'pending' || entry.status === 'syncing',
        ).length,
        conflicts: entries.filter(
            (entry) =>
                entry.status === 'conflict' || entry.status === 'rejected',
        ).length,
        syncing,
        lastOutcome,
        sync,
        refresh,
    };
}
