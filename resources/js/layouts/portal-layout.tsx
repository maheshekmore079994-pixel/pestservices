import { usePage } from '@inertiajs/react';
import type { PropsWithChildren } from 'react';

type PortalProps = {
    organization?: { name: string; phone: string | null };
};

/**
 * Public, read-only shell for client portal pages: no navigation, no session,
 * large type, brand colours. Everything a client needs is on the page itself.
 */
export default function PortalLayout({ children }: PropsWithChildren) {
    const { organization } = usePage().props as unknown as PortalProps;
    const name = organization?.name ?? 'Nature Pest Services';

    return (
        <div className="min-h-screen bg-[#f4f7f2] text-[#132118] dark:bg-[#0f1a14] dark:text-[#e6efe8]">
            <header className="grain relative overflow-hidden bg-[#1d3a2c] text-white">
                <div className="mx-auto flex w-full max-w-3xl items-center gap-3 px-4 py-4 md:px-6">
                    <img
                        src="/brand/natu-mascot.png"
                        alt=""
                        className="size-12 shrink-0 object-contain drop-shadow"
                    />
                    <div className="min-w-0">
                        <p className="truncate font-display text-xl tracking-tight">
                            {name}
                        </p>
                        <p className="text-xs text-emerald-100/80">
                            Client service portal
                        </p>
                    </div>
                </div>
            </header>
            <main className="mx-auto w-full max-w-3xl px-4 py-6 md:px-6 md:py-8">
                {children}
            </main>
            <footer className="mx-auto w-full max-w-3xl px-4 pb-10 text-center text-xs text-muted-foreground md:px-6">
                {organization?.phone ? (
                    <p>
                        Questions? Call{' '}
                        <a
                            className="font-semibold text-emerald-800 underline-offset-2 hover:underline dark:text-emerald-300"
                            href={`tel:${organization.phone}`}
                        >
                            {organization.phone}
                        </a>
                        .
                    </p>
                ) : null}
                <p className="mt-2">
                    This page is private to the link holder. Reports are sealed
                    records and cannot be edited after completion.
                </p>
            </footer>
        </div>
    );
}
