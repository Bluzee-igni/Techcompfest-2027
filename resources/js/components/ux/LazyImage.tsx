import type { ReactNode } from 'react';
import { useState } from 'react';
import { SkeletonBlock } from '@/components/ux/SkeletonBlock';
import { cn } from '@/lib/utils';

type LazyImageProps = {
    src?: string;
    alt: string;
    aspectClass?: string;
    className?: string;
    imgClassName?: string;
    fallback?: ReactNode;
    priority?: boolean;
};

export function LazyImage({
    src,
    alt,
    aspectClass = 'aspect-[4/3]',
    className,
    imgClassName,
    fallback,
    priority = false,
}: LazyImageProps) {
    const [loaded, setLoaded] = useState(false);
    const [failed, setFailed] = useState(!src);

    if (failed || !src) {
        return (
            <div
                className={cn(
                    'relative w-full overflow-hidden',
                    aspectClass,
                    className,
                )}
            >
                {fallback ?? (
                    <SkeletonBlock className="h-full w-full rounded-none" />
                )}
            </div>
        );
    }

    return (
        <div
            className={cn(
                'relative w-full overflow-hidden bg-[#F4F0E8] dark:bg-[#162133]',
                aspectClass,
                className,
            )}
        >
            {!loaded && (
                <SkeletonBlock className="absolute inset-0 h-full w-full rounded-none" />
            )}
            <img
                src={src}
                alt={alt}
                loading={priority ? 'eager' : 'lazy'}
                decoding="async"
                onLoad={() => setLoaded(true)}
                onError={() => setFailed(true)}
                className={cn(
                    'h-full w-full object-cover transition-opacity duration-500 motion-reduce:transition-none',
                    loaded ? 'opacity-100' : 'opacity-0',
                    imgClassName,
                )}
            />
        </div>
    );
}
