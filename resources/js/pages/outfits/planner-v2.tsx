import React, { useState, useCallback, useEffect } from 'react';
import { Head, Link, router } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { toast } from 'sonner';
import AppLayout from '@/layouts/app-layout';
import { isActualMaterialMissingNotice } from '@/components/skin-aware/missing-data-alert';
import { MorphButton } from '@/components/ux/MorphButton';
import { SkeletonBlock } from '@/components/ux/SkeletonBlock';
import { Button } from '@/components/ui/button';
import {
    buildMaterialSearchUrl,
    extractProductMaterials,
    formatMaterialLabel,
} from '@/lib/material-links';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
    CardDescription,
} from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import {
    Sparkles,
    BookmarkPlus,
    MapPin,
    Briefcase,
    AlertCircle,
    AlertTriangle,
    CheckCircle,
    Loader2,
    RefreshCw,
    SlidersHorizontal,
    LocateFixed,
} from 'lucide-react';
import {
    deduplicateRegionsByCity,
    detectNearestRegion,
    type NearestRegionMatch,
} from '@/lib/region-geolocation';
import {
    Region,
    SuitableActivity,
    V2RecommendationResponse,
    V2RecommendationItem,
    V2SaveOutfitResponse,
    V2SaveOutfitPayload,
    WeatherTag,
    WeatherSourceType,
    V2RecommendationMode,
} from '@/types/skin-aware';
import {
    generate as generateV2Route,
    store as storeV2Route,
} from '@/routes/outfits/v2';
import { store as storeInteractionRoute } from '@/routes/recommendations/interactions';
import {
    CUSTOMIZE_OPTION_STORAGE_KEY,
    type CustomizeSessionPayload,
} from './customize-v2';

interface Props {
    regions: Region[];
    selectedRegionCode: string;
    selectedActivity: SuitableActivity;
    hasComfortProfile: boolean;
}

type SaveState =
    | { status: 'idle' }
    | { status: 'saving'; outfitIndex: number }
    | { status: 'saved'; outfitIndex: number; outfitId: number; isDuplicate: boolean }
    | { status: 'error'; outfitIndex: number; message: string };

export default function PlannerV2({
    regions,
    selectedRegionCode,
    selectedActivity,
    hasComfortProfile,
}: Props) {
    const shouldReduceMotion = useReducedMotion();
    const [regionCode, setRegionCode] = useState(selectedRegionCode);
    const [activity, setActivity] = useState<SuitableActivity>(selectedActivity);
    const [isLoading, setIsLoading] = useState(false);
    const [v2Data, setV2Data] = useState<V2RecommendationResponse | null>(null);
    const [fetchError, setFetchError] = useState<string | null>(null);
    const [saveState, setSaveState] = useState<SaveState>({ status: 'idle' });
    const [excludedProductIds, setExcludedProductIds] = useState<string[]>([]);
    const [rejectingIndex, setRejectingIndex] = useState<number | null>(null);
    const [isDetectingLocation, setIsDetectingLocation] = useState(false);
    const [detectedRegionInfo, setDetectedRegionInfo] = useState<NearestRegionMatch | null>(null);
    const [locationDetectError, setLocationDetectError] = useState<string | null>(null);

    const cityRegions = deduplicateRegionsByCity(regions, regionCode);

    const activities: { id: SuitableActivity; label: string; desc: string }[] = [
        { id: 'casual_outdoor', label: 'Kasual Luar Ruangan', desc: 'Jalan santai atau nongkrong di luar' },
        { id: 'campus_work', label: 'Kampus / Bekerja', desc: 'Kegiatan perkuliahan atau mobilitas kantor' },
        { id: 'indoor_ac', label: 'Ruangan Ber-AC', desc: 'Bekerja seharian di ruangan bersuhu sejuk' },
        { id: 'light_exercise', label: 'Olahraga Ringan', desc: 'Jogging, jalan pagi, atau peregangan tubuh' },
        { id: 'formal', label: 'Pertemuan Formal', desc: 'Rapat resmi, presentasi, atau acara formal' },
    ];

    const currentRegion = regions.find((r) => r.adm4_code === regionCode);

    const handleDetectLocation = async () => {
        if (isDetectingLocation || cityRegions.length === 0) {
            return;
        }

        setIsDetectingLocation(true);
        setLocationDetectError(null);

        try {
            const match = await detectNearestRegion(cityRegions);
            setRegionCode(match.region.adm4_code);
            setDetectedRegionInfo(match);
            toast.success(
                `Wilayah disetel ke ${match.region.city_name} (±${match.distanceKm} km)`,
            );
        } catch (error) {
            const message =
                error instanceof Error
                    ? error.message
                    : 'Gagal mendeteksi lokasi perangkat.';
            setDetectedRegionInfo(null);
            setLocationDetectError(message);
            toast.error(message);
        } finally {
            setIsDetectingLocation(false);
        }
    };

    const recordInteractions = useCallback(
        async (
            productIds: string[],
            interactionType: 'selected' | 'rejected',
            outfitType: string,
            outfitId?: number,
        ) => {
            if (!productIds.length) return;
            const csrfMeta = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = csrfMeta ? (csrfMeta as HTMLMetaElement).content : '';
            const currentWeather = v2Data?.weather;
            const contextSnapshot: Record<string, string | number> = {
                weather_tag: v2Data?.weather_tag ?? 'mild',
                activity_type: v2Data?.activity ?? activity,
            };
            if (currentWeather?.temperature != null) {
                contextSnapshot.temperature_c = currentWeather.temperature;
            }
            if (currentWeather?.humidity != null) {
                contextSnapshot.humidity_pct = currentWeather.humidity;
            }
            if (currentWeather?.wind_speed != null) {
                contextSnapshot.wind_speed_kmh = currentWeather.wind_speed;
            }

            await Promise.allSettled(
                productIds.map((productId) =>
                    fetch(storeInteractionRoute.url(), {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                            'X-Requested-With': 'XMLHttpRequest',
                        },
                        body: JSON.stringify({
                            catalog_version: 'v2',
                            interaction_type: interactionType,
                            outfit_id: outfitId ?? null,
                            item_identifier: productId,
                            outfit_type: outfitType,
                            context_snapshot: contextSnapshot,
                        }),
                    }),
                ),
            );
        },
        [v2Data, activity],
    );

    const handleGenerate = useCallback(
        async (
            newRegion?: string,
            newActivity?: SuitableActivity,
            excludeIdsOverride?: string[],
            signal?: AbortSignal,
        ) => {
            const chosenRegion = newRegion ?? regionCode;
            const chosenActivity = newActivity ?? activity;
            const activeExcluded = excludeIdsOverride ?? [];

            if (excludeIdsOverride === undefined) {
                setExcludedProductIds([]);
                setV2Data(null);
                if (typeof window !== 'undefined') {
                    try {
                        window.sessionStorage.removeItem(CUSTOMIZE_OPTION_STORAGE_KEY);
                    } catch {
                        // Ignore storage errors.
                    }
                }
            }

            setIsLoading(true);
            setFetchError(null);
            setSaveState({ status: 'idle' });

            try {
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = csrfMeta ? (csrfMeta as HTMLMetaElement).content : '';

                const response = await fetch(generateV2Route.url(), {
                    method: 'POST',
                    signal,
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        region_code: chosenRegion,
                        activity: chosenActivity,
                        exclude_product_ids: activeExcluded,
                    }),
                });

                if (!response.ok) {
                    if (response.status === 422) {
                        const err = await response.json();
                        const firstMsg =
                            err?.message ??
                            Object.values(err?.errors ?? {}).flat().join(', ') ??
                            'Permintaan tidak valid.';
                        setFetchError(firstMsg);
                    } else if (response.status === 429) {
                        setFetchError('Terlalu banyak permintaan. Mohon tunggu sebentar lalu coba lagi.');
                    } else {
                        setFetchError(`Kesalahan server (${response.status}). Coba lagi.`);
                    }
                    return;
                }

                const data: V2RecommendationResponse = await response.json();
                setV2Data(data);
            } catch (err: unknown) {
                if (err instanceof DOMException && err.name === 'AbortError') {
                    return;
                }
                setFetchError('Gagal terhubung ke server. Periksa koneksi internet Anda.');
            } finally {
                if (!signal?.aborted) {
                    setIsLoading(false);
                }
            }
        },
        [regionCode, activity],
    );

    useEffect(() => {
        if (typeof window === 'undefined' || v2Data !== null) {
            return;
        }
        const params = new URLSearchParams(window.location.search);

        // Restore previously generated options (with any single-slot edits applied)
        // when returning from /planner/v2/customize instead of re-fetching everything.
        try {
            const raw = window.sessionStorage.getItem(CUSTOMIZE_OPTION_STORAGE_KEY);
            if (raw) {
                const parsed = JSON.parse(raw) as CustomizeSessionPayload;
                const isExplicitRestore = params.get('restore') === '1';
                const matchesCurrentQuery =
                    (!params.has('activity') || parsed?.activity === selectedActivity) &&
                    (!params.has('region_code') || parsed?.regionCode === selectedRegionCode);

                if (parsed?.v2Data?.recommendations?.length && (isExplicitRestore || matchesCurrentQuery)) {
                    setRegionCode(parsed.regionCode);
                    setActivity(parsed.activity);
                    setV2Data(parsed.v2Data);
                    return;
                }
            }
        } catch {
            // Fall through to normal auto-fetch if storage is malformed.
        }

        if (!params.has('activity')) {
            return;
        }
        const controller = new AbortController();
        void handleGenerate(selectedRegionCode, selectedActivity, undefined, controller.signal);

        return () => controller.abort();
        // Auto-fetch once on initial mount when navigated from Dashboard or Carousel ?activity= link.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);

    const handleCustomizeOption = useCallback(
        (rec: V2RecommendationItem, index: number) => {
            if (!v2Data || typeof window === 'undefined') return;
            const payload: CustomizeSessionPayload = {
                option: rec,
                v2Data,
                regionCode,
                activity,
                optionIndex: index,
            };
            try {
                window.sessionStorage.setItem(
                    CUSTOMIZE_OPTION_STORAGE_KEY,
                    JSON.stringify(payload),
                );
            } catch {
                // Ignore storage quota errors.
            }
            router.visit(
                `/planner/v2/customize?activity=${encodeURIComponent(activity)}&region_code=${encodeURIComponent(regionCode)}`,
            );
        },
        [v2Data, regionCode, activity],
    );

    const handleRejectAndSwap = useCallback(
        async (rec: V2RecommendationItem, index: number) => {
            if (isLoading || rejectingIndex !== null) return;
            const cardProductIds = rec.products.map((p) => p.product_id);
            const nextExcluded = Array.from(
                new Set([...excludedProductIds, ...cardProductIds]),
            );
            setRejectingIndex(index);
            setExcludedProductIds(nextExcluded);

            try {
                await recordInteractions(
                    cardProductIds,
                    'rejected',
                    rec.outfit_type,
                );
                await handleGenerate(regionCode, activity, nextExcluded);
            } finally {
                setRejectingIndex(null);
            }
        },
        [
            isLoading,
            rejectingIndex,
            excludedProductIds,
            recordInteractions,
            handleGenerate,
            regionCode,
            activity,
        ],
    );

    const handleSaveV2Outfit = useCallback(
        async (rec: V2RecommendationItem, index: number) => {
            if (saveState.status === 'saving') return;

            setSaveState({ status: 'saving', outfitIndex: index });

            try {
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = csrfMeta ? (csrfMeta as HTMLMetaElement).content : '';

                const payload: V2SaveOutfitPayload = {
                    v2_product_ids: rec.products.map((p) => p.product_id),
                    outfit_type: rec.outfit_type,
                    region_code: v2Data?.region_code ?? null,
                    activity: v2Data?.activity ?? activity,
                    mode: v2Data?.mode ?? 'browse',
                    weather_source_type: v2Data?.weather_source_type ?? 'fallback_mild',
                    weather_tag: v2Data?.weather_tag ?? null,
                    weather_snapshot_id: null,
                    recommendation_reasons: rec.reasons,
                    missing_data: rec.missing_data_notices ?? [],
                };

                const response = await fetch(storeV2Route.url(), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify(payload),
                });

                if (!response.ok) {
                    if (response.status === 422) {
                        const err = await response.json();
                        const msg =
                            err?.message ??
                            Object.values(err?.errors ?? {}).flat().join(', ') ??
                            'Kombinasi outfit tidak dapat disimpan.';
                        setSaveState({ status: 'error', outfitIndex: index, message: msg });
                    } else if (response.status === 429) {
                        setSaveState({
                            status: 'error',
                            outfitIndex: index,
                            message: 'Terlalu banyak permintaan. Coba lagi nanti.',
                        });
                    } else if (response.status === 401 || response.status === 403) {
                        setSaveState({
                            status: 'error',
                            outfitIndex: index,
                            message: 'Sesi login habis. Muat ulang halaman dan login kembali.',
                        });
                    } else {
                        setSaveState({
                            status: 'error',
                            outfitIndex: index,
                            message: `Kesalahan server (${response.status}). Coba lagi.`,
                        });
                    }
                    return;
                }

                const result: V2SaveOutfitResponse = await response.json();
                setSaveState({
                    status: 'saved',
                    outfitIndex: index,
                    outfitId: result.outfit_id,
                    isDuplicate: result.status === 'existing',
                });
                toast.success(
                    result.status === 'existing'
                        ? 'Kombinasi ini sudah ada di riwayatmu.'
                        : 'Kombinasi outfit berhasil disimpan ke riwayat.',
                    {
                        action: {
                            label: 'Lihat & Review Outfit',
                            onClick: () => router.visit(`/outfits/${result.outfit_id}`),
                        },
                    },
                );
                void recordInteractions(
                    rec.products.map((p) => p.product_id),
                    'selected',
                    rec.outfit_type,
                    result.outfit_id,
                );
            } catch {
                setSaveState({
                    status: 'error',
                    outfitIndex: index,
                    message: 'Gagal menyimpan outfit. Periksa koneksi internet Anda.',
                });
            }
        },
        [saveState.status, v2Data, activity, recordInteractions],
    );

    const categoryLabel = (cat: string): string => {
        if (cat === 'top') return 'Atasan';
        if (cat === 'bottom') return 'Bawahan';
        if (cat === 'outer') return 'Luaran';
        if (cat === 'one_piece') return 'Terusan';
        return cat;
    };

    const isAvoidedUnsafe =
        v2Data?.avoided_preference_safety === 'unsafe_unresolved_avoided_terms';

    const unresolvedAvoidTerms = (v2Data?.unresolved_material_terms ?? []).filter(
        (t) => t.source_field === 'avoided_materials',
    );

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Perencana Busana', href: '/planner/v2' },
            ]}
        >
            <Head title="Rencana Outfit — SkinFit" />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="font-editorial-serif text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                            Rencana Outfit Hari Ini
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Pilih kota dan agendamu, SkinFit pilihkan bahan yang paling nyaman dipakai seharian.
                        </p>
                        {!hasComfortProfile && (
                            <Link
                                href="/onboarding"
                                className="mt-2 inline-flex items-center text-xs font-semibold text-primary underline underline-offset-4 hover:opacity-80"
                            >
                                Atur preferensi kenyamananmu lewat kuis singkat
                            </Link>
                        )}
                    </div>
                    <div className="flex items-center gap-2">
                        <Link href="/outfits">
                            <Button variant="outline" size="sm" className="rounded-xl">
                                Riwayat Outfit
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* Unresolved avoided material warning */}
                {isAvoidedUnsafe && unresolvedAvoidTerms.length > 0 && (
                    <div className="flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50/60 p-4 text-xs text-amber-900 dark:border-amber-800 dark:bg-amber-950/20 dark:text-amber-200">
                        <AlertTriangle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                        <div>
                            <span className="mb-1 block font-semibold">Peringatan: Preferensi material yang dihindari tidak dapat diverifikasi sepenuhnya.</span>
                            <p className="mb-1">Istilah berikut dari profil Anda tidak dapat dipetakan ke bahan standar:</p>
                            <ul className="mb-2 list-disc pl-4">
                                {unresolvedAvoidTerms.map((t, i) => (
                                    <li key={i}>
                                        <code className="font-mono">{t.raw_input}</code>{' '}
                                        <span className="text-amber-700 dark:text-amber-300">({t.normalization_status})</span>
                                    </li>
                                ))}
                            </ul>
                            <p>Rekomendasi tetap diberikan tetapi <strong>tidak dapat menjamin</strong> bahan yang dihindari tidak muncul dalam produk yang direkomendasikan. Perbarui profil kenyamanan Anda dengan nama bahan yang lebih spesifik.</p>
                        </div>
                    </div>
                )}

                {/* Configuration Panel */}
                <div className="grid gap-4 md:grid-cols-3">
                    {/* Region Selector */}
                    <Card className="rounded-2xl md:col-span-1">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-1.5 text-sm font-semibold">
                                <MapPin className="h-4 w-4 text-primary" /> Lokasi &amp; Cuaca
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Otomatis memakai wilayah default profilmu, bisa diganti kapan saja:
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <div className="flex flex-wrap items-center gap-2">
                                <select
                                    aria-label="Wilayah prakiraan cuaca BMKG"
                                    value={regionCode}
                                    onChange={(e) => {
                                        setRegionCode(e.target.value);
                                        setDetectedRegionInfo(null);
                                        setLocationDetectError(null);
                                    }}
                                    className="w-full min-w-[160px] flex-1 rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-hidden"
                                >
                                    {cityRegions.map((reg) => (
                                        <option key={reg.adm4_code} value={reg.adm4_code}>
                                            {reg.city_name} · {reg.province_name}
                                        </option>
                                    ))}
                                </select>
                                <Button
                                    type="button"
                                    variant="outline"
                                    onClick={() => void handleDetectLocation()}
                                    disabled={isDetectingLocation}
                                    aria-busy={isDetectingLocation}
                                    className="shrink-0 gap-1.5 whitespace-nowrap"
                                >
                                    {isDetectingLocation ? (
                                        <Loader2 className="h-4 w-4 animate-spin" />
                                    ) : (
                                        <LocateFixed className="h-4 w-4" />
                                    )}
                                    {isDetectingLocation ? 'Mendeteksi...' : 'Lokasi Saat Ini'}
                                </Button>
                            </div>

                            {detectedRegionInfo && (
                                <p
                                    role="status"
                                    aria-live="polite"
                                    className="text-xs text-emerald-700 dark:text-emerald-400"
                                >
                                    Wilayah terdekat: {detectedRegionInfo.region.city_name} ·{' '}
                                    {detectedRegionInfo.region.province_name} (±{detectedRegionInfo.distanceKm} km).
                                </p>
                            )}

                            {locationDetectError && (
                                <p role="alert" className="text-xs text-destructive">
                                    {locationDetectError}
                                </p>
                            )}

                            {/* Weather display from V2 response */}
                            {v2Data?.weather && (
                                <div className="rounded-lg border border-border/60 bg-muted/30 p-3 text-xs space-y-1">
                                    <div className="font-semibold text-foreground">Cuaca saat rekomendasi:</div>
                                    <div className="text-muted-foreground">
                                        {v2Data.weather.weather_desc ?? 'Tidak tersedia'}
                                        {v2Data.weather.temperature != null ? ` · ${Math.round(v2Data.weather.temperature)}°C` : ''}
                                        {v2Data.weather.humidity != null ? ` · ${v2Data.weather.humidity}% RH` : ''}
                                    </div>
                                    <div className="text-[11px] text-muted-foreground">
                                        {v2Data.weather.attribution ?? 'Sumber data cuaca: BMKG'}
                                        {v2Data.weather.fetched_at && (
                                            <>
                                                {' · '}
                                                Diperbarui{' '}
                                                {new Date(v2Data.weather.fetched_at).toLocaleString('id-ID', {
                                                    day: 'numeric',
                                                    month: 'short',
                                                    hour: '2-digit',
                                                    minute: '2-digit',
                                                })}
                                            </>
                                        )}
                                    </div>
                                    {v2Data.weather.is_stale && (
                                        <div className="text-amber-700 dark:text-amber-400">
                                            ⚠ Data cuaca belum berhasil diperbarui; menampilkan cache terakhir
                                            {v2Data.weather.fetched_at
                                                ? ` pada ${new Date(v2Data.weather.fetched_at).toLocaleString('id-ID', {
                                                      day: 'numeric',
                                                      month: 'short',
                                                      hour: '2-digit',
                                                      minute: '2-digit',
                                                  })}`
                                                : ''}
                                            .
                                        </div>
                                    )}
                                    {!v2Data.weather.is_stale && v2Data.weather_source_type === 'fallback_mild' && (
                                        <div className="text-amber-600 dark:text-amber-400">
                                            ⚠ Data cuaca aktual tidak tersedia — menggunakan kondisi default mild
                                        </div>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Activity Selector */}
                    <Card className="rounded-2xl md:col-span-2">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-1.5 text-sm font-semibold">
                                <Briefcase className="h-4 w-4 text-primary" /> Aktivitasmu Hari Ini
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Pilih agenda utama agar potongan dan bahan lebih sesuai:
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid gap-2.5 sm:grid-cols-2">
                                {activities.map((act) => {
                                    const isSelected = activity === act.id;
                                    return (
                                        <button
                                            key={act.id}
                                            type="button"
                                            onClick={() => setActivity(act.id)}
                                            className={`rounded-xl border p-3 text-left transition-all ${
                                                isSelected
                                                    ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                                    : 'border-border/80 hover:border-border hover:bg-muted/30'
                                            }`}
                                        >
                                            <span className="block text-xs font-semibold text-foreground sm:text-sm">{act.label}</span>
                                            <span className="mt-0.5 block text-[11px] text-muted-foreground">{act.desc}</span>
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="mt-4 flex justify-end border-t border-border/50 pt-3">
                                <Button
                                    onClick={() => handleGenerate(regionCode, activity)}
                                    disabled={isLoading}
                                    className="w-full sm:w-auto"
                                >
                                    {isLoading ? (
                                        <>
                                            <Loader2 className="mr-2 h-4 w-4 animate-spin" />
                                            Menyiapkan Outfit...
                                        </>
                                    ) : (
                                        <>
                                            <Sparkles className="mr-2 h-4 w-4" />
                                            Carikan Outfit
                                        </>
                                    )}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Loading Skeleton Shimmer */}
                <AnimatePresence mode="wait" initial={false}>
                    {isLoading && !v2Data && (
                        <motion.div
                            key="planner-skeleton"
                            initial={shouldReduceMotion ? false : { opacity: 0 }}
                            animate={{ opacity: 1 }}
                            exit={{ opacity: 0 }}
                            transition={{ duration: shouldReduceMotion ? 0.05 : 0.16 }}
                            className="space-y-5 pt-2"
                        >
                            <div className="flex items-center justify-between gap-3 rounded-xl border border-border/70 bg-card p-4">
                                <div className="space-y-2">
                                    <SkeletonBlock className="h-4 w-48" />
                                    <SkeletonBlock className="h-3 w-72 max-w-full" />
                                </div>
                                <SkeletonBlock className="h-6 w-28 rounded-full" />
                            </div>
                            {[0, 1, 2].map((slot) => (
                                <Card key={slot} className="overflow-hidden rounded-2xl border border-border/80 p-0 shadow-xs">
                                    <div className="flex items-center justify-between border-b border-border/60 bg-muted/30 px-6 py-3.5">
                                        <SkeletonBlock className="h-5 w-60 max-w-full" />
                                        <div className="flex gap-2">
                                            <SkeletonBlock className="h-8 w-36 rounded-lg" />
                                            <SkeletonBlock className="h-8 w-36 rounded-lg" />
                                        </div>
                                    </div>
                                    <CardContent className="grid gap-3.5 p-6 sm:grid-cols-2 md:grid-cols-3">
                                        {[0, 1].map((col) => (
                                            <div key={col} className="space-y-2.5 rounded-xl border border-border/60 p-3">
                                                <SkeletonBlock className="aspect-[3/4] w-full rounded-lg" />
                                                <SkeletonBlock className="h-3 w-16" />
                                                <SkeletonBlock className="h-4 w-full" />
                                            </div>
                                        ))}
                                    </CardContent>
                                </Card>
                            ))}
                        </motion.div>
                    )}
                </AnimatePresence>

                {/* Fetch Error */}
                {fetchError && (
                    <div className="flex items-start gap-3 rounded-xl border border-destructive/40 bg-destructive/5 p-4 text-sm text-destructive">
                        <AlertCircle className="mt-0.5 h-5 w-5 shrink-0" />
                        <div>
                            <span className="font-semibold">Gagal memuat rekomendasi: </span>
                            {fetchError}
                        </div>
                    </div>
                )}

                {/* Profile Incomplete */}
                {v2Data?.status === 'profile_incomplete' && (
                    <Card className="border-amber-300 bg-amber-50/70 dark:bg-amber-950/20">
                        <CardContent className="space-y-3 p-5">
                            <div className="flex items-start gap-3">
                                <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600" />
                                <div>
                                    <h4 className="text-sm font-semibold text-amber-900 dark:text-amber-200">
                                        Profil Kenyamanan Belum Diisi
                                    </h4>
                                    <p className="mt-1 text-xs text-amber-800/90 dark:text-amber-300/90">
                                        {v2Data.message ?? 'Sistem membutuhkan preferensi kenyamanan dasar sebelum dapat menghasilkan kurasi busana yang tepat.'}
                                    </p>
                                    <div className="mt-3">
                                        <Link href="/onboarding">
                                            <Button size="sm" className="bg-amber-600 text-xs text-white hover:bg-amber-700">
                                                Mulai Kuis Cepat Sekarang
                                            </Button>
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Empty State */}
                {v2Data?.status === 'empty' && (
                    <Card className="border-amber-300 bg-amber-50/50 dark:border-amber-800/60 dark:bg-amber-950/20">
                        <CardContent className="space-y-2 p-6 text-center">
                            <h4 className="text-sm font-semibold text-foreground">
                                Tidak Ada Kombinasi Busana yang Lolos Kriteria
                            </h4>
                            <p className="mx-auto max-w-md text-xs text-muted-foreground">
                                {v2Data.limiting_factors?.[0] ?? 'Kombinasi preferensi kenyamanan membatasi seluruh pilihan yang ada.'}
                            </p>
                            {v2Data.suggestions && (
                                <ul className="space-y-1 pt-1 text-xs text-primary">
                                    {v2Data.suggestions.map((s, idx) => (
                                        <li key={idx}>&bull; {s}</li>
                                    ))}
                                </ul>
                            )}
                            {excludedProductIds.length > 0 && (
                                <div className="pt-2">
                                    <Button
                                        type="button"
                                        size="sm"
                                        variant="outline"
                                        onClick={() => handleGenerate(regionCode, activity)}
                                    >
                                        <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                        Tampilkan Ulang Semua Kandidat
                                    </Button>
                                </div>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Recommendations List */}
                {v2Data?.status === 'success' && v2Data.recommendations.length > 0 && (
                    <div className="space-y-5 pt-2">
                        <div className="flex items-baseline justify-between gap-2">
                            <h2 className="font-editorial-serif text-2xl font-semibold text-foreground">
                                Pilihan Outfit untukmu
                            </h2>
                            <span className="text-xs text-muted-foreground">
                                {v2Data.recommendations.length} kombinasi siap dipilih
                            </span>
                        </div>
                        {v2Data.ranking_source === 'python' && (
                            <p className="text-xs text-muted-foreground">
                                Urutan rekomendasi disesuaikan oleh mesin personalisasi SkinFit.
                            </p>
                        )}

                        <motion.div
                            initial="hidden"
                            animate="visible"
                            variants={{
                                hidden: { opacity: 0 },
                                visible: {
                                    opacity: 1,
                                    transition: {
                                        staggerChildren: shouldReduceMotion ? 0 : 0.07,
                                    },
                                },
                            }}
                            className="space-y-6"
                        >
                            <AnimatePresence mode="popLayout" initial={false}>
                                {v2Data.recommendations.map((rec, index) => {
                                    const isSavingThis = saveState.status === 'saving' && saveState.outfitIndex === index;
                                    const isSavedThis = saveState.status === 'saved' && saveState.outfitIndex === index;
                                    const isErrorThis = saveState.status === 'error' && saveState.outfitIndex === index;
                                    const otherSaving = saveState.status === 'saving' && saveState.outfitIndex !== index;
                                    const comboKey = rec.products.map((p) => p.product_id).join('-') || String(index);

                                    return (
                                        <motion.div
                                            key={comboKey}
                                            layout={!shouldReduceMotion}
                                            variants={{
                                                hidden: { opacity: 0, y: shouldReduceMotion ? 0 : 12 },
                                                visible: {
                                                    opacity: 1,
                                                    y: 0,
                                                    transition: {
                                                        duration: shouldReduceMotion ? 0.05 : 0.24,
                                                        ease: [0.22, 1, 0.36, 1],
                                                    },
                                                },
                                            }}
                                            exit={{
                                                opacity: 0,
                                                y: shouldReduceMotion ? 0 : -8,
                                                transition: { duration: shouldReduceMotion ? 0.05 : 0.16 },
                                            }}
                                        >
                                            <Card className="gap-0 overflow-hidden rounded-2xl border border-border/90 p-0 shadow-xs transition-shadow hover:shadow-md">
                                        {/* Card Header */}
                                        <div className="flex flex-col gap-3 border-b border-border/60 bg-muted/30 px-4 py-3.5 lg:flex-row lg:items-center lg:justify-between sm:px-6">
                                            <div className="min-w-0 flex flex-wrap items-baseline gap-2.5">
                                                <span className="text-xs font-semibold uppercase tracking-wider text-muted-foreground">
                                                    Opsi {index + 1}
                                                </span>
                                                <h3 className="font-editorial-serif text-lg font-semibold text-foreground">
                                                    {rec.headline}
                                                </h3>
                                            </div>

                                            <div className="flex shrink-0 flex-row flex-nowrap items-center gap-2 overflow-x-auto">
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => handleCustomizeOption(rec, index)}
                                                    disabled={
                                                        isLoading ||
                                                        isSavingThis ||
                                                        rejectingIndex !== null
                                                    }
                                                    className="whitespace-nowrap"
                                                >
                                                    <SlidersHorizontal className="mr-1.5 h-3.5 w-3.5" />
                                                    Ubah Bagian
                                                </Button>
                                                <Button
                                                    type="button"
                                                    size="sm"
                                                    variant="outline"
                                                    onClick={() => handleRejectAndSwap(rec, index)}
                                                    disabled={
                                                        isLoading ||
                                                        isSavingThis ||
                                                        rejectingIndex !== null
                                                    }
                                                    className="whitespace-nowrap"
                                                >
                                                    {rejectingIndex === index ? (
                                                        <>
                                                            <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                                            Mengganti...
                                                        </>
                                                    ) : (
                                                        <>
                                                            <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                                            Ganti Semua
                                                        </>
                                                    )}
                                                </Button>
                                                {isSavedThis ? (
                                                    <Link href={`/outfits/${saveState.outfitId}`}>
                                                        <Button size="sm" variant="secondary" className="h-9 whitespace-nowrap rounded-xl px-4 text-xs font-semibold">
                                                            <CheckCircle className="mr-1.5 h-3.5 w-3.5" />
                                                            Tersimpan
                                                        </Button>
                                                    </Link>
                                                ) : (
                                                    <MorphButton
                                                        type="button"
                                                        status={isSavingThis ? 'loading' : 'idle'}
                                                        loadingLabel="Menyimpan..."
                                                        onClick={() => handleSaveV2Outfit(rec, index)}
                                                        disabled={isSavingThis || otherSaving || rejectingIndex !== null}
                                                        className="min-h-9 whitespace-nowrap rounded-xl px-4 py-1.5 text-xs"
                                                    >
                                                        <BookmarkPlus className="h-3.5 w-3.5" />
                                                        <span>Simpan</span>
                                                    </MorphButton>
                                                )}
                                            </div>
                                        </div>

                                        {/* Save Error */}
                                        {isErrorThis && (
                                            <div className="flex items-center justify-between gap-3 border-b border-destructive/20 bg-destructive/5 px-4 py-2.5">
                                                <div className="flex items-start gap-2 text-xs text-destructive">
                                                    <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                                                    <span>{saveState.message}</span>
                                                </div>
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="h-7 shrink-0 text-xs"
                                                    disabled={isSavingThis}
                                                    onClick={() => handleSaveV2Outfit(rec, index)}
                                                >
                                                    {isSavingThis ? (
                                                        <>
                                                            <Loader2 className="mr-1 h-3 w-3 animate-spin" />
                                                            Menyimpan...
                                                        </>
                                                    ) : (
                                                        'Coba Lagi'
                                                    )}
                                                </Button>
                                            </div>
                                        )}

                                        <CardContent className="space-y-4 p-3.5 sm:p-6">
                                            {/* Products Grid: 2-column compact grid on mobile so outfits don't require endless vertical scrolling */}
                                            <div className="grid grid-cols-2 gap-2.5 sm:gap-3.5 md:grid-cols-3">
                                                {rec.products.map((product) => {
                                                    return (
                                                        <div
                                                            key={product.product_id}
                                                            className="flex flex-col justify-between space-y-2 rounded-xl border border-border/70 bg-card p-2 sm:space-y-2.5 sm:p-3"
                                                        >
                                                            <div className="space-y-2 sm:space-y-2.5">
                                                                {/* Product image: uniform 3:4 portrait frame with object-contain so full garment is visible without cropping */}
                                                                <div className="relative flex aspect-[3/4] w-full items-center justify-center overflow-hidden rounded-lg bg-secondary/45 p-1.5 sm:p-2">
                                                                    {product.image_urls && product.image_urls.length > 0 ? (
                                                                        <img
                                                                            src={product.image_urls[0]}
                                                                            alt={product.product_name}
                                                                            className="h-full w-full object-contain"
                                                                            loading="lazy"
                                                                            onError={(e) => {
                                                                                const target = e.currentTarget;
                                                                                const fallbackMap: Record<string, string> = {
                                                                                    top: '/images/materials/cotton-combed.webp',
                                                                                    bottom: '/images/materials/linen.webp',
                                                                                    outer: '/images/materials/denim.webp',
                                                                                    one_piece: '/images/materials/cotton-poplin.webp',
                                                                                };
                                                                                if (!target.dataset.fallbackApplied) {
                                                                                    target.dataset.fallbackApplied = '1';
                                                                                    target.src = fallbackMap[product.category] ?? '/images/materials/cotton-combed.webp';
                                                                                }
                                                                            }}
                                                                        />
                                                                    ) : (
                                                                        <img
                                                                            src={
                                                                                product.category === 'bottom'
                                                                                    ? '/images/materials/linen.webp'
                                                                                    : product.category === 'outer'
                                                                                      ? '/images/materials/denim.webp'
                                                                                      : product.category === 'one_piece'
                                                                                        ? '/images/materials/cotton-poplin.webp'
                                                                                        : '/images/materials/cotton-combed.webp'
                                                                            }
                                                                            alt={`Tekstur kategori ${product.category}`}
                                                                            className="h-full w-full rounded-md object-cover opacity-85"
                                                                            loading="lazy"
                                                                        />
                                                                    )}
                                                                </div>

                                                                <div className="space-y-1">
                                                                    <span className="block truncate text-[10px] font-medium text-muted-foreground sm:text-[11px]">
                                                                        {categoryLabel(product.category)}{product.brand ? ` · ${product.brand}` : ''}
                                                                    </span>
                                                                    <span className="line-clamp-2 block text-xs font-semibold leading-snug text-foreground sm:text-sm">
                                                                        {product.product_name}
                                                                    </span>
                                                                    {(() => {
                                                                        const prodMaterials = extractProductMaterials(rec.evidence, product.product_id);
                                                                        if (prodMaterials.length === 0) return null;
                                                                        return (
                                                                            <div className="flex flex-wrap gap-1 pt-1">
                                                                                {prodMaterials.slice(0, 3).map((mat) => (
                                                                                    <Link
                                                                                        key={mat}
                                                                                        href={buildMaterialSearchUrl(mat)}
                                                                                        className="inline-flex items-center gap-0.5 rounded-full border border-border/80 bg-secondary/60 px-2 py-0.5 text-[10px] font-medium text-foreground transition-colors hover:border-primary hover:bg-secondary"
                                                                                    >
                                                                                        {formatMaterialLabel(mat)}
                                                                                    </Link>
                                                                                ))}
                                                                            </div>
                                                                        );
                                                                    })()}
                                                                </div>
                                                            </div>

                                                            {product.source_url && /^https?:\/\//i.test(product.source_url) && (
                                                                <a
                                                                    href={product.source_url}
                                                                    target="_blank"
                                                                    rel="noopener noreferrer"
                                                                    className="inline-block text-[11px] font-medium text-primary underline underline-offset-4 hover:opacity-80"
                                                                >
                                                                    Lihat produk
                                                                </a>
                                                            )}
                                                        </div>
                                                    );
                                                })}
                                            </div>

                                            {/* Calm Single Explanation Block */}
                                            {(() => {
                                                const cleanReasons = rec.reasons.filter((r) => !/batas anggaran|harga/i.test(r));
                                                const cleanWarnings = rec.warnings.filter(
                                                    (w) =>
                                                        !/batas preferensi lunak|harga|data bobot kain|kerapatan tenunan|pengujian laboratorium|status kontak kulit|tidak diketahui \(unknown\)/i.test(
                                                            w,
                                                        ),
                                                );
                                                const materialMissing = rec.missing_data_notices.filter(isActualMaterialMissingNotice);

                                                if (cleanReasons.length === 0 && cleanWarnings.length === 0 && materialMissing.length === 0) {
                                                    return null;
                                                }

                                                return (
                                                    <div className="space-y-2 rounded-xl bg-secondary/75 p-4 text-xs">
                                                        {cleanReasons.length > 0 && (
                                                            <div>
                                                                <span className="mb-1.5 block font-semibold text-foreground">
                                                                    Kenapa outfit ini pas untukmu:
                                                                </span>
                                                                <ul className="space-y-1 text-muted-foreground">
                                                                    {cleanReasons.map((reason, rIdx) => (
                                                                        <li key={rIdx} className="leading-relaxed">
                                                                            &bull; {reason}
                                                                        </li>
                                                                    ))}
                                                                </ul>
                                                            </div>
                                                        )}

                                                        {cleanWarnings.length > 0 && (
                                                            <p className="border-t border-border/50 pt-2 text-[11px] text-amber-800 dark:text-amber-300">
                                                                Catatan: {cleanWarnings.join(' · ')}
                                                            </p>
                                                        )}

                                                        {materialMissing.length > 0 && (
                                                            <p className="text-[11px] italic text-muted-foreground">
                                                                Info bahan belum lengkap: {materialMissing.join(' · ')}
                                                            </p>
                                                        )}
                                                    </div>
                                                );
                                            })()}
                                        </CardContent>
                                    </Card>
                                        </motion.div>
                                    );
                                })}
                            </AnimatePresence>
                        </motion.div>
                    </div>
                )}

                <p className="text-xs text-muted-foreground">
                    Rekomendasi disusun dari data bahan, cuaca BMKG, dan preferensi yang kamu atur sendiri.
                </p>
            </div>
        </AppLayout>
    );
}
