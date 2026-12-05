import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    SidebarGroup,
    SidebarGroupLabel,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    SidebarMenuSub,
    SidebarMenuSubButton,
    SidebarMenuSubItem,
} from '@/components/ui/sidebar';
import { useCurrentUrl } from '@/hooks/use-current-url';
import type { NavItem } from '@/types';

function NestedNavItem({
    item,
    isCurrentUrl,
}: {
    item: NavItem;
    isCurrentUrl: (url: NavItem['href']) => boolean;
}) {
    const active =
        isCurrentUrl(item.href) ||
        (item.items?.some((child) => isCurrentUrl(child.href)) ?? false);
    if (!item.items?.length)
        return (
            <SidebarMenuSubItem>
                <SidebarMenuSubButton asChild isActive={active}>
                    <Link href={item.href} prefetch>
                        {item.icon && <item.icon />}
                        <span>{item.title}</span>
                    </Link>
                </SidebarMenuSubButton>
            </SidebarMenuSubItem>
        );

    return (
        <Collapsible asChild defaultOpen={active} className="group/nested">
            <SidebarMenuSubItem>
                <CollapsibleTrigger asChild>
                    <SidebarMenuSubButton
                        isActive={active}
                        className="cursor-pointer"
                    >
                        <span>{item.title}</span>
                        <ChevronRight className="ml-auto transition-transform group-data-[state=open]/nested:rotate-90" />
                    </SidebarMenuSubButton>
                </CollapsibleTrigger>
                <CollapsibleContent>
                    <SidebarMenuSub className="mr-0">
                        {item.items.map((child) => (
                            <NestedNavItem
                                key={`${item.title}-${child.title}`}
                                item={child}
                                isCurrentUrl={isCurrentUrl}
                            />
                        ))}
                    </SidebarMenuSub>
                </CollapsibleContent>
            </SidebarMenuSubItem>
        </Collapsible>
    );
}

export function NavMain({ items }: { items: NavItem[] }) {
    const { isCurrentUrl } = useCurrentUrl();
    return (
        <SidebarGroup className="px-2 py-0">
            <SidebarGroupLabel>Workspace</SidebarGroupLabel>
            <SidebarMenu>
                {items.map((item) => {
                    const active =
                        isCurrentUrl(item.href) ||
                        (item.items?.some((child) =>
                            isCurrentUrl(child.href),
                        ) ??
                            false);
                    if (!item.items?.length)
                        return (
                            <SidebarMenuItem key={item.title}>
                                <SidebarMenuButton
                                    asChild
                                    isActive={active}
                                    tooltip={{ children: item.title }}
                                >
                                    <Link href={item.href} prefetch>
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                    </Link>
                                </SidebarMenuButton>
                            </SidebarMenuItem>
                        );
                    return (
                        <Collapsible
                            key={item.title}
                            asChild
                            defaultOpen={active}
                            className="group/root"
                        >
                            <SidebarMenuItem>
                                <CollapsibleTrigger asChild>
                                    <SidebarMenuButton
                                        isActive={active}
                                        tooltip={{ children: item.title }}
                                        className="cursor-pointer"
                                    >
                                        {item.icon && <item.icon />}
                                        <span>{item.title}</span>
                                        <ChevronRight className="ml-auto transition-transform group-data-[state=open]/root:rotate-90" />
                                    </SidebarMenuButton>
                                </CollapsibleTrigger>
                                <CollapsibleContent>
                                    <SidebarMenuSub>
                                        <SidebarMenuSubItem>
                                            <SidebarMenuSubButton
                                                asChild
                                                isActive={isCurrentUrl(
                                                    item.href,
                                                )}
                                            >
                                                <Link href={item.href} prefetch>
                                                    <span>Overview</span>
                                                </Link>
                                            </SidebarMenuSubButton>
                                        </SidebarMenuSubItem>
                                        {item.items.map((child) => (
                                            <NestedNavItem
                                                key={`${item.title}-${child.title}`}
                                                item={child}
                                                isCurrentUrl={isCurrentUrl}
                                            />
                                        ))}
                                    </SidebarMenuSub>
                                </CollapsibleContent>
                            </SidebarMenuItem>
                        </Collapsible>
                    );
                })}
            </SidebarMenu>
        </SidebarGroup>
    );
}
