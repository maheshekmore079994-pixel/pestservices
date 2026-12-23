import { router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState } from 'react';
import {
    currentPosition,
    deviceId,
    toDeviceLocation,
    type DeviceLocation,
} from '@/lib/geolocation';

export type DutyState = {
    allowed: boolean;
    onDuty: boolean;
    since: string | null;
    pingCount: number;
    lastPingAt: string | null;
    sharing: 'off' | 'waiting' | 'live' | 'denied';
    busy: boolean;
    start: () => Promise<void>;
    end: () => Promise<void>;
};

function csrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

/**
 * Runs the duty clock and, while on duty, watches the device position and
 * sends it to the server on the configured interval. The server is the
 * source of truth for "on duty": the shared `duty` prop drives everything.
 */
export function useDutyTracking(): DutyState {
    const { duty, tracking, authorization } = usePage().props;
    const allowed =
        (authorization.actions.tracking as { duty?: boolean } | undefined)
            ?.duty === true;
    const onDuty = duty !== null;
    const [busy, setBusy] = useState(false);
    const [sharing, setSharing] = useState<DutyState['sharing']>('off');
    const [pingCount, setPingCount] = useState(duty?.pingCount ?? 0);
    const [lastPingAt, setLastPingAt] = useState(duty?.lastPingAt ?? null);
    const latest = useRef<DeviceLocation | null>(null);
    const queue = useRef<DeviceLocation[]>([]);

    useEffect(() => {
        setPingCount(duty?.pingCount ?? 0);
        setLastPingAt(duty?.lastPingAt ?? null);
    }, [duty?.pingCount, duty?.lastPingAt]);

    const flush = useCallback(async () => {
        if (!navigator.onLine) return;
        const batch = [...queue.current];
        if (latest.current) batch.push(latest.current);
        if (batch.length === 0) return;
        queue.current = [];
        latest.current = null;
        try {
            const response = await fetch('/tracking/pings', {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': csrfToken(),
                },
                body: JSON.stringify({
                    device_id: deviceId(),
                    pings: batch.slice(-120),
                }),
            });
            if (response.status === 409) {
                // The server says we are off duty; refresh the shared prop.
                router.reload({ only: ['duty'] });
                return;
            }
            if (!response.ok) {
                queue.current = batch.slice(-120);
                return;
            }
            const data = (await response.json()) as {
                session?: { pingCount: number; lastPingAt: string | null };
            };
            if (data.session) {
                setPingCount(data.session.pingCount);
                setLastPingAt(data.session.lastPingAt);
            }
        } catch {
            queue.current = batch.slice(-120);
        }
    }, []);

    useEffect(() => {
        if (!allowed || !onDuty) {
            setSharing('off');
            return;
        }
        if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
            setSharing('denied');
            return;
        }
        setSharing('waiting');
        const watch = navigator.geolocation.watchPosition(
            (position) => {
                latest.current = toDeviceLocation(position);
                setSharing('live');
            },
            (error) => {
                if (error.code === error.PERMISSION_DENIED)
                    setSharing('denied');
            },
            { enableHighAccuracy: true, maximumAge: 15_000, timeout: 20_000 },
        );
        const interval = window.setInterval(
            () => void flush(),
            Math.max(30, tracking.pingIntervalSeconds) * 1000,
        );
        const onOnline = () => void flush();
        window.addEventListener('online', onOnline);
        const first = window.setTimeout(() => void flush(), 8_000);

        return () => {
            navigator.geolocation.clearWatch(watch);
            window.clearInterval(interval);
            window.clearTimeout(first);
            window.removeEventListener('online', onOnline);
        };
    }, [allowed, onDuty, tracking.pingIntervalSeconds, flush]);

    const start = useCallback(async () => {
        if (busy) return;
        setBusy(true);
        const location = await currentPosition();
        router.post(
            '/tracking/duty/start',
            { device_id: deviceId(), location },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }, [busy]);

    const end = useCallback(async () => {
        if (busy) return;
        setBusy(true);
        await flush();
        const location = await currentPosition(4000);
        router.post(
            '/tracking/duty/end',
            { reason: 'clock_off', location },
            { preserveScroll: true, onFinish: () => setBusy(false) },
        );
    }, [busy, flush]);

    return {
        allowed,
        onDuty,
        since: duty?.startedAt ?? null,
        pingCount,
        lastPingAt,
        sharing,
        busy,
        start,
        end,
    };
}
