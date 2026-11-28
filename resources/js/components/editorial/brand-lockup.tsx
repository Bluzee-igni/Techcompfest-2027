import { Link, usePage } from '@inertiajs/react';
import { useReducedMotion } from 'motion/react';
import { BRAND_CONFIG, resolveBrandName } from '@/config/brand';
import { scrollToPageTopFromAnchor } from '@/lib/editorial-scroll';
import { cn } from '@/lib/utils';
import { home } from '@/routes';

type BrandLockupProps = {
    href?: string;
    className?: string;
    onClick?: () => void;
    compact?: boolean;
    useViewTransition?: boolean;
};

export function BrandMarkIcon({ className }: { className?: string }) {
    return (
        <svg
            viewBox="0 0 24 24"
            fill="none"
            xmlns="http://www.w3.org/2000/svg"
            aria-hidden="true"
            className={cn('size-5', className)}
        >
            <path
                d="M5 7.5C7.8 5.2 10.6 5.2 12 7.5C13.4 9.8 16.2 9.8 19 7.5"
                stroke="currentColor"
                strokeWidth="1.75"
                strokeLinecap="round"
            />
            <path
                d="M5 12C7.8 9.7 10.6 9.7 12 12C13.4 14.3 16.2 14.3 19 12"
                stroke="currentColor"
                strokeWidth="1.75"
                strokeLinecap="round"
            />
            <path
                d="M5 16.5C7.8 14.2 10.6 14.2 12 16.5C13.4 18.8 16.2 18.8 19 16.5"
                stroke="currentColor"
                strokeWidth="1.75"
                strokeLinecap="round"
            />
        </svg>
    );
}

export function BrandLockup({
    href,
    className,
    onClick,
    compact = false,
    useViewTransition = true,
}: BrandLockupProps) {
    const page = usePage();
    const shouldReduceMotion = useReducedMotion();
    const inertiaName = (page.props as Record<string, unknown>)?.name;
    const brandTitle = resolveBrandName(inertiaName);
    const targetHref = href ?? home().url;
    const isRouteLink = !targetHref.startsWith('#');

    const lockupClasses = cn(
        'group inline-flex min-h-11 items-center gap-3 rounded-xl py-0.5 focus-visible:ring-2 focus-visible:ring-[#1B2436] focus-visible:ring-offset-2 focus-visible:outline-none',
        useViewTransition && 'brand-lockup-vt',
        className,
    );

    const content = (
        <>
            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-[#1B2436] text-white transition-transform duration-200 group-hover:scale-[1.03]">
                <BrandMarkIcon className="size-5" />
            </span>
            <span className="flex flex-col text-left leading-tight">
                <span className="font-editorial-serif text-lg font-semibold tracking-tight text-[#1B2436]">
                    {brandTitle}
                </span>
                {!compact && (
                    <span className="font-editorial-sans text-[11px] font-medium tracking-wide text-[#5B6577]">
                        {BRAND_CONFIG.subLabel}
                    </span>
                )}
            </span>
        </>
    );

    if (!isRouteLink) {
        return (
            <a
                href={targetHref}
                onClick={(event) => {
                    scrollToPageTopFromAnchor(
                        event,
                        targetHref,
                        Boolean(shouldReduceMotion),
                    );
                    onClick?.();
                }}
                className={lockupClasses}
            >
                {content}
            </a>
        );
    }

    return (
        <Link
            href={targetHref}
            prefetch="hover"
            viewTransition={useViewTransition}
            onClick={onClick}
            className={lockupClasses}
        >
            {content}
        </Link>
    );
}
