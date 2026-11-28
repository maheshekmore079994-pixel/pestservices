import { Link } from '@inertiajs/react';
import {
    Boxes,
    CalendarDays,
    ChartNoAxesCombined,
    LayoutDashboard,
    ReceiptIndianRupee,
    ShieldCheck,
    UsersRound,
    UserRoundCog,
    Wrench,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavFooter } from '@/components/nav-footer';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { dashboard } from '@/routes';
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Dashboard',
        href: dashboard(),
        icon: LayoutDashboard,
    },
    {
        title: 'Clients & sites',
        href: '/clients',
        icon: UsersRound,
    },
    {
        title: 'Appointments',
        href: '/schedule',
        icon: CalendarDays,
    },
    {
        title: 'Stock & expiry',
        href: '/inventory',
        icon: Boxes,
    },
    {
        title: 'Equipment',
        href: '/equipment',
        icon: Wrench,
    },
    {
        title: 'Team',
        href: '/team',
        icon: UserRoundCog,
    },
    {
        title: 'Finance',
        href: '/finance',
        icon: ReceiptIndianRupee,
    },
    {
        title: 'Reports & audit',
        href: '/reports',
        icon: ChartNoAxesCombined,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Evidence protected',
        href: '/reports',
        icon: ShieldCheck,
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href={dashboard()} prefetch>
                                <AppLogo />
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent>
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter>
                <NavFooter items={footerNavItems} className="mt-auto" />
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
