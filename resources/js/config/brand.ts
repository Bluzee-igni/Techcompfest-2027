/**
 * Centralized brand identity configuration.
 * Update this single file (or VITE_APP_NAME in .env) when locking the final brand name.
 */
export const BRAND_CONFIG = {
    shortName: import.meta.env.VITE_BRAND_SHORT_NAME || 'Skin-Aware',
    subLabel: 'Asisten Busana',
    fullName: import.meta.env.VITE_APP_NAME || 'Skin-Aware Fashion Assistant',
    copyrightYear: 2026,
    attributionText: 'Sumber data cuaca BMKG',
    footerAttributionText: 'Data cuaca lokal bersumber dari BMKG',
} as const;

export function resolveBrandName(inertiaAppName?: unknown): string {
    if (
        typeof inertiaAppName === 'string' &&
        inertiaAppName.trim() !== '' &&
        inertiaAppName.trim().toLowerCase() !== 'laravel'
    ) {
        return inertiaAppName.trim();
    }

    return BRAND_CONFIG.shortName;
}
