import { Link } from '@inertiajs/react';
import {
    BookmarkCheck,
    BookmarkPlus,
    CheckCircle2,
    ChevronLeft,
    ChevronRight,
    Info,
    Loader2,
    Shirt,
} from 'lucide-react';
import { motion } from 'motion/react';
import { useEffect, useRef, useState } from 'react';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import type { V2RecommendationItem } from '@/types/skin-aware';

export function getOutfitComboKey(rec: V2RecommendationItem): string {
    return [...rec.products.map((p) => p.product_id)].sort().join('|');
}

interface OutfitCarouselProps {
    recommendations: V2RecommendationItem[];
    selectedActivity: string;
    activityLabel: string;
    resetKey: string;
    savedOutfitIdsByKey?: Record<string, number>;
    savingComboKey?: string | null;
    onInspectOutfit?: (rec: V2RecommendationItem, index: number) => void;
    onSaveOutfit?: (rec: V2RecommendationItem, index: number) => void;
}

const CATEGORY_LABELS: Record<string, string> = {
    top: 'Atasan',
    bottom: 'Bawahan',
    outer: 'Luaran',
    one_piece: 'Terusan',
};

const ACTIVITY_PILL_LABELS: Record<string, string> = {
    casual_outdoor: 'Kasual',
    campus_work: 'Kerja / Kampus',
    indoor_ac: 'Ruangan AC',
    light_exercise: 'Olahraga Ringan',
    formal: 'Formal',
};

export function OutfitCarousel({
    recommendations,
    selectedActivity,
    activityLabel,
    resetKey,
    savedOutfitIdsByKey = {},
    savingComboKey = null,
    onInspectOutfit,
    onSaveOutfit,
}: OutfitCarouselProps) {
    const items = recommendations.slice(0, 5);
    const [currentIndex, setCurrentIndex] = useState(0);
    const [visibleCount, setVisibleCount] = useState<number>(() => {
        if (typeof window === 'undefined') return 2;
        return window.matchMedia('(min-width: 768px)').matches ? 2 : 1;
    });
    const [prefersReducedMotion, setPrefersReducedMotion] = useState(false);
    const [failedImages, setFailedImages] = useState<Record<string, true>>({});
    const touchStartXRef = useRef<number | null>(null);

    useEffect(() => {
        if (typeof window === 'undefined') return;
        const desktopMq = window.matchMedia('(min-width: 768px)');
        const motionMq = window.matchMedia('(prefers-reduced-motion: reduce)');

        const updateDesktop = () => setVisibleCount(desktopMq.matches ? 2 : 1);
        const updateMotion = () => setPrefersReducedMotion(motionMq.matches);

        updateDesktop();
        updateMotion();

        desktopMq.addEventListener('change', updateDesktop);
        motionMq.addEventListener('change', updateMotion);
        return () => {
            desktopMq.removeEventListener('change', updateDesktop);
            motionMq.removeEventListener('change', updateMotion);
        };
    }, []);

    useEffect(() => {
        setCurrentIndex(0);
    }, [resetKey]);

    const maxIndex = Math.max(0, items.length - visibleCount);
    const clampedIndex = Math.min(currentIndex, maxIndex);

    useEffect(() => {
        if (currentIndex > maxIndex) {
            setCurrentIndex(maxIndex);
        }
    }, [currentIndex, maxIndex]);

    if (items.length === 0) {
        return null;
    }

    const handlePrev = () => {
        setCurrentIndex((prev) => Math.max(0, prev - 1));
    };

    const handleNext = () => {
        setCurrentIndex((prev) => Math.min(maxIndex, prev + 1));
    };

    const handleKeyDown = (e: React.KeyboardEvent<HTMLDivElement>) => {
        if (e.key === 'ArrowLeft') {
            e.preventDefault();
            handlePrev();
        } else if (e.key === 'ArrowRight') {
            e.preventDefault();
            handleNext();
        }
    };

    const handleTouchStart = (e: React.TouchEvent<HTMLDivElement>) => {
        touchStartXRef.current = e.touches[0]?.clientX ?? null;
    };

    const handleTouchEnd = (e: React.TouchEvent<HTMLDivElement>) => {
        const startX = touchStartXRef.current;
        const endX = e.changedTouches[0]?.clientX ?? null;
        touchStartXRef.current = null;
        if (startX === null || endX === null) return;

        const delta = startX - endX;
        if (delta > 45) {
            handleNext();
        } else if (delta < -45) {
            handlePrev();
        }
    };

    const markImageFailed = (url: string) => {
        setFailedImages((prev) => (prev[url] ? prev : { ...prev, [url]: true }));
    };

    const visibleStart = clampedIndex + 1;
    const visibleEnd = Math.min(items.length, clampedIndex + visibleCount);

    return (
        <div
            className="space-y-4 outline-none"
            tabIndex={0}
            role="region"
            aria-roledescription="carousel"
            aria-label={`Rekomendasi outfit untuk ${activityLabel}`}
            onKeyDown={handleKeyDown}
            onTouchStart={handleTouchStart}
            onTouchEnd={handleTouchEnd}
        >
            <div className="relative">
                {clampedIndex > 0 && (
                    <motion.button
                        type="button"
                        onClick={handlePrev}
                        whileTap={prefersReducedMotion ? undefined : { scale: 0.92 }}
                        aria-label="Geser ke kombinasi sebelumnya"
                        className="absolute top-1/2 left-2 z-20 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-[#D8DEE6]/90 bg-white/90 text-[#1C2940] shadow-md backdrop-blur-md transition-transform hover:scale-105 hover:bg-white focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none sm:left-3 dark:border-border dark:bg-card/90 dark:text-foreground dark:hover:bg-card"
                    >
                        <ChevronLeft className="h-5 w-5" />
                    </motion.button>
                )}

                {clampedIndex < maxIndex && (
                    <motion.button
                        type="button"
                        onClick={handleNext}
                        whileTap={prefersReducedMotion ? undefined : { scale: 0.92 }}
                        aria-label="Geser ke kombinasi berikutnya"
                        className="absolute top-1/2 right-2 z-20 flex h-10 w-10 -translate-y-1/2 items-center justify-center rounded-full border border-[#D8DEE6]/90 bg-white/90 text-[#1C2940] shadow-md backdrop-blur-md transition-transform hover:scale-105 hover:bg-white focus-visible:ring-2 focus-visible:ring-primary focus-visible:outline-none sm:right-3 dark:border-border dark:bg-card/90 dark:text-foreground dark:hover:bg-card"
                    >
                        <ChevronRight className="h-5 w-5" />
                    </motion.button>
                )}

                <div className="-mx-2.5 overflow-hidden">
                    <div
                        className={`flex ${
                            prefersReducedMotion
                                ? 'transition-none'
                                : 'transition-transform duration-300 ease-out'
                        }`}
                        style={{
                            transform: `translateX(-${clampedIndex * (100 / visibleCount)}%)`,
                        }}
                    >
                        {items.map((rec, index) => {
                            const products = rec.products.slice(0, 3);
                            const isVerified =
                                rec.verification_notice?.status ===
                                'verified_eligible';
                            const primaryProduct = products[0];
                            const cardTitle =
                                primaryProduct?.product_name ?? rec.headline;
                            const itemSubtitle = products
                                .map(
                                    (p) =>
                                        CATEGORY_LABELS[p.category] ??
                                        p.category,
                                )
                                .join(' · ');
                            const primaryReason =
                                rec.reasons[0] ??
                                `Dipadukan sesuai konteks ${activityLabel} dan kenyamanan bahan.`;
                            const gridColsClass =
                                products.length >= 3
                                    ? 'grid-cols-3'
                                    : products.length === 2
                                      ? 'grid-cols-2'
                                      : 'grid-cols-1';
                            const comboKey = getOutfitComboKey(rec);
                            const savedId = savedOutfitIdsByKey[comboKey] ?? null;
                            const isSavingThis = savingComboKey === comboKey;

                            return (
                                <div
                                    key={`${resetKey}-${index}-${products.map((p) => p.product_id).join('-')}`}
                                    className="w-full shrink-0 px-2.5 md:w-1/2"
                                >
                                    <Card
                                        className={`group flex h-full flex-col overflow-hidden rounded-2xl border border-border/90 bg-card shadow-xs transition-all duration-200 hover:-translate-y-0.5 hover:shadow-md ${onInspectOutfit ? 'cursor-pointer' : ''}`}
                                        onClick={() => onInspectOutfit?.(rec, index)}
                                    >
                                        <div className="p-4 pb-0">
                                            <div
                                                className={`grid aspect-[16/10] w-full gap-1 overflow-hidden rounded-xl bg-[#F4F0E7] dark:bg-muted ${gridColsClass}`}
                                            >
                                                {products.map((prod) => {
                                                    const imgUrl =
                                                        prod.image_urls?.[0] ??
                                                        '';
                                                    const showFallback =
                                                        !imgUrl ||
                                                        Boolean(
                                                            failedImages[
                                                                imgUrl
                                                            ],
                                                        );

                                                    return (
                                                        <div
                                                            key={
                                                                prod.product_id
                                                            }
                                                            className="relative h-full w-full overflow-hidden bg-[#F4F0E7] dark:bg-muted"
                                                        >
                                                            {showFallback ? (
                                                                <div className="flex h-full w-full flex-col items-center justify-center gap-1 p-2 text-center text-muted-foreground">
                                                                    <Shirt className="h-6 w-6 opacity-50" />
                                                                    <span className="text-[10px] font-medium">
                                                                        {CATEGORY_LABELS[
                                                                            prod
                                                                                .category
                                                                        ] ??
                                                                            prod.category}
                                                                    </span>
                                                                </div>
                                                            ) : (
                                                                <img
                                                                    src={imgUrl}
                                                                    alt={
                                                                        prod.product_name
                                                                    }
                                                                    loading="lazy"
                                                                    onError={() =>
                                                                        markImageFailed(
                                                                            imgUrl,
                                                                        )
                                                                    }
                                                                    className="h-full w-full object-cover object-top transition-transform duration-300 group-hover:scale-[1.02]"
                                                                />
                                                            )}
                                                            <span className="absolute bottom-1.5 left-1.5 rounded-full bg-white/85 px-2 py-0.5 text-[10px] font-medium text-[#1C2940] backdrop-blur-xs">
                                                                {CATEGORY_LABELS[
                                                                    prod
                                                                        .category
                                                                ] ??
                                                                    prod.category}
                                                            </span>
                                                        </div>
                                                    );
                                                })}
                                            </div>
                                        </div>

                                        <CardContent className="flex flex-1 flex-col justify-between space-y-3 p-5">
                                            <div className="space-y-3">
                                                <div className="flex flex-wrap items-center justify-between gap-2">
                                                    <span
                                                        className={`inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-[11px] font-semibold ${
                                                            isVerified
                                                                ? 'border-[#CBE5D4] bg-[#ECF6EF] text-[#1E5B3A] dark:border-emerald-800/70 dark:bg-emerald-950/50 dark:text-emerald-300'
                                                                : 'border-[#EED8AE] bg-[#FDF5E6] text-[#7A5114] dark:border-amber-800/70 dark:bg-amber-950/50 dark:text-amber-300'
                                                        }`}
                                                    >
                                                        {isVerified ? (
                                                            <CheckCircle2 className="h-3 w-3" />
                                                        ) : (
                                                            <Info className="h-3 w-3" />
                                                        )}
                                                        {ACTIVITY_PILL_LABELS[
                                                            selectedActivity
                                                        ] ?? activityLabel}
                                                    </span>
                                                    <span className="text-[11px] font-medium text-muted-foreground tabular-nums">
                                                        Opsi {index + 1} dari{' '}
                                                        {items.length}
                                                    </span>
                                                </div>

                                                <div>
                                                    <h3 className="font-editorial-serif line-clamp-1 text-xl font-semibold text-foreground">
                                                        {cardTitle}
                                                    </h3>
                                                    <p className="mt-0.5 line-clamp-1 text-xs font-medium text-muted-foreground">
                                                        {itemSubtitle}
                                                        {primaryProduct?.brand
                                                            ? ` · ${primaryProduct.brand}`
                                                            : ''}
                                                    </p>
                                                </div>

                                                <p className="line-clamp-2 text-xs leading-relaxed text-muted-foreground">
                                                    {primaryReason}
                                                </p>
                                            </div>

                                            <div className="flex gap-2.5 pt-1">
                                                {onInspectOutfit ? (
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        className="flex-1 rounded-xl"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            onInspectOutfit(rec, index);
                                                        }}
                                                    >
                                                        Lihat Detail &amp; Alasan
                                                    </Button>
                                                ) : (
                                                    <Link
                                                        href={`/planner/v2?activity=${selectedActivity}`}
                                                        className="flex-1"
                                                        onClick={(e) => e.stopPropagation()}
                                                    >
                                                        <Button
                                                            size="sm"
                                                            className="w-full rounded-xl"
                                                        >
                                                            Lihat Detail &amp; Alasan
                                                        </Button>
                                                    </Link>
                                                )}

                                                {savedId ? (
                                                    <Link
                                                        href={`/outfits/${savedId}`}
                                                        onClick={(e) => e.stopPropagation()}
                                                    >
                                                        <Button
                                                            type="button"
                                                            variant="secondary"
                                                            size="sm"
                                                            className="shrink-0 rounded-xl px-3.5"
                                                        >
                                                            <BookmarkCheck className="mr-1.5 h-3.5 w-3.5" />
                                                            Tersimpan
                                                        </Button>
                                                    </Link>
                                                ) : onSaveOutfit ? (
                                                    <Button
                                                        type="button"
                                                        variant="outline"
                                                        size="sm"
                                                        disabled={isSavingThis}
                                                        className="shrink-0 rounded-xl px-3.5"
                                                        onClick={(e) => {
                                                            e.stopPropagation();
                                                            onSaveOutfit(rec, index);
                                                        }}
                                                    >
                                                        {isSavingThis ? (
                                                            <>
                                                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                                                Simpan
                                                            </>
                                                        ) : (
                                                            <>
                                                                <BookmarkPlus className="mr-1.5 h-3.5 w-3.5" />
                                                                Simpan
                                                            </>
                                                        )}
                                                    </Button>
                                                ) : (
                                                    <Link
                                                        href={`/planner/v2?activity=${selectedActivity}`}
                                                        onClick={(e) => e.stopPropagation()}
                                                    >
                                                        <Button
                                                            variant="outline"
                                                            size="sm"
                                                            className="shrink-0 rounded-xl px-3.5"
                                                        >
                                                            Simpan
                                                        </Button>
                                                    </Link>
                                                )}
                                            </div>
                                        </CardContent>
                                    </Card>
                                </div>
                            );
                        })}
                    </div>
                </div>
            </div>

            <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                <div className="flex items-center gap-1.5">
                    {Array.from({ length: maxIndex + 1 }, (_, dotIdx) => {
                        const isActive = dotIdx === clampedIndex;
                        return (
                            <button
                                key={dotIdx}
                                type="button"
                                onClick={() => setCurrentIndex(dotIdx)}
                                aria-label={`Lihat slide ${dotIdx + 1}`}
                                aria-current={isActive ? 'true' : undefined}
                                className={`h-2 rounded-full transition-all ${
                                    isActive
                                        ? 'w-6 bg-primary'
                                        : 'w-2 bg-border hover:bg-muted-foreground/50'
                                }`}
                            />
                        );
                    })}
                </div>
                <span className="text-xs text-muted-foreground tabular-nums">
                    Menampilkan {visibleStart}
                    {visibleEnd > visibleStart ? `–${visibleEnd}` : ''} dari{' '}
                    {items.length} rekomendasi
                </span>
            </div>
        </div>
    );
}
