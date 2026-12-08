import React, { useState, useCallback } from 'react';
import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardHeader,
    CardTitle,
    CardDescription,
} from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { WeatherWidget } from '@/components/skin-aware/weather-widget';
import {
    Sparkles,
    BookmarkPlus,
    ArrowRight,
    ShieldCheck,
    MapPin,
    Briefcase,
    AlertCircle,
    AlertTriangle,
    CheckCircle,
    Loader2,
    Info,
    Package,
} from 'lucide-react';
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
    const [regionCode, setRegionCode] = useState(selectedRegionCode);
    const [activity, setActivity] = useState<SuitableActivity>(selectedActivity);
    const [isLoading, setIsLoading] = useState(false);
    const [v2Data, setV2Data] = useState<V2RecommendationResponse | null>(null);
    const [fetchError, setFetchError] = useState<string | null>(null);
    const [saveState, setSaveState] = useState<SaveState>({ status: 'idle' });

    const activities: { id: SuitableActivity; label: string; desc: string }[] = [
        { id: 'casual_outdoor', label: 'Kasual Luar Ruangan', desc: 'Jalan santai atau nongkrong di luar' },
        { id: 'campus_work', label: 'Kampus / Bekerja', desc: 'Kegiatan perkuliahan atau mobilitas kantor' },
        { id: 'indoor_ac', label: 'Ruangan Ber-AC', desc: 'Bekerja seharian di ruangan bersuhu sejuk' },
        { id: 'light_exercise', label: 'Olahraga Ringan', desc: 'Jogging, jalan pagi, atau peregangan tubuh' },
        { id: 'formal', label: 'Pertemuan Formal', desc: 'Rapat resmi, presentasi, atau acara formal' },
    ];

    const currentRegion = regions.find((r) => r.adm4_code === regionCode);

    const handleGenerate = useCallback(
        async (newRegion?: string, newActivity?: SuitableActivity) => {
            const chosenRegion = newRegion ?? regionCode;
            const chosenActivity = newActivity ?? activity;

            setIsLoading(true);
            setFetchError(null);
            setV2Data(null);
            setSaveState({ status: 'idle' });

            try {
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const csrfToken = csrfMeta ? (csrfMeta as HTMLMetaElement).content : '';

                const response = await fetch(generateV2Route.url(), {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        Accept: 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        region_code: chosenRegion,
                        activity: chosenActivity,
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
            } catch {
                setFetchError('Gagal terhubung ke server. Periksa koneksi internet Anda.');
            } finally {
                setIsLoading(false);
            }
        },
        [regionCode, activity],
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
            } catch {
                setSaveState({
                    status: 'error',
                    outfitIndex: index,
                    message: 'Gagal menyimpan outfit. Periksa koneksi internet Anda.',
                });
            }
        },
        [saveState.status, v2Data, activity],
    );

    const formatPrice = (amount: number | null, currency: string | null): string => {
        if (amount == null) return 'Harga tidak tersedia';
        if (!currency) {
            return `${amount.toLocaleString('id-ID')} (mata uang sumber tidak tercatat)`;
        }
        try {
            return new Intl.NumberFormat('id-ID', { style: 'currency', currency, maximumFractionDigits: 0 }).format(amount);
        } catch {
            return `${currency} ${amount.toLocaleString('id-ID')}`;
        }
    };

    const getVerificationLabel = (status: string): { label: string; variant: 'outline' | 'secondary' | 'default' } => {
        if (status === 'ratified') return { label: 'Terverifikasi', variant: 'default' };
        if (status === 'not_ratified' || status === 'valid_unverified') return { label: 'Belum diverifikasi formal', variant: 'secondary' };
        return { label: status, variant: 'outline' };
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
                { title: 'Perencana Busana V2', href: '/planner/v2' },
            ]}
        >
            <Head title="Perencana Busana V2 — Skin-Aware" />

            <div className="mx-auto max-w-5xl space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="mb-1 flex items-center gap-2 flex-wrap">
                            <Badge variant="outline" className="border-primary/30 text-primary">
                                Fitur P0: F3 Perencana Busana V2
                            </Badge>
                            {hasComfortProfile ? (
                                <Badge variant="secondary" className="bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400">
                                    <ShieldCheck className="mr-1 h-3 w-3" /> Profil Terhubung
                                </Badge>
                            ) : (
                                <Link href="/profile/comfort">
                                    <Badge variant="outline" className="border-amber-300 text-amber-600 hover:bg-amber-50">
                                        Isi Profil Kenyamanan &rarr;
                                    </Badge>
                                </Link>
                            )}
                            <Badge variant="outline" className="border-blue-300 text-blue-600">
                                Katalog V2 (AI-scored)
                            </Badge>
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Asisten Busana Peka Kulit — V2
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Rekomendasi berbasis katalog produk V2 dengan evaluasi material otomatis dan skor preferensi.
                        </p>
                    </div>
                    <div className="flex items-center gap-2">
                        <Link href="/planner">
                            <Button variant="ghost" size="sm" className="text-muted-foreground">
                                ← Planner V0
                            </Button>
                        </Link>
                        <Link href="/outfits">
                            <Button variant="outline" size="sm">
                                Lihat Riwayat <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* Do-No-Harm Disclaimer */}
                <div className="flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50/60 p-4 text-xs text-sky-900 dark:border-sky-900 dark:bg-sky-950/20 dark:text-sky-200">
                    <ShieldCheck className="mt-0.5 h-5 w-5 shrink-0 text-sky-600 dark:text-sky-400" />
                    <div>
                        <span className="mb-0.5 block font-semibold">Prinsip Keselamatan &amp; Transparansi (Do-No-Harm):</span>
                        Bukan alat medis. Komposisi bahan diekstrak otomatis dari sumber vendor dan <strong>belum diverifikasi secara formal atau laboratorium</strong> (kecuali dinyatakan sebaliknya). Saran berbasis preferensi kenyamanan yang kamu pilih.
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
                    <Card className="md:col-span-1">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-1.5 text-sm font-semibold">
                                <MapPin className="h-4 w-4 text-primary" /> 1. Wilayah Pantauan (BMKG)
                            </CardTitle>
                            <CardDescription className="text-xs">
                                15 wilayah BMKG terverifikasi:
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <select
                                value={regionCode}
                                onChange={(e) => {
                                    setRegionCode(e.target.value);
                                }}
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-hidden"
                            >
                                {regions.map((reg) => (
                                    <option key={reg.adm4_code} value={reg.adm4_code}>
                                        {reg.city_name} — {reg.village_name}
                                    </option>
                                ))}
                            </select>

                            {/* Weather display from V2 response */}
                            {v2Data?.weather && (
                                <div className="rounded-lg border border-border/60 bg-muted/30 p-3 text-xs space-y-1">
                                    <div className="font-semibold text-foreground">Cuaca saat rekomendasi:</div>
                                    <div className="text-muted-foreground">
                                        {v2Data.weather.weather_desc ?? 'Tidak tersedia'}
                                        {v2Data.weather.temperature != null ? ` · ${Math.round(v2Data.weather.temperature)}°C` : ''}
                                        {v2Data.weather.humidity != null ? ` · ${v2Data.weather.humidity}% RH` : ''}
                                    </div>
                                    {v2Data.weather_source_type === 'fallback_mild' && (
                                        <div className="text-amber-600 dark:text-amber-400">
                                            ⚠ Data cuaca tidak tersedia — menggunakan kondisi default mild
                                        </div>
                                    )}
                                </div>
                            )}
                        </CardContent>
                    </Card>

                    {/* Activity Selector */}
                    <Card className="md:col-span-2">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-1.5 text-sm font-semibold">
                                <Briefcase className="h-4 w-4 text-primary" /> 2. Rencana Aktivitas Harian
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Pilih agenda Anda untuk mencocokkan siluet dan material:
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
                                            Memuat Rekomendasi...
                                        </>
                                    ) : (
                                        <>
                                            <Sparkles className="mr-2 h-4 w-4" />
                                            Dapatkan Rekomendasi V2
                                        </>
                                    )}
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>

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
                                        <Link href="/profile/comfort">
                                            <Button size="sm" className="bg-amber-600 text-xs text-white hover:bg-amber-700">
                                                Lengkapi Profil Sekarang <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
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
                    <Card className="border-amber-300 bg-amber-50/50">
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
                        </CardContent>
                    </Card>
                )}

                {/* Recommendations List */}
                {v2Data?.status === 'success' && v2Data.recommendations.length > 0 && (
                    <div className="space-y-4 pt-2">
                        <div className="flex items-center justify-between">
                            <h2 className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                <Sparkles className="h-5 w-5 text-primary" />
                                Kombinasi Rekomendasi V2
                            </h2>
                            <div className="flex items-center gap-2">
                                <span className="text-xs text-muted-foreground">
                                    {v2Data.recommendations.length} Opsi Busana
                                </span>
                                {v2Data.mode === 'personalized' && (
                                    <Badge variant="secondary" className="text-[11px]">Personalisasi</Badge>
                                )}
                            </div>
                        </div>

                        <div className="space-y-6">
                            {v2Data.recommendations.map((rec, index) => {
                                const isSavingThis = saveState.status === 'saving' && saveState.outfitIndex === index;
                                const isSavedThis = saveState.status === 'saved' && saveState.outfitIndex === index;
                                const isErrorThis = saveState.status === 'error' && saveState.outfitIndex === index;
                                const otherSaving = saveState.status === 'saving' && saveState.outfitIndex !== index;

                                return (
                                    <Card key={index} className="overflow-hidden border border-border/90 shadow-sm">
                                        {/* Card Header */}
                                        <div className="flex flex-col gap-2 border-b border-border/60 bg-muted/30 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6 sm:py-3.5">
                                            <div className="flex items-center gap-2 flex-wrap">
                                                <Badge variant="default" className="text-xs">
                                                    Pilihan #{index + 1}
                                                </Badge>
                                                <Badge variant="outline" className="text-xs capitalize">
                                                    {rec.outfit_type.replace(/_/g, ' ')}
                                                </Badge>
                                                <span className="text-sm font-semibold text-foreground">
                                                    {rec.headline}
                                                </span>
                                            </div>

                                            <div className="flex items-center gap-2">
                                                {isSavedThis ? (
                                                    <div className="flex items-center gap-1.5 text-sm text-emerald-600 dark:text-emerald-400">
                                                        <CheckCircle className="h-4 w-4" />
                                                        <span className="text-xs font-medium">
                                                            {saveState.isDuplicate ? 'Sudah tersimpan' : 'Tersimpan!'}
                                                        </span>
                                                        <Link href={`/outfits/${saveState.outfitId}`}>
                                                            <Button size="sm" variant="outline" className="h-7 text-xs">
                                                                Lihat Detail
                                                            </Button>
                                                        </Link>
                                                    </div>
                                                ) : (
                                                    <Button
                                                        size="sm"
                                                        onClick={() => handleSaveV2Outfit(rec, index)}
                                                        disabled={isSavingThis || otherSaving}
                                                        className="w-full sm:w-auto"
                                                    >
                                                        {isSavingThis ? (
                                                            <>
                                                                <Loader2 className="mr-1.5 h-3.5 w-3.5 animate-spin" />
                                                                Menyimpan...
                                                            </>
                                                        ) : (
                                                            <>
                                                                <BookmarkPlus className="mr-1.5 h-3.5 w-3.5" />
                                                                Simpan Kombinasi Ini
                                                            </>
                                                        )}
                                                    </Button>
                                                )}
                                            </div>
                                        </div>

                                        {/* Save Error */}
                                        {isErrorThis && (
                                            <div className="flex items-start gap-2 border-b border-destructive/20 bg-destructive/5 px-4 py-2.5 text-xs text-destructive">
                                                <AlertCircle className="mt-0.5 h-4 w-4 shrink-0" />
                                                <span>{saveState.message}</span>
                                            </div>
                                        )}

                                        <CardContent className="space-y-4 p-4 sm:p-6">
                                            {/* Products Grid */}
                                            <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
                                                {rec.products.map((product) => {
                                                    const verif = getVerificationLabel(product.formal_verification_status);
                                                    return (
                                                        <div
                                                            key={product.product_id}
                                                            className="rounded-xl border border-border/70 bg-card p-3 space-y-2"
                                                        >
                                                            {/* Product image */}
                                                            {product.image_urls && product.image_urls.length > 0 ? (
                                                                <div className="relative h-32 w-full overflow-hidden rounded-lg bg-muted/30">
                                                                    <img
                                                                        src={product.image_urls[0]}
                                                                        alt={product.product_name}
                                                                        className="h-full w-full object-cover"
                                                                        loading="lazy"
                                                                        onError={(e) => {
                                                                            (e.target as HTMLImageElement).style.display = 'none';
                                                                        }}
                                                                    />
                                                                </div>
                                                            ) : (
                                                                <div className="flex h-20 items-center justify-center rounded-lg bg-muted/30">
                                                                    <Package className="h-8 w-8 text-muted-foreground/40" />
                                                                </div>
                                                            )}

                                                            <div className="space-y-1">
                                                                <div className="flex items-start justify-between gap-1">
                                                                    <span className="text-xs font-semibold text-foreground leading-tight line-clamp-2">
                                                                        {product.product_name}
                                                                    </span>
                                                                </div>
                                                                {product.brand && (
                                                                    <span className="text-[11px] text-muted-foreground">{product.brand}</span>
                                                                )}
                                                                <div className="flex items-center gap-1.5 flex-wrap">
                                                                    <Badge variant="outline" className="text-[10px] capitalize">
                                                                        {product.category}
                                                                    </Badge>
                                                                    <Badge variant={verif.variant} className="text-[10px]">
                                                                        {verif.label}
                                                                    </Badge>
                                                                </div>
                                                                <div className="text-xs font-medium text-foreground">
                                                                    {formatPrice(product.price_amount, product.price_currency)}
                                                                </div>
                                                                {product.source_url && (
                                                                    <a
                                                                        href={product.source_url}
                                                                        target="_blank"
                                                                        rel="noopener noreferrer"
                                                                        className="text-[11px] text-primary underline-offset-2 hover:underline"
                                                                    >
                                                                        Lihat Produk ↗
                                                                    </a>
                                                                )}
                                                            </div>
                                                        </div>
                                                    );
                                                })}
                                            </div>

                                            {/* Reasons */}
                                            {rec.reasons.length > 0 && (
                                                <div className="space-y-2 rounded-xl border border-border/50 bg-muted/40 p-3.5 text-xs">
                                                    <h5 className="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                                        <ShieldCheck className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                                        Alasan Rekomendasi Transparan:
                                                    </h5>
                                                    <ul className="space-y-1 text-muted-foreground">
                                                        {rec.reasons.map((reason, rIdx) => (
                                                            <li key={rIdx} className="flex items-start gap-1.5 leading-relaxed">
                                                                <span className="font-bold text-primary">&bull;</span>
                                                                <span>{reason}</span>
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </div>
                                            )}

                                            {/* Warnings */}
                                            {rec.warnings.length > 0 && (
                                                <div className="space-y-1.5 rounded-xl border border-amber-200 bg-amber-50/50 p-3.5 text-xs dark:border-amber-800 dark:bg-amber-950/20">
                                                    <h5 className="flex items-center gap-1.5 font-semibold text-amber-800 dark:text-amber-200">
                                                        <AlertTriangle className="h-4 w-4 text-amber-600" />
                                                        Catatan Transparansi:
                                                    </h5>
                                                    <ul className="space-y-1 text-amber-700 dark:text-amber-300">
                                                        {rec.warnings.map((w, wIdx) => (
                                                            <li key={wIdx} className="flex items-start gap-1.5">
                                                                <span>&bull;</span><span>{w}</span>
                                                            </li>
                                                        ))}
                                                    </ul>
                                                </div>
                                            )}

                                            {/* Missing data notices */}
                                            {rec.missing_data_notices.length > 0 && (
                                                <div className="flex items-start gap-2 rounded-xl border border-sky-200 bg-sky-50/50 p-3 text-xs text-sky-800 dark:border-sky-800 dark:bg-sky-950/20 dark:text-sky-200">
                                                    <Info className="mt-0.5 h-4 w-4 shrink-0 text-sky-500" />
                                                    <ul className="space-y-0.5">
                                                        {rec.missing_data_notices.map((n, nIdx) => (
                                                            <li key={nIdx}>{n}</li>
                                                        ))}
                                                    </ul>
                                                </div>
                                            )}

                                            {/* Verification notice */}
                                            <div className="flex items-start gap-2 rounded-lg border border-border/40 bg-muted/20 p-2.5 text-[11px] text-muted-foreground">
                                                <Info className="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                                <span>{rec.verification_notice.message}</span>
                                            </div>
                                        </CardContent>
                                    </Card>
                                );
                            })}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
