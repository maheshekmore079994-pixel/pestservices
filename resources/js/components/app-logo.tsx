import { usePage } from '@inertiajs/react';

export default function AppLogo() {
    const { currentOrganization, name } = usePage().props;

    return (
        <>
            <div className="flex aspect-square size-9 items-center justify-center overflow-hidden rounded-xl bg-emerald-100 ring-1 ring-emerald-200 dark:bg-emerald-950 dark:ring-emerald-800">
                <img
                    src="/brand/natu-mascot.png"
                    alt=""
                    className="size-11 max-w-none object-contain object-top"
                />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold text-emerald-950 dark:text-emerald-50">
                    {currentOrganization?.name ?? name}
                </span>
                <span className="truncate text-[10px] font-medium tracking-[0.14em] text-emerald-700 uppercase dark:text-emerald-300">
                    Service control
                </span>
            </div>
        </>
    );
}
