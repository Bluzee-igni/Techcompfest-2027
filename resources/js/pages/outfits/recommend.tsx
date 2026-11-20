import React, { useState } from 'react';
import { Head, router, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import { Button } from '@/components/ui/button';
import { Card, CardContent, CardHeader, CardTitle, CardDescription } from '@/components/ui/card';
import { Badge } from '@/components/ui/badge';
import { WeatherWidget } from '@/components/skin-aware/weather-widget';
import { GarmentCard } from '@/components/skin-aware/garment-card';
import { MissingDataAlert } from '@/components/skin-aware/missing-data-alert';
import { Sparkles, BookmarkPlus, ArrowRight, ShieldCheck, MapPin, Briefcase } from 'lucide-react';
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
    recommendationData: RecommendationPayload | null;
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
    const [activity, setActivity] = useState<SuitableActivity>(selectedActivity);
    const [isRefreshing, setIsRefreshing] = useState(false);

    const activities: { id: SuitableActivity; label: string; desc: string }[] = [
        { id: 'casual_outdoor', label: 'Kasual Luar Ruangan', desc: 'Jalan santai atau nongkrong di luar' },
        { id: 'campus_work', label: 'Kampus / Bekerja', desc: 'Kegiatan perkuliahan atau mobilitas kantor' },
        { id: 'indoor_ac', label: 'Ruangan Ber-AC', desc: 'Bekerja seharian di ruangan bersuhu sejuk' },
        { id: 'light_exercise', label: 'Olahraga Ringan', desc: 'Jogging, jalan pagi, atau peregangan tubuh' },
        { id: 'formal', label: 'Pertemuan Formal', desc: 'Rapat resmi, presentasi, atau acara formal' },
    ];

    const currentRegion = regions.find((r) => r.adm4_code === regionCode);

    const handleGenerate = (newRegion?: string, newActivity?: SuitableActivity) => {
        setIsRefreshing(true);
        router.get(
            '/outfits/recommend',
            {
                region_code: newRegion ?? regionCode,
                activity: newActivity ?? activity,
            },
            {
                preserveState: true,
                preserveScroll: true,
                onFinish: () => setIsRefreshing(false),
            }
        );
    };

    const handleSaveOutfit = (rec: RecommendationItem) => {
        router.post('/outfits/save', {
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
                { title: 'Rekomendasi Busana', href: '/outfits/recommend' },
            ]}
        >
            <Head title="Rekomendasi Busana Peka Kulit" />

            <div className="max-w-5xl mx-auto space-y-6">
                {/* Header */}
                <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
                    <div>
                        <div className="flex items-center gap-2 mb-1">
                            <Badge variant="outline" className="text-primary border-primary/30">
                                Fitur P0: F2 & F3
                            </Badge>
                            {hasComfortProfile ? (
                                <Badge variant="secondary" className="bg-emerald-50 text-emerald-700 dark:bg-emerald-950/30 dark:text-emerald-400">
                                    <ShieldCheck className="h-3 w-3 mr-1" /> Profil Terhubung
                                </Badge>
                            ) : (
                                <Link href="/comfort-profile">
                                    <Badge variant="outline" className="text-amber-600 border-amber-300 hover:bg-amber-50">
                                        Isi Profil Kenyamanan &rarr;
                                    </Badge>
                                </Link>
                            )}
                        </div>
                        <h1 className="text-2xl sm:text-3xl font-bold tracking-tight text-foreground">
                            Asisten Busana Peka Kulit
                        </h1>
                        <p className="text-sm text-muted-foreground mt-1">
                            Pilih wilayah cuaca BMKG dan aktivitas harian untuk memperoleh rekomendasi pakaian yang nyaman dan transparan.
                        </p>
                    </div>

                    <Link href="/outfits/history">
                        <Button variant="outline" size="sm">
                            Lihat Riwayat Tersimpan <ArrowRight className="h-3.5 w-3.5 ml-1.5" />
                        </Button>
                    </Link>
                </div>

                {/* Configuration Panel */}
                <div className="grid md:grid-cols-3 gap-4">
                    {/* Region Selector */}
                    <Card className="md:col-span-1">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-sm font-semibold flex items-center gap-1.5">
                                <MapPin className="h-4 w-4 text-primary" /> 1. Wilayah Pantauan (BMKG)
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Terhubung dengan 15 wilayah BMKG terverifikasi:
                            </CardDescription>
                        </CardHeader>
                        <CardContent className="space-y-3">
                            <select
                                value={regionCode}
                                onChange={(e) => {
                                    setRegionCode(e.target.value);
                                    handleGenerate(e.target.value, activity);
                                }}
                                className="w-full rounded-md border border-input bg-background px-3 py-2 text-sm shadow-xs focus-visible:outline-hidden focus-visible:ring-1 focus-visible:ring-ring"
                            >
                                {regions.map((reg) => (
                                    <option key={reg.adm4_code} value={reg.adm4_code}>
                                        {reg.city_name} — {reg.village_name}
                                    </option>
                                ))}
                            </select>

                            {/* Live Weather Widget */}
                            <WeatherWidget
                                weather={recommendationData?.weather ?? null}
                                weatherTag={recommendationData?.weather_tag}
                                regionName={currentRegion ? `${currentRegion.village_name}, ${currentRegion.city_name}` : undefined}
                                onRefresh={() => handleGenerate(regionCode, activity)}
                                isLoading={isRefreshing}
                            />
                        </CardContent>
                    </Card>

                    {/* Activity Selector */}
                    <Card className="md:col-span-2">
                        <CardHeader className="pb-3">
                            <CardTitle className="text-sm font-semibold flex items-center gap-1.5">
                                <Briefcase className="h-4 w-4 text-primary" /> 2. Rencana Aktivitas Harian
                            </CardTitle>
                            <CardDescription className="text-xs">
                                Pilih agenda Anda hari ini untuk mencocokkan siluet dan tingkat pergerakan busana:
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <div className="grid sm:grid-cols-2 gap-2.5">
                                {activities.map((act) => {
                                    const isSelected = activity === act.id;
                                    return (
                                        <button
                                            key={act.id}
                                            type="button"
                                            onClick={() => {
                                                setActivity(act.id);
                                                handleGenerate(regionCode, act.id);
                                            }}
                                            className={`p-3 rounded-xl border text-left transition-all ${
                                                isSelected
                                                    ? 'border-primary bg-primary/5 ring-1 ring-primary'
                                                    : 'border-border/80 hover:bg-muted/30 hover:border-border'
                                            }`}
                                        >
                                            <span className="block font-semibold text-xs sm:text-sm text-foreground">
                                                {act.label}
                                            </span>
                                            <span className="block text-[11px] text-muted-foreground mt-0.5">
                                                {act.desc}
                                            </span>
                                        </button>
                                    );
                                })}
                            </div>

                            <div className="mt-4 pt-3 border-t border-border/50 flex justify-end">
                                <Button
                                    onClick={() => handleGenerate(regionCode, activity)}
                                    disabled={isRefreshing}
                                    className="w-full sm:w-auto"
                                >
                                    <Sparkles className="h-4 w-4 mr-2" /> Dapatkan Rekomendasi Busana
                                </Button>
                            </div>
                        </CardContent>
                    </Card>
                </div>

                {/* Recommendations List */}
                <div className="space-y-4 pt-2">
                    <div className="flex items-center justify-between">
                        <h2 className="text-lg font-semibold text-foreground flex items-center gap-2">
                            <Sparkles className="h-5 w-5 text-primary" />
                            Kombinasi Rekomendasi Teratas
                        </h2>
                        <span className="text-xs text-muted-foreground">
                            {recommendationData?.recommendations?.length ?? 0} Opsi Busana
                        </span>
                    </div>

                    {(!recommendationData || recommendationData.recommendations.length === 0) ? (
                        <Card className="border-dashed">
                            <CardContent className="p-8 text-center text-muted-foreground text-sm">
                                Tekan tombol "Dapatkan Rekomendasi Busana" untuk menghasilkan kombinasi pakaian berdasarkan cuaca dan aktivitas Anda.
                            </CardContent>
                        </Card>
                    ) : (
                        <div className="space-y-6">
                            {recommendationData.recommendations.map((rec, index) => (
                                <Card key={index} className="overflow-hidden border border-border/90 shadow-sm">
                                    <div className="bg-muted/30 px-4 py-3 sm:px-6 sm:py-3.5 border-b border-border/60 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                                        <div className="flex items-center gap-2">
                                            <Badge variant="default" className="text-xs">
                                                Pilihan #{index + 1}
                                            </Badge>
                                            <span className="font-semibold text-sm text-foreground">
                                                {rec.headline}
                                            </span>
                                        </div>

                                        <Button
                                            size="sm"
                                            onClick={() => handleSaveOutfit(rec)}
                                            className="w-full sm:w-auto"
                                        >
                                            <BookmarkPlus className="h-3.5 w-3.5 mr-1.5" /> Simpan Kombinasi Ini
                                        </Button>
                                    </div>

                                    <CardContent className="p-4 sm:p-6 space-y-4">
                                        {/* Garments Grid */}
                                        <div className="grid sm:grid-cols-2 md:grid-cols-3 gap-3">
                                            {rec.garments.map((garment) => (
                                                <GarmentCard key={garment.id} garment={garment} />
                                            ))}
                                        </div>

                                        {/* Reasons Explanation Box */}
                                        <div className="rounded-xl bg-muted/40 p-3.5 text-xs space-y-2 border border-border/50">
                                            <h5 className="font-semibold text-foreground flex items-center gap-1.5 text-xs">
                                                <ShieldCheck className="h-4 w-4 text-emerald-600 dark:text-emerald-400" />
                                                Alasan Rekomendasi Transparan:
                                            </h5>
                                            <ul className="space-y-1 text-muted-foreground">
                                                {rec.reasons.map((reason, rIdx) => (
                                                    <li key={rIdx} className="leading-relaxed flex items-start gap-1.5">
                                                        <span className="text-primary font-bold">&bull;</span>
                                                        <span>{reason}</span>
                                                    </li>
                                                ))}
                                            </ul>
                                        </div>

                                        {/* Missing Data Explicit Alert */}
                                        <MissingDataAlert
                                            items={rec.missing_data}
                                            notices={rec.missing_data_notices}
                                        />
                                    </CardContent>
                                </Card>
                            ))}
                        </div>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}
