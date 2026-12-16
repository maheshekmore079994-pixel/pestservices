/**
 * Encrypted offline outbox.
 *
 * Commands the field app cannot deliver are queued in IndexedDB, encrypted
 * at rest with a non-extractable AES-GCM key that never leaves this browser
 * profile. Replays go through `POST /sync`, where every command is validated
 * and executed by the same domain action as its online counterpart and
 * answered with an append-only receipt. Receipts decide what happens to a
 * queued entry: applied/duplicate entries are removed, rejected and conflict
 * entries stay visible in the conflict queue until a person dismisses them.
 */
export type OutboxCommandType =
    | 'service_visits.start'
    | 'service_visits.submit'
    | 'visit_materials.outcome';

export type OutboxStatus = 'pending' | 'syncing' | 'rejected' | 'conflict';

export type OutboxEntry = {
    id: string;
    type: OutboxCommandType;
    label: string;
    params: Record<string, string>;
    payload: Record<string, unknown>;
    deviceCapturedAt: string;
    queuedAt: string;
    attempts: number;
    status: OutboxStatus;
    message: string | null;
    receiptId: string | null;
};

export type SyncReceipt = {
    id: string;
    commandId: string;
    type: string;
    status: 'applied' | 'duplicate' | 'rejected' | 'conflict';
    message: string | null;
    resultType: string | null;
    resultId: string | null;
    deviceCapturedAt: string | null;
    processedAt: string;
};

type StoredRecord = {
    id: string;
    status: OutboxStatus;
    queuedAt: string;
    iv: ArrayBuffer;
    cipher: ArrayBuffer;
};

const DB_NAME = 'naturepest-outbox';
const DB_VERSION = 1;
const ENTRIES = 'entries';
const KEYS = 'keys';
const EVENT = 'naturepest:outbox';

const hasIndexedDb = () =>
    typeof indexedDB !== 'undefined' && typeof crypto?.subtle !== 'undefined';

function openDatabase(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;
            if (!db.objectStoreNames.contains(ENTRIES)) {
                const store = db.createObjectStore(ENTRIES, { keyPath: 'id' });
                store.createIndex('status', 'status');
                store.createIndex('queuedAt', 'queuedAt');
            }
            if (!db.objectStoreNames.contains(KEYS)) {
                db.createObjectStore(KEYS, { keyPath: 'name' });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

function transact<T>(
    db: IDBDatabase,
    store: string,
    mode: IDBTransactionMode,
    run: (store: IDBObjectStore) => IDBRequest<T>,
): Promise<T> {
    return new Promise((resolve, reject) => {
        const request = run(db.transaction(store, mode).objectStore(store));
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function encryptionKey(db: IDBDatabase): Promise<CryptoKey> {
    const existing = await transact<
        { name: string; key: CryptoKey } | undefined
    >(
        db,
        KEYS,
        'readonly',
        (store) =>
            store.get('outbox') as IDBRequest<
                { name: string; key: CryptoKey } | undefined
            >,
    );
    if (existing?.key) return existing.key;
    const key = await crypto.subtle.generateKey(
        { name: 'AES-GCM', length: 256 },
        false,
        ['encrypt', 'decrypt'],
    );
    await transact(db, KEYS, 'readwrite', (store) =>
        store.put({ name: 'outbox', key }),
    );
    return key;
}

async function seal(key: CryptoKey, entry: OutboxEntry): Promise<StoredRecord> {
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const cipher = await crypto.subtle.encrypt(
        { name: 'AES-GCM', iv },
        key,
        new TextEncoder().encode(JSON.stringify(entry)),
    );
    return {
        id: entry.id,
        status: entry.status,
        queuedAt: entry.queuedAt,
        iv: iv.buffer,
        cipher,
    };
}

async function unseal(
    key: CryptoKey,
    record: StoredRecord,
): Promise<OutboxEntry> {
    const plain = await crypto.subtle.decrypt(
        { name: 'AES-GCM', iv: new Uint8Array(record.iv) },
        key,
        record.cipher,
    );
    return JSON.parse(new TextDecoder().decode(plain)) as OutboxEntry;
}

function notify(): void {
    if (typeof window !== 'undefined') {
        window.dispatchEvent(new CustomEvent(EVENT));
    }
}

export function onOutboxChange(listener: () => void): () => void {
    window.addEventListener(EVENT, listener);
    return () => window.removeEventListener(EVENT, listener);
}

export function deviceId(): string {
    const storageKey = 'naturepest:device-id';
    let id = localStorage.getItem(storageKey);
    if (!id) {
        id = `dev-${crypto.randomUUID().replaceAll('-', '')}`;
        localStorage.setItem(storageKey, id);
    }
    return id;
}

export async function listOutbox(): Promise<OutboxEntry[]> {
    if (!hasIndexedDb()) return [];
    const db = await openDatabase();
    try {
        const key = await encryptionKey(db);
        const records = await transact<StoredRecord[]>(
            db,
            ENTRIES,
            'readonly',
            (store) => store.getAll() as IDBRequest<StoredRecord[]>,
        );
        const entries = await Promise.all(
            records.map((record) => unseal(key, record)),
        );
        return entries.sort((a, b) => a.queuedAt.localeCompare(b.queuedAt));
    } finally {
        db.close();
    }
}

async function writeEntry(entry: OutboxEntry): Promise<void> {
    const db = await openDatabase();
    try {
        const key = await encryptionKey(db);
        const sealed = await seal(key, entry);
        await transact(db, ENTRIES, 'readwrite', (store) => store.put(sealed));
    } finally {
        db.close();
    }
}

export async function enqueue(input: {
    type: OutboxCommandType;
    label: string;
    params?: Record<string, string>;
    payload: Record<string, unknown>;
    deviceCapturedAt?: string;
}): Promise<OutboxEntry> {
    const entry: OutboxEntry = {
        id: `cmd-${crypto.randomUUID().replaceAll('-', '')}`,
        type: input.type,
        label: input.label,
        params: input.params ?? {},
        payload: input.payload,
        deviceCapturedAt: input.deviceCapturedAt ?? new Date().toISOString(),
        queuedAt: new Date().toISOString(),
        attempts: 0,
        status: 'pending',
        message: null,
        receiptId: null,
    };
    await writeEntry(entry);
    notify();
    return entry;
}

export async function removeEntry(id: string): Promise<void> {
    if (!hasIndexedDb()) return;
    const db = await openDatabase();
    try {
        await transact(db, ENTRIES, 'readwrite', (store) => store.delete(id));
    } finally {
        db.close();
    }
    notify();
}

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

export type ReplayOutcome = {
    sent: number;
    applied: number;
    duplicate: number;
    rejected: number;
    conflict: number;
    offline: boolean;
    revoked: boolean;
    error: string | null;
};

let replaying: Promise<ReplayOutcome> | null = null;

/**
 * Send every pending entry to the server and reconcile the queue with the
 * receipts. Safe to call repeatedly: concurrent calls share one replay.
 */
export function replayOutbox(): Promise<ReplayOutcome> {
    if (replaying) return replaying;
    replaying = doReplay().finally(() => {
        replaying = null;
    });
    return replaying;
}

async function doReplay(): Promise<ReplayOutcome> {
    const outcome: ReplayOutcome = {
        sent: 0,
        applied: 0,
        duplicate: 0,
        rejected: 0,
        conflict: 0,
        offline: false,
        revoked: false,
        error: null,
    };
    if (typeof navigator !== 'undefined' && !navigator.onLine) {
        outcome.offline = true;
        return outcome;
    }
    const pending = (await listOutbox()).filter(
        (entry) => entry.status === 'pending' || entry.status === 'syncing',
    );
    if (pending.length === 0) return outcome;

    for (const entry of pending) {
        await writeEntry({
            ...entry,
            status: 'syncing',
            attempts: entry.attempts + 1,
        });
    }
    notify();

    try {
        const response = await fetch('/sync', {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken(),
                'X-Request-ID': crypto.randomUUID(),
            },
            body: JSON.stringify({
                device: {
                    device_id: deviceId(),
                    label: navigator.userAgent.slice(0, 255),
                    platform: navigator.platform?.slice(0, 120) ?? null,
                },
                commands: pending.map((entry) => ({
                    id: entry.id,
                    type: entry.type,
                    params: entry.params,
                    payload: entry.payload,
                    device_captured_at: entry.deviceCapturedAt,
                    queued_at: entry.queuedAt,
                })),
            }),
        });
        outcome.sent = pending.length;

        if (response.status === 403) {
            const body = (await response.json().catch(() => ({}))) as {
                device_revoked?: boolean;
                message?: string;
            };
            outcome.revoked = body.device_revoked === true;
            outcome.error = body.message ?? 'Sync was refused.';
            for (const entry of pending) {
                await writeEntry({
                    ...entry,
                    status: 'conflict',
                    message: outcome.error,
                });
            }
            notify();
            return outcome;
        }

        if (!response.ok) {
            outcome.error = `Sync failed with status ${response.status}.`;
            for (const entry of pending) {
                await writeEntry({ ...entry, status: 'pending' });
            }
            notify();
            return outcome;
        }

        const body = (await response.json()) as { receipts: SyncReceipt[] };
        const byCommand = new Map(body.receipts.map((r) => [r.commandId, r]));

        for (const entry of pending) {
            const receipt = byCommand.get(entry.id);
            if (!receipt) {
                await writeEntry({ ...entry, status: 'pending' });
                continue;
            }
            outcome[receipt.status] += 1;
            if (
                receipt.status === 'applied' ||
                receipt.status === 'duplicate'
            ) {
                await removeEntry(entry.id);
            } else {
                await writeEntry({
                    ...entry,
                    status: receipt.status,
                    message: receipt.message,
                    receiptId: receipt.id,
                });
            }
        }
    } catch (error) {
        outcome.offline = true;
        outcome.error =
            error instanceof Error ? error.message : 'Network unavailable.';
        for (const entry of pending) {
            await writeEntry({ ...entry, status: 'pending' });
        }
    }
    notify();
    return outcome;
}
