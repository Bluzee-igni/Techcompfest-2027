import { Link } from '@inertiajs/react';
import { motion, useReducedMotion } from 'motion/react';
import { cn } from '@/lib/utils';

export type SegmentedOption = {
    value: string;
    label: string;
    href?: string | { url: string; method?: string };
};

type SegmentedToggleProps = {
    options: SegmentedOption[];
    activeValue: string;
    layoutId?: string;
    onSelect?: (value: string) => void;
    className?: string;
    ariaLabel?: string;
};

export function SegmentedToggle({
    options,
    activeValue,
    layoutId = 'editorial-segmented-pill',
    onSelect,
    className,
    ariaLabel = 'Pilih mode',
}: SegmentedToggleProps) {
    const shouldReduceMotion = useReducedMotion();

    return (
        <div
            role="tablist"
            aria-label={ariaLabel}
            className={cn(
                'relative inline-flex items-center rounded-xl border border-[#E6E1D6] bg-[#F4F0E8] p-1 dark:border-[#273752] dark:bg-[#131D2E]',
                className,
            )}
        >
            {options.map((option) => {
                const isActive = option.value === activeValue;
                const itemClasses = cn(
                    'relative z-10 inline-flex min-h-9 min-w-[96px] items-center justify-center rounded-lg px-5 py-1.5 text-center text-sm font-medium transition-colors duration-200 focus-visible:ring-2 focus-visible:ring-[#1C2940] focus-visible:outline-none dark:focus-visible:ring-[#8FA8C8]',
                    isActive
                        ? 'text-white'
                        : 'text-[#5C6B80] hover:text-[#1C2940] dark:text-[#9FB0C7] dark:hover:text-[#EBF0F7]',
                );

                const activeBackground = isActive ? (
                    <motion.span
                        layoutId={shouldReduceMotion ? undefined : layoutId}
                        transition={
                            shouldReduceMotion
                                ? { duration: 0 }
                                : {
                                      type: 'spring',
                                      stiffness: 420,
                                      damping: 34,
                                  }
                        }
                        className="absolute inset-0 -z-10 rounded-lg bg-[#1C2940] shadow-xs dark:bg-[#2B4166]"
                        aria-hidden="true"
                    />
                ) : null;

                if (option.href) {
                    const targetHref =
                        typeof option.href === 'string'
                            ? option.href
                            : option.href.url;

                    return (
                        <Link
                            key={option.value}
                            href={targetHref}
                            prefetch="hover"
                            preserveScroll
                            preserveState
                            role="tab"
                            aria-selected={isActive}
                            className={itemClasses}
                            onClick={() => onSelect?.(option.value)}
                        >
                            {activeBackground}
                            {option.label}
                        </Link>
                    );
                }

                return (
                    <button
                        key={option.value}
                        type="button"
                        role="tab"
                        aria-selected={isActive}
                        className={itemClasses}
                        onClick={() => onSelect?.(option.value)}
                    >
                        {activeBackground}
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}
