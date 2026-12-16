import React, { useState } from 'react';
import { Head, router, Link } from '@inertiajs/react';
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
import { GarmentCard } from '@/components/skin-aware/garment-card';
import { MissingDataAlert } from '@/components/skin-aware/missing-data-alert';
import {
    Sparkles,
    BookmarkPlus,
    ArrowRight,
    ShieldCheck,
    MapPin,
    Briefcase,
    AlertCircle,
} from 'lucide-react';
import {
    Region,
    SuitableActivity,
    RecommendationPayload,
    RecommendationItem,
} from '@/types/skin-aware';

interface Props {
    regions: Region[];
    selectedRegionCode: string;
    selectedActivity: SuitableActivity;
    recommendationData:
        | (RecommendationPayload & {
              status?: 'success' | 'profile_incomplete' | 'empty';
              message?: string;
              missing_profile_questions?: Record<string, string>;
              limiting_factors?: string[];
              suggestions?: string[];
          })
        | null;
    hasComfortProfile: boolean;
}

export default function OutfitRecommend({
    regions,
    selectedRegionCode,
    selectedActivity,
    recommendationData,
    hasComfortProfile,
}: Props) {
    const [regionCode, setRegionCode] = useState(selectedRegionCode);
    const [activity, setActivity] =
        useState<SuitableActivity>(selectedActivity);
    const [isRefreshing, setIsRefreshing] = useState(false);

    const activities: { id: SuitableActivity; label: string; desc: string }[] =
        [
            {
                id: 'casual_outdoor',
                label: 'Kasual Luar Ruangan',
                desc: 'Jalan santai atau nongkrong di luar',
            },
            {
                id: 'campus_work',
                label: 'Kampus / Bekerja',
                desc: 'Kegiatan perkuliahan atau mobilitas kantor',
            },
            {
                id: 'indoor_ac',
                label: 'Ruangan Ber-AC',
                desc: 'Bekerja seharian di ruangan bersuhu sejuk',
            },
            {
                id: 'light_exercise',
                label: 'Olahraga Ringan',
                desc: 'Jogging, jalan pagi, atau peregangan tubuh',
            },
            {
                id: 'formal',
                label: 'Pertemuan Formal',
                desc: 'Rapat resmi, presentasi, atau acara formal',
            },
        ];

    const currentRegion = regions.find((r) => r.adm4_code === regionCode);

    const handleGenerate = (
        newRegion?: string,
        newActivity?: SuitableActivity,
    ) => {
        setIsRefreshing(true);
        router.get(
            '/planner',
            {
                region_code: newRegion ?? regionCode,
                activity: newActivity ?? activity,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => setIsRefreshing(false),
            },
        );
    };

    const handleSaveOutfit = (rec: RecommendationItem) => {
        router.post('/outfits', {
            region_code: regionCode,
            activity: activity,
            garment_ids: rec.garments.map((g) => g.id),
            weather_snapshot_id: recommendationData?.weather?.id ?? null,
            recommendation_reasons: rec.reasons,
            missing_data: rec.missing_data,
        });
    };

    return (
        <AppLayout
            breadcrumbs={[
                { title: 'Dashboard', href: '/dashboard' },
                { title: 'Perencana Busana', href: '/planner' },
            ]}
        >
            <Head title="Perencana Busana Peka Kulit" />

            <div className="mx-auto max-w-5xl space-y-6">
                {/* Header */}
                <div className="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                    <div>
                        <div className="mb-1 flex items-center gap-2">
                            <Badge
                                variant="outline"
                                className="border-primary/30 text-primary"
                            >
                                Perencana Busana
                            </Badge>
                            {hasComfortProfile ? (
                                <Badge
                                    variant="secondary"
                                    className="bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400"
                                >
                                    <ShieldCheck className="mr-1 h-3 w-3" />{' '}
                                    Profil Terhubung
                                </Badge>
                            ) : (
                                <Link
                                    href="/profile/comfort"
                                    className="text-xs font-medium text-amber-700 underline underline-offset-4 hover:opacity-80 dark:text-amber-300"
                                >
                                    Isi Profil Kenyamanan
                                </Link>
                            )}
                        </div>
                        <h1 className="text-2xl font-bold tracking-tight text-foreground sm:text-3xl">
                            Asisten Busana Peka Kulit
                        </h1>
                        <p className="mt-1 text-sm text-muted-foreground">
                            Pilih wilayah cuaca BMKG dan aktivitas harian untuk
                            memperoleh rekomendasi pakaian yang nyaman dan
                            transparan.
                        </p>
                    </div>

                    <div className="flex items-center gap-2">
                        <Link href="/planner/v2">
                            <Button variant="outline" size="sm" className="border-blue-300 text-blue-600 hover:bg-blue-50 dark:hover:bg-blue-950/20">
                                Coba Versi AI <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
                            </Button>
                        </Link>
                        <Link href="/outfits">
                            <Button variant="outline" size="sm">
                                Lihat Riwayat Tersimpan{' '}
                                <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
                            </Button>
                        </Link>
                    </div>
                </div>

                {/* Do-No-Harm Safety Disclaimer */}
                <div className="flex items-start gap-3 rounded-xl border border-sky-200 bg-sky-50/60 p-4 text-xs text-sky-900 dark:border-sky-900 dark:bg-sky-950/20 dark:text-sky-200">
                    <ShieldCheck className="mt-0.5 h-5 w-5 shrink-0 text-sky-600 dark:text-sky-400" />
                    <div>
                        <span className="mb-0.5 block font-semibold">
                            Prinsip Keselamatan & Transparansi (Do-No-Harm):
                        </span>
                        Bukan alat medis, bukan penentu kondisi kulit, dan tidak menjamin keamanan universal bahan — seluruh saran berbasis preferensi kenyamanan yang kamu pilih.
                    </div>
                </div>

                {/* Profile Incomplete State Banner */}
                {recommendationData?.status === 'profile_incomplete' && (
                    <Card className="border-amber-300 bg-amber-50/70 dark:bg-amber-950/20">
                        <CardContent className="space-y-3 p-5">
                            <div className="flex items-start gap-3">
                                <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-amber-600 dark:text-amber-400" />
                                <div>
                                    <h4 className="text-sm font-semibold text-amber-900 dark:text-amber-200">
                                        Profil Kenyamanan Belum Diisi
                                    </h4>
                                    <p className="mt-1 text-xs text-amber-800/90 dark:text-amber-300/90">
                                        {recommendationData.message ||
                                            'Sistem membutuhkan preferensi kenyamanan dasar sebelum dapat menghasilkan kurasi busana yang tepat.'}
                                    </p>
                                    <div className="mt-3">
                                        <Link href="/profile/comfort">
                                            <Button
                                                size="sm"
                                                className="bg-amber-600 text-xs text-white hover:bg-amber-700"
                                            >
                                                Lengkapi Profil Sekarang{' '}
                                                <ArrowRight className="ml-1.5 h-3.5 w-3.5" />
                                            </Button>
                                        </Link>
                                    </div>
                                </div>
                            </div>
                        </CardContent>
                    </Card>
                )}

                {/* Configuration Panel */}
                <div className="grid gap-4 md:grid-cols-3">
                    {/* Region Selector */}
                    <Card className="md:col-span-1">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-1.5 text-sm font-semibold">
                                <MapPin className="h-4 w-4 text-primary" /> 1.
                                Wilayah Pantauan (BMKG)
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Terhubung dengan {regions.length} wilayah BMKG terverifikasi:
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <select
                                value={regionCode}
                                onChange={(e) => {
                                    setRegionCode(e.target.value);
                                    handleGenerate(e.target.value, activity);
                                }}
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:ring-1 focus-visible:ring-ring focus-visible:outline-hidden"
                            >
                                {Array.from(
                                    regions
                                        .reduce((map, reg) => {
                                            const prev = map.get(reg.city_name);
                                            if (!prev || reg.adm4_code === regionCode) {
                                                map.set(reg.city_name, reg);
                                            }
                                            return map;
                                        }, new Map<string, Region>())
                                        .values(),
                                ).map((reg) => (
                                    <option
                                        key={reg.adm4_code}
                                        value={reg.adm4_code}
                                    >
                                        {reg.city_name} · {reg.province_name}
                                    </option>
                                ))}
                            </select>

                            {/* Live Weather Widget */}
                            <WeatherWidget
                                weather={recommendationData?.weather ?? null}
                                weatherTag={recommendationData?.weather_tag}
                                regionName={
                                    currentRegion
                                        ? `${currentRegion.city_name}`
                                        : undefined
                                }
                                onRefresh={() =>
                                    handleGenerate(regionCode, activity)
                                }
                                isLoading={isRefreshing}
                            />
                        </CardContent>
                    </Card>

                    {/* Activity Selector */}
                    <Card className="md:col-span-2">
                        <CardHeader className="pb-3">
                            <CardTitle className="flex items-center gap-1.5 text-sm font-semibold">
                                <Briefcase className="h-4 w-4 text-primary" />{' '}
                                2. Rencana Aktivitas Harian
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Pilih agenda Anda hari ini untuk mencocokkan
                                siluet dan tingkat pergerakan busana:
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
                                            onClick={() => {
                                                setActivity(act.id);
                                                handleGenerate(
                                                    regionCode,
                                                    act.id,
                                                );
                                            }}
                                            className={`rounded-xl border p-3 text-left transition-all ${
                                                isSelected
                                                    ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                                    : 'border-border/80 hover:border-border hover:bg-muted/30'
                                            }`}
                                        >
                                            <span className="block text-xs font-semibold text-foreground sm:text-sm">
                                                {act.label}
                                            </span>
                                            <span className="mt-0.5 block text-[11px] text-muted-foreground">
                                                {act.desc}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="mt-4 flex justify-end border-t border-border/50 pt-3">
                                <Button
                                    onClick={() =>
                                        handleGenerate(regionCode, activity)
                                    }
                                    disabled={isRefreshing}
                                    className="w-full sm:w-auto"
                                >
                                    <Sparkles className="mr-2 h-4 w-4" />{' '}
                                    Dapatkan Rekomendasi Busana
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Empty State when no outfit passed filter */}
                {recommendationData?.status === 'empty' && (
                    <Card className="border-amber-300 bg-amber-50/50">
                        <CardContent className="space-y-2 p-6 text-center">
                            <h4 className="text-sm font-semibold text-foreground">
                                Tidak Ada Kombinasi Busana yang Lolos Kriteria
                            </h4>
                            <p className="mx-auto max-w-md text-xs text-muted-foreground">
                                {recommendationData.limiting_factors?.[0] ||
                                    'Kombinasi preferensi kenyamanan kulit membatasi seluruh pilihan yang ada.'}
                            </p>
                            {recommendationData.suggestions && (
                                <ul className="space-y-1 pt-1 text-xs text-primary">
                                    {recommendationData.suggestions.map(
                                        (s, idx) => (
                                            <li key={idx}>&bull; {s}</li>
                                        ),
                                    )}
                                </ul>
                            )}
                        </CardContent>
                    </Card>
                )}

                {/* Recommendations List */}
                {recommendationData?.status === 'success' && (
                    <div className="space-y-4 pt-2">
                        <div className="flex items-center justify-between">
                            <h2 className="flex items-center gap-2 text-lg font-semibold text-foreground">
                                <Sparkles className="h-5 w-5 text-primary" />
                                Kombinasi Rekomendasi Teratas
                            </h2>
                            <span className="text-xs text-muted-foreground">
                                {recommendationData.recommendations.length} Opsi
                                Busana
                            </span>
                        </div>

                        <div className="space-y-6">
                            {recommendationData.recommendations.map(
                                (rec, index) => (
                                    <Card
                                        key={index}
                                        className="overflow-hidden border border-border/90 shadow-sm"
                                    >
                                        <div className="flex flex-col gap-2 border-b border-border/60 bg-muted/30 px-4 py-3 sm:flex-row sm:items-center sm:justify-between sm:px-6 sm:py-3.5">
                                            <div className="flex items-center gap-2">
                                                <Badge
                                                    variant="default"
                                                    className="text-xs"
                                                >
                                                    Pilihan #{index + 1}
                                                </Badge>
                                                <span className="text-sm font-semibold text-foreground">
                                                    {rec.headline}
                                                </span>
                                            </div>

                                            <Button
                                                size="sm"
                                                onClick={() =>
                                                    handleSaveOutfit(rec)
                                                }
                                                className="w-full sm:w-auto"
                                            >
                                                <BookmarkPlus className="mr-1.5 h-3.5 w-3.5" />{' '}
                                                Simpan Kombinasi Ini
                                            </Button>
                                        </div>

                                        <CardContent className="space-y-4 p-4 sm:p-6">
                                            {/* Garments Grid */}
                                            <div className="grid gap-3 sm:grid-cols-2 md:grid-cols-3">
                                                {rec.garments.map((garment) => (
                                                    <GarmentCard
                                                        key={garment.id}
                                                        garment={garment}
                                                    />
                                                ))}
                                            </div>

                                            {/* Reasons Explanation Box */}
                                            <div className="space-y-2 rounded-xl border border-border/50 bg-muted/40 p-3.5 text-xs">
                                                <h5 className="flex items-center gap-1.5 text-xs font-semibold text-foreground">
                                                    <ShieldCheck className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                                    Alasan Rekomendasi
                                                    Transparan:
                                                </h5>
                                                <ul className="space-y-1 text-muted-foreground">
                                                    {rec.reasons.map(
                                                        (reason, rIdx) => (
                                                            <li
                                                                key={rIdx}
                                                                className="flex items-start gap-1.5 leading-relaxed"
                                                            >
                                                                <span className="font-bold text-primary">
                                                                    &bull;
                                                                </span>
                                                                <span>
                                                                    {reason}
                                                                </span>
                                                            </li>
                                                        ),
                                                    )}
                                                </ul>
                                            </div>

                                            {/* Missing Data Explicit Alert */}
                                            <MissingDataAlert
                                                items={rec.missing_data}
                                                notices={
                                                    rec.missing_data_notices
                                                }
                                            />
                                        </CardContent>
                                    </Card>
                                ),
                            )}
                        </div>
                    </div>
                )}
            </div>
        </AppLayout>
    );
}
