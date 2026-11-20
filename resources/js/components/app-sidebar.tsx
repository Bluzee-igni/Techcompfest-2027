import { Link } from '@inertiajs/react';
import {
    BookOpen,
    FolderGit2,
    Sparkles,
    History,
    ShieldCheck,
    Layers,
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
import type { NavItem } from '@/types';

const mainNavItems: NavItem[] = [
    {
        title: 'Rekomendasi Busana',
        href: '/planner',
        icon: Sparkles,
    },
    {
        title: 'Katalog Bahan',
        href: '/materials',
        icon: Layers,
    },
    {
        title: 'Riwayat Busana',
        href: '/outfits',
        icon: History,
    },
    {
        title: 'Profil Kenyamanan',
        href: '/profile/comfort',
        icon: ShieldCheck,
    },
];

const footerNavItems: NavItem[] = [
    {
        title: 'Repository',
        href: 'https://github.com/Bluzee-igni/Techcompfest-2027.git',
        icon: FolderGit2,
    },
    {
        title: 'Dokumentasi Sistem',
        href: 'https://github.com/Bluzee-igni/Techcompfest-2027.git',
        icon: BookOpen,
    },
];

export function AppSidebar() {
    return (
        <Sidebar collapsible="icon" variant="inset">
            <SidebarHeader>
                <SidebarMenu>
                    <SidebarMenuItem>
                        <SidebarMenuButton size="lg" asChild>
                            <Link href="/dashboard" prefetch>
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
