/**
 * Captures the browser's "install this site as an app" offer so a page can show
 * its own Install button. Chrome fires `beforeinstallprompt` once, early, often
 * before React mounts, so app.tsx calls `captureInstallPrompt()` at boot and
 * pages subscribe through `useInstallPrompt()`.
 */
import { useEffect, useState } from 'react';

type BeforeInstallPromptEvent = Event & {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
};

let deferred: BeforeInstallPromptEvent | null = null;
const listeners = new Set<() => void>();

function notify() {
    listeners.forEach((listener) => listener());
}

export function captureInstallPrompt() {
    if (typeof window === 'undefined') return;
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        deferred = event as BeforeInstallPromptEvent;
        notify();
    });
    window.addEventListener('appinstalled', () => {
        deferred = null;
        notify();
    });
}

export function isStandalone(): boolean {
    if (typeof window === 'undefined') return false;
    const nav = window.navigator as Navigator & { standalone?: boolean };
    return (
        window.matchMedia('(display-mode: standalone)').matches ||
        nav.standalone === true
    );
}

export type Platform = 'android' | 'ios' | 'desktop';

export function detectPlatform(): Platform {
    if (typeof navigator === 'undefined') return 'desktop';
    const ua = navigator.userAgent;
    if (/android/i.test(ua)) return 'android';
    if (/iphone|ipad|ipod/i.test(ua)) return 'ios';
    return 'desktop';
}

export function useInstallPrompt() {
    const [, bump] = useState(0);

    useEffect(() => {
        const listener = () => bump((n) => n + 1);
        listeners.add(listener);
        return () => {
            listeners.delete(listener);
        };
    }, []);

    return {
        canPrompt: deferred !== null,
        installed: isStandalone(),
        platform: detectPlatform(),
        install: async (): Promise<
            'accepted' | 'dismissed' | 'unavailable'
        > => {
            if (!deferred) return 'unavailable';
            const event = deferred;
            await event.prompt();
            const { outcome } = await event.userChoice;
            if (outcome === 'accepted') deferred = null;
            notify();
            return outcome;
        },
    };
}
