import type { Auth } from '@/types/auth';

declare module 'react' {
    interface InputHTMLAttributes<T> {
        passwordrules?: string;
    }
}

declare module '@inertiajs/core' {
    export interface InertiaConfig {
        sharedPageProps: {
            name: string;
            auth: Auth;
            authorization: {
                role: string | null;
                isAdministrator: boolean;
                fieldMode: boolean;
                modules: Record<
                    | 'dashboard'
                    | 'clients'
                    | 'appointments'
                    | 'workOrders'
                    | 'inventory'
                    | 'equipment'
                    | 'team'
                    | 'activity'
                    | 'messages'
                    | 'finance'
                    | 'reports',
                    boolean
                >;
                actions: Record<string, unknown>;
            };
            currentOrganization: { id: string; name: string } | null;
            locale: string;
            supportedLocales: Record<string, string>;
            sidebarOpen: boolean;
            duty: {
                sessionId: string;
                startedAt: string;
                pingCount: number;
                lastPingAt: string | null;
            } | null;
            tracking: { pingIntervalSeconds: number };
            [key: string]: unknown;
        };
    }
}
