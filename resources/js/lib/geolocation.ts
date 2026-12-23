/**
 * Best-effort device position. Every caller treats `null` as "no position":
 * a visit still starts, duty still begins, nothing blocks on the GPS.
 */
export type DeviceLocation = {
    latitude: number;
    longitude: number;
    accuracy_m: number | null;
    speed_mps: number | null;
    captured_at: string;
};

export function toDeviceLocation(
    position: GeolocationPosition,
): DeviceLocation {
    const { coords } = position;

    return {
        latitude: Number(coords.latitude.toFixed(6)),
        longitude: Number(coords.longitude.toFixed(6)),
        accuracy_m: Number.isFinite(coords.accuracy)
            ? Number(coords.accuracy.toFixed(1))
            : null,
        speed_mps:
            coords.speed !== null && Number.isFinite(coords.speed)
                ? Number(Math.max(0, coords.speed).toFixed(2))
                : null,
        captured_at: new Date(position.timestamp).toISOString(),
    };
}

export function currentPosition(
    timeoutMs = 6000,
): Promise<DeviceLocation | null> {
    if (typeof navigator === 'undefined' || !('geolocation' in navigator)) {
        return Promise.resolve(null);
    }

    return new Promise((resolve) => {
        const timer = window.setTimeout(() => resolve(null), timeoutMs + 500);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                window.clearTimeout(timer);
                resolve(toDeviceLocation(position));
            },
            () => {
                window.clearTimeout(timer);
                resolve(null);
            },
            {
                enableHighAccuracy: true,
                timeout: timeoutMs,
                maximumAge: 30_000,
            },
        );
    });
}

export function deviceId(): string {
    const key = 'naturepest.device-id';
    try {
        const existing = window.localStorage.getItem(key);
        if (existing) return existing;
        const created = crypto.randomUUID();
        window.localStorage.setItem(key, created);
        return created;
    } catch {
        return 'unknown-device';
    }
}

export function directionsUrl(site: {
    latitude: number | null;
    longitude: number | null;
    address: string;
    name: string;
}) {
    const destination =
        site.latitude !== null && site.longitude !== null
            ? `${site.latitude},${site.longitude}`
            : `${site.name}, ${site.address}`;

    return `https://www.google.com/maps/dir/?api=1&destination=${encodeURIComponent(destination)}&travelmode=driving`;
}

export function mapsUrl(latitude: string | number, longitude: string | number) {
    return `https://www.google.com/maps/search/?api=1&query=${latitude},${longitude}`;
}
