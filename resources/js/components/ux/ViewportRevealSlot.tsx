import { motion, useInView, useReducedMotion } from 'motion/react';
import type { ReactNode } from 'react';
import { useEffect, useRef, useState } from 'react';
import { SkeletonBlock } from '@/components/ux/SkeletonBlock';
import { cn } from '@/lib/utils';

type ViewportRevealSlotProps = {
    children: ReactNode;
    skeletonClassName?: string;
    className?: string;
    delayMs?: number;
};

export function ViewportRevealSlot({
    children,
    skeletonClassName,
    className,
    delayMs = 200,
}: ViewportRevealSlotProps) {
    const containerRef = useRef<HTMLDivElement | null>(null);
    const inView = useInView(containerRef, { once: true, amount: 0.18 });
    const shouldReduceMotion = useReducedMotion();
    const [revealed, setRevealed] = useState(false);
    const skipDelay = Boolean(shouldReduceMotion) || delayMs <= 0;
    const isVisible = skipDelay || revealed;

    useEffect(() => {
        if (!inView || isVisible) {
            return;
        }

        const timer = window.setTimeout(() => {
            setRevealed(true);
        }, delayMs);

        return () => window.clearTimeout(timer);
    }, [inView, isVisible, delayMs]);

    return (
        <div ref={containerRef} className={cn('relative w-full', className)}>
            {!isVisible ? (
                <SkeletonBlock
                    className={cn(
                        'aspect-[4/3] w-full rounded-2xl',
                        skeletonClassName,
                    )}
                />
            ) : (
                <motion.div
                    initial={{ opacity: shouldReduceMotion ? 1 : 0 }}
                    animate={{ opacity: 1 }}
                    transition={{
                        duration: shouldReduceMotion ? 0 : 0.24,
                        ease: 'easeOut',
                    }}
                >
                    {children}
                </motion.div>
            )}
        </div>
    );
}
