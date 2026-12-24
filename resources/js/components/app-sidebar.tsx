import { Link, usePage } from '@inertiajs/react';
import {
    Activity,
    Boxes,
    CalendarDays,
    ChartNoAxesCombined,
    ClipboardList,
    FileBarChart,
    LayoutDashboard,
    LocateFixed,
    MessageSquareText,
    PackageSearch,
    Route,
    ReceiptIndianRupee,
    ScanBarcode,
    ShieldCheck,
    Smartphone,
    UsersRound,
    UserRoundCog,
    Warehouse,
    Wrench,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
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
import { useTranslation } from '@/lib/i18n';

function LedgerSeal() {
    return (
        <div className="mx-2 mb-2 rounded-xl border border-sidebar-border bg-sidebar-accent/60 p-3 group-data-[collapsible=icon]:hidden">
            <div className="flex items-center gap-2">
                <ShieldCheck className="size-4 text-sidebar-primary" />
                <p className="text-xs font-semibold text-sidebar-foreground">
                    Evidence protected
                </p>
            </div>
            <p className="mt-1.5 text-[11px] leading-4 text-sidebar-foreground/70">
                Stock, visits, approvals and audit events are append-only.
                Corrections link to the original, never overwrite it.
            </p>
        </div>
    );
}

export function AppSidebar() {
    const { t } = useTranslation();
    const authorization = usePage().props.authorization;
    const modules = authorization.modules;
    const fieldMode = authorization.fieldMode;
    const visitActions = authorization.actions.visits as
        | {
              view?: boolean;
              execute?: boolean;
              review?: boolean;
              complete?: boolean;
          }
        | undefined;
    const materialActions = authorization.actions.visitMaterials as
        | { view?: boolean }
        | undefined;
    const appointmentActions = authorization.actions.appointments as
        | { view?: boolean; update?: boolean }
        | undefined;
    const workOrderActions = authorization.actions.workOrders as
        | { view?: boolean }
        | undefined;
    const inventoryActions = authorization.actions.inventory as
        | { view?: boolean }
        | undefined;
    const trackingActions = authorization.actions.tracking as
        | { view?: boolean }
        | undefined;
    const items: NavItem[] = [
        {
            title: fieldMode ? 'My day' : 'Dashboard',
            href: dashboard(),
            icon: LayoutDashboard,
        },
    ];
    if (modules.clients)
        items.push({
            title: 'Clients & sites',
            href: '/clients',
            icon: UsersRound,
            items: [
                {
                    title: 'Client directory',
                    href: '/clients',
                    icon: UsersRound,
                },
                {
                    title: 'Service locations',
                    href: '/service-sites',
                    icon: Warehouse,
                },
            ],
        });
    if (modules.appointments)
        items.push({
            title: 'Appointments',
            href: appointmentActions?.view
                ? '/schedule'
                : visitActions?.view
                  ? '/visits'
                  : '/visit-reviews',
            icon: CalendarDays,
            items: [
                ...(appointmentActions?.view
                    ? [
                          {
                              title: 'Schedule',
                              href: '/schedule',
                              icon: CalendarDays,
                          },
                          {
                              title: 'Dispatch queue',
                              href: '/schedule?status=dispatched',
                              icon: ClipboardList,
                          },
                          {
                              title: 'Field progress',
                              href: '/schedule?status=in_progress',
                              icon: PackageSearch,
                          },
                          ...(appointmentActions?.update
                              ? [
                                    {
                                        title: 'Day plan',
                                        href: '/schedule/route',
                                        icon: Route,
                                    },
                                ]
                              : []),
                      ]
                    : []),
                ...(workOrderActions?.view
                    ? [
                          {
                              title: 'Work orders & slips',
                              href: '/work-orders',
                              icon: ClipboardList,
                          },
                      ]
                    : []),
                ...(visitActions?.view
                    ? [
                          {
                              title: 'Field visits',
                              href: '/visits',
                              icon: PackageSearch,
                          },
                      ]
                    : []),
                ...(visitActions?.review || visitActions?.complete
                    ? [
                          {
                              title: 'Review & close',
                              href: '/visit-reviews',
                              icon: ShieldCheck,
                          },
                      ]
                    : []),
            ],
        });
    if (modules.inventory)
        items.push({
            title: 'Stock & expiry',
            href: inventoryActions?.view ? '/inventory' : '/visit-materials',
            icon: Boxes,
            items: [
                ...(inventoryActions?.view
                    ? [
                          {
                              title: 'Stock control',
                              href: '/inventory#products',
                              items: [
                                  {
                                      title: 'Products & batches',
                                      href: '/inventory#products',
                                      icon: Boxes,
                                  },
                                  {
                                      title: 'Expiry watch',
                                      href: '/inventory?expiry=expiring_90',
                                      icon: ShieldCheck,
                                  },
                                  {
                                      title: 'Locations',
                                      href: '/inventory#locations',
                                      icon: Warehouse,
                                  },
                              ],
                          },
                          {
                              title: 'Movement ledger',
                              href: '/inventory/movements',
                              icon: ClipboardList,
                          },
                      ]
                    : []),
                ...(materialActions?.view
                    ? [
                          {
                              title: 'Visit allocations',
                              href: '/visit-materials',
                              icon: PackageSearch,
                          },
                      ]
                    : []),
                ...(inventoryActions?.view
                    ? [
                          {
                              title: 'Scanner & barcodes',
                              href: '/inventory/barcodes',
                              icon: ScanBarcode,
                          },
                      ]
                    : []),
            ],
        });
    if (modules.equipment)
        items.push({
            title: 'Equipment',
            href: '/equipment',
            icon: Wrench,
            items: [
                { title: 'Asset register', href: '/equipment', icon: Wrench },
                {
                    title: 'Maintenance attention',
                    href: '/equipment?attention=due',
                    icon: ClipboardList,
                },
            ],
        });
    if (modules.team)
        items.push({
            title: 'Team & access',
            href: '/team',
            icon: UserRoundCog,
            items: [
                { title: 'Employees', href: '/team', icon: UserRoundCog },
                ...(trackingActions?.view
                    ? [
                          {
                              title: 'Team on the ground',
                              href: '/team/live',
                              icon: LocateFixed,
                          },
                      ]
                    : []),
                {
                    title: 'Roles & permissions',
                    href: '/roles',
                    icon: ShieldCheck,
                },
            ],
        });
    else if (trackingActions?.view)
        items.push({
            title: 'Team on the ground',
            href: '/team/live',
            icon: LocateFixed,
        });
    if (modules.messages)
        items.push({
            title: 'Messages sent',
            href: '/messages',
            icon: MessageSquareText,
        });
    if (modules.activity)
        items.push({
            title: 'Activity log',
            href: '/activity',
            icon: Activity,
        });
    if (modules.finance)
        items.push({
            title: 'Finance',
            href: '/finance',
            icon: ReceiptIndianRupee,
            items: [
                {
                    title: 'Invoices & receipts',
                    href: '/finance#documents',
                    icon: ReceiptIndianRupee,
                },
                {
                    title: 'Payments',
                    href: '/finance#payments',
                    icon: ClipboardList,
                },
                { title: 'Cash', href: '/finance#cash', icon: Warehouse },
                {
                    title: 'Expenses',
                    href: '/finance#expenses',
                    icon: FileBarChart,
                },
                {
                    title: 'Period locks',
                    href: '/finance#periods',
                    icon: ShieldCheck,
                },
            ],
        });
    if (modules.reports)
        items.push({
            title: 'Reports & audit',
            href: '/reports',
            icon: ChartNoAxesCombined,
            items: [
                {
                    title: 'Operational reports',
                    href: '/reports',
                    icon: FileBarChart,
                },
                {
                    title: 'Audit exports',
                    href: '/reports#exports',
                    icon: ShieldCheck,
                },
            ],
        });

    items.push({ title: t('getApp'), href: '/get-app', icon: Smartphone });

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
                <NavMain items={items} />
            </SidebarContent>
            <SidebarFooter>
                {!fieldMode && <LedgerSeal />}
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
