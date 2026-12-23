import { Link, usePage } from '@inertiajs/react';
import {
    Boxes,
    CalendarDays,
    ClipboardList,
    House,
    Menu,
    ReceiptIndianRupee,
} from 'lucide-react';
import type { ComponentType, SVGProps } from 'react';
import { useSidebar } from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { useTranslation } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Tab = {
    key: string;
    label: string;
    href: string;
    icon: ComponentType<SVGProps<SVGSVGElement>>;
};

/**
 * Phone-only bottom navigation. Four destinations chosen from the user's
 * permissions plus a "More" button that opens the full menu, so the most
 * common journeys are one thumb-tap away and never hidden behind a hamburger.
 */
export function MobileTabBar() {
    const { authorization } = usePage().props;
    const { t } = useTranslation();
    const { isCurrentUrl } = useCurrentUrl();
    const { toggleSidebar } = useSidebar();
    const actions = authorization.actions as Record<
        string,
        Record<string, boolean> | undefined
    >;
    const fieldMode = authorization.fieldMode;
    const tabs: Tab[] = [
        { key: 'home', label: t('home'), href: '/dashboard', icon: House },
    ];
    if (fieldMode) {
        if (actions.visits?.view)
            tabs.push({
                key: 'visits',
                label: t('myVisits'),
                href: '/visits',
                icon: ClipboardList,
            });
        if (actions.visitMaterials?.view)
            tabs.push({
                key: 'materials',
                label: t('materials'),
                href: '/visit-materials',
                icon: Boxes,
            });
        if (actions.appointments?.view)
            tabs.push({
                key: 'schedule',
                label: t('schedule'),
                href: '/schedule',
                icon: CalendarDays,
            });
    } else {
        if (actions.appointments?.view)
            tabs.push({
                key: 'schedule',
                label: t('schedule'),
                href: '/schedule',
                icon: CalendarDays,
            });
        else if (actions.visits?.view)
            tabs.push({
                key: 'visits',
                label: t('fieldVisits'),
                href: '/visits',
                icon: ClipboardList,
            });
        if (authorization.modules.inventory)
            tabs.push({
                key: 'stock',
                label: t('stock'),
                href: actions.inventory?.view
                    ? '/inventory'
                    : '/visit-materials',
                icon: Boxes,
            });
        if (authorization.modules.finance)
            tabs.push({
                key: 'money',
                label: t('money'),
                href: '/finance',
                icon: ReceiptIndianRupee,
            });
    }

    return (
        <nav
            aria-label="Primary"
            className="fixed inset-x-0 bottom-0 z-30 border-t bg-background/95 pb-[env(safe-area-inset-bottom)] backdrop-blur supports-[backdrop-filter]:bg-background/80 md:hidden"
        >
            <ul
                className="grid"
                style={{
                    gridTemplateColumns: `repeat(${tabs.slice(0, 4).length + 1}, minmax(0, 1fr))`,
                }}
            >
                {tabs.slice(0, 4).map((tab) => {
                    const active = isCurrentUrl(tab.href, undefined, true);
                    return (
                        <li key={tab.key}>
                            <Link
                                href={tab.href}
                                aria-current={active ? 'page' : undefined}
                                className={cn(
                                    'flex min-h-16 flex-col items-center justify-center gap-1 text-[11px] font-medium',
                                    active
                                        ? 'text-primary'
                                        : 'text-muted-foreground',
                                )}
                            >
                                <span
                                    className={cn(
                                        'flex h-8 w-14 items-center justify-center rounded-full transition-colors',
                                        active && 'bg-primary/10',
                                    )}
                                >
                                    <tab.icon className="size-5" />
                                </span>
                                {tab.label}
                            </Link>
                        </li>
                    );
                })}
                <li>
                    <button
                        type="button"
                        onClick={toggleSidebar}
                        className="flex min-h-16 w-full flex-col items-center justify-center gap-1 text-[11px] font-medium text-muted-foreground"
                    >
                        <span className="flex h-8 w-14 items-center justify-center rounded-full">
                            <Menu className="size-5" />
                        </span>
                        {t('more')}
                    </button>
                </li>
            </ul>
        </nav>
    );
}
