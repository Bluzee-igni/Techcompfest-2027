import { Moon, Sun } from 'lucide-react';
import { useAppearance } from '@/hooks/use-appearance';
import { cn } from '@/lib/utils';

type ThemeToggleProps = {
    className?: string;
    showLabel?: boolean;
};

/**
 * Saklar cepat Mode Terang / Mode Gelap yang bekerja di seluruh halaman,
 * sekaligus mengaktifkan aset adaptif (seperti logo mode-terang / mode-gelap).
 */
export function ThemeToggle({ className, showLabel = false }: ThemeToggleProps) {
    const { resolvedAppearance, updateAppearance } = useAppearance();
    const isDark = resolvedAppearance === 'dark';

    return (
        <button
            type="button"
            onClick={() => updateAppearance(isDark ? 'light' : 'dark')}
            aria-label={isDark ? 'Aktifkan mode terang' : 'Aktifkan mode gelap'}
            title={isDark ? 'Ganti ke Mode Terang' : 'Ganti ke Mode Gelap'}
            className={cn(
                'inline-flex min-h-9 items-center justify-center gap-2 rounded-xl border border-border bg-card px-2.5 py-1.5 text-xs font-medium text-foreground shadow-2xs transition-colors hover:bg-secondary focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none',
                className,
            )}
        >
            {isDark ? (
                <Sun className="size-4 text-amber-300" aria-hidden="true" />
            ) : (
                <Moon className="size-4 text-muted-foreground" aria-hidden="true" />
            )}
            {showLabel && (
                <span>{isDark ? 'Mode Terang' : 'Mode Gelap'}</span>
            )}
        </button>
    );
}
