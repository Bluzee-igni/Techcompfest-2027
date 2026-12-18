import { Head, Link, router, usePage } from '@inertiajs/react';
import { AnimatePresence, motion, useReducedMotion } from 'motion/react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { toast } from 'sonner';
import AppLayout from '@/layouts/app-layout';
import {
    getOutfitComboKey,
    OutfitCarousel,
} from '@/components/skin-aware/outfit-carousel';
import { OutfitDetailDrawer } from '@/components/skin-aware/outfit-detail-drawer';
import { buildDashboardDailyNote } from '@/lib/skinfit-commentary';
import { OdometerNumber } from '@/components/ux/OdometerNumber';
import { SkeletonBlock } from '@/components/ux/SkeletonBlock';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardContent } from '@/components/ui/card';
import {
    X,
    CloudSun,
    MapPin,
    CalendarCheck2,
    Gamepad2,
    AlertCircle,
    RefreshCw,
    Sparkles,
} from 'lucide-react';
import {
    generate as generateV2Route,
    store as storeV2Route,
} from '@/routes/outfits/v2';
import { store as storeInteractionRoute } from '@/routes/recommendations/interactions';
import type { Auth } from '@/types';
import type {
    ComfortProfileSummary,
    Region,
    SuitableActivity,
    V2RecommendationItem,
    V2RecommendationResponse,
    V2SaveOutfitPayload,
    V2SaveOutfitResponse,
} from '@/types/skin-aware';
import {
    CUSTOMIZE_OPTION_STORAGE_KEY,
    type CustomizeSessionPayload,
} from './outfits/customize-v2';

type DashboardWeatherPayload = {
    region?: Region | null;
    weather?: {
        temperature?: number | null;
        humidity?: number | null;
        weather_desc?: string | null;
        wind_speed?: number | null;
    };
};

type DashboardProps = {
    hasComfortProfile?: boolean;
    profileSummary?: ComfortProfileSummary | null;
    defaultRegion?: Region | null;
};

const TRIGGER_LABELS: Record<string, string> = {
    heat_sensitive: 'Mudah merasa gerah',
    rough_texture: 'Hindari tekstur kasar',
    friction_sensitive: 'Sensitif gesekan',
    stiff_fabric: 'Hindari bahan kaku',
    heavy_fabric: 'Hindari bahan berat',
    other: 'Preferensi khusus',
};

const FIT_LABELS: Record<string, string> = {
    loose: 'Potongan: Longgar & Santai',
    regular: 'Potongan: Reguler',
    breathable_cut: 'Potongan: Sirkulasi Baik',
    minimal_seams: 'Jahitan Minimal',
};

const ACTIVITY_CHIPS = [
    { id: 'casual_outdoor', label: 'Kasual' },
    { id: 'campus_work', label: 'Kerja / Kampus' },
    { id: 'indoor_ac', label: 'Ruangan AC' },
    { id: 'light_exercise', label: 'Olahraga' },
    { id: 'formal', label: 'Formal' },
];

export default function Dashboard({
    hasComfortProfile = false,
    profileSummary = null,
    defaultRegion = null,
}: DashboardProps) {
    const { auth } = usePage<{ auth: Auth }>().props;
    const firstName = auth.user?.name?.split(' ')[0] ?? 'Pengguna';

    const DISMISS_KEY = 'skinfit_onboarding_dismissed';
    const [onboardingDismissed, setOnboardingDismissed] = useState(true);
    const [selectedActivity, setSelectedActivity] = useState('campus_work');
    const [weatherState, setWeatherState] = useState<{
        regionCode: string;
        region: Region | null;
        weather: DashboardWeatherPayload['weather'] | null;
    }>({
        regionCode: '',
        region: null,
        weather: null,
    });
    const [recommendationsByKey, setRecommendationsByKey] = useState<Record<string, V2RecommendationResponse>>({});
    const recommendationsCacheRef = useRef<Record<string, V2RecommendationResponse>>({});
    const [isLoadingRecs, setIsLoadingRecs] = useState(true);
    const [recError, setRecError] = useState<string | null>(null);
    const [reloadNonce, setReloadNonce] = useState(0);
    const [drawerTarget, setDrawerTarget] = useState<{
        option: V2RecommendationItem;
        index: number;
    } | null>(null);
    const [savedOutfitIdsByKey, setSavedOutfitIdsByKey] = useState<Record<string, number>>({});
    const [savingComboKey, setSavingComboKey] = useState<string | null>(null);

    const shouldReduceMotion = useReducedMotion();
    const activeRegionCode =
        defaultRegion?.adm4_code ?? profileSummary?.default_region_code ?? '';
    const profileSignature = useMemo(() => {
        if (!hasComfortProfile || !profileSummary) {
            return 'no-profile';
        }
        return [
            [...(profileSummary.trigger_preferences ?? [])].sort().join(','),
            [...(profileSummary.fit_preferences ?? [])].sort().join(','),
            [...(profileSummary.preferred_materials ?? [])].sort().join(','),
            [...(profileSummary.avoided_materials ?? [])].sort().join(','),
            profileSummary.breathability_preference ?? '',
            profileSummary.catalog_scope ?? 'all',
            profileSummary.updated_at ?? '',
        ].join('|');
    }, [hasComfortProfile, profileSummary]);
    const cacheKey = `${activeRegionCode}:${selectedActivity}:${profileSignature}`;
    const activeRecommendationData = recommendationsByKey[cacheKey] ?? null;
    const activeActivityLabel =
        ACTIVITY_CHIPS.find((c) => c.id === selectedActivity)?.label ??
        'Kerja / Kampus';

    useEffect(() => {
        const dismissed = localStorage.getItem(DISMISS_KEY) === '1';
        setOnboardingDismissed(dismissed || hasComfortProfile);
    }, [hasComfortProfile]);

    useEffect(() => {
        const code = defaultRegion?.adm4_code;
        if (!code) return;

        let cancelled = false;
        setWeatherState((prev) =>
            prev.regionCode === code
                ? prev
                : { regionCode: code, region: null, weather: null },
        );

        fetch(`/internal/weather/${encodeURIComponent(code)}`, {
            headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((res) => (res.ok ? res.json() : null))
            .then((json: DashboardWeatherPayload | null) => {
                if (!cancelled && json?.weather) {
                    setWeatherState({
                        regionCode: code,
                        region: json.region ?? defaultRegion ?? null,
                        weather: json.weather,
                    });
                }
            })
            .catch(() => {});

        return () => {
            cancelled = true;
        };
    }, [defaultRegion]);

    useEffect(() => {
        if (recommendationsCacheRef.current[cacheKey]) {
            setIsLoadingRecs(false);
            setRecError(null);
            return;
        }

        const controller = new AbortController();
        setIsLoadingRecs(true);
        setRecError(null);

        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfMeta ? (csrfMeta as HTMLMetaElement).content : '';

        fetch(generateV2Route.url(), {
            method: 'POST',
            signal: controller.signal,
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({
                region_code: activeRegionCode || null,
                activity: selectedActivity,
                limit: 5,
            }),
        })
            .then(async (res) => {
                if (!res.ok) {
                    if (res.status === 429) {
                        throw new Error('Terlalu banyak permintaan. Mohon tunggu sebentar lalu coba lagi.');
                    }
                    throw new Error(`Gagal memuat rekomendasi (${res.status}).`);
                }
                return (await res.json()) as V2RecommendationResponse;
            })
            .then((json) => {
                recommendationsCacheRef.current[cacheKey] = json;
                setRecommendationsByKey((prev) => ({
                    ...prev,
                    [cacheKey]: json,
                }));
            })
            .catch((err: unknown) => {
                if (err instanceof DOMException && err.name === 'AbortError') {
                    return;
                }
                const message =
                    err instanceof Error && err.message
                        ? err.message
                        : 'Gagal terhubung ke server rekomendasi.';
                setRecError(message);
            })
            .finally(() => {
                if (!controller.signal.aborted) {
                    setIsLoadingRecs(false);
                }
            });

        return () => {
            controller.abort();
        };
    }, [activeRegionCode, selectedActivity, cacheKey, reloadNonce]);

    const handleRetryRecommendations = useCallback(() => {
        delete recommendationsCacheRef.current[cacheKey];
        setRecommendationsByKey((prev) => {
            const next = { ...prev };
            delete next[cacheKey];
            return next;
        });
        setReloadNonce((n) => n + 1);
    }, [cacheKey]);

    const handleInspectOutfit = useCallback(
        (rec: V2RecommendationItem, index: number) => {
            setDrawerTarget({ option: rec, index });
        },
        [],
    );

    const handleCustomizeFromDrawer = useCallback(
        (rec: V2RecommendationItem, index: number) => {
            if (!activeRecommendationData || typeof window === 'undefined') {
                return;
            }
            const resolvedRegion =
                activeRecommendationData.region_code ??
                defaultRegion?.adm4_code ??
                '33.74.10.1001';
            const payload: CustomizeSessionPayload = {
                option: rec,
                v2Data: activeRecommendationData,
                regionCode: resolvedRegion,
                activity: selectedActivity as SuitableActivity,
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
            setDrawerTarget(null);
            router.visit(
                `/planner/v2/customize?activity=${encodeURIComponent(selectedActivity)}&region_code=${encodeURIComponent(resolvedRegion)}&from=dashboard`,
            );
        },
        [activeRecommendationData, defaultRegion?.adm4_code, selectedActivity],
    );

    const handleSaveOutfitFromDashboard = useCallback(
        async (rec: V2RecommendationItem, _index: number) => {
            if (savingComboKey !== null) return;
            const comboKey = getOutfitComboKey(rec);
            setSavingComboKey(comboKey);

            try {
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = csrfMeta ? (csrfMeta as HTMLMetaElement).content : '';
                const recData = activeRecommendationData;

                const payload: V2SaveOutfitPayload = {
                    v2_product_ids: rec.products.map((p) => p.product_id),
                    outfit_type: rec.outfit_type,
                    region_code: recData?.region_code ?? (activeRegionCode || null),
                    activity: (recData?.activity ?? selectedActivity) as SuitableActivity,
                    mode: recData?.mode ?? (hasComfortProfile ? 'personalized' : 'browse'),
                    weather_source_type: recData?.weather_source_type ?? 'fallback_mild',
                    weather_tag: recData?.weather_tag ?? null,
                    weather_snapshot_id: null,
                    recommendation_reasons: rec.reasons ?? [],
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
                    const err = await response.json().catch(() => null);
                    const msg =
                        (typeof err?.message === 'string' && err.message) ||
                        'Kombinasi outfit tidak dapat disimpan.';
                    toast.error(msg);
                    return;
                }

                const data: V2SaveOutfitResponse = await response.json();
                setSavedOutfitIdsByKey((prev) => ({
                    ...prev,
                    [comboKey]: data.outfit_id,
                }));

                await Promise.allSettled(
                    rec.products.map((p) =>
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
                                interaction_type: 'selected',
                                outfit_id: data.outfit_id,
                                item_identifier: p.product_id,
                                outfit_type: rec.outfit_type,
                                context_snapshot: {
                                    weather_tag: recData?.weather_tag ?? 'mild',
                                    activity_type: recData?.activity ?? selectedActivity,
                                },
                            }),
                        }),
                    ),
                );

                router.flushAll();
                toast.success(
                    data.status === 'existing'
                        ? 'Kombinasi ini sudah tersimpan di riwayatmu.'
                        : 'Kombinasi outfit berhasil disimpan ke riwayat.',
                    {
                        action: {
                            label: 'Lihat & Review Outfit',
                            onClick: () => router.visit(`/outfits/${data.outfit_id}`),
                        },
                    },
                );
            } catch {
                toast.error('Gagal terhubung saat menyimpan outfit. Coba lagi.');
            } finally {
                setSavingComboKey(null);
            }
        },
        [savingComboKey, activeRecommendationData, activeRegionCode, selectedActivity, hasComfortProfile],
    );

    const dismissOnboarding = () => {
        localStorage.setItem(DISMISS_KEY, '1');
        setOnboardingDismissed(true);
    };

    const greeting = (() => {
        const hour = new Date().getHours();
        if (hour < 11) return `Selamat pagi, ${firstName}.`;
        if (hour < 15) return `Selamat siang, ${firstName}.`;
        if (hour < 18) return `Selamat sore, ${firstName}.`;
        return `Selamat malam, ${firstName}.`;
    })();

    const activeTags = [
        ...(profileSummary?.trigger_preferences ?? []).map((t) => TRIGGER_LABELS[t] ?? t),
        ...(profileSummary?.fit_preferences ?? []).map((f) => FIT_LABELS[f] ?? f),
    ];

    const activeRegion =
        weatherState.region && weatherState.region.adm4_code === activeRegionCode
            ? weatherState.region
            : defaultRegion;

    const activeWeather =
        weatherState.regionCode === activeRegionCode && weatherState.weather
            ? weatherState.weather
            : activeRecommendationData?.weather?.region_code === activeRegionCode
              ? activeRecommendationData.weather
              : null;

    const dailyNote = useMemo(
        () =>
            buildDashboardDailyNote({
                hasProfile: hasComfortProfile,
                profileSummary,
                cityName: activeRegion?.city_name ?? null,
                activity: selectedActivity,
            }),
        [
            hasComfortProfile,
            profileSummary,
            activeRegion?.city_name,
            selectedActivity,
        ],
    );

    return (
        <AppLayout
            breadcrumbs={[
                {
                    title: 'Dashboard',
                    href: '/dashboard',
                },
            ]}
        >
            <Head title="Dashboard — SkinFit" />

            <div className="mx-auto w-full max-w-5xl space-y-6">
                {/* Hero Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
                    <div>
                        <h1 className="font-editorial-serif text-3xl font-semibold tracking-tight text-foreground sm:text-4xl">
                            {greeting}
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Pilih aktivitasmu, SkinFit sesuaikan bahannya dengan cuaca hari ini.
                        </p>
                    </div>

                    <div className="flex flex-wrap gap-2.5">
                        <Link href="/onboarding">
                            <Button variant="outline" size="sm" className="rounded-xl bg-card">
                                <Gamepad2 className="mr-1.5 h-4 w-4" />
                                {hasComfortProfile ? 'Perbarui Profil' : 'Kuis Profil Cepat'}
                            </Button>
                        </Link>
                        <Link href={`/planner/v2?activity=${selectedActivity}`}>
                            <Button size="sm" className="rounded-xl shadow-xs">
                                <CalendarCheck2 className="mr-1.5 h-4 w-4" />
                                Rencanakan Outfit
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* New User Onboarding Banner */}
                <AnimatePresence initial={false}>
                    {!onboardingDismissed && (
                        <motion.div
                            key="onboarding-banner"
                            initial={shouldReduceMotion ? false : { opacity: 0, y: -6 }}
                            animate={{ opacity: 1, y: 0 }}
                            exit={shouldReduceMotion ? { opacity: 0 } : { opacity: 0, y: -6 }}
                            transition={{ duration: shouldReduceMotion ? 0.05 : 0.2, ease: [0.22, 1, 0.36, 1] }}
                            className="flex flex-col gap-4 rounded-2xl border border-primary/20 bg-card p-5 shadow-xs sm:flex-row sm:items-center sm:justify-between"
                        >
                            <div className="flex items-start gap-3">
                                <div className="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-secondary text-secondary-foreground">
                                    <Gamepad2 className="h-4 w-4" />
                                </div>
                                <div>
                                    <p className="text-sm font-semibold text-foreground">
                                        Kenali bahan nyamanmu lewat Kuis Profil SkinFit
                                    </p>
                                    <p className="mt-0.5 text-xs text-muted-foreground">
                                        Cukup klik Ya/Tidak dalam 1 menit agar saran outfit langsung menyesuaikan sensitivitas dan lokasi cuacamu.
                                    </p>
                                </div>
                            </div>
                            <div className="flex shrink-0 items-center gap-2">
                                <Link href="/onboarding">
                                    <Button size="sm" className="w-full rounded-xl sm:w-auto">
                                        Mulai Sekarang
                                    </Button>
                                </Link>
                                <button
                                    type="button"
                                    onClick={dismissOnboarding}
                                    aria-label="Tutup panduan"
                                    className="rounded-lg p-1.5 text-muted-foreground hover:bg-muted hover:text-foreground"
                                >
                                    <X className="h-4 w-4" />
                                </button>
                            </div>
                        </motion.div>
                    )}
                </AnimatePresence>

                {/* 2-Column Context Summary: BMKG Weather Card & Profil Kenyamananmu */}
                <div className="grid gap-5 md:grid-cols-12">
                    <Card className="flex h-full flex-col rounded-2xl border border-border/90 bg-card py-0 shadow-xs md:col-span-6">
                        <CardContent className="flex h-full flex-col p-5">
                            <div className="space-y-4">
                                <div className="flex items-start justify-between gap-3">
                                    <div className="space-y-2">
                                        <div className="flex items-center gap-1.5 text-xs text-muted-foreground">
                                            <MapPin className="h-3.5 w-3.5 shrink-0" />
                                            <span>
                                                Cuaca di lokasimu ·{' '}
                                                <strong className="text-foreground">
                                                    {activeRegion ? activeRegion.city_name : 'Wilayah Default'}
                                                </strong>
                                            </span>
                                        </div>
                                        <div className="flex items-baseline gap-3">
                                            <span className="font-editorial-serif text-4xl font-semibold tracking-tight text-foreground">
                                                {activeWeather?.temperature != null ? (
                                                    <OdometerNumber
                                                        value={Math.round(activeWeather.temperature)}
                                                        suffix="°C"
                                                    />
                                                ) : (
                                                    '--°C'
                                                )}
                                            </span>
                                            <span className="text-sm font-medium text-foreground">
                                                {activeWeather?.weather_desc ?? 'Memuat cuaca lokal...'}
                                            </span>
                                        </div>
                                    </div>
                                    <div className="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-secondary text-secondary-foreground">
                                        <CloudSun className="h-5 w-5" />
                                    </div>
                                </div>

                                <div className="grid grid-cols-3 gap-2 rounded-xl border border-border/60 bg-background/70 p-3 text-xs">
                                    <div>
                                        <span className="block text-[11px] text-muted-foreground">Kelembapan</span>
                                        <span className="font-semibold text-foreground">
                                            {activeWeather?.humidity != null ? (
                                                <OdometerNumber
                                                    value={Math.round(activeWeather.humidity)}
                                                    suffix="%"
                                                />
                                            ) : (
                                                '--'
                                            )}
                                        </span>
                                    </div>
                                    <div>
                                        <span className="block text-[11px] text-muted-foreground">Angin</span>
                                        <span className="font-semibold text-foreground">
                                            {'wind_speed' in (activeWeather ?? {}) && activeWeather?.wind_speed != null
                                                ? `${activeWeather.wind_speed} km/j`
                                                : '--'}
                                        </span>
                                    </div>
                                    <div>
                                        <span className="block text-[11px] text-muted-foreground">Provinsi</span>
                                        <span className="block truncate font-semibold text-foreground">
                                            {activeRegion?.province_name ?? 'Jawa Tengah'}
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div className="mt-auto flex items-center justify-between border-t border-border/60 pt-3.5 text-[11px] text-muted-foreground">
                                <Link href="/onboarding" className="underline underline-offset-4 hover:text-foreground">
                                    Ganti kota default
                                </Link>
                                <span>Data cuaca BMKG</span>
                            </div>
                        </CardContent>
                    </Card>

                    <Card className="flex h-full flex-col rounded-2xl border border-border/90 bg-card py-0 shadow-xs md:col-span-6">
                        <CardContent className="flex h-full flex-col p-5">
                            <div className="mb-4 space-y-3">
                                <div className="flex items-center justify-between gap-2">
                                    <h2 className="font-editorial-serif text-xl font-semibold text-foreground">
                                        Profil Kenyamananmu
                                    </h2>
                                    <Link
                                        href="/profile/comfort"
                                        className="text-xs font-medium text-muted-foreground hover:text-foreground hover:underline"
                                    >
                                        Edit Detail
                                    </Link>
                                </div>

                                {activeTags.length > 0 ? (
                                    <div className="flex flex-wrap gap-1.5">
                                        {activeTags.map((tag) => (
                                            <Badge
                                                key={tag}
                                                variant="secondary"
                                                className="rounded-full px-3 py-1 text-[11px] font-medium"
                                            >
                                                {tag}
                                            </Badge>
                                        ))}
                                    </div>
                                ) : (
                                    <p className="text-xs text-muted-foreground">
                                        Belum ada preferensi tersimpan. Mulai Kuis Profil Cepat agar saran SkinFit lebih pas.
                                    </p>
                                )}

                                <AnimatePresence mode="wait" initial={false}>
                                    <motion.div
                                        key={`daily-note-${activeRegionCode}-${selectedActivity}-${profileSignature}`}
                                        initial={shouldReduceMotion ? false : { opacity: 0, y: 4 }}
                                        animate={{ opacity: 1, y: 0 }}
                                        exit={{ opacity: 0, y: -4 }}
                                        transition={{ duration: shouldReduceMotion ? 0.05 : 0.16 }}
                                        className={`space-y-1 rounded-xl border border-l-4 p-3.5 text-xs ${
                                            dailyNote.tone === 'prompt'
                                                ? 'border-amber-200 border-l-amber-600 bg-amber-50/90 dark:border-amber-800/60 dark:border-l-amber-400 dark:bg-amber-950/35'
                                                : 'border-slate-200/90 border-l-slate-800 bg-slate-50 dark:border-slate-700 dark:border-l-slate-300 dark:bg-slate-900/60'
                                        }`}
                                    >
                                        <p className="flex items-center gap-1.5 font-semibold text-slate-900 dark:text-slate-100">
                                            <Sparkles
                                                className={`h-3.5 w-3.5 shrink-0 ${
                                                    dailyNote.tone === 'prompt'
                                                        ? 'text-amber-700 dark:text-amber-400'
                                                        : 'text-slate-800 dark:text-slate-200'
                                                }`}
                                            />
                                            {dailyNote.title}
                                        </p>
                                        <p className="leading-relaxed text-slate-700 dark:text-slate-300">
                                            {dailyNote.body}
                                        </p>
                                    </motion.div>
                                </AnimatePresence>
                            </div>

                            <div className="mt-auto border-t border-border/60 pt-3.5">
                                <Link
                                    href="/materials"
                                    className="inline-block text-xs font-semibold text-foreground underline underline-offset-4 hover:opacity-80"
                                >
                                    Jelajahi Panduan Bahan
                                </Link>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Activity Selector */}
                <div className="space-y-2.5">
                    <h2 className="font-editorial-serif text-xl font-semibold text-foreground">
                        Apa aktivitasmu hari ini?
                    </h2>
                    <div className="flex flex-wrap items-center gap-2">
                        {ACTIVITY_CHIPS.map((act) => {
                            const active = selectedActivity === act.id;
                            return (
                                <button
                                    key={act.id}
                                    type="button"
                                    onClick={() => {
                                        setSelectedActivity(act.id);
                                        setDrawerTarget(null);
                                    }}
                                    className={`relative overflow-hidden rounded-full border px-4 py-1.5 text-xs font-medium transition-colors ${
                                        active
                                            ? 'border-primary text-primary-foreground shadow-2xs'
                                            : 'border-border bg-card text-foreground hover:bg-secondary'
                                    }`}
                                >
                                    {active && (
                                        <motion.span
                                            layoutId={shouldReduceMotion ? undefined : 'dashboard-activity-pill'}
                                            transition={
                                                shouldReduceMotion
                                                    ? { duration: 0 }
                                                    : { type: 'spring', stiffness: 420, damping: 34 }
                                            }
                                            className="absolute inset-0 rounded-full bg-primary"
                                            aria-hidden="true"
                                        />
                                    )}
                                    <span className="relative z-10">{act.label}</span>
                                </button>
                            );
                        })}
                        <Link
                            href={`/planner/v2?activity=${selectedActivity}`}
                            className="ml-1 inline-block text-xs font-semibold text-primary underline underline-offset-4 hover:opacity-80"
                        >
                            Cari outfit untuk aktivitas ini
                        </Link>
                    </div>
                </div>

                {/* Live Activity Recommendations Carousel (5 Outfits, 2 Visible on Desktop) */}
                <div className="space-y-3">
                    <div className="flex flex-wrap items-baseline justify-between gap-2">
                        <div>
                            <div className="flex flex-wrap items-center gap-2">
                                <h2 className="font-editorial-serif text-xl font-semibold text-foreground">
                                    Rekomendasi untuk {activeActivityLabel}
                                </h2>
                            </div>
                            <p className="text-xs text-muted-foreground">
                                Disusun langsung dari katalog bahan, skenario aktivitas, dan cuaca BMKG setempat.
                            </p>
                        </div>
                        <Link
                            href={`/planner/v2?activity=${selectedActivity}`}
                            className="text-xs font-semibold text-primary underline underline-offset-4 hover:opacity-80"
                        >
                            Buka Rencana Outfit
                        </Link>
                    </div>

                    <AnimatePresence mode="wait" initial={false}>
                        {isLoadingRecs && !activeRecommendationData ? (
                            <motion.div
                                key="loading"
                                initial={shouldReduceMotion ? false : { opacity: 0 }}
                                animate={{ opacity: 1 }}
                                exit={{ opacity: 0 }}
                                transition={{ duration: shouldReduceMotion ? 0.05 : 0.16 }}
                                className="grid gap-5 md:grid-cols-2"
                            >
                                {[0, 1].map((idx) => (
                                    <Card
                                        key={idx}
                                        className="overflow-hidden rounded-2xl border border-border/90 bg-card shadow-xs"
                                    >
                                        <div className="p-4 pb-0">
                                            <SkeletonBlock className="aspect-[16/10] w-full rounded-xl" />
                                        </div>
                                        <CardContent className="space-y-3 p-5">
                                            <div className="flex justify-between">
                                                <SkeletonBlock className="h-5 w-28 rounded-full" />
                                                <SkeletonBlock className="h-4 w-20" />
                                            </div>
                                            <div className="space-y-1.5">
                                                <SkeletonBlock className="h-6 w-3/4" />
                                                <SkeletonBlock className="h-3.5 w-1/2" />
                                            </div>
                                            <SkeletonBlock className="h-8 w-full" />
                                            <div className="flex gap-2.5 pt-1">
                                                <SkeletonBlock className="h-8 flex-1 rounded-xl" />
                                                <SkeletonBlock className="h-8 flex-1 rounded-xl" />
                                            </div>
                                        </CardContent>
                                    </Card>
                                ))}
                            </motion.div>
                        ) : recError && !activeRecommendationData ? (
                            <motion.div
                                key="error"
                                initial={shouldReduceMotion ? false : { opacity: 0, y: 4 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0 }}
                                transition={{ duration: shouldReduceMotion ? 0.05 : 0.18 }}
                            >
                                <Card className="rounded-2xl border border-destructive/30 bg-destructive/5">
                                    <CardContent className="flex flex-col items-start justify-between gap-3 p-5 sm:flex-row sm:items-center">
                                        <div className="flex items-start gap-2.5 text-xs text-destructive">
                                            <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                                            <div>
                                                <p className="font-semibold">
                                                    Rekomendasi belum berhasil dimuat
                                                </p>
                                                <p className="mt-0.5">{recError}</p>
                                            </div>
                                        </div>
                                        <Button
                                            type="button"
                                            size="sm"
                                            variant="outline"
                                            onClick={handleRetryRecommendations}
                                        >
                                            <RefreshCw className="mr-1.5 h-3.5 w-3.5" />
                                            Muat Ulang
                                        </Button>
                                    </CardContent>
                                </Card>
                            </motion.div>
                        ) : activeRecommendationData?.status === 'success' &&
                          activeRecommendationData.recommendations.length > 0 ? (
                            <motion.div
                                key={`carousel-${cacheKey}`}
                                initial={shouldReduceMotion ? false : { opacity: 0, y: 6 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0 }}
                                transition={{ duration: shouldReduceMotion ? 0.05 : 0.2, ease: [0.22, 1, 0.36, 1] }}
                            >
                                <OutfitCarousel
                                    recommendations={activeRecommendationData.recommendations}
                                    selectedActivity={selectedActivity}
                                    activityLabel={activeActivityLabel}
                                    resetKey={cacheKey}
                                    savedOutfitIdsByKey={savedOutfitIdsByKey}
                                    savingComboKey={savingComboKey}
                                    onInspectOutfit={handleInspectOutfit}
                                    onSaveOutfit={handleSaveOutfitFromDashboard}
                                />
                            </motion.div>
                        ) : activeRecommendationData?.status === 'empty' ? (
                            <motion.div
                                key={`empty-${cacheKey}`}
                                initial={shouldReduceMotion ? false : { opacity: 0, y: 4 }}
                                animate={{ opacity: 1, y: 0 }}
                                exit={{ opacity: 0 }}
                                transition={{ duration: shouldReduceMotion ? 0.05 : 0.18 }}
                            >
                                <Card className="rounded-2xl border border-amber-300 bg-amber-50/50 dark:border-amber-800/60 dark:bg-amber-950/20">
                                    <CardContent className="space-y-2 p-5 text-xs">
                                        <p className="font-semibold text-foreground">
                                            Belum ada kombinasi yang lolos filter ketatmu untuk aktivitas {activeActivityLabel}
                                        </p>
                                        <p className="text-muted-foreground">
                                            {activeRecommendationData.limiting_factors?.[0] ??
                                                'Coba ubah aktivitas atau sesuaikan batasan bahan/harga di profil kenyamananmu.'}
                                        </p>
                                        <div className="pt-1">
                                            <Link href="/profile/comfort">
                                                <Button size="sm" variant="outline" className="rounded-xl">
                                                    Sesuaikan Profil Kenyamanan
                                                </Button>
                                            </Link>
                                        </div>
                                    </CardContent>
                                </Card>
                            </motion.div>
                        ) : null}
                    </AnimatePresence>
                </div>

                <p className="text-xs text-muted-foreground">
                    SkinFit menyusun saran berpakaian untuk kenyamanan harian, bukan pengganti saran medis.
                </p>
            </div>

            <OutfitDetailDrawer
                open={drawerTarget !== null}
                option={drawerTarget?.option ?? null}
                optionIndex={drawerTarget?.index ?? 0}
                totalOptions={Math.min(
                    5,
                    activeRecommendationData?.recommendations.length ?? 0,
                )}
                v2Data={activeRecommendationData}
                activeWeather={activeWeather}
                profileSummary={profileSummary}
                cityName={activeRegion?.city_name ?? null}
                selectedActivity={selectedActivity}
                activityLabel={activeActivityLabel}
                savedOutfitId={
                    drawerTarget
                        ? (savedOutfitIdsByKey[getOutfitComboKey(drawerTarget.option)] ?? null)
                        : null
                }
                isSaving={
                    drawerTarget
                        ? savingComboKey === getOutfitComboKey(drawerTarget.option)
                        : false
                }
                onClose={() => setDrawerTarget(null)}
                onSaveOutfit={handleSaveOutfitFromDashboard}
                onCustomizeOutfit={handleCustomizeFromDrawer}
            />
        </AppLayout>
    );
}
