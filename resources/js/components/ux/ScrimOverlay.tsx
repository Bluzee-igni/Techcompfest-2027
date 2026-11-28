import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { useEffect } from 'react';
import { cn } from '@/lib/utils';

type ScrimOverlayProps = {
    open: boolean;
    onClose: () => void;
    className?: string;
    zIndexClass?: string;
};

export function ScrimOverlay({
    open,
    onClose,
    className,
    zIndexClass = 'z-40',
}: ScrimOverlayProps) {
    const shouldReduceMotion = useReducedMotion();

    useEffect(() => {
        if (!open) {
            return;
        }

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };

        window.addEventListener('keydown', handleKeyDown);
        return () => window.removeEventListener('keydown', handleKeyDown);
    }, [open, onClose]);

    return (
        <AnimatePresence>
            {open && (
                <motion.div
                    initial={{ opacity: 0 }}
                    animate={{ opacity: 1 }}
                    exit={{ opacity: 0 }}
                    transition={{
                        duration: shouldReduceMotion ? 0.05 : 0.2,
                        ease: 'easeOut',
                    }}
                    onClick={onClose}
                    aria-hidden="true"
                    className={cn(
                        'fixed inset-0 bg-[#1B2436]/35 backdrop-blur-[2px]',
                        zIndexClass,
                        className,
                    )}
                />
            )}
        </AnimatePresence>
    );
}
