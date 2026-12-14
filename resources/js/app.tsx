import { createInertiaApp } from '@inertiajs/react';
import { MotionConfig } from 'motion/react';
import { TooltipProvider } from '@/components/ui/tooltip';
import { ToasterProvider } from '@/components/ux/ToasterProvider';
import { BRAND_CONFIG } from '@/config/brand';
import { initializeTheme } from '@/hooks/use-appearance';
import AppLayout from '@/layouts/app-layout';
import AuthLayout from '@/layouts/auth-layout';
import SettingsLayout from '@/layouts/settings/layout';

const appName = import.meta.env.VITE_APP_NAME || BRAND_CONFIG.fullName;

void createInertiaApp({
    title: (title) => (title ? `${title} - ${appName}` : appName),
    layout: (name) => {
        switch (true) {
            case name === 'welcome' || name.startsWith('errors/'):
                return null;
            case name.startsWith('auth/'):
                return AuthLayout;
            case name.startsWith('settings/'):
                return [AppLayout, SettingsLayout];
            default:
                // Pages outside settings/ wrap themselves with AppLayout explicitly
                return null;
        }
    },
    strictMode: true,
    withApp(app) {
        return (
            <MotionConfig reducedMotion="user">
                <TooltipProvider delayDuration={0}>
                    {app}
                    <ToasterProvider />
                </TooltipProvider>
            </MotionConfig>
        );
    },
    progress: {
        color: '#1B2436',
    },
});

initializeTheme();
