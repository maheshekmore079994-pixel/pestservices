import { usePage } from '@inertiajs/react';

export default function AppLogo() {
    const { currentOrganization, name } = usePage().props;

    return (
        <>
            <div className="flex aspect-square size-9 items-center justify-center overflow-hidden rounded-xl bg-sidebar-primary/15 ring-1 ring-sidebar-primary/30">
                <img
                    src="/brand/natu-mascot.png"
                    alt=""
                    className="size-11 max-w-none object-contain object-top"
                />
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm leading-tight">
                <span className="truncate font-semibold text-sidebar-foreground">
                    {currentOrganization?.name ?? name}
                </span>
                <span className="truncate text-[10px] font-semibold tracking-[0.16em] text-sidebar-primary uppercase">
                    Service control
                </span>
            </div>
        </>
    );
}
