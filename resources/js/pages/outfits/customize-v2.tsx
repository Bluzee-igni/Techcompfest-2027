import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Head, Link } from '@inertiajs/react';
import { toast } from 'sonner';
import AppLayout from '@/layouts/app-layout';
import { MorphButton } from '@/components/ux/MorphButton';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
} from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import {
    buildMaterialSearchUrl,
    extractProductMaterials,
    formatMaterialLabel,
} from '@/lib/material-links';
import {
    AlertCircle,
    BookmarkPlus,
    Check,
    CheckCircle,
    ChevronDown,
    ChevronUp,
    ExternalLink,
    Loader2,
    RefreshCw,
    SlidersHorizontal,
    X,
} from 'lucide-react';
import {
    Region,
    SuitableActivity,
    V2ProductCategory,
    V2ProductSummary,
    V2RecommendationItem,
    V2RecommendationResponse,
    V2SaveOutfitPayload,
    V2SaveOutfitResponse,
} from '@/types/skin-aware';
import {
    generate as generateV2Route,
    store as storeV2Route,
} from '@/routes/outfits/v2';
import { store as storeInteractionRoute } from '@/routes/recommendations/interactions';

export const CUSTOMIZE_OPTION_STORAGE_KEY = 'skinfit.v2.customize_option';

export interface CustomizeSessionPayload {
    option: V2RecommendationItem;
    v2Data: V2RecommendationResponse;
    regionCode: string;
    activity: SuitableActivity;
    optionIndex: number;
}

interface Props {
    regions: Region[];
    selectedRegionCode: string;
    selectedActivity: SuitableActivity;
    hasComfortProfile: boolean;
}

interface AlternativeCandidate {
    product: V2ProductSummary;
    reasons: string[];
}

type SaveStatus =
    | { status: 'idle' }
    | { status: 'saving' }
    | { status: 'saved'; outfitId: number }
    | { status: 'error'; message: string };

const CATEGORY_LABELS: Record<V2ProductCategory, string> = {
    top: 'Atasan',
    bottom: 'Bawahan',
    outer: 'Luaran',
    one_piece: 'Terusan',
};

const ACTIVITY_LABELS: Record<SuitableActivity, string> = {
    casual_outdoor: 'Kasual Luar Ruangan',
    campus_work: 'Kampus / Bekerja',
    indoor_ac: 'Ruangan Ber-AC',
    light_exercise: 'Olahraga Ringan',
    formal: 'Pertemuan Formal',
};

function getCsrfToken(): string {
    const meta = document.querySelector('meta[name="csrf-token"]');
    return meta ? (meta as HTMLMetaElement).content : '';
}

export default function CustomizeV2({
    regions,
    selectedRegionCode,
    selectedActivity,
    hasComfortProfile,
}: Props) {
    const [sessionPayload, setSessionPayload] =
        useState<CustomizeSessionPayload | null>(null);
    const [hydrated, setHydrated] = useState(false);

    const [outfit, setOutfit] = useState<V2RecommendationItem | null>(null);
    const [excludedByCategory, setExcludedByCategory] = useState<
        Record<string, string[]>
    >({});
    const [swappingCategory, setSwappingCategory] =
        useState<V2ProductCategory | null>(null);

    const [openDrawerCategory, setOpenDrawerCategory] =
        useState<V2ProductCategory | null>(null);
    const [alternativesByCategory, setAlternativesByCategory] = useState<
        Record<string, AlternativeCandidate[]>
    >({});
    const [hasMoreByCategory, setHasMoreByCategory] = useState<
        Record<string, boolean>
    >({});
    const [loadingAlternativesFor, setLoadingAlternativesFor] =
        useState<V2ProductCategory | null>(null);
    const [rejectingProductId, setRejectingProductId] = useState<string | null>(
        null,
    );

    const [saveStatus, setSaveStatus] = useState<SaveStatus>({
        status: 'idle',
    });

    useEffect(() => {
        if (typeof window === 'undefined') return;
        try {
            const raw = window.sessionStorage.getItem(
                CUSTOMIZE_OPTION_STORAGE_KEY,
            );
            if (raw) {
                const parsed = JSON.parse(raw) as CustomizeSessionPayload;
                if (parsed?.option?.products?.length) {
                    setSessionPayload(parsed);
                    setOutfit(parsed.option);
                }
            }
        } catch {
            // Ignore malformed storage data and fall back to empty state.
        } finally {
            setHydrated(true);
        }
    }, []);

    const activeRegionCode = sessionPayload?.regionCode ?? selectedRegionCode;
    const activeActivity = sessionPayload?.activity ?? selectedActivity;
    const v2Data = sessionPayload?.v2Data ?? null;

    const activeRegion = useMemo(
        () => regions.find((r) => r.adm4_code === activeRegionCode) ?? null,
        [regions, activeRegionCode],
    );

    const buildContextSnapshot = useCallback((): Record<
        string,
        string | number
    > => {
        const snapshot: Record<string, string | number> = {
            weather_tag: v2Data?.weather_tag ?? 'mild',
            activity_type: v2Data?.activity ?? activeActivity,
        };
        if (v2Data?.weather?.temperature != null) {
            snapshot.temperature_c = v2Data.weather.temperature;
        }
        if (v2Data?.weather?.humidity != null) {
            snapshot.humidity_pct = v2Data.weather.humidity;
        }
        if (v2Data?.weather?.wind_speed != null) {
            snapshot.wind_speed_kmh = v2Data.weather.wind_speed;
        }
        return snapshot;
    }, [v2Data, activeActivity]);

    const recordInteraction = useCallback(
        async (params: {
            interactionType: 'replaced' | 'rejected' | 'selected';
            itemIdentifier: string;
            replacementItemIdentifier?: string;
            outfitType: string;
            outfitId?: number;
        }) => {
            await fetch(storeInteractionRoute.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    catalog_version: 'v2',
                    interaction_type: params.interactionType,
                    outfit_id: params.outfitId ?? null,
                    item_identifier: params.itemIdentifier,
                    replacement_item_identifier:
                        params.replacementItemIdentifier ?? null,
                    outfit_type: params.outfitType,
                    context_snapshot: buildContextSnapshot(),
                }),
            });
        },
        [buildContextSnapshot],
    );

    const syncSessionOption = useCallback(
        (nextOutfit: V2RecommendationItem) => {
            if (typeof window === 'undefined' || !sessionPayload) return;
            const updatedRecommendations =
                sessionPayload.v2Data.recommendations.map((item, idx) =>
                    idx === sessionPayload.optionIndex ? nextOutfit : item,
                );
            const nextPayload: CustomizeSessionPayload = {
                ...sessionPayload,
                option: nextOutfit,
                v2Data: {
                    ...sessionPayload.v2Data,
                    recommendations: updatedRecommendations,
                },
            };
            setSessionPayload(nextPayload);
            try {
                window.sessionStorage.setItem(
                    CUSTOMIZE_OPTION_STORAGE_KEY,
                    JSON.stringify(nextPayload),
                );
            } catch {
                // Ignore storage quota errors.
            }
        },
        [sessionPayload],
    );

    const fetchCategoryCandidates = useCallback(
        async (
            category: V2ProductCategory,
            excludeIds: string[],
            limit: number,
        ): Promise<AlternativeCandidate[]> => {
            const response = await fetch(generateV2Route.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    region_code: activeRegionCode,
                    activity: activeActivity,
                    category,
                    exclude_product_ids: excludeIds,
                    limit,
                }),
            });

            if (!response.ok) {
                throw new Error(`HTTP ${response.status}`);
            }

            const data: V2RecommendationResponse = await response.json();
            if (data.status !== 'success' || !data.recommendations?.length) {
                return [];
            }

            const seen = new Set<string>();
            const candidates: AlternativeCandidate[] = [];
            for (const rec of data.recommendations) {
                const candidate = rec.products?.[0];
                if (!candidate || seen.has(candidate.product_id)) continue;
                seen.add(candidate.product_id);
                candidates.push({
                    product: candidate,
                    reasons: rec.reasons ?? [],
                });
            }
            return candidates;
        },
        [activeRegionCode, activeActivity],
    );

    const replaceSlotProduct = useCallback(
        async (
            currentProduct: V2ProductSummary,
            nextCandidate: AlternativeCandidate,
        ) => {
            if (!outfit) return;
            const category = currentProduct.category;

            const nextProducts = outfit.products.map((p) =>
                p.product_id === currentProduct.product_id &&
                p.category === category
                    ? nextCandidate.product
                    : p,
            );

            const nextOutfit: V2RecommendationItem = {
                ...outfit,
                products: nextProducts,
            };

            setOutfit(nextOutfit);
            setSaveStatus({ status: 'idle' });
            syncSessionOption(nextOutfit);

            setExcludedByCategory((prev) => ({
                ...prev,
                [category]: Array.from(
                    new Set([
                        ...(prev[category] ?? []),
                        currentProduct.product_id,
                    ]),
                ),
            }));

            setAlternativesByCategory((prev) => ({
                ...prev,
                [category]: (prev[category] ?? []).filter(
                    (c) =>
                        c.product.product_id !==
                        nextCandidate.product.product_id,
                ),
            }));

            try {
                await recordInteraction({
                    interactionType: 'replaced',
                    itemIdentifier: currentProduct.product_id,
                    replacementItemIdentifier:
                        nextCandidate.product.product_id,
                    outfitType: outfit.outfit_type,
                });
            } catch {
                // Keep UI responsive even if telemetry fails transiently.
            }
        },
        [outfit, recordInteraction, syncSessionOption],
    );

    const handleQuickNextSlot = useCallback(
        async (currentProduct: V2ProductSummary) => {
            if (!outfit || swappingCategory !== null) return;
            const category = currentProduct.category;
            setSwappingCategory(category);

            try {
                const alreadyExcluded = excludedByCategory[category] ?? [];
                const activeIds = outfit.products.map((p) => p.product_id);
                const excludeIds = Array.from(
                    new Set([...alreadyExcluded, ...activeIds]),
                );

                const candidates = await fetchCategoryCandidates(
                    category,
                    excludeIds,
                    1,
                );

                if (!candidates.length) {
                    toast.info(
                        `Belum ada saran ${CATEGORY_LABELS[category].toLowerCase()} lain yang sesuai profil Anda.`,
                    );
                    return;
                }

                await replaceSlotProduct(currentProduct, candidates[0]);
                toast.success(
                    `${CATEGORY_LABELS[category]} diganti ke saran berikutnya dan preferensi diperbarui.`,
                );
            } catch {
                toast.error('Gagal mengambil saran berikutnya. Coba lagi.');
            } finally {
                setSwappingCategory(null);
            }
        },
        [
            outfit,
            swappingCategory,
            excludedByCategory,
            fetchCategoryCandidates,
            replaceSlotProduct,
        ],
    );

    const loadAlternativesBatch = useCallback(
        async (
            currentProduct: V2ProductSummary,
            append: boolean,
        ) => {
            if (!outfit || loadingAlternativesFor !== null) return;
            const category = currentProduct.category;
            setLoadingAlternativesFor(category);

            try {
                const existing = append
                    ? alternativesByCategory[category] ?? []
                    : [];
                const existingIds = existing.map((c) => c.product.product_id);
                const alreadyExcluded = excludedByCategory[category] ?? [];
                const activeIds = outfit.products.map((p) => p.product_id);
                const excludeIds = Array.from(
                    new Set([
                        ...alreadyExcluded,
                        ...activeIds,
                        ...existingIds,
                    ]),
                );

                const batchLimit = 8;
                const candidates = await fetchCategoryCandidates(
                    category,
                    excludeIds,
                    batchLimit,
                );

                setAlternativesByCategory((prev) => ({
                    ...prev,
                    [category]: append
                        ? [...(prev[category] ?? []), ...candidates]
                        : candidates,
                }));
                setHasMoreByCategory((prev) => ({
                    ...prev,
                    [category]: candidates.length >= batchLimit,
                }));
            } catch {
                toast.error('Gagal memuat daftar alternatif.');
            } finally {
                setLoadingAlternativesFor(null);
            }
        },
        [
            outfit,
            loadingAlternativesFor,
            alternativesByCategory,
            excludedByCategory,
            fetchCategoryCandidates,
        ],
    );

    const handleToggleAlternatives = useCallback(
        async (currentProduct: V2ProductSummary) => {
            const category = currentProduct.category;
            if (openDrawerCategory === category) {
                setOpenDrawerCategory(null);
                return;
            }
            setOpenDrawerCategory(category);
            if (!(alternativesByCategory[category]?.length)) {
                await loadAlternativesBatch(currentProduct, false);
            }
        },
        [openDrawerCategory, alternativesByCategory, loadAlternativesBatch],
    );

    const handleRejectAlternative = useCallback(
        async (
            category: V2ProductCategory,
            rejectedProduct: V2ProductSummary,
        ) => {
            if (!outfit || rejectingProductId !== null) return;
            setRejectingProductId(rejectedProduct.product_id);

            setAlternativesByCategory((prev) => ({
                ...prev,
                [category]: (prev[category] ?? []).filter(
                    (c) => c.product.product_id !== rejectedProduct.product_id,
                ),
            }));
            setExcludedByCategory((prev) => ({
                ...prev,
                [category]: Array.from(
                    new Set([
                        ...(prev[category] ?? []),
                        rejectedProduct.product_id,
                    ]),
                ),
            }));

            try {
                await recordInteraction({
                    interactionType: 'rejected',
                    itemIdentifier: rejectedProduct.product_id,
                    outfitType: outfit.outfit_type,
                });
                toast.success(
                    'Item ditandai tidak sesuai dan tidak akan muncul lagi.',
                );
            } catch {
                toast.error('Gagal menyimpan penolakan item.');
            } finally {
                setRejectingProductId(null);
            }
        },
        [outfit, rejectingProductId, recordInteraction],
    );

    const handleSaveCustomizedOutfit = useCallback(async () => {
        if (!outfit || saveStatus.status === 'saving') return;
        setSaveStatus({ status: 'saving' });

        try {
            const payload: V2SaveOutfitPayload = {
                v2_product_ids: outfit.products.map((p) => p.product_id),
                outfit_type: outfit.outfit_type,
                region_code: v2Data?.region_code ?? activeRegionCode ?? null,
                activity: v2Data?.activity ?? activeActivity,
                mode: v2Data?.mode ?? 'browse',
                weather_source_type:
                    v2Data?.weather_source_type ?? 'fallback_mild',
                weather_tag: v2Data?.weather_tag ?? null,
                weather_snapshot_id: null,
                recommendation_reasons: outfit.reasons ?? [],
                missing_data: outfit.missing_data_notices ?? [],
            };

            const response = await fetch(storeV2Route.url(), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': getCsrfToken(),
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify(payload),
            });

            if (!response.ok) {
                const err = await response.json().catch(() => null);
                const msg =
                    err?.message ?? 'Kombinasi outfit tidak dapat disimpan.';
                setSaveStatus({ status: 'error', message: msg });
                toast.error(msg);
                return;
            }

            const data: V2SaveOutfitResponse = await response.json();
            setSaveStatus({ status: 'saved', outfitId: data.outfit_id });

            await Promise.allSettled(
                outfit.products.map((p) =>
                    recordInteraction({
                        interactionType: 'selected',
                        itemIdentifier: p.product_id,
                        outfitType: outfit.outfit_type,
                        outfitId: data.outfit_id,
                    }),
                ),
            );

            toast.success('Kombinasi yang disesuaikan berhasil disimpan.');
        } catch {
            setSaveStatus({
                status: 'error',
                message: 'Terjadi kesalahan saat menyimpan kombinasi.',
            });
        }
    }, [
        outfit,
        saveStatus.status,
        v2Data,
        activeRegionCode,
        activeActivity,
        recordInteraction,
    ]);

    const isFromDashboard =
        typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).get('from') === 'dashboard';

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                ...(isFromDashboard
                    ? []
                    : [{ title: 'Rencana Outfit', href: '/planner/v2' }]),
                { title: 'Detail & Ubah Bagian', href: '/planner/v2/customize' },
            ]}
        >
            <Head title="Detail & Sesuaikan Outfit — SkinFit" />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                {/* Top Navigation & Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <Link
                            href={
                                isFromDashboard
                                    ? '/dashboard'
                                    : `/planner/v2?activity=${activeActivity}&region_code=${activeRegionCode}&restore=1`
                            }
                            className="inline-block text-xs font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        >
                            {isFromDashboard
                                ? 'Kembali ke Dashboard'
                                : 'Kembali ke Perencanaan Outfit'}
                        </Link>
                        <h1 className="font-editorial-serif text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                            Sesuaikan Tiap Bagian Outfit
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Ganti atasan, bawahan, atau luaran secara terpisah.
                            Setiap penggantian dan penolakan otomatis
                            memperbarui preferensi SkinFit Anda.
                        </p>
                    </div>

                    {outfit && (
                        <div className="shrink-0">
                            {saveStatus.status === 'saved' ? (
                                <Link href={`/outfits/${saveStatus.outfitId}`}>
                                    <Button
                                        size="sm"
                                        variant="secondary"
                                        className="h-10 rounded-xl px-5 text-xs font-semibold"
                                    >
                                        <CheckCircle className="mr-1.5 h-4 w-4" />
                                        Tersimpan
                                    </Button>
                                </Link>
                            ) : (
                                <MorphButton
                                    type="button"
                                    status={
                                        saveStatus.status === 'saving'
                                            ? 'loading'
                                            : 'idle'
                                    }
                                    loadingLabel="Menyimpan..."
                                    onClick={handleSaveCustomizedOutfit}
                                    disabled={saveStatus.status === 'saving'}
                                    className="min-h-10 rounded-xl px-5 text-xs font-semibold"
                                >
                                    <BookmarkPlus className="h-4 w-4" />
                                    <span>Simpan Kombinasi Ini</span>
                                </MorphButton>
                            )}
                        </div>
                    )}
                </div>

                {/* Empty / Missing Context Fallback */}
                {hydrated && !outfit && (
                    <Card className="border-border/80">
                        <CardContent className="space-y-3 p-8 text-center">
                            <SlidersHorizontal className="mx-auto h-8 w-8 text-muted-foreground/70" />
                            <h2 className="font-editorial-serif text-lg font-semibold text-foreground">
                                Belum Ada Kombinasi yang Dipilih
                            </h2>
                            <p className="mx-auto max-w-md text-xs text-muted-foreground">
                                Pilih salah satu opsi rekomendasi di Perencana
                                Outfit terlebih dahulu untuk menyesuaikan
                                masing-masing bagiannya.
                            </p>
                            <div className="pt-2">
                                <Link href="/planner/v2">
                                    <Button size="sm">
                                        Buka Perencanaan Outfit
                                    </Button>
                                </Link>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {outfit && (
                    <>
                        {/* Active Context Strip */}
                        <Card className="gap-0 rounded-2xl border border-border/80 bg-card py-0 shadow-xs">
                            <CardContent className="flex flex-wrap items-center justify-between gap-3 px-4 py-3.5 text-xs text-muted-foreground sm:px-6">
                                <div className="flex flex-wrap items-center gap-2">
                                    <Badge variant="secondary">
                                        {ACTIVITY_LABELS[activeActivity] ??
                                            activeActivity}
                                    </Badge>
                                    {activeRegion && (
                                        <span>
                                            Wilayah:{' '}
                                            <strong className="font-medium text-foreground">
                                                {activeRegion.city_name}
                                            </strong>
                                        </span>
                                    )}
                                    {v2Data?.weather?.temperature != null && (
                                        <span>
                                            • {v2Data.weather.temperature}°C (
                                            {v2Data.weather.weather_desc ??
                                                'BMKG'}
                                            )
                                        </span>
                                    )}
                                </div>
                                {!hasComfortProfile && (
                                    <Link
                                        href="/profile/comfort"
                                        className="font-medium text-primary underline underline-offset-2"
                                    >
                                        Lengkapi Profil Kenyamanan
                                    </Link>
                                )}
                            </CardContent>
                        </Card>

                        {saveStatus.status === 'error' && (
                            <div className="flex items-start gap-2 rounded-xl border border-destructive/30 bg-destructive/5 px-4 py-3 text-xs text-destructive">
                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                                <span>{saveStatus.message}</span>
                            </div>
                        )}

                        {/* Per-Slot Cards */}
                        <div className="space-y-5">
                            {outfit.products.map((product) => {
                                const categoryLabel =
                                    CATEGORY_LABELS[product.category] ??
                                    product.category;
                                const isSwappingThis =
                                    swappingCategory === product.category;
                                const isDrawerOpen =
                                    openDrawerCategory === product.category;
                                const isLoadingAlts =
                                    loadingAlternativesFor === product.category;
                                const alternatives =
                                    alternativesByCategory[product.category] ??
                                    [];
                                const hasMore =
                                    hasMoreByCategory[product.category] ??
                                    false;
                                const productMaterials =
                                    extractProductMaterials(
                                        outfit.evidence,
                                        product.product_id,
                                    );

                                return (
                                    <Card
                                        key={`${product.category}-${product.product_id}`}
                                        className="gap-0 overflow-hidden rounded-2xl border border-border/80 p-0"
                                    >
                                        <div className="border-b border-border/60 bg-muted/30 px-4 py-3.5 sm:px-6">
                                            <div className="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                                                <div className="min-w-0 space-y-1">
                                                    <div className="flex flex-wrap items-center gap-2 text-base font-semibold text-foreground">
                                                        <Badge variant="outline" className="shrink-0">
                                                            {categoryLabel}
                                                        </Badge>
                                                        <span>
                                                            {
                                                                product.product_name
                                                            }
                                                        </span>
                                                    </div>
                                                    <p className="text-xs text-muted-foreground">
                                                        {product.brand ??
                                                            'SkinFit Curated'}
                                                        {product.subcategory
                                                            ? ` · ${product.subcategory}`
                                                            : ''}
                                                    </p>
                                                </div>

                                                <div className="flex shrink-0 flex-row flex-nowrap items-center gap-2 overflow-x-auto">
                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant="outline"
                                                        className="whitespace-nowrap"
                                                        disabled={
                                                            swappingCategory !==
                                                                null ||
                                                            isLoadingAlts
                                                        }
                                                        onClick={() =>
                                                            handleQuickNextSlot(
                                                                product,
                                                            )
                                                        }
                                                    >
                                                        {isSwappingThis ? (
                                                            <>
                                                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                                                Mengganti...
                                                            </>
                                                        ) : (
                                                            <>
                                                                <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                                                Ganti Cepat
                                                            </>
                                                        )}
                                                    </Button>

                                                    <Button
                                                        type="button"
                                                        size="sm"
                                                        variant={
                                                            isDrawerOpen
                                                                ? 'secondary'
                                                                : 'default'
                                                        }
                                                        className="whitespace-nowrap"
                                                        disabled={
                                                            swappingCategory !==
                                                            null
                                                        }
                                                        onClick={() =>
                                                            handleToggleAlternatives(
                                                                product,
                                                            )
                                                        }
                                                    >
                                                        <SlidersHorizontal className="mr-1.5 h-3.5 w-3.5" />
                                                        Lihat Alternatif
                                                        {isDrawerOpen ? (
                                                            <ChevronUp className="ml-1.5 h-3.5 w-3.5" />
                                                        ) : (
                                                            <ChevronDown className="ml-1.5 h-3.5 w-3.5" />
                                                        )}
                                                    </Button>
                                                </div>
                                            </div>
                                        </div>

                                        <CardContent className="p-4 sm:p-6">
                                            <div className="flex flex-col gap-5 sm:flex-row sm:items-start">
                                                <div className="aspect-[3/4] w-36 shrink-0 overflow-hidden rounded-xl border border-border/60 bg-muted/30 sm:w-40">
                                                    {product.image_urls?.[0] ? (
                                                        <img
                                                            src={
                                                                product
                                                                    .image_urls[0]
                                                            }
                                                            alt={
                                                                product.product_name
                                                            }
                                                            className="h-full w-full object-contain"
                                                        />
                                                    ) : (
                                                        <div className="flex h-full w-full items-center justify-center px-2 text-center text-xs text-muted-foreground">
                                                            Tidak ada gambar
                                                        </div>
                                                    )}
                                                </div>

                                                <div className="flex-1 space-y-3">
                                                    {productMaterials.length >
                                                        0 && (
                                                        <div className="space-y-1.5">
                                                            <p className="text-xs font-medium text-muted-foreground">
                                                                Komposisi Bahan
                                                                Terdeteksi:
                                                            </p>
                                                            <div className="flex flex-wrap gap-1.5">
                                                                {productMaterials.map(
                                                                    (mat) => (
                                                                        <Link
                                                                            key={
                                                                                mat
                                                                            }
                                                                            href={buildMaterialSearchUrl(
                                                                                mat,
                                                                            )}
                                                                            className="rounded-md border border-border/70 bg-background px-2 py-0.5 text-xs text-foreground underline-offset-2 hover:underline"
                                                                        >
                                                                            {formatMaterialLabel(
                                                                                mat,
                                                                            )}
                                                                        </Link>
                                                                    ),
                                                                )}
                                                            </div>
                                                        </div>
                                                    )}

                                                    {product.source_url &&
                                                        /^https?:\/\//i.test(
                                                            product.source_url,
                                                        ) && (
                                                        <div>
                                                            <a
                                                                href={
                                                                    product.source_url
                                                                }
                                                                target="_blank"
                                                                rel="noopener noreferrer"
                                                                className="inline-flex items-center gap-1 text-xs font-medium text-primary underline underline-offset-4 hover:opacity-80"
                                                            >
                                                                Lihat produk
                                                                asli
                                                                <ExternalLink className="h-3 w-3" />
                                                            </a>
                                                        </div>
                                                    )}
                                                </div>
                                            </div>

                                            {/* Expandable Alternatives Drawer */}
                                            {isDrawerOpen && (
                                                <div className="mt-6 border-t border-border/60 pt-5">
                                                    <div className="mb-3 flex items-center justify-between gap-2">
                                                        <h4 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                                            Alternatif{' '}
                                                            {categoryLabel}{' '}
                                                            Sesuai Profil &
                                                            Aktivitas
                                                        </h4>
                                                        {alternatives.length >
                                                            0 && (
                                                            <span className="text-xs text-muted-foreground">
                                                                {
                                                                    alternatives.length
                                                                }{' '}
                                                                kandidat dimuat
                                                            </span>
                                                        )}
                                                    </div>

                                                    {isLoadingAlts &&
                                                    alternatives.length ===
                                                        0 ? (
                                                        <div className="flex items-center gap-2 py-6 text-xs text-muted-foreground">
                                                            <Loader2 className="h-4 w-4 animate-spin" />
                                                            Memuat kandidat{' '}
                                                            {categoryLabel.toLowerCase()}
                                                            ...
                                                        </div>
                                                    ) : alternatives.length ===
                                                      0 ? (
                                                        <p className="py-4 text-xs text-muted-foreground">
                                                            Tidak ada alternatif{' '}
                                                            {categoryLabel.toLowerCase()}{' '}
                                                            tambahan yang lolos
                                                            filter kenyamanan
                                                            Anda.
                                                        </p>
                                                    ) : (
                                                        <div className="space-y-4">
                                                            <div className="grid grid-cols-2 gap-2.5 sm:gap-4 lg:grid-cols-4">
                                                                {alternatives.map(
                                                                    (alt) => (
                                                                        <div
                                                                            key={
                                                                                alt
                                                                                    .product
                                                                                    .product_id
                                                                            }
                                                                            className="flex flex-col justify-between rounded-xl border border-border/70 bg-background p-2 sm:p-3"
                                                                        >
                                                                            <div className="space-y-2.5">
                                                                                <div className="aspect-[3/4] w-full overflow-hidden rounded-lg bg-muted/30">
                                                                                    {alt
                                                                                        .product
                                                                                        .image_urls?.[0] ? (
                                                                                        <img
                                                                                            src={
                                                                                                alt
                                                                                                    .product
                                                                                                    .image_urls[0]
                                                                                            }
                                                                                            alt={
                                                                                                alt
                                                                                                    .product
                                                                                                    .product_name
                                                                                            }
                                                                                            className="h-full w-full object-contain"
                                                                                        />
                                                                                    ) : (
                                                                                        <div className="flex h-full w-full items-center justify-center text-[11px] text-muted-foreground">
                                                                                            Tanpa
                                                                                            gambar
                                                                                        </div>
                                                                                    )}
                                                                                </div>
                                                                                <div>
                                                                                    <p className="line-clamp-2 text-xs font-medium text-foreground">
                                                                                        {
                                                                                            alt
                                                                                                .product
                                                                                                .product_name
                                                                                        }
                                                                                    </p>
                                                                                    {alt
                                                                                        .product
                                                                                        .brand && (
                                                                                        <p className="text-[11px] text-muted-foreground">
                                                                                            {
                                                                                                alt
                                                                                                    .product
                                                                                                    .brand
                                                                                            }
                                                                                        </p>
                                                                                    )}
                                                                                </div>
                                                                            </div>

                                                                            <div className="mt-3 flex flex-col gap-1.5">
                                                                                <Button
                                                                                    type="button"
                                                                                    size="sm"
                                                                                    className="h-8 w-full text-xs"
                                                                                    onClick={async () => {
                                                                                        await replaceSlotProduct(
                                                                                            product,
                                                                                            alt,
                                                                                        );
                                                                                        setOpenDrawerCategory(
                                                                                            null,
                                                                                        );
                                                                                        toast.success(
                                                                                            `${categoryLabel} diperbarui & preferensi disimpan.`,
                                                                                        );
                                                                                    }}
                                                                                >
                                                                                    <Check className="mr-1 h-3.5 w-3.5" />
                                                                                    Pilih
                                                                                    Item
                                                                                    Ini
                                                                                </Button>
                                                                                <Button
                                                                                    type="button"
                                                                                    size="sm"
                                                                                    variant="ghost"
                                                                                    className="h-7 w-full text-[11px] text-muted-foreground hover:text-destructive"
                                                                                    disabled={
                                                                                        rejectingProductId ===
                                                                                        alt
                                                                                            .product
                                                                                            .product_id
                                                                                    }
                                                                                    onClick={() =>
                                                                                        handleRejectAlternative(
                                                                                            product.category,
                                                                                            alt.product,
                                                                                        )
                                                                                    }
                                                                                >
                                                                                    <X className="mr-1 h-3 w-3" />
                                                                                    Kurang
                                                                                    Cocok
                                                                                </Button>
                                                                            </div>
                                                                        </div>
                                                                    ),
                                                                )}
                                                            </div>

                                                            {hasMore && (
                                                                <div className="flex justify-center pt-1">
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        disabled={
                                                                            isLoadingAlts
                                                                        }
                                                                        onClick={() =>
                                                                            loadAlternativesBatch(
                                                                                product,
                                                                                true,
                                                                            )
                                                                        }
                                                                    >
                                                                        {isLoadingAlts ? (
                                                                            <>
                                                                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                                                                Memuat...
                                                                            </>
                                                                        ) : (
                                                                            'Tampilkan Lebih Banyak'
                                                                        )}
                                                                    </Button>
                                                                </div>
                                                            )}
                                                        </div>
                                                    )}
                                                </div>
                                            )}
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>
                    </>
                )}
            </div>
        </AppLayout>
    );
}
