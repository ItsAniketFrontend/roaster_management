import { Link, usePage } from '@inertiajs/react';
import {
    Building2,
    CalendarDays,
    Inbox,
    LayoutGrid,
    Users,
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
import company from '@/routes/company';
import people from '@/routes/people';
import requests from '@/routes/requests';
import roster from '@/routes/roster';
import type { NavItem } from '@/types';

export function AppSidebar() {
    const { props, url } = usePage();
    const { auth } = props;
    const managesRosters =
        auth.role?.value === 'company_admin' ||
        auth.role?.value === 'branch_manager';

    const mainNavItems: NavItem[] = [
        {
            title: 'Dashboard',
            href: dashboard(),
            icon: LayoutGrid,
        },
        ...(managesRosters
            ? [
                  {
                      title: 'Roster',
                      href: roster.index(),
                      icon: CalendarDays,
                      isActive: /\/roster(\?|$)/.test(url),
                  },
                  { title: 'People', href: people.index(), icon: Users },
                  { title: 'Requests', href: requests.index(), icon: Inbox },
              ]
            : []),
        ...(auth.role?.value === 'company_admin'
            ? [{ title: 'Company', href: company.show(), icon: Building2 }]
            : []),
    ];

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
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
