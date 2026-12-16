import { usePage } from '@inertiajs/react';
import { motion, useReducedMotion } from 'motion/react';
import { AppContent } from '@/components/app-content';
import { AppShell } from '@/components/app-shell';
import { AppSidebar } from '@/components/app-sidebar';
import { AppSidebarHeader } from '@/components/app-sidebar-header';
import { SiteFooter } from '@/components/site-footer';
import type { AppLayoutProps } from '@/types';

export default function AppSidebarLayout({
    children,
    breadcrumbs = [],
}: AppLayoutProps) {
    const { url } = usePage();
    const shouldReduceMotion = useReducedMotion();

    return (
        <AppShell variant="sidebar">
            <AppSidebar />
            <AppContent variant="sidebar" className="min-w-0 overflow-x-clip">
                <AppSidebarHeader breadcrumbs={breadcrumbs} />
                <motion.div
                    key={url.split('?')[0]}
                    initial={shouldReduceMotion ? false : { opacity: 0.94, y: 4 }}
                    animate={{ opacity: 1, y: 0 }}
                    transition={{
                        duration: shouldReduceMotion ? 0 : 0.16,
                        ease: [0.22, 1, 0.36, 1],
                    }}
                    className="flex min-h-0 flex-1 flex-col px-4 pt-6 pb-8 sm:px-6"
                >
                    {children}
                </motion.div>
                <SiteFooter />
            </AppContent>
        </AppShell>
    );
}
