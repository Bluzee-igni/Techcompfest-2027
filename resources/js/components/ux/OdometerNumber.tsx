import { animate, useInView, useReducedMotion } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import { cn } from '@/lib/utils';

type OdometerNumberProps = {
    value: number;
    prefix?: string;
    suffix?: string;
    decimals?: number;
    duration?: number;
    className?: string;
};

export function OdometerNumber({
    value,
    prefix = '',
    suffix = '',
    decimals = 0,
    duration = 0.75,
    className,
}: OdometerNumberProps) {
    const ref = useRef<HTMLSpanElement | null>(null);
    const isInView = useInView(ref, { once: true, amount: 0.35 });
    const shouldReduceMotion = useReducedMotion();
    const [displayValue, setDisplayValue] = useState<number>(
        shouldReduceMotion ? value : Math.max(0, Math.round(value * 0.55)),
    );

    useEffect(() => {
        if (shouldReduceMotion) {
            setDisplayValue(value);
            return;
        }

        if (!isInView) {
            return;
        }

        const startFrom = Math.max(0, Math.round(value * 0.55));
        const controls = animate(startFrom, value, {
            duration,
            ease: [0.22, 1, 0.36, 1],
            onUpdate: (latest) => {
                setDisplayValue(latest);
            },
        });

        return () => controls.stop();
    }, [value, duration, isInView, shouldReduceMotion]);

    const formatted =
        decimals > 0
            ? displayValue.toFixed(decimals)
            : Math.round(displayValue).toString();

    return (
        <span
            ref={ref}
            className={cn('inline-flex items-baseline tabular-nums', className)}
            aria-label={`${prefix}${value}${suffix}`}
        >
            {prefix}
            {formatted}
            {suffix}
        </span>
    );
}
