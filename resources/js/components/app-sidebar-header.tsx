import { usePage } from '@inertiajs/react';
import { Breadcrumbs } from '@/components/breadcrumbs';
import { DutyChip } from '@/components/duty-toggle';
import { SyncIndicator } from '@/components/sync-indicator';
import { ThemeToggle } from '@/components/theme-toggle';
import { SidebarTrigger } from '@/components/ui/sidebar';
import { useTranslation } from '@/lib/i18n';
import type { BreadcrumbItem as BreadcrumbItemType } from '@/types';

export function AppSidebarHeader({
    breadcrumbs = [],
}: {
    breadcrumbs?: BreadcrumbItemType[];
}) {
    const { currentOrganization } = usePage().props;
    const { locale } = useTranslation();
    const dateLocale =
        locale === 'hi' ? 'hi-IN' : locale === 'mr' ? 'mr-IN' : 'en-IN';
    const today = new Intl.DateTimeFormat(dateLocale, {
        weekday: 'short',
        day: 'numeric',
        month: 'short',
    }).format(new Date());

    return (
        <header className="sticky top-0 z-20 flex h-14 shrink-0 items-center gap-2 border-b bg-background/85 px-3 backdrop-blur supports-[backdrop-filter]:bg-background/70 md:h-16 md:px-5">
            <SidebarTrigger className="-ml-1 size-9" />
            <div className="mx-1 hidden h-5 w-px bg-border sm:block" />
            <div className="min-w-0 flex-1">
                <Breadcrumbs breadcrumbs={breadcrumbs} />
            </div>
            <div className="flex items-center gap-1.5">
                <div className="hidden items-center gap-2 rounded-full border bg-card px-3 py-1 text-xs text-muted-foreground md:flex">
                    <span className="live-dot" aria-hidden="true" />
                    <span className="tabular">{today}</span>
                    {currentOrganization && (
                        <>
                            <span className="text-border">|</span>
                            <span className="max-w-40 truncate font-medium text-foreground">
                                {currentOrganization.name}
                            </span>
                        </>
                    )}
                </div>
                <DutyChip />
                <SyncIndicator />
                <ThemeToggle className="size-9 rounded-full" />
            </div>
        </header>
    );
}
