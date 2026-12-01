import type { HTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export function SkeletonBlock({
    className,
    ...props
}: HTMLAttributes<HTMLDivElement>) {
    return (
        <div
            aria-hidden="true"
            className={cn(
                'rounded-xl bg-[#E8E1D3]/80 motion-safe:animate-pulse',
                className,
            )}
            {...props}
        />
    );
}
