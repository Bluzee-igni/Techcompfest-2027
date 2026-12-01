import { usePage } from '@inertiajs/react';
import AuthEditorialLayout from '@/layouts/auth/auth-editorial-layout';

export default function AuthLayout({
    title = '',
    description = '',
    children,
}: {
    title?: string;
    description?: string;
    children: React.ReactNode;
}) {
    const { component } = usePage();

    const activeAuthMode =
        component === 'auth/login'
            ? 'login'
            : component === 'auth/register'
              ? 'register'
              : undefined;

    return (
        <AuthEditorialLayout
            title={title}
            description={description}
            activeAuthMode={activeAuthMode}
        >
            {children}
        </AuthEditorialLayout>
    );
}
