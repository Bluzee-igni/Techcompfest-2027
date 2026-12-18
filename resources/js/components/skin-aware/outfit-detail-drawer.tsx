import { Link } from '@inertiajs/react';
import {
    AlertTriangle,
    BookmarkCheck,
    BookmarkPlus,
    CheckCircle2,
    CloudSun,
    ExternalLink,
    Info,
    Loader2,
    Shirt,
    SlidersHorizontal,
    Sparkles,
    X,
} from 'lucide-react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { useEffect, useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    buildMaterialSearchUrl,
    extractProductMaterials,
    formatMaterialLabel,
} from '@/lib/material-links';
import { evaluateOutfitCommentary } from '@/lib/skinfit-commentary';
import type {
    ComfortProfileSummary,
    V2ProductSummary,
    V2RecommendationItem,
    V2RecommendationResponse,
} from '@/types/skin-aware';

interface OutfitDetailDrawerProps {
    open: boolean;
    option: V2RecommendationItem | null;
    optionIndex: number;
    totalOptions: number;
    v2Data: V2RecommendationResponse | null;
    profileSummary?: ComfortProfileSummary | null;
    cityName?: string | null;
    selectedActivity: string;
    activityLabel: string;
    savedOutfitId?: number | null;
    isSaving?: boolean;
    onClose: () => void;
    onSaveOutfit: (rec: V2RecommendationItem, index: number) => void;
    onCustomizeOutfit: (rec: V2RecommendationItem, index: number) => void;
}

const CATEGORY_LABELS: Record<string, string> = {
    top: 'Atasan',
    bottom: 'Bawahan',
    outer: 'Luaran',
    outerwear: 'Luaran',
    one_piece: 'Terusan',
};

const SLOT_ORDER: Record<string, number> = {
    one_piece: 1,
    top: 1,
    bottom: 2,
    outer: 3,
    outerwear: 3,
};

function sortProductsBySlot(products: V2ProductSummary[]): V2ProductSummary[] {
    return [...products].sort((a, b) => {
        const orderA = SLOT_ORDER[a.category.toLowerCase()] ?? 99;
        const orderB = SLOT_ORDER[b.category.toLowerCase()] ?? 99;
        return orderA - orderB;
    });
}

function isSafeHttpsUrl(url?: string | null): url is string {
    return typeof url === 'string' && /^https:\/\//i.test(url.trim());
}

export function OutfitDetailDrawer({
    open,
    option,
    optionIndex,
    totalOptions,
    v2Data,
    profileSummary = null,
    cityName = null,
    selectedActivity,
    activityLabel,
    savedOutfitId = null,
    isSaving = false,
    onClose,
    onSaveOutfit,
    onCustomizeOutfit,
}: OutfitDetailDrawerProps) {
    const shouldReduceMotion = useReducedMotion();
    const [failedImages, setFailedImages] = useState<Record<string, true>>({});
    const [isDesktop, setIsDesktop] = useState<boolean>(() => {
        if (typeof window === 'undefined') return true;
        return window.matchMedia('(min-width: 768px)').matches;
    });

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const mq = window.matchMedia('(min-width: 768px)');
        const sync = () => setIsDesktop(mq.matches);
        sync();
        mq.addEventListener('change', sync);
        return () => mq.removeEventListener('change', sync);
    }, []);

    useEffect(() => {
        if (!open || typeof document === 'undefined') return;
        const previousOverflow = document.body.style.overflow;
        document.body.style.overflow = 'hidden';

        const handleKeyDown = (event: KeyboardEvent) => {
            if (event.key === 'Escape') {
                onClose();
            }
        };
        window.addEventListener('keydown', handleKeyDown);

        return () => {
            document.body.style.overflow = previousOverflow;
            window.removeEventListener('keydown', handleKeyDown);
        };
    }, [open, onClose]);

    const sortedProducts = option ? sortProductsBySlot(option.products) : [];
    const primaryProduct = sortedProducts[0];
    const comboTitle = primaryProduct?.product_name ?? option?.headline ?? 'Detail Kombinasi Outfit';
    const commentary = option
        ? evaluateOutfitCommentary({
              products: sortedProducts,
              evidence: option.evidence,
              profile: profileSummary,
              weather: v2Data?.weather,
              activity: selectedActivity,
              missingData: option.missing_data_notices,
              isCustomized: false,
          })
        : null;

    const commentaryToneClasses =
        commentary?.status === 'caution'
            ? 'border-amber-300/80 bg-amber-50/75 text-amber-950 dark:border-amber-800/70 dark:bg-amber-950/35 dark:text-amber-100'
            : commentary?.status === 'incomplete'
              ? 'border-border bg-muted/50 text-foreground'
              : 'border-emerald-300/70 bg-emerald-50/65 text-emerald-950 dark:border-emerald-800/70 dark:bg-emerald-950/30 dark:text-emerald-100';

    return (
        <AnimatePresence>
            {open && option && (
                <div
                    className="fixed inset-0 z-50"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="drawer-outfit-title"
                >
                    <motion.div
                        key="drawer-backdrop"
                        initial={shouldReduceMotion ? { opacity: 1 } : { opacity: 0 }}
                        animate={{ opacity: 1 }}
                        exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0 }}
                        transition={{ duration: shouldReduceMotion ? 0 : 0.2 }}
                        onClick={onClose}
                        className="fixed inset-0 bg-black/45 backdrop-blur-[2px]"
                        aria-hidden="true"
                    />

                    <motion.aside
                        key="drawer-panel"
                        initial={
                            shouldReduceMotion
                                ? false
                                : isDesktop
                                  ? { x: '100%' }
                                  : { y: '100%' }
                        }
                        animate={{ x: 0, y: 0 }}
                        exit={
                            shouldReduceMotion
                                ? { opacity: 0 }
                                : isDesktop
                                  ? { x: '100%' }
                                  : { y: '100%' }
                        }
                        transition={
                            shouldReduceMotion
                                ? { duration: 0.05 }
                                : { type: 'spring', stiffness: 360, damping: 36 }
                        }
                        className="fixed inset-x-0 bottom-0 z-50 flex max-h-[88dvh] flex-col rounded-t-2xl border border-border bg-card shadow-2xl md:inset-y-0 md:right-0 md:left-auto md:max-h-none md:w-full md:max-w-xl md:rounded-t-none md:rounded-l-2xl"
                    >
                        {/* Mobile drag handle */}
                        <div className="mx-auto mt-2.5 h-1.5 w-10 shrink-0 rounded-full bg-border md:hidden" />

                        {/* Sticky Header */}
                        <div className="sticky top-0 z-10 flex items-start justify-between gap-3 border-b border-border/80 bg-card/95 px-5 py-4 backdrop-blur-xs">
                            <div className="min-w-0 space-y-1">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="secondary" className="rounded-full text-[11px]">
                                        {activityLabel}
                                    </Badge>
                                    <span className="text-[11px] font-medium text-muted-foreground tabular-nums">
                                        Opsi {optionIndex + 1} dari {totalOptions}
                                    </span>
                                </div>
                                <h2
                                    id="drawer-outfit-title"
                                    className="font-editorial-serif line-clamp-2 text-lg font-semibold leading-snug text-foreground sm:text-xl"
                                >
                                    {comboTitle}
                                </h2>
                            </div>
                            <button
                                type="button"
                                onClick={onClose}
                                aria-label="Tutup detail outfit"
                                className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-border/70 text-muted-foreground transition-colors hover:bg-muted hover:text-foreground"
                            >
                                <X className="h-4 w-4" />
                            </button>
                        </div>

                        {/* Scrollable Body */}
                        <div className="flex-1 space-y-5 overflow-y-auto px-5 py-5">
                            {/* BMKG Weather Strip */}
                            {v2Data?.weather && (
                                <div className="flex items-start gap-2.5 rounded-xl border border-border/70 bg-secondary/45 p-3.5 text-xs">
                                    <CloudSun className="mt-0.5 h-4 w-4 shrink-0 text-primary" />
                                    <div className="min-w-0 space-y-0.5">
                                        <p className="font-medium text-foreground">
                                            {cityName ?? v2Data.weather.region_code ?? 'Lokasi Aktif'}
                                            {v2Data.weather.weather_desc ? ` · ${v2Data.weather.weather_desc}` : ''}
                                            {v2Data.weather.temperature != null
                                                ? ` · ${Math.round(v2Data.weather.temperature)}°C`
                                                : ''}
                                            {v2Data.weather.humidity != null
                                                ? ` · ${Math.round(v2Data.weather.humidity)}% RH`
                                                : ''}
                                        </p>
                                        <p className="text-[11px] text-muted-foreground">
                                            Sumber data cuaca BMKG
                                            {v2Data.weather.is_stale
                                                ? ' (menampilkan cache prakiraan terakhir)'
                                                : ''}
                                        </p>
                                    </div>
                                </div>
                            )}

                            {/* Reactive Assistant Commentary */}
                            {commentary && (
                                <div className={`space-y-1.5 rounded-xl border p-4 text-xs ${commentaryToneClasses}`}>
                                    <div className="flex flex-wrap items-center gap-2">
                                        {commentary.status === 'caution' ? (
                                            <AlertTriangle className="h-4 w-4 shrink-0" />
                                        ) : commentary.status === 'incomplete' ? (
                                            <Info className="h-4 w-4 shrink-0" />
                                        ) : (
                                            <Sparkles className="h-4 w-4 shrink-0" />
                                        )}
                                        <span className="font-semibold">{commentary.headline}</span>
                                        <Badge variant="outline" className="bg-background/80 text-[10px]">
                                            {commentary.badge}
                                        </Badge>
                                    </div>
                                    <p className="leading-relaxed opacity-90">
                                        {commentary.body}
                                    </p>
                                </div>
                            )}

                            {/* Per-Item Breakdown & Material Chips */}
                            <div className="space-y-3">
                                <h3 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                    Rincian Item &amp; Komposisi Bahan
                                </h3>
                                <div className="space-y-3">
                                    {sortedProducts.map((prod) => {
                                        const imgUrl = prod.image_urls?.[0] ?? '';
                                        const showFallback = !imgUrl || Boolean(failedImages[imgUrl]);
                                        const materials = extractProductMaterials(option.evidence, prod.product_id);
                                        const categoryLabel =
                                            CATEGORY_LABELS[prod.category.toLowerCase()] ?? prod.category;

                                        return (
                                            <div
                                                key={prod.product_id}
                                                className="flex gap-3.5 rounded-xl border border-border/80 bg-background/70 p-3"
                                            >
                                                <div className="aspect-[3/4] w-20 shrink-0 overflow-hidden rounded-lg border border-border/60 bg-secondary/40 sm:w-24">
                                                    {showFallback ? (
                                                        <div className="flex h-full w-full flex-col items-center justify-center gap-1 p-1 text-center text-muted-foreground">
                                                            <Shirt className="h-5 w-5 opacity-50" />
                                                            <span className="text-[10px]">{categoryLabel}</span>
                                                        </div>
                                                    ) : (
                                                        <img
                                                            src={imgUrl}
                                                            alt={prod.product_name}
                                                            loading="lazy"
                                                            onError={() =>
                                                                setFailedImages((prev) => ({
                                                                    ...prev,
                                                                    [imgUrl]: true,
                                                                }))
                                                            }
                                                            className="h-full w-full object-cover object-top"
                                                        />
                                                    )}
                                                </div>

                                                <div className="min-w-0 flex-1 space-y-2">
                                                    <div className="space-y-0.5">
                                                        <div className="flex flex-wrap items-center gap-1.5">
                                                            <Badge variant="outline" className="text-[10px]">
                                                                {categoryLabel}
                                                            </Badge>
                                                            {prod.brand && (
                                                                <span className="text-[11px] font-medium text-muted-foreground">
                                                                    {prod.brand}
                                                                </span>
                                                            )}
                                                        </div>
                                                        <p className="text-sm font-semibold leading-snug text-foreground">
                                                            {prod.product_name}
                                                        </p>
                                                    </div>

                                                    {materials.length > 0 ? (
                                                        <div className="flex flex-wrap gap-1.5">
                                                            {materials.map((mat) => (
                                                                <Link
                                                                    key={mat}
                                                                    href={buildMaterialSearchUrl(mat)}
                                                                    className="inline-flex items-center rounded-full border border-border/80 bg-secondary/70 px-2.5 py-0.5 text-[11px] font-medium text-foreground transition-colors hover:border-primary hover:bg-secondary"
                                                                >
                                                                    {formatMaterialLabel(mat)}
                                                                </Link>
                                                            ))}
                                                        </div>
                                                    ) : (
                                                        <p className="text-[11px] text-muted-foreground">
                                                            Data bahan belum cukup
                                                        </p>
                                                    )}

                                                    {isSafeHttpsUrl(prod.source_url) && (
                                                        <div>
                                                            <a
                                                                href={prod.source_url}
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className="inline-flex items-center gap-1 text-[11px] font-medium text-primary underline underline-offset-4 hover:opacity-80"
                                                            >
                                                                Lihat produk
                                                                <ExternalLink className="h-3 w-3" />
                                                            </a>
                                                        </div>
                                                    )}
                                                </div>
                                            </div>
                                        );
                                    })}
                                </div>
                            </div>

                            {/* Full Explainability Bullets */}
                            {option.reasons.length > 0 && (
                                <div className="space-y-2 rounded-xl border border-border/70 bg-muted/35 p-4 text-xs">
                                    <h3 className="flex items-center gap-1.5 font-semibold text-foreground">
                                        <CheckCircle2 className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                        Kenapa Outfit Ini Pas Untukmu
                                    </h3>
                                    <ul className="space-y-1.5 text-muted-foreground">
                                        {option.reasons.map((reason, idx) => (
                                            <li key={idx} className="flex items-start gap-2 leading-relaxed">
                                                <span className="font-bold text-primary">&bull;</span>
                                                <span>{reason}</span>
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}

                            {/* Missing Data Notices */}
                            {option.missing_data_notices && option.missing_data_notices.length > 0 && (
                                <div className="space-y-1.5 rounded-xl border border-amber-300/70 bg-amber-50/60 p-3.5 text-xs text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-200">
                                    <p className="font-semibold">Keterangan Kelengkapan Data:</p>
                                    <ul className="space-y-1">
                                        {option.missing_data_notices.map((notice, idx) => (
                                            <li key={idx} className="leading-relaxed">
                                                &bull; {notice}
                                            </li>
                                        ))}
                                    </ul>
                                </div>
                            )}
                        </div>

                        {/* Sticky Footer Action Bar */}
                        <div className="sticky bottom-0 z-10 flex flex-col gap-2 border-t border-border/80 bg-card/95 px-5 py-3.5 backdrop-blur-xs sm:flex-row">
                            <Button
                                type="button"
                                variant="outline"
                                className="flex-1 rounded-xl"
                                onClick={() => onCustomizeOutfit(option, optionIndex)}
                            >
                                <SlidersHorizontal className="mr-1.5 h-4 w-4" />
                                Ubah Bagian / Mix &amp; Match
                            </Button>

                            {savedOutfitId ? (
                                <Link href={`/outfits/${savedOutfitId}`} className="flex-1">
                                    <Button type="button" variant="secondary" className="w-full rounded-xl">
                                        <BookmarkCheck className="mr-1.5 h-4 w-4" />
                                        Tersimpan · Lihat Detail
                                    </Button>
                                </Link>
                            ) : (
                                <Button
                                    type="button"
                                    className="flex-1 rounded-xl"
                                    disabled={isSaving}
                                    onClick={() => onSaveOutfit(option, optionIndex)}
                                >
                                    {isSaving ? (
                                        <>
                                            <Loader2 className="mr-1.5 h-4 w-4 animate-spin" />
                                            Menyimpan...
                                        </>
                                    ) : (
                                        <>
                                            <BookmarkPlus className="mr-1.5 h-4 w-4" />
                                            Simpan Outfit
                                        </>
                                    )}
                                </Button>
                            )}
                        </div>
                    </motion.aside>
                </div>
            )}
        </AnimatePresence>
    );
}
