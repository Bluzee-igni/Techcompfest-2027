import { Link } from '@inertiajs/react';
import type { ComponentProps } from 'react';
import { cn } from '@/lib/utils';

type Props = ComponentProps<typeof Link>;

export default function TextLink({
    className = '',
    children,
    prefetch,
    ...props
}: Props) {
    const resolvedPrefetch =
        prefetch ??
        (!props.method || props.method === 'get' ? 'hover' : undefined);

    return (
        <Link
            prefetch={resolvedPrefetch}
            className={cn(
                'text-foreground underline decoration-neutral-300 underline-offset-4 transition-colors duration-300 ease-out hover:decoration-current! dark:decoration-neutral-500',
                className,
            )}
            {...props}
        >
            {children}
        </Link>
    );
}
