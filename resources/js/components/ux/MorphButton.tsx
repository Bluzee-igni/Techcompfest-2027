import { Check, Loader2 } from 'lucide-react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import type { ButtonHTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

export type MorphButtonState = 'idle' | 'loading' | 'success';

type MorphButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    status?: MorphButtonState;
    loadingLabel?: string;
    successLabel?: string;
    variant?: 'primary' | 'secondary';
    children: ReactNode;
};

export function MorphButton({
    status = 'idle',
    loadingLabel = 'Memproses...',
    successLabel = 'Berhasil',
    variant = 'primary',
    disabled,
    className,
    children,
    type = 'button',
    ...props
}: MorphButtonProps) {
    const shouldReduceMotion = useReducedMotion();
    const isBusy = status === 'loading';

    const variantStyles =
        variant === 'primary'
            ? 'bg-[#1C2940] text-white hover:bg-[#141F31] border border-[#1C2940] dark:bg-[#E8EEF7] dark:text-[#141E30] dark:border-[#E8EEF7] dark:hover:bg-white'
            : 'bg-white text-[#1C2940] hover:bg-[#F4F0E8] border border-[#D8DEE6] dark:bg-[#162133] dark:text-[#EBF0F7] dark:border-[#273752] dark:hover:bg-[#1E2C42]';

    const transition = shouldReduceMotion
        ? { duration: 0.05 }
        : { duration: 0.16, ease: [0.22, 1, 0.36, 1] as const };

    return (
        <button
            type={type}
            disabled={disabled || isBusy}
            aria-busy={isBusy}
            className={cn(
                'relative inline-flex min-h-11 items-center justify-center gap-2 overflow-hidden rounded-xl px-5 py-2.5 text-sm font-semibold transition-colors duration-200 focus-visible:ring-2 focus-visible:ring-[#1B2436] focus-visible:ring-offset-2 focus-visible:outline-none disabled:cursor-not-allowed disabled:opacity-65',
                variantStyles,
                status === 'success' &&
                    variant === 'primary' &&
                    'border-[#1E5B3A] bg-[#1E5B3A] hover:bg-[#1E5B3A]',
                className,
            )}
            {...props}
        >
            <AnimatePresence mode="wait" initial={false}>
                {status === 'loading' ? (
                    <motion.span
                        key="loading"
                        initial={{ opacity: 0, y: shouldReduceMotion ? 0 : 6 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: shouldReduceMotion ? 0 : -6 }}
                        transition={transition}
                        className="inline-flex items-center gap-2"
                    >
                        <Loader2
                            className="size-4 animate-spin"
                            aria-hidden="true"
                        />
                        <span>{loadingLabel}</span>
                    </motion.span>
                ) : status === 'success' ? (
                    <motion.span
                        key="success"
                        initial={{
                            opacity: 0,
                            scale: shouldReduceMotion ? 1 : 0.92,
                        }}
                        animate={{ opacity: 1, scale: 1 }}
                        exit={{
                            opacity: 0,
                            scale: shouldReduceMotion ? 1 : 0.92,
                        }}
                        transition={transition}
                        className="inline-flex items-center gap-2"
                    >
                        <Check className="size-4" aria-hidden="true" />
                        <span>{successLabel}</span>
                    </motion.span>
                ) : (
                    <motion.span
                        key="idle"
                        initial={{ opacity: 0, y: shouldReduceMotion ? 0 : -6 }}
                        animate={{ opacity: 1, y: 0 }}
                        exit={{ opacity: 0, y: shouldReduceMotion ? 0 : 6 }}
                        transition={transition}
                        className="inline-flex items-center gap-2"
                    >
                        {children}
                    </motion.span>
                )}
            </AnimatePresence>
        </button>
    );
}
