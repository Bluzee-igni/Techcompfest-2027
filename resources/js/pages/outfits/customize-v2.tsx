import React, { useCallback, useEffect, useMemo, useState } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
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
import { evaluateOutfitCommentary } from '@/lib/skinfit-commentary';
import {
    AlertCircle,
    AlertTriangle,
    BookmarkCheck,
    BookmarkPlus,
    Check,
    CheckCircle,
    ChevronDown,
    ChevronUp,
    ExternalLink,
    Info,
    Loader2,
    RefreshCw,
    SlidersHorizontal,
    Sparkles,
    X,
} from 'lucide-react';
import {
    ComfortProfileSummary,
    EditingOutfitInfo,
    Region,
    SavedWardrobeCandidate,
    SavedWardrobeCandidatesByCategory,
    SuitableActivity,
    V2ProductCategory,
    V2ProductSummary,
    V2RecommendationItem,
    V2RecommendationResponse,
    V2SaveOutfitPayload,
    V2SaveOutfitResponse,
    V2UpdateOutfitResponse,
} from '@/types/skin-aware';
import {
    generate as generateV2Route,
    store as storeV2Route,
    update as updateV2Route,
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
    profileSummary?: ComfortProfileSummary | null;
    initialOption?: V2RecommendationItem | null;
    editingOutfit?: EditingOutfitInfo | null;
    savedWardrobeCandidates?: SavedWardrobeCandidatesByCategory;
}

interface AlternativeCandidate {
    product: V2ProductSummary;
    reasons: string[];
}

type SaveStatus =
    | { status: 'idle' }
    | { status: 'saving'; mode: 'update' | 'create' }
    | { status: 'saved'; outfitId: number }
    | { status: 'error'; message: string };

type DrawerTab = 'wardrobe' | 'catalog';

const EMPTY_WARDROBE: SavedWardrobeCandidatesByCategory = {
    top: [],
    bottom: [],
    outer: [],
    one_piece: [],
};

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

function extractApiErrorMessage(errPayload: unknown, fallback: string): string {
    if (!errPayload || typeof errPayload !== 'object') {
        return fallback;
    }

    const record = errPayload as Record<string, unknown>;
    const errors = record.errors;
    if (errors && typeof errors === 'object') {
        for (const messages of Object.values(errors)) {
            if (Array.isArray(messages) && typeof messages[0] === 'string' && messages[0].trim() !== '') {
                return messages[0];
            }
        }
    }

    if (typeof record.message === 'string' && record.message.trim() !== '') {
        return record.message;
    }

    return fallback;
}

export default function CustomizeV2({
    regions,
    selectedRegionCode,
    selectedActivity,
    hasComfortProfile,
    profileSummary = null,
    initialOption = null,
    editingOutfit = null,
    savedWardrobeCandidates = EMPTY_WARDROBE,
}: Props) {
    const shouldReduceMotion = useReducedMotion();
    const isEditingSaved = editingOutfit !== null;
    const hasServerOption = Boolean(initialOption?.products?.length);

    const [sessionPayload, setSessionPayload] =
        useState<CustomizeSessionPayload | null>(null);
    const [hydrated, setHydrated] = useState(hasServerOption);

    const [outfit, setOutfit] = useState<V2RecommendationItem | null>(
        hasServerOption ? initialOption : null,
    );
    const [hasModifiedSlots, setHasModifiedSlots] = useState(false);
    const [excludedByCategory, setExcludedByCategory] = useState<
        Record<string, string[]>
    >({});
    const [swappingCategory, setSwappingCategory] =
        useState<V2ProductCategory | null>(null);

    const [openDrawerCategory, setOpenDrawerCategory] =
        useState<V2ProductCategory | null>(null);
    const [activeDrawerTab, setActiveDrawerTab] =
        useState<DrawerTab>('wardrobe');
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
        if (hasServerOption) {
            setOutfit(initialOption);
            setHydrated(true);
            return;
        }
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
    }, [hasServerOption, initialOption]);

    const hasUrlRegionParam =
        typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).has('region_code');
    const activeRegionCode = isEditingSaved
        ? (editingOutfit?.region_code ?? selectedRegionCode)
        : hasUrlRegionParam
          ? selectedRegionCode
          : (sessionPayload?.regionCode ?? selectedRegionCode);
    const activeActivity = isEditingSaved
        ? (editingOutfit?.activity ?? selectedActivity)
        : (sessionPayload?.activity ?? selectedActivity);
    const v2Data = sessionPayload?.v2Data ?? null;

    const activeRegion = useMemo(
        () => regions.find((r) => r.adm4_code === activeRegionCode) ?? null,
        [regions, activeRegionCode],
    );

    const getWardrobeCandidatesFor = useCallback(
        (category: V2ProductCategory, currentProductId: string): SavedWardrobeCandidate[] => {
            const list = savedWardrobeCandidates?.[category] ?? [];
            const activeIds = new Set(outfit?.products.map((p) => p.product_id) ?? []);
            activeIds.add(currentProductId);
            return list.filter((item) => !activeIds.has(item.product.product_id));
        },
        [savedWardrobeCandidates, outfit],
    );

    const buildContextSnapshot = useCallback((): Record<
        string,
        string | number
    > => {
        const snapshot: Record<string, string | number> = {
            weather_tag:
                v2Data?.weather_tag ??
                editingOutfit?.weather_tag ??
                'mild',
            activity_type: v2Data?.activity ?? activeActivity,
        };
        const temp = v2Data?.weather?.temperature ?? editingOutfit?.weather?.temperature;
        const hum = v2Data?.weather?.humidity ?? editingOutfit?.weather?.humidity;
        const wind = v2Data?.weather?.wind_speed;
        if (temp != null) {
            snapshot.temperature_c = temp;
        }
        if (hum != null) {
            snapshot.humidity_pct = hum;
        }
        if (wind != null) {
            snapshot.wind_speed_kmh = wind;
        }
        return snapshot;
    }, [v2Data, editingOutfit, activeActivity]);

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
            nextProduct: V2ProductSummary,
            options?: {
                recordBlacklistInteraction?: boolean;
                extraEvidence?: unknown[];
            },
        ) => {
            if (!outfit) return;
            const category = currentProduct.category;

            const nextProducts = outfit.products.map((p) =>
                p.product_id === currentProduct.product_id &&
                p.category === category
                    ? nextProduct
                    : p,
            );

            const baseEvidence = Array.isArray(outfit.evidence)
                ? outfit.evidence.filter((entry) => {
                      if (!entry || typeof entry !== 'object') return true;
                      return (
                          (entry as Record<string, unknown>).product_id !==
                          currentProduct.product_id
                      );
                  })
                : [];
            const mergedEvidence =
                options?.extraEvidence && options.extraEvidence.length > 0
                    ? [...baseEvidence, ...options.extraEvidence]
                    : Array.isArray(outfit.evidence)
                      ? outfit.evidence
                      : [];

            const nextOutfit: V2RecommendationItem = {
                ...outfit,
                products: nextProducts,
                evidence: mergedEvidence,
            };

            setOutfit(nextOutfit);
            setHasModifiedSlots(true);
            setSaveStatus({ status: 'idle' });
            if (!isEditingSaved) {
                syncSessionOption(nextOutfit);
            }

            if (options?.recordBlacklistInteraction !== false) {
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
                            c.product.product_id !== nextProduct.product_id,
                    ),
                }));

                try {
                    await recordInteraction({
                        interactionType: 'replaced',
                        itemIdentifier: currentProduct.product_id,
                        replacementItemIdentifier: nextProduct.product_id,
                        outfitType: outfit.outfit_type,
                    });
                } catch {
                    // Keep UI responsive even if telemetry fails transiently.
                }
            }
        },
        [outfit, isEditingSaved, recordInteraction, syncSessionOption],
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

                await replaceSlotProduct(currentProduct, candidates[0].product);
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
            const hasWardrobe =
                getWardrobeCandidatesFor(category, currentProduct.product_id)
                    .length > 0;
            const initialTab: DrawerTab = isEditingSaved
                ? 'wardrobe'
                : hasWardrobe
                  ? 'wardrobe'
                  : 'catalog';

            setOpenDrawerCategory(category);
            setActiveDrawerTab(initialTab);

            if (
                initialTab === 'catalog' &&
                !(alternativesByCategory[category]?.length)
            ) {
                await loadAlternativesBatch(currentProduct, false);
            }
        },
        [
            openDrawerCategory,
            isEditingSaved,
            getWardrobeCandidatesFor,
            alternativesByCategory,
            loadAlternativesBatch,
        ],
    );

    const handleSwitchDrawerTab = useCallback(
        (currentProduct: V2ProductSummary, tab: DrawerTab) => {
            setActiveDrawerTab(tab);
            if (
                tab === 'catalog' &&
                !(alternativesByCategory[currentProduct.category]?.length)
            ) {
                void loadAlternativesBatch(currentProduct, false);
            }
        },
        [alternativesByCategory, loadAlternativesBatch],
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

    const buildSavePayload = useCallback((): V2SaveOutfitPayload | null => {
        if (!outfit) return null;
        return {
            v2_product_ids: outfit.products.map((p) => p.product_id),
            outfit_type: outfit.outfit_type,
            region_code: v2Data?.region_code ?? activeRegionCode ?? null,
            activity: v2Data?.activity ?? activeActivity,
            mode: v2Data?.mode ?? editingOutfit?.mode ?? 'personalized',
            weather_source_type:
                v2Data?.weather_source_type ??
                editingOutfit?.weather_source_type ??
                'fallback_mild',
            weather_tag:
                v2Data?.weather_tag ?? editingOutfit?.weather_tag ?? null,
            weather_snapshot_id: editingOutfit?.weather_snapshot_id ?? null,
            recommendation_reasons: outfit.reasons ?? [],
            missing_data: outfit.missing_data_notices ?? [],
        };
    }, [outfit, v2Data, activeRegionCode, activeActivity, editingOutfit]);

    const handleSaveCustomizedOutfit = useCallback(
        async (redirectToDetail = false) => {
            const payload = buildSavePayload();
            if (!outfit || !payload || saveStatus.status === 'saving') return;
            setSaveStatus({ status: 'saving', mode: 'create' });

            try {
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
                    const msg = extractApiErrorMessage(
                        err,
                        'Kombinasi outfit tidak dapat disimpan.',
                    );
                    setSaveStatus({ status: 'error', message: msg });
                    toast.error(msg);
                    return;
                }

                const data: V2SaveOutfitResponse = await response.json();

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

                if (redirectToDetail) {
                    router.flushAll();
                    toast.success(
                        'Kombinasi baru berhasil disimpan ke riwayat.',
                    );
                    router.visit(`/outfits/${data.outfit_id}`);
                    return;
                }

                setSaveStatus({ status: 'saved', outfitId: data.outfit_id });
                toast.success('Kombinasi yang disesuaikan berhasil disimpan.');
            } catch {
                const msg = 'Terjadi kesalahan saat menyimpan kombinasi.';
                setSaveStatus({ status: 'error', message: msg });
                toast.error(msg);
            }
        },
        [outfit, buildSavePayload, saveStatus.status, recordInteraction],
    );

    const handleUpdateExistingOutfit = useCallback(async () => {
        const payload = buildSavePayload();
        if (
            !editingOutfit ||
            !outfit ||
            !payload ||
            saveStatus.status === 'saving'
        ) {
            return;
        }
        setSaveStatus({ status: 'saving', mode: 'update' });

        try {
            const response = await fetch(updateV2Route.url(editingOutfit.id), {
                method: 'PATCH',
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
                const msg = extractApiErrorMessage(
                    err,
                    'Perubahan kombinasi outfit tidak dapat disimpan.',
                );
                setSaveStatus({ status: 'error', message: msg });
                toast.error(msg);
                return;
            }

            const data: V2UpdateOutfitResponse = await response.json();
            router.flushAll();
            toast.success(
                data.message || 'Perubahan kombinasi outfit berhasil disimpan.',
            );
            router.visit(`/outfits/${data.outfit_id}`);
        } catch {
            const msg = 'Terjadi kesalahan saat memperbarui kombinasi.';
            setSaveStatus({ status: 'error', message: msg });
            toast.error(msg);
        }
    }, [editingOutfit, outfit, buildSavePayload, saveStatus.status]);

    const isFromDashboard =
        !isEditingSaved &&
        typeof window !== 'undefined' &&
        new URLSearchParams(window.location.search).get('from') === 'dashboard';

    const breadcrumbs = isEditingSaved && editingOutfit
        ? [
              { title: 'Dashboard', href: '/dashboard' },
              { title: 'Riwayat Busana', href: '/outfits' },
              {
                  title: `Outfit #${editingOutfit.id}`,
                  href: `/outfits/${editingOutfit.id}`,
              },
              {
                  title: 'Mix & Match',
                  href: `/outfits/${editingOutfit.id}/customize`,
              },
          ]
        : [
              { title: 'Dashboard', href: '/dashboard' },
              ...(isFromDashboard
                  ? []
                  : [{ title: 'Rencana Outfit', href: '/planner/v2' }]),
              { title: 'Detail & Ubah Bagian', href: '/planner/v2/customize' },
          ];

    const backHref =
        isEditingSaved && editingOutfit
            ? `/outfits/${editingOutfit.id}`
            : isFromDashboard
              ? '/dashboard'
              : `/planner/v2?activity=${activeActivity}&region_code=${activeRegionCode}&restore=1`;

    const backLabel =
        isEditingSaved && editingOutfit
            ? `Kembali ke Detail Outfit #${editingOutfit.id}`
            : isFromDashboard
              ? 'Kembali ke Dashboard'
              : 'Kembali ke Perencanaan Outfit';

    const activeWeather =
        v2Data?.weather && v2Data.weather.region_code === activeRegionCode
            ? v2Data.weather
            : (editingOutfit?.weather ?? null);

    const assistantCommentary = useMemo(() => {
        if (!outfit) return null;
        return evaluateOutfitCommentary({
            products: outfit.products,
            evidence: outfit.evidence,
            profile: profileSummary,
            weather: activeWeather,
            cityName: activeRegion?.city_name ?? null,
            activity: activeActivity,
            isCustomized: hasModifiedSlots,
        });
    }, [
        outfit,
        profileSummary,
        activeWeather,
        activeRegion?.city_name,
        activeActivity,
        hasModifiedSlots,
    ]);

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head
                title={
                    isEditingSaved && editingOutfit
                        ? `Mix & Match Outfit #${editingOutfit.id} — SkinFit`
                        : 'Detail & Sesuaikan Outfit — SkinFit'
                }
            />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                {/* Top Navigation & Header */}
                <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                    <div className="space-y-1">
                        <Link
                            href={backHref}
                            className="inline-block text-xs font-medium text-muted-foreground underline underline-offset-4 hover:text-foreground"
                        >
                            {backLabel}
                        </Link>
                        <h1 className="font-editorial-serif text-2xl font-semibold tracking-tight text-foreground sm:text-3xl">
                            {isEditingSaved
                                ? `Mix & Match Outfit #${editingOutfit?.id}`
                                : 'Sesuaikan Tiap Bagian Outfit'}
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            {isEditingSaved
                                ? 'Padukan item dari koleksi tersimpanmu atau cari alternatif baru dari katalog per bagian.'
                                : 'Ganti atasan, bawahan, atau luaran secara terpisah. Setiap penggantian dan penolakan otomatis memperbarui preferensi SkinFit Anda.'}
                        </p>
                    </div>

                    {outfit && (
                        <div className="flex flex-wrap items-center gap-2 shrink-0">
                            {isEditingSaved && editingOutfit ? (
                                <>
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={handleUpdateExistingOutfit}
                                        disabled={saveStatus.status === 'saving'}
                                        className="min-h-10 rounded-xl px-4 text-xs font-semibold"
                                    >
                                        {saveStatus.status === 'saving' &&
                                        saveStatus.mode === 'update' ? (
                                            <>
                                                <Loader2 className="mr-1.5 h-4 w-4 animate-spin" />
                                                Memperbarui...
                                            </>
                                        ) : (
                                            <>
                                                <BookmarkCheck className="mr-1.5 h-4 w-4" />
                                                Perbarui Outfit Ini
                                            </>
                                        )}
                                    </Button>

                                    <MorphButton
                                        type="button"
                                        status={
                                            saveStatus.status === 'saving' &&
                                            saveStatus.mode === 'create'
                                                ? 'loading'
                                                : 'idle'
                                        }
                                        loadingLabel="Menyimpan..."
                                        onClick={() =>
                                            handleSaveCustomizedOutfit(true)
                                        }
                                        disabled={saveStatus.status === 'saving'}
                                        className="min-h-10 rounded-xl px-4 text-xs font-semibold"
                                    >
                                        <BookmarkPlus className="h-4 w-4" />
                                        <span>Simpan sebagai Kombinasi Baru</span>
                                    </MorphButton>
                                </>
                            ) : saveStatus.status === 'saved' ? (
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
                                    onClick={() =>
                                        handleSaveCustomizedOutfit(false)
                                    }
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
                                    {activeWeather?.temperature != null && (
                                        <span>
                                            • {Math.round(activeWeather.temperature)}°C (
                                            {activeWeather.weather_desc ??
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

                        {isEditingSaved && editingOutfit?.has_feedback && (
                            <div className="flex items-start gap-2.5 rounded-xl border border-amber-300/70 bg-amber-50/70 px-4 py-3 text-xs text-amber-950 dark:border-amber-800/60 dark:bg-amber-950/30 dark:text-amber-200">
                                <Info className="mt-0.5 h-4 w-4 shrink-0" />
                                <span>
                                    Outfit ini sudah memiliki catatan Check-in Kenyamanan. Disarankan simpan sebagai kombinasi baru agar riwayat evaluasimu tetap akurat.
                                </span>
                            </div>
                        )}

                        {assistantCommentary && (
                            <AnimatePresence mode="wait" initial={false}>
                                <motion.div
                                    key={`cust-commentary-${assistantCommentary.status}-${outfit.products.map((p) => p.product_id).join('-')}`}
                                    initial={shouldReduceMotion ? false : { opacity: 0, y: 4 }}
                                    animate={{ opacity: 1, y: 0 }}
                                    exit={{ opacity: 0, y: -4 }}
                                    transition={{ duration: shouldReduceMotion ? 0.05 : 0.16 }}
                                    className={`space-y-1.5 rounded-xl border px-4 py-3.5 text-xs ${
                                        assistantCommentary.status === 'caution'
                                            ? 'border-amber-200 bg-amber-50/90 dark:border-amber-800/60 dark:bg-amber-950/35'
                                            : 'border-emerald-200 bg-emerald-50/90 dark:border-emerald-800/60 dark:bg-emerald-950/35'
                                    }`}
                                >
                                    <div className="flex flex-wrap items-center gap-2">
                                        {assistantCommentary.status === 'caution' ? (
                                            <AlertTriangle className="h-4 w-4 shrink-0 text-amber-700 dark:text-amber-400" />
                                        ) : (
                                            <Sparkles className="h-4 w-4 shrink-0 text-emerald-700 dark:text-emerald-400" />
                                        )}
                                        <span className="font-semibold text-slate-900 dark:text-slate-100">
                                            Catatan Asisten untuk Kombinasi Ini: {assistantCommentary.headline}
                                        </span>
                                        <Badge
                                            variant="outline"
                                            className={`text-[10px] font-semibold ${
                                                assistantCommentary.status === 'caution'
                                                    ? 'border-amber-300 bg-amber-100/90 text-amber-950 dark:border-amber-700 dark:bg-amber-900/60 dark:text-amber-100'
                                                    : 'border-emerald-300 bg-emerald-100/90 text-emerald-900 dark:border-emerald-700 dark:bg-emerald-900/60 dark:text-emerald-100'
                                            }`}
                                        >
                                            {assistantCommentary.badge}
                                        </Badge>
                                    </div>
                                    <p className="leading-relaxed text-slate-700 dark:text-slate-300">
                                        {assistantCommentary.body}
                                    </p>
                                </motion.div>
                            </AnimatePresence>
                        )}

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

                                            {/* Expandable Alternatives Drawer (2 Tabs: Saved Wardrobe + Catalog) */}
                                            {isDrawerOpen && (
                                                <div className="mt-6 border-t border-border/60 pt-5 space-y-4">
                                                    <div className="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                                                        <div
                                                            role="tablist"
                                                            aria-label={`Sumber pengganti ${categoryLabel}`}
                                                            className="inline-flex w-fit rounded-xl border border-border/70 bg-muted/40 p-1"
                                                        >
                                                            <button
                                                                type="button"
                                                                role="tab"
                                                                aria-selected={
                                                                    activeDrawerTab ===
                                                                    'wardrobe'
                                                                }
                                                                onClick={() =>
                                                                    handleSwitchDrawerTab(
                                                                        product,
                                                                        'wardrobe',
                                                                    )
                                                                }
                                                                className={`rounded-lg px-3 py-1.5 text-xs font-medium transition-colors ${
                                                                    activeDrawerTab ===
                                                                    'wardrobe'
                                                                        ? 'bg-background text-foreground shadow-xs'
                                                                        : 'text-muted-foreground hover:text-foreground'
                                                                }`}
                                                            >
                                                                Dari Koleksi Tersimpan (
                                                                {
                                                                    getWardrobeCandidatesFor(
                                                                        product.category,
                                                                        product.product_id,
                                                                    ).length
                                                                }
                                                                )
                                                            </button>
                                                            <button
                                                                type="button"
                                                                role="tab"
                                                                aria-selected={
                                                                    activeDrawerTab ===
                                                                    'catalog'
                                                                }
                                                                onClick={() =>
                                                                    handleSwitchDrawerTab(
                                                                        product,
                                                                        'catalog',
                                                                    )
                                                                }
                                                                className={`rounded-lg px-3 py-1.5 text-xs font-medium transition-colors ${
                                                                    activeDrawerTab ===
                                                                    'catalog'
                                                                        ? 'bg-background text-foreground shadow-xs'
                                                                        : 'text-muted-foreground hover:text-foreground'
                                                                }`}
                                                            >
                                                                Alternatif Katalog
                                                                {alternatives.length > 0
                                                                    ? ` (${alternatives.length})`
                                                                    : ''}
                                                            </button>
                                                        </div>

                                                        <h4 className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                                            {activeDrawerTab === 'wardrobe'
                                                                ? `Koleksi ${categoryLabel} Tersimpanmu`
                                                                : `Alternatif ${categoryLabel} Sesuai Profil & Aktivitas`}
                                                        </h4>
                                                    </div>

                                                    {activeDrawerTab === 'wardrobe' ? (() => {
                                                        const wardrobeItems =
                                                            getWardrobeCandidatesFor(
                                                                product.category,
                                                                product.product_id,
                                                            );
                                                        if (wardrobeItems.length === 0) {
                                                            return (
                                                                <div className="flex flex-col items-start justify-between gap-3 rounded-xl border border-dashed border-border/80 bg-muted/20 p-4 text-xs sm:flex-row sm:items-center">
                                                                    <p className="text-muted-foreground">
                                                                        Belum ada item lain di riwayat outfitmu untuk kategori ini. Coba tab Alternatif Katalog.
                                                                    </p>
                                                                    <Button
                                                                        type="button"
                                                                        size="sm"
                                                                        variant="outline"
                                                                        onClick={() =>
                                                                            handleSwitchDrawerTab(
                                                                                product,
                                                                                'catalog',
                                                                            )
                                                                        }
                                                                    >
                                                                        Buka Alternatif Katalog
                                                                    </Button>
                                                                </div>
                                                            );
                                                        }

                                                        return (
                                                            <div className="grid grid-cols-2 gap-2.5 sm:gap-4 lg:grid-cols-4">
                                                                {wardrobeItems.map((wc) => (
                                                                    <div
                                                                        key={wc.product.product_id}
                                                                        className="flex flex-col justify-between rounded-xl border border-border/70 bg-background p-2 sm:p-3"
                                                                    >
                                                                        <div className="space-y-2.5">
                                                                            <div className="aspect-[3/4] w-full overflow-hidden rounded-lg bg-muted/30">
                                                                                {wc.product.image_urls?.[0] ? (
                                                                                    <img
                                                                                        src={wc.product.image_urls[0]}
                                                                                        alt={wc.product.product_name}
                                                                                        className="h-full w-full object-contain"
                                                                                    />
                                                                                ) : (
                                                                                    <div className="flex h-full w-full items-center justify-center text-[11px] text-muted-foreground">
                                                                                        Tanpa gambar
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                            <div className="space-y-1">
                                                                                <p className="line-clamp-2 text-xs font-medium text-foreground">
                                                                                    {wc.product.product_name}
                                                                                </p>
                                                                                {wc.product.brand && (
                                                                                    <p className="text-[11px] text-muted-foreground">
                                                                                        {wc.product.brand}
                                                                                    </p>
                                                                                )}
                                                                                <p className="text-[11px] text-muted-foreground">
                                                                                    Dari Outfit #{wc.source_outfit_id}
                                                                                </p>
                                                                                {wc.materials && wc.materials.length > 0 && (
                                                                                    <div className="flex flex-wrap gap-1 pt-0.5">
                                                                                        {wc.materials.slice(0, 2).map((mat) => (
                                                                                            <Badge
                                                                                                key={mat}
                                                                                                variant="secondary"
                                                                                                className="px-1.5 py-0 text-[10px]"
                                                                                            >
                                                                                                {formatMaterialLabel(mat)}
                                                                                            </Badge>
                                                                                        ))}
                                                                                    </div>
                                                                                )}
                                                                            </div>
                                                                        </div>

                                                                        <div className="mt-3">
                                                                            <Button
                                                                                type="button"
                                                                                size="sm"
                                                                                className="h-8 w-full text-xs"
                                                                                onClick={async () => {
                                                                                    await replaceSlotProduct(
                                                                                        product,
                                                                                        wc.product,
                                                                                        {
                                                                                            recordBlacklistInteraction: false,
                                                                                            extraEvidence: wc.evidence,
                                                                                        },
                                                                                    );
                                                                                    setOpenDrawerCategory(null);
                                                                                    toast.success(
                                                                                        `${categoryLabel} diganti dari koleksi tersimpanmu.`,
                                                                                    );
                                                                                }}
                                                                            >
                                                                                <Check className="mr-1 h-3.5 w-3.5" />
                                                                                Pilih Item Ini
                                                                            </Button>
                                                                        </div>
                                                                    </div>
                                                                ))}
                                                            </div>
                                                        );
                                                    })() : isLoadingAlts &&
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
                                                                                            alt.product,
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
