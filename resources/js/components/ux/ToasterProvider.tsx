import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { Toaster as Sonner, toast } from 'sonner';
import type { FlashToast } from '@/types/ui';

export function ToasterProvider() {
    useEffect(() => {
        return router.on('flash', (event) => {
            const detail = (event as CustomEvent).detail;
            const flash = detail?.flash;

            const structured = flash?.toast as FlashToast | undefined;
            if (structured && structured.message) {
                toast[structured.type](structured.message, {
                    action: {
                        label: 'Tutup',
                        onClick: () => {},
                    },
                });
                return;
            }

            if (
                typeof flash?.status === 'string' &&
                flash.status.trim() !== ''
            ) {
                toast.success(flash.status, {
                    action: {
                        label: 'Tutup',
                        onClick: () => {},
                    },
                });
            }
        });
    }, []);

    return (
        <Sonner
            position="bottom-right"
            expand
            visibleToasts={4}
            closeButton
            richColors={false}
            toastOptions={{
                style: {
                    background: 'var(--card)',
                    color: 'var(--card-foreground)',
                    border: '1px solid var(--border)',
                    borderRadius: '14px',
                    boxShadow:
                        '0 14px 30px -10px rgba(27, 36, 54, 0.14), 0 4px 10px -4px rgba(27, 36, 54, 0.06)',
                },
            }}
        />
    );
}
