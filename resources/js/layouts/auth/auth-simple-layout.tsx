import { Link } from '@inertiajs/react';
import { LockKeyhole, ScanLine, ShieldCheck, WifiOff } from 'lucide-react';
import { useEffect, useState } from 'react';
import { isStandalone } from '@/lib/install-prompt';
import { home } from '@/routes';
import type { AuthLayoutProps } from '@/types';

const assurances = [
    {
        icon: ShieldCheck,
        title: 'Audit-ready operations',
        detail: 'Visits, stock, equipment, and approvals stay connected.',
    },
    {
        icon: ScanLine,
        title: 'Barcode evidence',
        detail: 'Track every disposable sticker and permanent asset tag.',
    },
    {
        icon: WifiOff,
        title: 'Field-first experience',
        detail: 'Responsive workflows designed for teams on the move.',
    },
];

export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    // Inside the installed app (home-screen install or the Android package) the install hint is noise.
    const [installed, setInstalled] = useState(false);
    useEffect(() => setInstalled(isStandalone()), []);

    return (
        <main className="relative min-h-svh overflow-hidden bg-emerald-950 text-white">
            <div className="auth-orb auth-orb-one" />
            <div className="auth-orb auth-orb-two" />
            <div className="relative grid min-h-svh lg:grid-cols-[minmax(0,1.1fr)_minmax(440px,.9fr)]">
                <section className="hidden min-h-svh flex-col justify-between p-10 lg:flex xl:p-14">
                    <Link
                        href={home()}
                        className="flex w-fit items-center gap-3"
                    >
                        <div className="flex size-12 items-center justify-center overflow-hidden rounded-2xl bg-white/10 ring-1 ring-white/15 backdrop-blur">
                            <img
                                src="/brand/natu-mascot.png"
                                alt=""
                                className="size-14 max-w-none object-contain"
                            />
                        </div>
                        <div className="leading-tight">
                            <span className="block text-sm font-semibold">
                                Nature Pest Services
                            </span>
                            <span className="block text-[10px] font-semibold tracking-[0.18em] text-lime-300 uppercase">
                                Service control
                            </span>
                        </div>
                    </Link>

                    <div className="grid max-w-2xl grid-cols-[minmax(0,1fr)_250px] items-center gap-8">
                        <div>
                            <p className="mb-4 text-xs font-semibold tracking-[0.2em] text-lime-300 uppercase">
                                Private operations workspace
                            </p>
                            <h1 className="max-w-lg font-display text-5xl leading-[1.02] tracking-tight xl:text-6xl">
                                Every service visit. Every item. Accounted for.
                            </h1>
                            <p className="mt-5 max-w-lg text-base leading-7 text-emerald-100/80">
                                One secure command centre for office teams,
                                field technicians, stock evidence, and
                                management decisions.
                            </p>
                        </div>
                        <div className="relative flex h-80 items-end justify-center">
                            <div className="absolute bottom-4 h-14 w-52 rounded-[50%] bg-black/25 blur-xl" />
                            <div className="scanner-beam absolute top-20 right-1 left-1 h-px bg-gradient-to-r from-transparent via-lime-300 to-transparent shadow-[0_0_20px_4px_rgba(190,242,100,.35)]" />
                            <img
                                src="/brand/natu-mascot.png"
                                alt="Natu, Nature Pest Services mascot"
                                className="premium-float relative h-72 w-72 object-contain drop-shadow-2xl"
                            />
                        </div>
                    </div>

                    <div className="grid max-w-3xl gap-3 xl:grid-cols-3">
                        {assurances.map(
                            ({ icon: Icon, title: itemTitle, detail }) => (
                                <div
                                    key={itemTitle}
                                    className="rounded-2xl border border-white/10 bg-white/[0.06] p-4 backdrop-blur-sm"
                                >
                                    <Icon className="size-5 text-lime-300" />
                                    <p className="mt-3 text-sm font-semibold">
                                        {itemTitle}
                                    </p>
                                    <p className="mt-1 text-xs leading-5 text-emerald-100/65">
                                        {detail}
                                    </p>
                                </div>
                            ),
                        )}
                    </div>
                </section>

                <section className="flex min-h-svh items-center justify-center bg-background p-4 text-foreground sm:p-8 lg:rounded-l-[2.5rem] lg:p-12">
                    <div className="auth-panel-enter w-full max-w-md">
                        <Link
                            href={home()}
                            className="mb-8 flex items-center gap-3 lg:hidden"
                        >
                            <div className="flex size-12 items-center justify-center overflow-hidden rounded-2xl bg-emerald-100 ring-1 ring-emerald-200 dark:bg-emerald-950 dark:ring-emerald-800">
                                <img
                                    src="/brand/natu-mascot.png"
                                    alt=""
                                    className="size-14 max-w-none object-contain"
                                />
                            </div>
                            <div className="leading-tight">
                                <span className="block text-sm font-semibold text-emerald-950 dark:text-emerald-50">
                                    Nature Pest Services
                                </span>
                                <span className="block text-[10px] font-semibold tracking-[0.16em] text-emerald-700 uppercase dark:text-emerald-300">
                                    Service control
                                </span>
                            </div>
                        </Link>

                        <div className="mb-7">
                            <div className="mb-4 flex size-11 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700 ring-1 ring-emerald-100 dark:bg-emerald-950 dark:text-emerald-300 dark:ring-emerald-900">
                                <LockKeyhole className="size-5" />
                            </div>
                            <h2 className="font-display text-4xl tracking-tight">
                                {title}
                            </h2>
                            <p className="mt-2 text-sm text-muted-foreground">
                                {description}
                            </p>
                        </div>

                        <div className="rounded-2xl border bg-card p-5 shadow-xl shadow-black/5 sm:p-6">
                            {children}
                        </div>
                        {!installed && (
                            <p className="mt-5 text-center text-xs text-muted-foreground">
                                Works on your phone too: open this page in
                                Chrome or Safari and choose “Add to Home
                                screen”.
                            </p>
                        )}
                    </div>
                </section>
            </div>
        </main>
    );
}
