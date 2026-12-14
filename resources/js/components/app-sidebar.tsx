import { Link } from '@inertiajs/react';
import {
    LayoutDashboard,
    CalendarCheck2,
    History,
    ShieldCheck,
    Layers,
    Gamepad2,
} from 'lucide-react';
import AppLogo from '@/components/app-logo';
import { NavMain } from '@/components/nav-main';
import { NavUser } from '@/components/nav-user';
import { ThemeToggle } from '@/components/theme-toggle';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';

const mainNavItems = [
    {
        title: 'Dashboard',
        href: '/dashboard',
        icon: LayoutDashboard,
    },
    {
        title: 'Kuis Profil Cepat',
        href: '/onboarding',
        icon: Gamepad2,
    },
    {
        title: 'Rencana Outfit',
        href: '/planner/v2',
        icon: CalendarCheck2,
    },
    {
        title: 'Panduan Bahan',
        href: '/materials',
        icon: Layers,
    },
    {
        title: 'Profil Kenyamanan',
        href: '/profile/comfort',
        icon: ShieldCheck,
    },
    {
        title: 'Riwayat Outfit',
        href: '/outfits',
        icon: History,
    },
];

export function AppSidebar() {
    const { state } = useSidebar();
    const isCollapsed = state === 'collapsed';

    return (
        <Sidebar collapsible="icon" variant="sidebar">
            <SidebarHeader className="pb-1">
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" className="h-16 px-2 hover:bg-transparent" asChild>
                            <Link href="/dashboard" prefetch>
                                {isCollapsed ? (
                                    <img
                                        src="/favicon.svg?v=3"
                                        alt="SkinFit"
                                        className="size-8 rounded-lg object-contain"
                                        draggable={false}
                                    />
                                ) : (
                                    <AppLogo />
                                )}
                            </Link>
                        </SidebarMenuButton>
                    </SidebarMenuItem>
                </SidebarMenu>
            </SidebarHeader>

            <SidebarContent className="pt-2">
                <NavMain items={mainNavItems} />
            </SidebarContent>

            <SidebarFooter className="gap-2">
                <div className={isCollapsed ? 'flex justify-center' : 'px-1'}>
                    <ThemeToggle
                        showLabel={!isCollapsed}
                        className={
                            isCollapsed
                                ? 'size-9 px-0'
                                : 'w-full justify-between border-sidebar-border bg-sidebar-accent/50 text-sidebar-foreground hover:bg-sidebar-accent'
                        }
                    />
                </div>
                <NavUser />
            </SidebarFooter>
        </Sidebar>
    );
}
